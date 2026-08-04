# Deployment Guide

## Apache or cPanel

1. Upload the project outside the public web root when possible.
2. Set the domain or subdomain document root to `COMPASS_E_Detailer_PHP_MySQL_v5_2/public`.
3. Confirm `mod_rewrite` is enabled and `.htaccess` files are permitted.
4. Copy `config/config.example.php` to `config/config.php`.
5. Configure MySQL credentials, a strong application key, and a writable `APP_TEMP_DIR`.
6. Run `php bin/install.php` for a new database.
7. For an existing v5.1 database, import `database/migrations/5.9.0_secure_proposals.sql`.
8. Run `php bin/check_environment.php`.
9. Enable SSL and force HTTPS.

If cPanel cannot point a domain directly to the `public` folder, ask the hosting administrator to change the document root. Copying the entire application into `public_html` is not recommended because it may expose configuration, application, and SQL files.

## DOCX generation requirements

- PHP Zip extension enabled
- writable temporary directory, such as `/tmp` or an application-specific private temp folder
- `APP_TEMP_DIR` configured when the system temp folder is not writable by PHP-FPM or Apache
- enough free temporary storage for concurrent DOCX generation
- readable `public/assets/compass-proposal-header.png`

Generated files are temporary and are removed after download. Proposal content and version history remain in MySQL.

## Nginx

Use `docker/nginx-site.conf` as a starting point. Update the domain, project path, and PHP-FPM socket version.

## Shared-hosting checklist

- PHP 8.2+
- PDO MySQL, mbstring, OpenSSL, JSON, and Zip enabled
- URL rewriting available
- MySQL or MariaDB database
- writable private temporary folder
- scheduled task support for backups
- SSL certificate
- server-side permissions that prevent web access to `config/`, `database/`, `app/`, and `docs/`

## File permissions

A typical Linux deployment:

```bash
find . -type d -exec chmod 750 {} \;
find . -type f -exec chmod 640 {} \;
chmod 750 public bin
chmod 600 config/config.php
```

The web-server user needs read access to the project and write access only to the configured temporary folder. Application records are stored in MySQL.
