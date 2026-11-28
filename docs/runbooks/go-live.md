# Going live: new Ubuntu server with the current data

This guide puts the site on an Ubuntu VPS with MySQL and moves the data from
the computer it was built on: members, payments, supporters, website content,
accounts and the activity log, plus the uploaded images.

There are three parts:

- **A** is done on the build computer.
- **B** and **C** are done on the server.
- **D** is the check before telling people the site is live.

Plan for about 1–2 hours. The data move itself takes a few minutes.

> The data includes names, phone numbers and NICs. Move the files only over SSH
> (`scp`/`rsync`), never by email or chat, and delete the copies when done (step D.3).

---

## A. On the build computer

Do this as close to the go-live as you can. Changes made locally afterwards are not
moved.

### A.1 Make the export files

Run these in the project folder (`ppa-platform`):

```bash
sqlite3 database/database.sqlite ".backup ppa-live.sqlite"
tar czf ppa-uploads.tgz storage/app/public storage/app/private
ls -lh ppa-live.sqlite ppa-uploads.tgz
```

- `.backup` makes a consistent copy even while the app is running.
- `ppa-uploads.tgz` holds the uploaded images, profile photos and private files,
  none of which are in git.

### A.2 Save the APP_KEY

```bash
grep '^APP_KEY=' .env
```

Store this value in the association's password manager. **The live site must use
this exact key.** The members' NICs are encrypted with it; with any other key they
cannot be read, and searching by NIC stops working.

### A.3 Upload to the server

```bash
scp ppa-live.sqlite ppa-uploads.tgz deploy@<server-ip>:~/
```

Then delete the local copies: `rm ppa-live.sqlite ppa-uploads.tgz`.

---

## B. Server setup (once)

These steps assume Ubuntu 24.04, a sudo user named `deploy`, the app in
`/var/www/ppa-platform`, and the domain `ppa.example.lk`. Change them to match.

### B.1 Install the software

```bash
sudo add-apt-repository -y ppa:ondrej/php && sudo apt update
sudo apt install -y nginx mysql-server git unzip sqlite3 p7zip-full \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-sqlite3 php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
```

- `php8.3-sqlite3` is needed only to read `ppa-live.sqlite` during the move.
- `gd` is used for PDFs and QR codes.

### B.2 Create the database

```bash
sudo mysql
```

```sql
CREATE DATABASE ppa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ppa'@'localhost' IDENTIFIED BY '<strong password>';
GRANT ALL PRIVILEGES ON ppa.* TO 'ppa'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### B.3 Get the code

```bash
sudo mkdir -p /var/www/ppa-platform && sudo chown deploy:deploy /var/www/ppa-platform
git clone git@github.com:nmsan/ppa-smv.git /var/www/ppa-platform
cd /var/www/ppa-platform
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

The server needs read access to the GitHub repo, for example through a
[deploy key](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys).

### B.4 Create `.env`

```bash
cp .env.example .env
nano .env
```

Set at least these values:

```dotenv
APP_NAME="Senanayake PPA"
APP_ENV=production
APP_DEBUG=false
APP_KEY=<the APP_KEY saved in step A.2. Do NOT run key:generate>
APP_URL=https://ppa.example.lk
APP_TIMEZONE=Asia/Colombo

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ppa
DB_USERNAME=ppa
DB_PASSWORD=<the password from B.2>

SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_HOST=<smtp host>
MAIL_PORT=587
MAIL_USERNAME=<smtp user>
MAIL_PASSWORD=<smtp password>
MAIL_FROM_ADDRESS=<noreply@ppa.example.lk>
MAIL_FROM_NAME="${APP_NAME}"
```

`.env.example` also contains the backup settings (`BACKUP_*`). They are covered in
step C.4.

Then lock the file down:

```bash
chmod 640 .env
```

### B.5 Set folder permissions

```bash
sudo chown -R deploy:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

### B.6 Set up nginx

Create `/etc/nginx/sites-available/ppa`:

```nginx
server {
    listen 80;
    server_name ppa.example.lk;
    root /var/www/ppa-platform/public;
    index index.php;
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

Enable it, then turn on HTTPS:

```bash
sudo ln -s /etc/nginx/sites-available/ppa /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d ppa.example.lk
```

The domain's DNS A record must point at the server before running `certbot`.

---

## C. Move the data

### C.1 Create the tables

```bash
cd /var/www/ppa-platform
php artisan migrate --force
```

### C.2 Copy the database

```bash
php artisan db:import-sqlite ~/ppa-live.sqlite
```

The command does the following:

- It copies every table into MySQL and shows a table of the row counts.
- It empties each table before filling it, so it is safe to run again if something
  went wrong.
- It leaves out the development logins (emails ending in `.test`, such as
  `admin@ppa.test`). Their password is `password`, so they must never reach the
  live site. Records they created are kept.
- It does not copy sessions, cache or password reset links.

It should finish with "Done." If any table shows a different number in the two
columns, stop and check the error.

### C.3 Restore the uploaded files

```bash
tar xzf ~/ppa-uploads.tgz -C /var/www/ppa-platform
sudo chown -R deploy:www-data storage
sudo chmod -R ug+rwX storage
php artisan storage:link
```

### C.4 Set up backups

Follow sections 1.1–1.5 of [backups.md](backups.md). Those steps add the
`BACKUP_*` settings and make the first backup. Backups are made by hand, not on a
schedule.

### C.5 Give yourself admin access

The only super admin on the build computer was the development login, which was
left out. Choose one of these:

- **Create a new admin account.** The command asks for the password twice and
  hides it as you type:

  ```bash
  php artisan user:create-admin <email> --name="<full name>"
  ```

  Add `--generate` to create a random password instead. It is shown once.

- **Make an existing account an admin.** Your own account was copied with the same
  password. Then run:

  ```bash
  php artisan user:grant-role <your-email> super-admin
  ```

Sign in (or sign out and back in). You can now give the other committee roles to people with
the same command, using one of these roles: `membership-secretary`, `treasurer`,
`content-editor`, `batch-representative`, `committee-member`.

If you've forgotten your password, reset it from the server:

```bash
php artisan user:reset-password <your-email>
```

### C.6 Optimise for production

```bash
php artisan optimize
```

Run this again after every deploy or `.env` change.

---

## D. Check, then go live

### D.1 Check the site

- [ ] The home page loads over `https://`, and the news and project images show.
- [ ] Sign in works, and the admin portal opens (Dashboard, Members).
- [ ] **Members** shows the same count as on the build computer.
- [ ] Open a member who has an NIC and save without changes. It should save without
      an error; an error means `APP_KEY` does not match step A.2.
- [ ] Edit a website text (Website content) and save. This also checks that the
      activity log writes to MySQL.
- [ ] `admin@ppa.test` cannot sign in.
- [ ] Mail arrives. For example, use "Forgot password" for your own account.
- [ ] `php artisan backup:list` shows the first backup.

### D.2 If something is wrong

Fix the cause, then repeat C.2. It replaces the data each time, and asks first.

### D.3 Delete the copies

```bash
rm ~/ppa-live.sqlite ~/ppa-uploads.tgz
```

From now on the live server holds the real data. Stop using the build computer's
database for real changes.

---

## Later deploys

```bash
cd /var/www/ppa-platform
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan backup:run --only-db
php artisan migrate --force
php artisan optimize
php artisan up
```
