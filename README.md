# Kingduke Books & Stationery

A responsive bookshop and stationery e-commerce site built with HTML, CSS, JavaScript, PHP, and SQLite.

## Features

- Public storefront, category browsing, search, product detail pages, and basket
- Customer registration, login, account area, and order history
- Checkout and order placement
- Protected administrator portal for products, inventory, orders, and customers
- Configurable store name, address, delivery provider, product images, and public video
- Customer delivery addresses, courier tracking numbers, and order delivery status
- SQLite database with automatic schema creation and sample catalog data
- Password hashing, CSRF tokens, secure session handling, and server-side authorization

## Run locally

PHP 8.1 or newer with PDO SQLite is required.

```bash
php -S 127.0.0.1:8080 -t .
```

Open `http://127.0.0.1:8080`.

The SQLite database is created automatically at `data/kingduke.sqlite`.

## Demo admin account

- Email: `admin@kingduke.com`
- Password: `admin123`

Change the demo password before deploying this application publicly.

## Static storefront preview

The `site/` directory is a static storefront that can be published on GitHub Pages. On each push to `main` that changes the static site, GitHub Actions deploys it to:

`https://kingduke12.github.io/Kingduke-new/`

GitHub Pages serves HTML, CSS, JavaScript, and media; it does not execute PHP or provide SQLite. The static storefront includes product browsing and a local-only basket. Customer login, checkout, orders, and delivery tracking require the PHP/SQLite app to be deployed separately and connected to the static frontend through an API. Those backend features are not active on the GitHub Pages preview.
