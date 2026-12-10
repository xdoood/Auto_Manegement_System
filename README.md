# Auto Management System

A web system for small and mid-size auto workshops: customers, vehicles, job orders, inspection reports, spare-part purchasing, stock control and role-based dashboards.

Built with **PHP (no framework)**, **MySQL / MariaDB** via PDO, and **Bootstrap**.

## Features

- Customer registration, vehicle registration, service history and maintenance reminders
- Job order cycle: create → assign → work → report → engineer review → complete
- Spare-part requisitions and purchase orders with full or partial issue
- Inventory with a stock movement ledger, archiving, and owner-approved adjustments
- Admin user management (add, edit, deactivate, reset password)
- Owner dashboard with sales, expenses and gains

## Roles

| Role      | Can do                                                                   |
| --------- | ------------------------------------------------------------------------ |
| Owner     | Financials, approvals, operations, inventory, purchasing                 |
| Manager   | Operations, inventory, purchasing, requests stock adjustments            |
| Admin     | User management only                                                     |
| Engineer  | Job orders, report review, requisitions, purchase orders, view inventory |
| Technical | Works on assigned job orders and writes reports                          |
| Customer  | Own vehicles and their history                                           |

## Run locally (XAMPP)

1. Clone into `htdocs`.
2. Start Apache and MySQL.
3. In phpMyAdmin, **Import** `database/demo.sql` (it creates the `auto_management` database). Import into a server that does not already have these tables.
4. In `includes/config.php`, set `APP_URL` to your folder name, e.g. `/Auto_Manegement_System`.
5. Open `http://localhost/Auto_Manegement_System/`.

The connection settings are in `includes/db.php` (default: `root`, empty password, local development only).

### Demo accounts

Password for all: `Demo@12345`

`owner` · `manager` · `admin` · `engineer` · `tech` · `customer`

## Structure

```
includes/         config, database access, auth, shared helpers, layout
dashboard/        one dashboard per role
job-orders/       job orders and reports
purchase-orders/  requisitions, purchase orders, stock movements
inventory/        spare parts
approvals/        stock adjustment requests
cars/ customers/  vehicles
users/            user management
database/         SQL file
```

## Security

Prepared statements, hashed passwords, CSRF tokens, escaped output, server-side role and ownership checks, and database transactions with row locks for stock operations.

> This is an educational project. Before real deployment, use a dedicated database user, enable HTTPS and add login rate limiting.
