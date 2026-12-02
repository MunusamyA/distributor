# Reusable ERP Starter

This starter keeps the proven Amirtham core logic and schema for:
- token login/logout + idle session renewal
- first Platform Owner registration
- companies/businesses and branches
- employee + linked login-account creation
- Basic / Medium / Premium branch-plan roles
- tenant-created employee roles
- database-driven menus
- numeric action master and role permissions
- branch/platform settings, theme, SMTP settings
- audit logs and notifications

The UI layer has been redesigned while the core PHP/API logic is retained.

## Start
1. Create a MySQL/MariaDB database named `business_erp` (or change `.env`).
2. Import `database/schema.sql`.
3. Set DB credentials in `.env`.
4. Run `composer install` if you need SMTP/PHPMailer features.
5. Open `platform-register.php` once and create the first Platform Owner.
6. Login through `login.php`.
7. Create a Business, Main Branch + Plan + Branch Admin from Business Form.
8. Create tenant roles/permissions, then employees.

There is intentionally no fixed default username/password.
