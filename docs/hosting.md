# Hosting OmniEdu

How to put OmniEdu on a live server, keep it running and update it. Replace `portal.example.com` with your own address.

## 1. What the hosting must have

- PHP 8.2 or newer with the extensions `curl`, `dom`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `xml`, `xmlreader`, `xmlwriter` and `zip`
- MySQL or MariaDB
- A web address with an HTTPS certificate. Without HTTPS the site cannot be installed as an app.
- Cron, able to run a command every minute
- SSH or a terminal in the control panel
- An email account that can send mail (SMTP)

A virtual server (VPS) meets all of these. Some cheap shared hosting has no terminal or allows cron only every 15 minutes, so ask before paying.

The web server must serve the **`public`** folder, never the folder above it. The folder above holds passwords and private files.

## 2. Install

On the server, in the folder that will hold the project:

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Now fill in `.env`. These lines must differ from the example:

| Line | Live value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false`. If this stays `true`, error pages can show passwords to visitors. |
| `APP_URL` | `https://portal.example.com`. Links in emails use it. |
| `LOG_STACK` | `daily`, so that old logs are removed |
| `LOG_LEVEL` | `warning` |
| `DB_...` | Your database, with its own user and a strong password, not `root` |
| `SESSION_SECURE_COOKIE` | `true` (add this line) |
| `MAIL_MAILER` | `smtp` |
| `MAIL_...` | Your email account. Invitations and password resets need it. |
| `WHATSAPP_...` | Only if you use WhatsApp |

Set `APP_ENV=production` **before** the next step. Otherwise the demo school is created, and its password is public.

```bash
php artisan migrate --force
php artisan db:seed --force      # the basic roles only
php artisan storage:link
php artisan optimize
```

The web server's user must be able to write to `storage` and `bootstrap/cache`.

### Page styling

```bash
npm ci
npm run build
```

This needs Node.js 20.19 or newer. If the server has none, run both commands on your own computer and upload the `public/build` folder.

### First school

```bash
php artisan school:create
```

It asks for the school, its plan and the first admin, then emails the admin a link to choose a password. If email is not set up, it shows the link instead.

## 3. Cron

Add one line. It sends messages and homework reminders and updates late fines.

```
* * * * * cd /path/to/omniedu && php artisan schedule:run >> /dev/null 2>&1
```

Check it with `php artisan schedule:list`. No queue worker is needed.

## 4. Web server

Uploads go up to 10 MB each, and a form can hold several files. In `php.ini`, set `upload_max_filesize = 12M` and `post_max_size = 40M`.

### Nginx

```nginx
server {
    listen 80;
    server_name portal.example.com;
    root /path/to/omniedu/public;

    # ZKTeco attendance devices cannot follow a redirect to HTTPS.
    location /iclock/ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl;
    server_name portal.example.com;
    root /path/to/omniedu/public;
    index index.php;
    charset utf-8;
    client_max_body_size 40M;

    ssl_certificate     /etc/letsencrypt/live/portal.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/portal.example.com/privkey.pem;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Change `php8.2` to your PHP version.

### Apache or cPanel

Point the domain's document root at the `public` folder. The project's `.htaccess` does the rest, except for HTTPS. For that, add these lines to `public/.htaccess`, straight after `RewriteEngine On`:

```apache
RewriteCond %{HTTPS} !=on
RewriteCond %{THE_REQUEST} !\s/(iclock|\.well-known)/
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

If the control panel has its own "Force HTTPS" switch, leave it off when you use ZKTeco devices, because it would redirect them too.

### Cloudflare or a load balancer

Set `TRUSTED_PROXIES` in `.env` to its addresses, separated by commas. Without it, the site builds `http://` links and treats all visitors as one. Use `*` only if nobody can reach the server except through the proxy. Behind Cloudflare, leave out the Apache lines above and use Cloudflare's own HTTPS redirect, with an exception for `/iclock/`.

## 5. Backups

Copy these somewhere outside the server every day, and try restoring them once before real data goes in:

- the database: `mysqldump --single-transaction DATABASE > backup.sql`
- the `storage/app` folder: uploaded files
- the `.env` file, once. Without its `APP_KEY`, saved 1BILL secrets cannot be read.

These copies hold children's data and passwords. Keep them private.

## 6. Check before inviting people

- [ ] `https://portal.example.com/up` opens, and the `http://` address redirects to `https://`
- [ ] A wrong address, such as `/nothing`, shows a plain "Not Found" page without code
- [ ] `https://portal.example.com/.env` does not open
- [ ] The sign-in page is styled, and lists your school but not "OmniEdu Academy"
- [ ] "Forgot?" on the sign-in page sends an email that arrives
- [ ] `php artisan about` says production, debug mode off, and config, routes and views cached
- [ ] The site installs as an app on one Android phone and one iPhone
- [ ] A backup has been restored somewhere else

## 7. Update

Take a backup first.

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # or upload public/build
php artisan migrate --force
php artisan optimize
php artisan up
```

Run `php artisan optimize` after every change to `.env` too. Otherwise the change has no effect.
