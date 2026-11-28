# Backups: setup and restore (Ubuntu VPS, MySQL)

Every night the server makes one encrypted zip with everything git does not have.
This guide sets that up on a new server, shows how to check it works, how to copy
backups off the server, and how to restore.

Backups use [spatie/laravel-backup](https://spatie.be/docs/laravel-backup). The
settings are in `config/backup.php`; the schedule is in `routes/console.php`.

## What is in a backup

| In the zip | Why |
|---|---|
| `db-dumps/mysql-<database>.sql` | The whole database: members, payments, supporters, website content, users. |
| `storage/app/public/` | Uploaded images (news, events, projects, principals) and profile photos. |
| `storage/app/private/` | Private files, such as the old register import. |
| `.env` | Server settings, including **`APP_KEY`**. |

**Why `.env` is included:** members' NICs are encrypted in the database with
`APP_KEY`, and NIC lookups are hashed with it. A database restored without the
original `APP_KEY` loses every NIC. Sessions and password reset links also depend on it.

**Not included:** the code (it is in git), `vendor/` and `node_modules/` (reinstalled),
`public/build` (rebuilt), logs and caches.

The zip is encrypted with AES-256 using `BACKUP_ARCHIVE_PASSWORD`. It holds
personal data (names, phones, NICs), so treat it like the database itself.

## When it runs

All times are Sri Lanka time:

| Time | Command | What it does |
|---|---|---|
| 01:00 | `backup:clean` | Deletes old backups (see [How long backups are kept](#how-long-backups-are-kept)). |
| 01:30 | `backup:run` | Makes tonight's backup and checks that the zip opens. |
| 09:00 | `backup:monitor` | Emails a warning if the newest backup is more than a day old, or if backups use more than 5 GB. |

Only problems are emailed. A quiet inbox means the backups are working.

---

## 1. One-time server setup

These steps assume the app is in `/var/www/ppa-platform` and runs as the user
`deploy`. Change the paths and user to match your server.

### 1.1 Install the tools

```bash
sudo apt update
sudo apt install -y mysql-client php8.3-zip p7zip-full
```

- `mysql-client` provides `mysqldump`. For MariaDB, use `mariadb-client` instead.
- Use the `php8.x-zip` package that matches the PHP version (`php -v`).
- `p7zip-full` is needed only to open (restore) a backup.

Check that everything is in place:

```bash
which mysqldump && php -m | grep -i zip
```

### 1.2 Make a folder for backups outside the app

Keep backups outside `/var/www/ppa-platform`, so a redeploy or a deleted app
folder does not take the backups with it.

```bash
sudo mkdir -p /var/backups/ppa
sudo chown deploy:deploy /var/backups/ppa
sudo chmod 700 /var/backups/ppa
```

### 1.3 Add the settings to `.env`

```dotenv
BACKUP_NAME=ppa-platform
BACKUP_PATH=/var/backups/ppa
BACKUP_ARCHIVE_PASSWORD=<a long random password>
BACKUP_NOTIFY_EMAIL=<the address that should get warnings>
```

- Generate the password with `openssl rand -base64 32`.
- **Save `BACKUP_ARCHIVE_PASSWORD` and `APP_KEY` in the association's password
  manager right away.** Without the password, no backup can be opened. Without
  `APP_KEY`, the NICs are lost. Never keep them only on the server.
- Warning emails go through the normal `MAIL_*` settings, so mail must be set up
  as well (with `MAIL_MAILER=log`, warnings only reach `storage/logs`).

Then reload the config:

```bash
cd /var/www/ppa-platform && php artisan config:cache
```

### 1.4 Turn on the Laravel scheduler

Edit the crontab as the app user (`crontab -u deploy -e`) and add this line:

```cron
* * * * * cd /var/www/ppa-platform && php artisan schedule:run >> /dev/null 2>&1
```

On Laravel Forge, turn on **Scheduler** for the site instead.

Check that the backup jobs are listed:

```bash
php artisan schedule:list
```

### 1.5 Make the first backup by hand

```bash
cd /var/www/ppa-platform
php artisan backup:run
php artisan backup:list
```

`backup:run` should end with "Backup completed!", and `backup:list` should show one
healthy backup. The zip is in `/var/backups/ppa/ppa-platform/`.

### 1.6 Back up before each deploy

Add this line to the deploy script, before `php artisan migrate --force`, so a
failed migration can be undone:

```bash
php artisan backup:run --only-db
```

---

## 2. Copy backups off the server

Backups are kept only on the server. **If the server is lost, so are they.** At
least once a month, and before any risky change, download the latest backups to
a computer the association controls:

```bash
rsync -av --progress deploy@<server-ip>:/var/backups/ppa/ppa-platform/ ~/PPA-backups/
```

Keep the downloaded copy on an encrypted drive. The zips are already encrypted,
but `.env` and the database inside them hold everything.

You can add off-site copies later without changing the code: add an `s3` disk
(Backblaze B2, Cloudflare R2, AWS S3) to `destination.disks` and `monitor_backups`
in `config/backup.php`.

## How long backups are kept

| Age | Kept |
|---|---|
| Last 7 days | Every backup |
| Next 16 days | One per day |
| Next 8 weeks | One per week |
| Next 4 months | One per month |
| Next 2 years | One per year |

If backups grow past 5 GB, the oldest are deleted first. The site's backups are
small (a few MB), so this should not happen for a long time.

---

## 3. Restore

Use these steps to recover from a mistake or a lost server, or to move to a new
server. On a new server, first set up the app as usual: clone the repo, run
`composer install --no-dev` and `npm ci && npm run build`, and create an empty
MySQL database and user.

### 3.1 Open the zip

```bash
mkdir -p ~/restore && cd ~/restore
cp /var/backups/ppa/ppa-platform/<date>.zip .     # or upload it from your computer
7z x <date>.zip                                   # asks for BACKUP_ARCHIVE_PASSWORD
```

Standard `unzip` cannot open AES-encrypted zips, so use `7z`.

### 3.2 Restore `.env`, or at least `APP_KEY`

- **New server:** copy the backed-up `.env` into the app folder. Then update
  anything that changed for this server (`DB_*`, `APP_URL`, mail). Keep `APP_KEY`
  exactly as it is.
- **Same server:** leave `.env` alone. Only check that `APP_KEY` matches the one
  in the backup.

```bash
grep APP_KEY ~/restore/.env /var/www/ppa-platform/.env
```

### 3.3 Restore the database

This replaces everything in the database:

```bash
cd /var/www/ppa-platform
php artisan down
mysql -u <db-user> -p <database> < ~/restore/db-dumps/mysql-<database>.sql
```

### 3.4 Restore the uploaded files

```bash
rsync -a ~/restore/storage/app/public/  /var/www/ppa-platform/storage/app/public/
rsync -a ~/restore/storage/app/private/ /var/www/ppa-platform/storage/app/private/
sudo chown -R deploy:www-data /var/www/ppa-platform/storage
sudo chmod -R ug+rwX /var/www/ppa-platform/storage
```

### 3.5 Bring the site back

```bash
php artisan storage:link        # skip if public/storage already exists
php artisan migrate --force     # only adds migrations newer than the backup
php artisan optimize:clear && php artisan optimize
php artisan up
```

### 3.6 Check it

- Sign in as an admin, open **Members** and check the member count.
- Open a member with an NIC on file and save it. An error here means `APP_KEY`
  does not match.
- Open a news item with an image, and a profile photo.

Then delete the extracted files: `rm -rf ~/restore`.

---

## 4. Test a restore every three months

A backup only counts once it has been restored. Every quarter, do these steps:

1. Download the latest zip (see [Copy backups off the server](#2-copy-backups-off-the-server)).
2. Open it with the password from the password manager. This confirms the saved
   password is the right one.
3. Load the SQL into a scratch database, and check that `select count(*) from members;`
   matches the site.
4. Delete the scratch database and the extracted files.

## Troubleshooting

| Problem | Fix |
|---|---|
| `mysqldump: command not found` | `sudo apt install mysql-client` (or `mariadb-client`). |
| `Class "ZipArchive" not found` | `sudo apt install php8.x-zip`, then restart PHP-FPM. |
| Permission denied writing to `/var/backups/ppa` | The folder must belong to the user that runs the cron (`chown deploy:deploy`). |
| No backups appear overnight | Check `php artisan schedule:list` and the crontab (`crontab -u deploy -l`). Run `php artisan backup:run` by hand to see the error. |
| No warning emails | Check the `MAIL_*` settings and `BACKUP_NOTIFY_EMAIL`, then run `php artisan backup:monitor`. |
| `7z` says "Wrong password" | Use the `BACKUP_ARCHIVE_PASSWORD` that was in `.env` when that backup was made. |
| NIC errors after a restore | `APP_KEY` differs from the backup's. Put the backup's `APP_KEY` back, then run `php artisan config:cache`. |

If you change `BACKUP_ARCHIVE_PASSWORD`, older zips still need the old password.
Keep both in the password manager until the old zips have been cleaned up.
