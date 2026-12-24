# WP Fleet Manager

One promise: **update all your WordPress sites safely.** For each plugin or theme, the app:

1. checks that the site works,
2. backs up the files and the database on the site's own server,
3. runs the update,
4. checks the pages again,
5. puts the old version back if something is wrong.

![An update that broke the home page and was rolled back](docs/images/rolled-back.png)

| All sites | One site |
| --- | --- |
| ![The list of sites with their state](docs/images/sites.png) | ![Plugins and themes with their new versions](docs/images/site.png) |

The [user guide](docs/user-guide.md) explains each screen. The [architecture](docs/architecture.md) page explains the code.

Built with Laravel 13, Inertia 3, Vue 3 and Tailwind 4. It talks to the sites with WP-CLI over SSH.

## Try it with three sample sites

You need PHP 8.3, Composer, Node 22, MySQL and Docker.

```sh
composer install && npm install --ignore-scripts && npm run build
cp .env.example .env && php artisan key:generate
# create an empty MySQL database called wp_fleet, then:
php artisan migrate
php artisan fleet:demo            # demo@example.com / demo-password
docker compose up -d --build      # three WordPress sites on ports 8101 to 8103
```

Then keep these two running, each in its own terminal:

```sh
php artisan serve                 # http://localhost:8000
php artisan queue:work            # runs the updates; start more to update several sites at once
```

If a page stays blank on Windows, reload it: PHP's development server sometimes drops a file.

Open a site, click **Test the connection**, then update **Fleet Demo Broken**: its new version crashes the public pages, and the app brings the old one back.

To remove the sample sites and their data: `docker compose down -v`.

## Use it with a real site

The server needs Linux, WP-CLI, `tar`, `timeout` and `mysqldump`, and an SSH user that owns the site's files.

1. Create your account: `php artisan fleet:user you@example.com`
2. Add the site. The app makes a key pair for this site only.
3. Put the public key in `~/.ssh/authorized_keys` on the server, then test the connection.
4. In the settings, list the pages that matter most. The check is only as good as this list.

In production also run `php artisan schedule:run` every minute (versions are read twice a day) and keep `queue:work` alive with Supervisor. Restart workers after each deploy with `php artisan queue:restart`.

## What counts as broken

A checked page that answers with an error, is blank, shows a PHP error, is cut off before `</html>`, or misses the text you asked for. WordPress must also still load in WP-CLI with all its plugins.

## Choices worth knowing

- **An automatic rollback restores the files, not the database.** Restoring it would erase orders and comments made in between. You can turn it on for each site, or do it by hand from the update page.
- **Backups stay on the site's server**, in `~/.wp-fleet-backups`, readable by the SSH user only. The app refuses to work if that folder would be inside the website. The last 5 are kept; those of a failed rollback are never deleted automatically. They do not replace an off-site backup.
- **A linked plugin folder is refused.** WordPress would delete the files the link points to.
- **The server identity is saved at the first connection** and must match afterwards.
- **Private keys are encrypted with `APP_KEY`.** Lose it and every site needs a new key; leak it with the database and every site is exposed.
- **If a worker dies halfway**, the update is marked "Interrupted" once the queue hands the job out again (up to an hour), and a person decides.

## Not included yet

WordPress core updates, screenshots, uptime and SSL alerts, client reports.

## Tests

```sh
php artisan test
vendor/bin/pint --test
```
