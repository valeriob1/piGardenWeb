# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.
This repository is public: keep addresses, credentials and details of the real installation out of it
(they are in the assistant's memory, notes `pigardenweb-upgrade` and `project-pigarden`).

## What this is

piGardenWeb is the web panel of [piGarden](https://github.com/valeriob1/piGarden), the Bash suite that drives the
irrigation valves on a Raspberry Pi. Laravel 13, Backpack 7, PHP 8.3, SQLite. In production it runs in Docker
on a server, **not on the Pi**. The two repos are normally cloned side by side (`../piGarden`).

## How it talks to piGarden

- **Panel to Pi:** `app/PiGardenSocketClient.php` sends line-based commands to piGarden's TCP socket server
  (`include/socket.include.sh` in the piGarden repo). Settings: `PIGARDEN_SOCKET_CLIENT_*`, read by `config/pigarden.php`.
- **Pi to panel:** piGarden posts its log lines to `/api/log`.
- A change to a socket command or to the status JSON touches both repos: check the other side, and deploy in an
  order that keeps the old and the new version compatible.
- **Commands reach real valves.** Never open or close one, or change a schedule, from a test. Use a fake socket.

## Tests

`vendor/` is committed **without dev dependencies** (the Docker image uses it as is), so PHPUnit is not in it. Run the
tests in a throwaway clone, to keep `vendor/` clean:

```bash
git clone . "$TMPDIR/pgw-test" && cd "$TMPDIR/pgw-test"
export PATH="/opt/homebrew/opt/php@8.3/bin:$PATH"
composer install && cp .env.example .env && php artisan key:generate
php vendor/bin/phpunit
```

The clone holds only committed work: copy uncommitted changes into it. The feature tests extend `tests/PanelTestCase.php`:
database in memory and a fake piGarden (`tests/FakePiGarden.php`) that records the commands and can drop connections. They
cover the server side only: check the JavaScript of the pages by hand, in a browser.

## Rules for the routes

- Whatever changes something is a POST with the CSRF token. In the pages use `sendPigardenCommand()` (`public/js/base.js`)
  or a button of the `pigarden-command` form of the dashboard.
- Pages without login read the status with `getSharedStatus()`, never with `getStatus()`: it keeps the visitors from
  loading the Raspberry.

## Dependencies

After `composer update`, rebuild the committed `vendor/` with `composer install --no-dev --optimize-autoloader`, then
delete `bootstrap/cache/packages.php` and `bootstrap/cache/services.php`: stale copies make artisan look for dev packages.

## Deploy

- Portainer Git stack built from `master`, using `docker-compose.macvlan.yml`, which extends `docker-compose.yml`.
  Push first, then redeploy the stack. The build takes minutes: until it ends, the old container keeps answering.
- Do not rename the stack: volumes are prefixed with its name, and the panel would start with an empty database.
- `docker/entrypoint.sh` runs the migrations and rebuilds the caches at every start. Do not add `route:cache`: some routes
  are closures.
- Copy the SQLite database before a deploy that contains migrations.
- Ask before pushing, deploying or touching the production Pi.
