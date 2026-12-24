# User guide

Every screen of WP Fleet Manager, in the order you meet them. The pictures use the sample sites from `docker-compose.yml`.

- [Log in](#log-in)
- [Add a site](#add-a-site)
- [Connect the site](#connect-the-site)
- [All sites](#all-sites)
- [One site](#one-site)
- [An update, step by step](#an-update-step-by-step)
- [When an update breaks the site](#when-an-update-breaks-the-site)
- [Go back by hand](#go-back-by-hand)
- [Settings](#settings)
- [Activity](#activity)
- [On a phone](#on-a-phone)
- [Problems and answers](#problems-and-answers)

## Log in

![The login form](images/login.png)

There is no public sign-up. Create your account on the server with `php artisan fleet:user you@example.com`; run it again to change the password. After five wrong passwords, the form is blocked for a minute.

You only see the sites you added yourself.

## Add a site

![The form to add a site, filled in for a hotel](images/add-site.png)

| Field | What to write |
| --- | --- |
| Name | Any name you like |
| Address | The public address of the home page |
| SSH host, port, user | How to reach the server. The user must own the site's files. Root is refused. |
| WordPress folder | The full path of the folder that holds `wp-config.php` |
| WP-CLI command | `wp`, or its full path if the server does not find it |
| Pages to check | One per line, starting with `/`. Up to 10. |
| Text the first page must contain | Optional. For example the phone number in the footer. |
| Also restore the database | See [Settings](#settings) |

## Connect the site

![The public key of the new site, with a button to copy it](images/connect.png)

The app makes a key pair for each site. Copy the public key into `~/.ssh/authorized_keys` on the server, then click **Test the connection**. The private key stays in the app, encrypted.

The first connection also saves the identity of the server. If it changes later, the app refuses to connect.

## All sites

![The list of sites with their state, WordPress version and PHP version](images/sites.png)

Sites that need you come first. The list refreshes by itself.

| State | Meaning |
| --- | --- |
| Needs attention | A rollback failed or was interrupted. Open the site now. |
| Cannot connect | The last connection failed. The reason is on the site's page. |
| Updating, Reading versions | Work in progress |
| Updates available | Plugins or themes have a newer version |
| Not connected yet | The key is not installed, or the connection was not tested |
| Up to date | Nothing to do for plugins and themes |

"7.2 is out" means a newer WordPress exists. The app shows it, but does not update WordPress itself.

## One site

![The plugins and themes of a site, with an Update button for each new version](images/site.png)

- **Update** handles one plugin or theme.
- **Update all safely** puts all of them in a queue. Each one gets its own check and backup, so if one breaks the site, only that one is undone.
- **Read versions again** asks the server for the current versions. This also happens twice a day.
- **Update history** keeps the last 15 updates. Click one to see its details.

## An update, step by step

![An update that is running: three steps are done and the last check is in progress](images/update-running.png)

1. **Check the site before.** If a page is already broken, the app stops: it could not tell what the update changed.
2. **Back up.** The plugin's files and the full database are saved on the site's server. No backup, no update.
3. **Update** with WP-CLI.
4. **Check the site after.** The same pages are opened again, like a visitor would.

You can close the page. The work goes on.

## When an update breaks the site

![An update that was rolled back because the home page answered with error 500](images/rolled-back.png)

Here the new version crashed the home page. The app put the old files back and checked the site again, in 21 seconds.

| Result | What it means | What to do |
| --- | --- | --- |
| Updated | The pages still work | Nothing |
| Rolled back | The update broke something and the old version is back | Wait for the plugin's next release |
| Stopped, nothing changed | A problem before the update started | Read the reason, fix it, try again |
| Needs attention | The old version could not be put back, or the site still fails | Act now. The message gives the folder of the backup. |
| Interrupted | The worker stopped in the middle | Look at the site, then go back if needed |

## Go back by hand

![The choice to restore the old version, with or without the database](images/manual-rollback.png)

The check only opens the pages you listed. If you find a problem later, open the update and click **Go back**.

Tick **Restore the database too** only if the plugin changed its data and the old version does not work with it. Everything saved since the update is lost: orders, comments, posts.

Only the last update of each plugin or theme can be undone, while its backup is still on the server.

## Settings

![The settings of a site](images/settings.png)

- **Pages to check** decides how much you can trust the result. Add the shop, the contact form and one normal page.
- **Also restore the database in an automatic rollback** is off by default, because orders made during the update would be lost. Leave it off for shops.
- **Forget identity**: only after you moved or reinstalled the server.
- **Remove site** takes it out of the app. The website and its backups stay on the server.

## Activity

![The list of everything that happened, with date and site](images/activity.png)

Every request and every result, newest first. It stays readable after a site is removed.

## On a phone

<img src="images/phone.png" alt="The page of a site on a phone" width="320">

## Problems and answers

**The update stays on "Waiting".** No queue worker is running. Start `php artisan queue:work`.

**"The server refused the key".** The public key is missing from `authorized_keys`, belongs to another user, or the file is writable by others (`chmod 600 ~/.ssh/authorized_keys`).

**"WP-CLI: ... command not found".** Write the full path in the settings, for example `/usr/local/bin/wp`.

**"... is inside the website, so backups there would be public".** The home folder of the SSH user is the web folder. Use a user with another home folder.

**"... is a link to another folder".** The plugin is a symbolic link, often to its source code. WordPress would delete the files it points to, so update it where the source is.

**"The server identity changed".** If you moved or reinstalled the server, use **Forget identity** in the settings. If not, ask your host before you connect again.

**The page is blank with `php artisan serve` on Windows.** PHP's small development server sometimes drops a file. Reload the page.
