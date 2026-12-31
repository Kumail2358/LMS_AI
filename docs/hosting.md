# Hosting OmniEdu

How to put OmniEdu on a live server, keep it running and update it. Replace `portal.example.com` with your own address.

## 1. What the hosting must have

- PHP 8.2 or newer with the extensions `curl`, `dom`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `xml`, `xmlreader`, `xmlwriter` and `zip`
- MySQL or MariaDB
- A web address with an HTTPS certificate. Without HTTPS the site cannot be installed as an app.
- Cron, able to run a command every minute, or every 5 minutes at the least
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
| `ANTHROPIC_API_KEY` | Only if you use AI. See part 5. |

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

Uploads go up to 10 MB each, and a form can hold several files. In `php.ini`, set `upload_max_filesize = 12M` and `post_max_size = 40M`. Importing the office's fee workbooks needs `memory_limit = 256M`.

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

### Namecheap shared hosting

These steps come from Namecheap's help pages and have not been tried there yet. A Namecheap VPS follows the parts above instead.

1. **Plan.** Emails are [limited per hour](https://www.namecheap.com/support/knowledgebase/article.aspx/133/22/do-you-have-any-restrictions-on-sending-out-emails/): 50 on Stellar, 200 on Stellar Plus and 10,000 on Stellar Business. Going over the limit can stop the site's emails, so Stellar is too small for alerts to a whole school.
2. **PHP.** In cPanel, open "Select PHP Version", choose 8.2 or newer and tick the extensions listed in part 1.
3. **Terminal.** Turn on SSH access in cPanel. It uses port 21098.
4. **Folder.** Put the project outside `public_html`, for example in `omniedu`. Create a subdomain such as `portal` and set its document root to `omniedu/public`.
5. **Styling.** Run `npm ci` and `npm run build` on your own computer and upload `public/build`.
6. **Cron.** Shared plans allow a job [every 5 minutes at most](https://www.namecheap.com/support/knowledgebase/article.aspx/9453/29/how-to-run-scripts-via-cron-jobs/). Use this line. Fines and homework reminders still run on time, and messages go out up to 5 minutes later.

   ```
   */5 * * * * cd /home/USER/omniedu && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
7. **HTTPS.** Use the three Apache lines above and leave "Force HTTPS" off if you have ZKTeco devices.

### Cloudflare or a load balancer

Set `TRUSTED_PROXIES` in `.env` to its addresses, separated by commas. Without it, the site builds `http://` links and treats all visitors as one. Use `*` only if nobody can reach the server except through the proxy. Behind Cloudflare, leave out the Apache lines above and use Cloudflare's own HTTPS redirect, with an exception for `/iclock/`.

## 5. AI

AI is off until it has a key, and everything else works without it.

1. Make an account at [platform.claude.com](https://platform.claude.com), add credit and create an API key.
2. Set a monthly spending limit there too. It protects you if a key is ever stolen.
3. Put the key in `.env` as `ANTHROPIC_API_KEY`, then run `php artisan optimize`.

Each school starts with a monthly limit of Rs. 20 for each active student, and gets at least 1 dollar. Its admin can change the limit in Settings, up to a maximum of Rs. 50. Both numbers are in `.env`: `AI_RUPEES_PER_STUDENT` and `AI_MAX_RUPEES_PER_STUDENT`. Claude is paid in dollars, so update `AI_RUPEES_PER_DOLLAR` when the exchange rate moves.

- `php artisan school:list` shows what each school has used this month.
- `php artisan school:ai-max CGS 80` gives one school another maximum, `0` stops its AI and `usual` goes back.
- The school sees its own use under "AI Usage".

If you change `AI_MODEL`, check that its price is in `config/ai.php`. Costs are counted from there.

## 6. Backups

Copy these somewhere outside the server every day, and try restoring them once before real data goes in:

- the database: `mysqldump --single-transaction DATABASE > backup.sql`
- the `storage/app` folder: uploaded files
- the `.env` file, once. Without its `APP_KEY`, saved 1BILL secrets cannot be read.

These copies hold children's data and passwords. Keep them private.

## 7. Check before inviting people

- [ ] `https://portal.example.com/up` opens, and the `http://` address redirects to `https://`
- [ ] A wrong address, such as `/nothing`, shows a plain "Not Found" page without code
- [ ] `https://portal.example.com/.env` does not open
- [ ] The sign-in page is styled, and lists your school but not "OmniEdu Academy"
- [ ] "Forgot?" on the sign-in page sends an email that arrives
- [ ] `php artisan about` says production, debug mode off, and config, routes and views cached
- [ ] The site installs as an app on one Android phone and one iPhone
- [ ] A backup has been restored somewhere else
- [ ] Offline work was tried on the fee desk's computer (see part 9)

## 8. Update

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

## 9. Working without internet

This needs HTTPS. Each device is set up once while it has internet: sign in, open **Offline Work** in the menu and press "Set Up This Device". On the fee desk's computer, install the app first, then also press "Use This Computer" under "Offline fee computer". A campus has one such computer at a time.

- The copy on a device renews itself while the site is open there, and works for 8 days without internet.
- **Do not sign out on the fee computer.** Signing out removes the copy. Lock the computer instead, and give it a password.
- Work that was not sent is only on that device. Clearing the browser's data deletes it, so save a backup file each day of a long outage.
- When the internet returns, open the site. It may ask you to sign in, and then sends everything.
- Look at Fee Management, "Offline Payments". A payment that no longer fits its vouchers waits there for the office.

Try it before you rely on it: set up the fee computer, unplug its internet, take a small payment, plug it back in and find the payment in the Day Book.
