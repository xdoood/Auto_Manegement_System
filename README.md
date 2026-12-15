# Auto Management System

![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3.3-7952B3?logo=bootstrap&logoColor=white)

Auto Management System is a browser-based application for small and midsize vehicle workshops. It tracks vehicles from customer registration through workshop service, technical reporting, and spare-part issue.

## Features

- Six role-specific dashboards, public customer registration, administrator-managed accounts, and profile and password updates.
- Customer vehicle registration, service history, and maintenance reminders.
- Job intake, technician assignment, report submission, engineer review, completion, and reopening.
- Spare-part requisitions, decisions, purchase order creation and cancellation, and partial or full issue from stock.
- Inventory with low-stock indicators, item archive and restore, stock movements, and owner approval of manager adjustment requests.
- Owner financial summaries from stored financial records and a public contact form that stores submissions.

## Technology and architecture

The application uses server-rendered PHP without a framework, PDO with native prepared statements, a MySQL-compatible relational database with InnoDB tables, Bootstrap 5.3.3 from jsDelivr, and local CSS and JavaScript. It has no Composer or Node.js build step.

```mermaid
flowchart LR
    Browser["Browser · Bootstrap, CSS, JavaScript"] --> Apache["Apache · PHP pages"]
    Apache --> Routes["Feature routes and templates"]
    Routes --> Shared["Shared sessions, role checks, validation and CSRF"]
    Routes --> PDO["PDO queries and transaction helpers"]
    Shared --> PDO
    PDO --> DB[("MariaDB / MySQL · InnoDB")]
```

| Path | Purpose |
| --- | --- |
| `includes/` | Configuration, authorization, validation, SQL helpers, and layout |
| `dashboard/`, `users/`, `profile/` | Role dashboards, administration, and account settings |
| `cars/`, `customers/` | Vehicle records, customer ownership, service history, and reminders |
| `job-orders/` | Job assignment, technical reports, review, and completion |
| `inventory/`, `approvals/`, `purchase-orders/` | Stock control, adjustment approvals, requisitions, purchasing, and issue |
| `assets/` | Application CSS and JavaScript |
| `database/` | Fresh-install schema and command-line administrator setup |

Vehicles belong to customer accounts. Job orders reference a customer, vehicle, and optional technician. Report revisions feed purchase requisitions. Order lines and signed stock movements connect spare-part issue to the inventory balance.

## Local installation with XAMPP

### Prerequisites

- Apache 2.4 with directory overrides enabled for the application.
- PHP 8.2 or newer with sessions, PDO, `pdo_mysql`, `mbstring`, and `ctype`.
- MariaDB or MySQL with InnoDB and `utf8mb4`. The release checks use XAMPP MariaDB 10.4.32.
- Internet access from the browser for the Bootstrap CDN.

### Install and configure

1. Extract the distribution into `C:\xampp\htdocs\Auto_Manegement_System`. For a source checkout, use the [SQL branch](https://github.com/xdoood/Auto_Manegement_System/tree/mysql-simple).

   ```powershell
   git clone --branch mysql-simple https://github.com/xdoood/Auto_Manegement_System.git C:\xampp\htdocs\Auto_Manegement_System
   ```

2. Start Apache and MySQL in the XAMPP Control Panel. In phpMyAdmin, use **Import** to run [database/schema.sql](database/schema.sql) once on a fresh server or an empty `auto_management` database. The file creates 15 tables and includes no account or business records. For a differently named database, create and select it first, then import the table definitions below the `USE auto_management` line.
3. Create a local application database account in phpMyAdmin. Grant it `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on the application database. Use the database administrator account for the schema import.
4. Add the settings below to a `<Directory>` block in your local Apache configuration outside the checkout and restart Apache. Replace the example account and password values with your own.

   ```apache
   <Directory "C:/xampp/htdocs/Auto_Manegement_System">
       AllowOverride All
       Require local
       SetEnv AUTO_APP_URL "/Auto_Manegement_System"
       SetEnv AUTO_DB_HOST "127.0.0.1"
       SetEnv AUTO_DB_PORT "3306"
       SetEnv AUTO_DB_NAME "auto_management"
       SetEnv AUTO_DB_USER "workshop_app"
       SetEnv AUTO_DB_PASSWORD "REPLACE_WITH_YOUR_DATABASE_PASSWORD"
   </Directory>
   ```

   `AUTO_APP_URL` is the URL path prefix, such as `/Auto_Manegement_System`, with no trailing slash. Use an empty value when serving at the site root. With environment variables absent, the application retains the original Copy checkout defaults for local development.

5. Create an administrator from PowerShell in the application directory. Use the same database settings as Apache. Replace the sample administrator details with your own. The command prints a generated password once.

   ```powershell
   $env:AUTO_DB_HOST = '127.0.0.1'
   $env:AUTO_DB_PORT = '3306'
   $env:AUTO_DB_NAME = 'auto_management'
   $env:AUTO_DB_USER = 'workshop_app'
   $dbCredential = Get-Credential -UserName $env:AUTO_DB_USER -Message 'Application database password'
   $env:AUTO_DB_PASSWORD = $dbCredential.GetNetworkCredential().Password
   & C:\xampp\php\php.exe database/bootstrap-admin.php workshopadmin "Workshop Admin" admin@example.test 5551234567 30 female
   Remove-Item Env:AUTO_DB_PASSWORD
   Remove-Variable dbCredential
   ```

6. Visit `http://localhost/Auto_Manegement_System/`. Sign in as the new administrator, change the generated password under **Profile**, then create staff accounts from **Admin Dashboard → Add User**. Customers can register from the public navigation.

The SQL file is for fresh installs. Existing SQL and legacy JSON installations need their own data migration plan and backup.

## Roles

| Role | Main access |
| --- | --- |
| Owner | Financial summaries, operations, stock ledger, inventory management, purchasing, requisition decisions, and stock adjustment approvals |
| Manager | Operations, inventory management, stock ledger, purchasing, and requests to change existing stock quantities |
| Admin | Account creation, editing, activation and deactivation, and password resets |
| Engineer | Job orders, report review, requisition decisions, purchasing, inventory viewing, and vehicle service settings |
| Technical | Assigned jobs and related technical reports |
| Customer | Registration of their own vehicles, their service history, and maintenance reminders |

## Screenshots

| Admin dashboard (desktop) | Sign-in (mobile) |
| --- | --- |
| ![Admin dashboard with synthetic test accounts](docs/screenshots/admin-dashboard.png) | ![Sign-in form on a 375-pixel viewport](docs/screenshots/login-mobile.png) |

## Limitations

- The owner dashboard reads the `financials` table. Financial records are managed outside the application. The public pages use example workshop details.
- Business lists are designed for small datasets. Several pages load full tables and related records before filtering.
- Keep the XAMPP setup local. A public deployment needs HTTPS, login rate limiting, restricted database privileges, and deployment-specific hardening. Enable Apache directory overrides so the application can enforce its private-path rules.

## Future improvements

Add database pagination, expand form accessibility checks, automate the multi-role workflow suite in CI, and document backup, restore, and existing-data migration.

## Version and authorship

Version **1.0.0** is the first stable SQL-based distribution. See [CHANGELOG.md](CHANGELOG.md) for version history and [GitHub Releases](https://github.com/xdoood/Auto_Manegement_System/releases) for published packages. Project by **Andrew Rassmi (XDOOOD)**. Source is available in the [GitHub repository](https://github.com/xdoood/Auto_Manegement_System).

No license file is currently included.
