# Invoicer - API

A multi-user invoicing API for freelancers. Each user signs up, manages their
own clients, builds invoices with line items, and downloads a polished PDF.
Built with Laravel + Sanctum (token auth) + dompdf.

- Live app: https://invoicer-web-five.vercel.app
- Frontend (React + Vite): [jelenProgramming/invoicer-web](https://github.com/jelenProgramming/invoicer-web)

## What it shows

- Token authentication with Laravel Sanctum (register / login / logout / me)
- Per-user authorization: you can only touch your own clients and invoices (403 otherwise)
- Relations: User → Clients → Invoices → InvoiceItems
- Nested writes: an invoice is created with its line items in one request
- Computed money fields (subtotal, tax, total) as model accessors
- Server-side PDF generation from a Blade template
- A dashboard stats endpoint (total invoiced, paid, outstanding)

## Endpoints

Public: `POST /api/register`, `POST /api/login`

Authenticated (`Authorization: Bearer <token>`):

| Method | Path                       | Purpose                         |
|--------|----------------------------|---------------------------------|
| GET    | `/api/me`                  | Current user                    |
| POST   | `/api/logout`              | Revoke current token            |
| GET    | `/api/stats`               | Dashboard totals                |
| GET    | `/api/clients`             | List your clients               |
| POST   | `/api/clients`             | Create a client                 |
| PUT    | `/api/clients/{id}`        | Update a client                 |
| DELETE | `/api/clients/{id}`        | Delete a client                 |
| GET    | `/api/invoices`            | List your invoices              |
| POST   | `/api/invoices`            | Create invoice (with items)     |
| GET    | `/api/invoices/{id}`       | One invoice                     |
| PUT    | `/api/invoices/{id}`       | Update invoice + items          |
| DELETE | `/api/invoices/{id}`       | Delete invoice                  |
| GET    | `/api/invoices/{id}/pdf`   | Download the invoice as a PDF   |

## Run locally

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve            # http://127.0.0.1:8000
```

SQLite by default, so no database setup.

## Tests

```bash
php artisan test
```

Feature tests cover register/login/logout, clients and invoices CRUD (with
totals and the PDF download), and ownership: one user gets a 403 on
another user's clients and invoices. They run on in-memory SQLite (see `phpunit.xml`).

## Deploy to Railway

1. Railway → New Project → Deploy from GitHub repo (it uses `nixpacks.toml`).
2. Set env vars: `APP_KEY` (from `php artisan key:generate --show`),
   `APP_ENV=production`, `APP_DEBUG=false`.
3. For persistent data, add a Railway Postgres and set `DB_CONNECTION=pgsql` + the `DB_*` vars.

Then set the frontend's `VITE_API_URL` to your Railway URL.

There is also a `Dockerfile` + `render.yaml` if you'd rather deploy on Render.
