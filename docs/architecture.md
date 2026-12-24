# Architecture

```mermaid
flowchart LR
    B[Browser: Vue 3] -- Inertia --> L[Laravel]
    L --> D[(MySQL)]
    L -- jobs --> W[Queue worker]
    W -- WP-CLI over SSH --> S[WordPress server]
    W -- opens the pages --> S
```

The web app only adds jobs. The worker is the only part that connects to a site.

## Where things are

| Path | Role |
| --- | --- |
| `app/Fleet/Updater.php` | Check, back up, update, check, roll back |
| `app/Fleet/PageCheck.php` | Decides whether a page works |
| `app/Fleet/SiteSync.php` | Reads the installed versions |
| `app/Fleet/WpCli.php` | The WP-CLI commands the app uses, and how their answers are read |
| `app/Fleet/SshShell.php` | The SSH connection, the server identity and the quoting |
| `app/Jobs/` | One job at a time per site |
| `resources/js/Pages/` | One Vue file per screen |
| `docker/` | The sample WordPress sites |

## Data

- `sites`: the connection, the pages to check, the versions
- `components`: the plugins and themes of each site
- `updates`: one row per attempt, with its steps, result and backup folder
- `activities`: the log

## Decisions

**Commands are lists, not text.** `Shell::run()` takes an array and quotes every part, so a strange plugin name cannot become a command. Names are also checked before they are used in a path.

**One job at a time per site.** `SiteJob` holds a lock for the site. Several workers can still handle several sites at once.

**A job is never started twice.** If a worker dies in the middle, the update becomes "Interrupted". Starting again could back up a broken plugin over the good copy.

**Time limits run on the server too.** Each command goes through `timeout`, so a slow update cannot still be writing files while the rollback runs.

**The rollback does not use WordPress to restore files.** It uses `tar` and `mv`, which work when WordPress does not start. The backup is unpacked first, so a bad archive changes nothing.

**The app waits 4 seconds before the second check.** PHP's opcache can serve the old code for a moment and hide a crash.

## Tests

`tests/Fakes/FakeServer.php` stands in for a server and remembers each command, so the tests can check the order and also what was *not* run. The Docker sites cover the real SSH and WordPress side by hand.
