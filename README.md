# Bookstore Order System (Database Systems, Fall 2026)

Online bookstore with Admin and Customer accounts. PHP 7.4+ backend (PDO), MySQL 8 / MariaDB 10.5+ database, static HTML frontend.

## Folder map

| Folder | What is inside |
|---|---|
| `database/` | `schema.sql` (tables, constraints, triggers), `sample_data.sql`, `queries.sql`, `test_triggers.sql` |
| `config/` | `database.php` (PDO connection), `session.php` |
| `controllers/` | User, Book, Cart, Order, PublisherOrder, Reports |
| `models/`, `helpers/` | `User` model, auth and API helpers |
| `api/index.php` | JSON API used by the frontend |
| `bookstore-frontend/` | The HTML pages |

## Setup

1. Create the database (this drops and recreates `bookstore`):
   ```
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/sample_data.sql
   ```
2. Set the connection (environment variables, or edit the defaults in `config/database.php`):
   `DB_HOST` (127.0.0.1), `DB_PORT` (3306), `DB_NAME` (bookstore), `DB_USER` (root), `DB_PASS` (empty).
3. Run from the repository root:
   ```
   php -S localhost:8000
   ```
   or copy the folder into XAMPP `htdocs`.
4. Open `http://localhost:8000/bookstore-frontend/login.html`.

Sample accounts (password for all: `Password123`): admin `admin`; customers `ahmed_ali`, `mona_hassan`, `omar_samir`, `sara_adel`, `youssef_nabil`, `laila_farouk`.

## Database rules enforced by the database itself

- Category is one of Science, Art, Religion, History, Geography; ISBN is 10 or 13 digits; prices, quantities and thresholds are validated by `CHECK` constraints.
- Trigger: stock can never become negative.
- Trigger: when a book's stock drops from at/above its threshold to below it, a pending publisher order of 50 copies is created automatically.
- Trigger: confirming a publisher order adds its quantity to the stock; a confirmed order cannot be changed.
- Trigger: only customers can own a cart or place customer orders.
- Run `database/test_triggers.sql` to demonstrate all of the above.

## API (`api/index.php?route=...`, JSON in and out)

| Route | Method | Who | Purpose |
|---|---|---|---|
| `auth/register`, `auth/login`, `auth/logout`, `auth/me`, `auth/profile`, `auth/password` | POST (`auth/me` GET) | all | accounts (logout clears the cart) |
| `books/search` (`q`, `isbn`, `title`, `category`, `author`, `publisher`) | GET | logged in | search with availability |
| `books/get?isbn=` , `books/categories`, `publishers` | GET | logged in | details and lists |
| `books/add`, `books/update`, `books/sell` | POST | admin | add / edit / record sold copies |
| `cart`, `cart/add`, `cart/update`, `cart/remove`, `cart/clear` | GET / POST | customer | shopping cart |
| `orders/checkout`, `orders` | POST / GET | customer | checkout (card validated, not stored) and past orders |
| `publisher-orders`, `publisher-orders/confirm` | GET / POST | admin | replenishment orders |
| `reports/sales`, `reports/top-customers`, `reports/top-books`, `reports/book-orders`, `reports/pending-orders` | GET | admin | reports 6a to 6e |

Every response looks like `{ "success": true|false, "message": "...", "data": ..., "errors": [...] }`.

## Status

Everything in the project specification is implemented and tested end to end:
database (constraints and triggers), API, and all 12 pages (customer: login, sign up, books and search, cart, checkout, past orders, profile; admin: books, add book, edit book, publisher orders, reports).
