# Installation Guide — Ideafluxstudio_crm v2.0

## Requirements
- PHP 8.3+ with `pdo_mysql`, `openssl`, `curl`, `mbstring`, `json` (`zlib` recommended for gzipped backups)
- MySQL 8.0+ or MariaDB 10.6+
- Apache/Nginx with `.htaccess` support (`AllowOverride All`)

## Steps
1. Place project files inside your web root (e.g., `htdocs/ideafluxstudio_crm`).
2. Import `database/schema.sql` into MySQL/MariaDB.
3. Configure environment variables or update `config/config.php` (`YBT_DB_HOST`, `YBT_DB_NAME`, `YBT_DB_USER`, `YBT_DB_PASS`, `YBT_BASE_PATH`).
4. Run `php database/seed.php` to provision the initial demo workspace and accounts (or create a clean production Owner account).
5. Ensure `storage/` and its subdirectories are writable by PHP and blocked from public HTTP access.
6. Enable HTTPS in production and set `YBT_ENV=production`, `YBT_DEBUG=0`.
