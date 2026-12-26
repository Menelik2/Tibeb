# Tebeb Design — Full-Stack PHP Runway & E-Commerce Platform

A luxury Ethiopian heritage fashion storefront and RESTful PHP 8 backend built for **Tebeb Design — THE TIBEB COLLECTION**.

## Features

- **Interactive 3D Depth Runway Stage (`RUNWAY`)**
  - Seamless off-white studio showcase with receding blurred depth-queue carousel (7 high-resolution studio looks).
  - Supports click-to-focus, mouse wheel, keyboard arrows (`←`/`→`), and mobile touch swipe.
  - Dynamically syncs shoppable right-hand sidebar (horizontal swipe rail on mobile) to the active Look.
- **Full E-Commerce Storefront (`SHOP`, `LOOKBOOK`, `THE MAISON`)**
  - Category filtering (`Clothing`, `Accessories`, `Beauty`), sorting, and live debounced search.
  - Product Quick-View modal with editorial detail gallery, size selection, fabric & weaver origin specs.
  - Persistent database-backed **Shopping Bag**, **Shop the Look** ("Add Complete Look"), and **Wishlist** (works for guests and seamlessly merges into customer accounts upon login).
  - Transactional **Checkout** supporting Telebirr, CBE Birr, International Card, Bank Transfer, and Cash on Delivery (Addis Ababa), generating order numbers (`TBD-YYYY-XXXXX`).
- **Atelier Admin Dashboard (`/admin.php`)**
  - Protected role-based back office for KPIs, order fulfillment statuses, product CRUD with real image uploads (`JPG`/`PNG`/`WEBP`), and publishing new Runway Looks.
- **Dual Database Support (Zero-Config SQLite + MySQL Ready)**
  - Defaults to SQLite (`database/tibeb.sqlite`), auto-creating schema and seeding on first request.
  - Includes `database/schema.mysql.sql` and `.env.example` for instant MySQL/MariaDB deployment on XAMPP, cPanel, or cloud hosts.

## Quick Start (PHP Built-in Server)

Requires PHP 8.1+ with `pdo_sqlite` (or `pdo_mysql`).

```bash
php -S 0.0.0.0:8000 -t public public/router.php
```

Open:
- Storefront: `http://localhost:8000`
- Admin Dashboard: `http://localhost:8000/admin.php`
- API Health Check: `http://localhost:8000/api/health`

## Default Seeded Accounts

| Role | Email | Password |
| --- | --- | --- |
| **Admin** | `admin@tebebdesign.com` | `TebebAdmin2026!` |
| **Customer** | `selam@tebebdesign.com` | `Selam2026!` |

## REST API Endpoints

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/health` | Service status & PHP version |
| `GET` | `/api/collections` | List all collections |
| `GET` | `/api/runway` | Featured collection + published looks with linked products |
| `GET` | `/api/products` | Catalog list (`?category=`, `?search=`, `?sort=`, `?look_id=`) |
| `GET` | `/api/products/{id}` | Product detail & associated looks |
| `GET` | `/api/cart` | Current session/user shopping bag |
| `POST` | `/api/cart` | Add item (`product_id`, `size`, `quantity`) |
| `PATCH` | `/api/cart/{id}` | Update line item quantity |
| `DELETE` | `/api/cart/{id}` | Remove item |
| `GET` | `/api/wishlist` | Saved wishlist products |
| `POST` | `/api/wishlist/toggle` | Toggle product wishlist state |
| `GET` | `/api/auth/me` | Current user session & CSRF token |
| `POST` | `/api/auth/register` | Create customer account |
| `POST` | `/api/auth/login` | Sign in (merges guest cart & wishlist) |
| `POST` | `/api/auth/logout` | Sign out |
| `POST` | `/api/newsletter` | Subscribe email to Maison journal |
| `GET` | `/api/orders` | Authenticated customer order history |
| `POST` | `/api/orders` | Checkout cart & create order |
| `GET` | `/api/admin/overview` | *(Admin)* KPIs, orders, products, looks |
| `POST` | `/api/admin/products` | *(Admin)* Create product (supports `multipart/form-data` image upload) |
| `POST/PATCH` | `/api/admin/products/{id}` | *(Admin)* Update product |
| `DELETE` | `/api/admin/products/{id}` | *(Admin)* Delete product |
| `POST` | `/api/admin/looks` | *(Admin)* Publish runway look (supports image upload) |
| `PATCH` | `/api/admin/orders/{id}/status` | *(Admin)* Update order fulfillment status |

All mutating requests (`POST`, `PATCH`, `PUT`, `DELETE`) require a valid `X-CSRF-Token` header matching the active session token.

## Switching to MySQL (XAMPP / cPanel / Production)

1. Import `database/schema.mysql.sql` into MySQL.
2. Copy `.env.example` to `.env` and set:
   ```env
   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=tibeb_design
   DB_USER=root
   DB_PASS=your_password
   ```
3. Point your web server document root to `public/` (Apache rewrite rules are included in `public/.htaccess`).
4. Run once to populate seed data if empty:
   ```bash
   php -r "require 'src/Bootstrap.php'; require 'database/seed.php'; seedDatabase(\Tebeb\Config\Database::connection());"
   ```
