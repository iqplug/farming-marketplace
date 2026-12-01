# Local setup

**Requirements:** PHP 8.1+ (code uses `never`; tested on 8.3) with `pdo_mysql`, `mbstring`, `curl`, `fileinfo`; MariaDB 10.6+ / MySQL 8; optional Node for tests.

1. **Database**
   ```sql
   CREATE DATABASE iqpfarms CHARACTER SET utf8mb4;
   CREATE USER 'iqp'@'localhost' IDENTIFIED BY 'choose-a-password';
   GRANT ALL ON iqpfarms.* TO 'iqp'@'localhost';
   ```
2. **Env:** `cp .env.example .env`, set `APP_ENV=local`, `SITE_URL=http://127.0.0.1:8080`, `DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS`.
3. **Install:** `php scripts/install_db.php --seed`. Re-runnable. It applies `database/schema.sql` then every file in `database/migrations/`. Migration 004 prints a known "market_prices already exists" warning; ignore it.
4. **Admin:** `php scripts/create_admin.php --email=… --name=… [--role=superadmin]` (password prompted or `IQP_ADMIN_PASSWORD`).
5. **Run:** `php -S 127.0.0.1:8080 -t .` and open the site.
6. **Fund a test buyer wallet:** `php scripts/credit_wallet.php --email=buyer@example.com --amount=50000 --note="test"`.

**Testing concurrency locally:** run `PHP_CLI_SERVER_WORKERS=4 php -S …` and use separate cookie jars per client; PHP file sessions serialise requests within one session.

**Front end note:** `index.html` loads React 18.3.1 from a CDN. If the CDN is blocked you will get a blank page.
