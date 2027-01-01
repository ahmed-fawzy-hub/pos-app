# POS App

A point-of-sale web application for managing products and categories and ringing up cash sales, built with Laravel, Inertia and React (TypeScript).

## Features

- **POS screen**: product grid, cart panel, checkout dialog with cash tendered and automatic change calculation
- **Receipts**: a receipt page for every completed sale
- **Products and categories**: create, update and delete, with active/inactive products and decimal prices
- **Dashboard** for signed-in users
- **Authentication** with Laravel Fortify: registration, email verification, password reset, two-factor authentication, and profile/security/appearance settings

## How checkout works

`CheckoutController@store` handles a sale inside a single database transaction:

1. The cart is validated (items, quantities, cash tendered).
2. Each product row is locked with `lockForUpdate()` so two cashiers cannot sell the same last unit.
3. Stock is checked and decremented; the product name and unit price are copied onto the sale item as a snapshot, so later price changes do not alter old receipts.
4. If a product is inactive, stock is insufficient or the cash tendered is less than the total, the whole transaction rolls back.
5. A receipt can be opened only by the cashier who made the sale.

## Tech stack

| Layer               | Technology                                                       |
| ------------------- | ---------------------------------------------------------------- |
| Backend             | PHP 8.3+, Laravel, Laravel Fortify                               |
| Frontend            | React 19, TypeScript, Inertia.js, Tailwind CSS 4, Radix UI, Vite |
| Database            | MySQL (any database supported by Laravel)                        |
| Testing and quality | Pest, Larastan (PHPStan), Laravel Pint, GitHub Actions           |

## Data model

`Category` has many `Product`. `Sale` has many `SaleItem`. `User` records the cashier on each sale.

## Getting started

Requirements: PHP 8.3+, Composer, Node.js, and a database.

```bash
git clone https://github.com/ahmed-fawzy-hub/pos-app.git
cd pos-app
composer install
npm install
cp .env.example .env
php artisan key:generate
# set your database credentials in .env, then:
php artisan migrate
npm run build        # or: npm run dev
php artisan serve
```

Open the app, register a user, add categories and products, then open **POS** to make a sale.

## Tests

```bash
php artisan test
```

The suite covers the checkout flow and authentication:

- **Checkout** (`tests/Feature/CheckoutTest.php`): a successful sale (totals, change, stock deducted, receipt), insufficient stock, insufficient cash, a full rollback when one item in the cart fails, inactive products rejected, price snapshots on old receipts, input validation, and receipts visible only to the cashier who made the sale
- **Authentication and settings**: registration, email verification, password reset, two-factor challenge, profile/security settings and the dashboard

## Roadmap

- Checkout feature tests
- Card payments and sale refunds
- Sales reports and CSV export
- Barcode scanning

## Author

Ahmed Fawzy, full-stack developer (Laravel, Next.js, Angular). [GitHub](https://github.com/ahmed-fawzy-hub)
