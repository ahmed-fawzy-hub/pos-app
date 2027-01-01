<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function makeProduct(array $attributes = []): Product
{
    $category = Category::firstOrCreate(['name' => 'Drinks']);

    return Product::create(array_merge([
        'category_id' => $category->id,
        'name' => 'Coffee',
        'price' => 2.50,
        'stock' => 10,
        'is_active' => true,
    ], $attributes));
}

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guests cannot check out', function () {
    $product = makeProduct();

    $this->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'cash_tendered' => 5,
    ])->assertRedirect(route('login'));

    expect(Sale::count())->toBe(0);
});

test('a successful sale records the totals, deducts stock and shows the receipt', function () {
    $coffee = makeProduct(['name' => 'Coffee', 'price' => 2.50, 'stock' => 10]);
    $cake = makeProduct(['name' => 'Cake', 'price' => 4.25, 'stock' => 3]);

    $response = $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [
            ['product_id' => $coffee->id, 'quantity' => 2],
            ['product_id' => $cake->id, 'quantity' => 1],
        ],
        'cash_tendered' => 20,
    ]);

    $sale = Sale::with('items')->sole();
    $response->assertRedirect(route('receipt', $sale));

    expect($sale->user_id)->toBe($this->user->id)
        ->and((float) $sale->total)->toBe(9.25)
        ->and((float) $sale->cash_tendered)->toBe(20.0)
        ->and((float) $sale->change_amount)->toBe(10.75)
        ->and($sale->items)->toHaveCount(2)
        ->and($coffee->fresh()->stock)->toBe(8)
        ->and($cake->fresh()->stock)->toBe(2);

    $coffeeLine = $sale->items->firstWhere('product_id', $coffee->id);
    expect($coffeeLine->product_name)->toBe('Coffee')
        ->and((float) $coffeeLine->unit_price)->toBe(2.5)
        ->and($coffeeLine->quantity)->toBe(2)
        ->and((float) $coffeeLine->subtotal)->toBe(5.0);
});

test('exact cash gives zero change', function () {
    $product = makeProduct(['price' => 3.00]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
        'cash_tendered' => 6,
    ])->assertSessionHasNoErrors();

    expect((float) Sale::sole()->change_amount)->toBe(0.0);
});

test('a sale is rejected when there is not enough stock', function () {
    $product = makeProduct(['name' => 'Coffee', 'stock' => 1]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
        'cash_tendered' => 50,
    ])->assertSessionHasErrors(['items' => 'Not enough stock for "Coffee".']);

    expect(Sale::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(1);
});

test('a sale is rejected when the cash tendered is less than the total, and stock is not deducted', function () {
    $product = makeProduct(['price' => 2.50, 'stock' => 10]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 4]],
        'cash_tendered' => 9.99,
    ])->assertSessionHasErrors(['cash_tendered' => 'Cash tendered is less than the total.']);

    expect(Sale::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(10);
});

test('when one item is out of stock the whole sale rolls back', function () {
    $coffee = makeProduct(['name' => 'Coffee', 'stock' => 10]);
    $cake = makeProduct(['name' => 'Cake', 'stock' => 0]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [
            ['product_id' => $coffee->id, 'quantity' => 3],
            ['product_id' => $cake->id, 'quantity' => 1],
        ],
        'cash_tendered' => 100,
    ])->assertSessionHasErrors('items');

    expect(Sale::count())->toBe(0)
        ->and($coffee->fresh()->stock)->toBe(10);
});

test('an inactive product cannot be sold, even if it is sent directly', function () {
    $product = makeProduct(['name' => 'Old Muffin', 'stock' => 5, 'is_active' => false]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'cash_tendered' => 10,
    ])->assertSessionHasErrors(['items' => '"Old Muffin" is no longer available.']);

    expect(Sale::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(5);
});

test('the receipt keeps the price at the time of sale', function () {
    $product = makeProduct(['name' => 'Coffee', 'price' => 2.50]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'cash_tendered' => 5,
    ]);

    $product->update(['name' => 'Latte', 'price' => 4.00]);

    $line = Sale::with('items')->sole()->items->first();
    expect($line->product_name)->toBe('Coffee')
        ->and((float) $line->unit_price)->toBe(2.5);
});

test('checkout input is validated', function (array $payload, string $field) {
    makeProduct();

    $this->actingAs($this->user)
        ->post(route('checkout'), $payload)
        ->assertSessionHasErrors($field);

    expect(Sale::count())->toBe(0);
})->with([
    'empty cart' => [['items' => [], 'cash_tendered' => 5], 'items'],
    'unknown product' => [['items' => [['product_id' => 999, 'quantity' => 1]], 'cash_tendered' => 5], 'items.0.product_id'],
    'zero quantity' => [['items' => [['product_id' => 1, 'quantity' => 0]], 'cash_tendered' => 5], 'items.0.quantity'],
    'missing cash' => [['items' => [['product_id' => 1, 'quantity' => 1]]], 'cash_tendered'],
]);

test('the receipt page shows the sale and its items', function () {
    $product = makeProduct(['name' => 'Coffee', 'price' => 2.50]);

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
        'cash_tendered' => 10,
    ]);
    $sale = Sale::sole();

    $this->actingAs($this->user)
        ->get(route('receipt', $sale))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/receipt')
            ->where('sale.id', $sale->id)
            ->has('sale.items', 1)
            ->where('sale.items.0.product_name', 'Coffee'));
});

test('a user cannot open another cashier\'s receipt', function () {
    $product = makeProduct();

    $this->actingAs($this->user)->post(route('checkout'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'cash_tendered' => 5,
    ]);
    $sale = Sale::sole();

    $this->actingAs(User::factory()->create())
        ->get(route('receipt', $sale))
        ->assertNotFound();
});
