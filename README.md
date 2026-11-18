# Trio Fantasticus

A real-time, mobile-friendly wall-and-pawn race for 2, 3 or 4 players: get your pawn to the far side of a 9×9 board while placing walls to slow everyone else down. Play **online** (each player on their own device, everyone sees every move instantly) or **pass & play** on one device.

- **Rules:** [docs/GAMEPLAY.md](docs/GAMEPLAY.md). Full rules, including jumps, 3–4 player cases, the turn timer and extension votes.
- **Plan and decisions:** [tasks/plan.md](tasks/plan.md)

---

## Contents

1. [Features](#features)
2. [Tech stack](#tech-stack)
3. [Architecture](#architecture)
4. [Local development](#local-development)
5. [Testing and code quality](#testing-and-code-quality)
6. [Configuration](#configuration)
7. [Project structure](#project-structure)
8. [Production on AWS EC2](#production-on-aws-ec2)
9. [Operating the production server](#operating-the-production-server)
10. [Troubleshooting](#troubleshooting)

---

## Features

- **2, 3 or 4 players** with 10, 6 or 5 walls each. All rules are enforced by the server: jumps, diagonal sidesteps, and walls that may never cut a player off from their goal.
- **Online play over WebSockets (Laravel Reverb).** Every move, vote and lobby change reaches all players in well under a second. Clients catch up automatically after a dropped connection or when a backgrounded tab returns.
- **Turn timer**, 30 s by default. If time runs out, the turn is **never skipped**: the other players vote. If everyone approves, the player gets an untimed turn. Any decline passes the turn to the next player. Silence for 30 s counts as approval.
- **Pass & play** on one device, untimed.
- **Lobby:** one permanent game room, _Luzeri pobedjuju_, holds one match at a time. The match creator can end it, and idle matches end automatically after 1 hour.
- **Login only.** Four accounts with random credentials are created by a seeder. There is no public registration.
- **Mobile first:** the SVG board scales to the screen, walls are placed tap-then-confirm, and there are light and dark themes.

## Tech stack

| Layer           | Technology                                                                                   |
| --------------- | -------------------------------------------------------------------------------------------- |
| Backend         | PHP 8.4, Laravel 13, Laravel Fortify (auth), Laravel Reverb (WebSockets)                     |
| Frontend        | Vue 3 + TypeScript, Inertia.js 3, Tailwind CSS 4, Vite (Vite+), Laravel Echo                 |
| Database        | MySQL 8.4                                                                                    |
| Background work | Laravel queue (database driver) for turn/vote deadlines, scheduler for idle-match cleanup    |
| Runtime         | Docker Compose. Local: nginx + php-fpm + Vite. Production: Caddy (automatic HTTPS) + php-fpm |
| Tests           | Pest (PHP), Vitest (TypeScript)                                                              |

## Architecture

```
 Browser (Vue + Inertia)                         ┌────────────── server ───────────────┐
 ─────────────────────────                       │                                     │
  HTTP:  pages, moves, votes  ─────────────────▶ │  nginx (dev) / Caddy (prod)          │
  WS:    match.{id}, lobby    ◀──────────────────│    ├─ PHP → php-fpm (Laravel) ──┐    │
                                                 │    └─ /app/* → Reverb           │    │
                                                 │                                ▼    │
                                                 │  queue worker  ──▶  MySQL  ◀── scheduler
                                                 └─────────────────────────────────────┘
```

- **The server decides what is legal.** The rules engine in `app/Domain/Game` is plain PHP with no Laravel dependency and 100% test coverage. Every state sent to clients includes the legal pawn moves and wall placements, so the browser never decides legality.
- **One source of truth per match.** The match row stores the engine state as JSON plus a `version`. Each move runs in a transaction that locks the row and checks the version the client sent. A unique `(match, turn)` index is a second safeguard against applying a move twice.
- **Real time.** After every committed change the server broadcasts the full match state on a private channel. Clients apply it only if it is newer, and refetch on reconnect or when the tab becomes visible again.
- **Timers are enforced by the server.** Deadlines are stored on the match. Delayed queue jobs pause turns and close votes, and the move and vote endpoints also refuse anything that arrives after a deadline. Clients only display countdowns, corrected for clock offset using the server time sent with each update.

## Local development

### Prerequisites

Only **Docker** with Compose v2 (Docker Desktop on macOS or Windows). PHP and Node run inside the containers.

### First-time setup

```bash
git clone <your-repo-url> koridor && cd koridor

cp .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d
docker compose exec app php artisan migrate --seed
```

The last command prints the **four player logins**. They are also saved to `storage/app/seeded-credentials.txt`, which git ignores. Run the seeder again at any time and it leaves existing accounts unchanged.

The first `up` runs `npm install` inside the `node` container, which takes a minute. Follow it with `docker compose logs -f node`.

### URLs

| What                         | URL                                                                |
| ---------------------------- | ------------------------------------------------------------------ |
| App                          | http://localhost:8000                                              |
| Vite dev server (hot reload) | http://localhost:5173 (used by the app automatically)              |
| Reverb WebSockets            | ws://localhost:8080                                                |
| MySQL from your machine      | `127.0.0.1:3307`, user/password from `.env` (`koridor` / `secret`) |

Change the host ports with `APP_PORT`, `VITE_PORT`, `REVERB_PORT` and `FORWARD_DB_PORT` in `.env` if they clash with something else.

### Services (`docker-compose.yml`)

| Service     | Purpose                                                    |
| ----------- | ---------------------------------------------------------- |
| `app`       | php-fpm (Laravel)                                          |
| `web`       | nginx on port 8000                                         |
| `node`      | Vite dev server with hot reload                            |
| `reverb`    | WebSocket server                                           |
| `queue`     | runs turn-timeout and vote-close jobs (polls every second) |
| `scheduler` | ends idle matches every minute                             |
| `mysql`     | database (data in the `mysql-data` volume)                 |

### Everyday commands

```bash
docker compose up -d                           # start
docker compose stop                            # stop (keeps data)
docker compose down -v                         # remove everything incl. the database

docker compose exec app php artisan migrate    # artisan commands
docker compose exec app php artisan tinker
docker compose logs -f app queue reverb        # logs
docker compose exec app bash                   # shell
```

> **After editing `.env`**, restart the long-running PHP workers so they pick it up:
> `docker compose restart queue reverb scheduler`. `queue:listen` loads `.env` once at start-up.

## Testing and code quality

```bash
docker compose exec app php artisan test                # PHP tests (Pest), ~280 tests
docker compose exec app php artisan test --coverage     # with coverage (pcov)
docker compose exec app npm run test                    # TypeScript tests (Vitest)
docker compose exec app npm run types:check             # vue-tsc
docker compose exec app npx vp check                    # frontend lint + format check (vp check --fix to fix)
docker compose exec app ./vendor/bin/pint               # PHP code style
docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G   # static analysis (level 7)
```

### End-to-end tests (Playwright)

The E2E suite drives real browsers at phone size (375 × 812, touch) against the **running local stack**. It runs on your machine, which needs Node.js 20+. Use the `node_modules` the `node` container already installed: **don't** run `npm install` on the host, because it would replace the container's Linux builds of native packages and break the Vite dev server.

```bash
docker compose up -d                # the app must be running (this also fills node_modules)
npx playwright install chromium     # once: Playwright's browser (or set PLAYWRIGHT_CHANNEL=chrome to use installed Chrome)
npm run test:e2e                    # ≈45 s
```

It covers a full 3-player pass & play game, a live online game in two browser sessions, the creator ending a match, keyboard-only wall placement, and an **axe** accessibility scan (WCAG 2.2 AA) of the login, lobby, game and board pages in light and dark mode.

Before each test, `php artisan e2e:prepare` frees the game room (any open match is ended) and creates or resets three dedicated `@e2e.test` accounts with fresh random passwords. It refuses to run outside the `local`/`testing` environments and never touches the seeded player accounts. Override how it is run with `E2E_PREPARE_CMD`, and the target with `E2E_BASE_URL`.

### Notes

PHP tests use in-memory SQLite and the `sync` queue, so they need no running database. The rules engine (`tests/Unit/Domain/Game`) includes randomised full games that check, on every turn, that the legal-move listing matches what the engine accepts.

## Configuration

Game settings live in `.env` and are read through `config/game.php`:

| Variable                      | Default | Meaning                                                                                                                        |
| ----------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `GAME_TURN_SECONDS`           | `30`    | Seconds per move in online matches. Used when the game is first seeded, and stored per game afterwards (`games.turn_seconds`). |
| `GAME_EXTENSION_VOTE_SECONDS` | `30`    | How long the other players have to vote on a timed-out player's extension. Silence counts as yes.                              |
| `GAME_INACTIVITY_MINUTES`     | `60`    | Unfinished matches with no activity for this long are ended automatically.                                                     |

To change the turn length of the existing game:

```bash
docker compose exec app php artisan tinker --execute 'App\Models\Game::where("slug","luzeri-pobedjuju")->update(["turn_seconds" => 45]);'
```

Other notable settings: `APP_NAME` is the display name, `REVERB_*` holds the WebSocket credentials, `VITE_REVERB_HOST` is set in development only (in production the browser connects to the page's own address), and `SITE_ADDRESS` is the production host name used by Caddy.

## Project structure

```
app/Domain/Game/          Rules engine: board, walls, path finding, pawn moves, turns (no Laravel)
app/Actions/Matches/      Use cases: start/join/abandon a match, submit a move, time-outs, votes
app/Http/                 Controllers, form requests, API resources (MatchResource)
app/Events/, Broadcasting/  Reverb events and the notifier that sends them after commit
app/Jobs/                 Turn-timeout and vote-close jobs
app/Console/Commands/     matches:end-inactive (scheduled)
database/                 Migrations, factories, seeders (UserSeeder, GameSeeder)
resources/js/pages/       Inertia pages: Lobby, games/Show (waiting room), matches/Show (board)
resources/js/components/game/  Board (SVG), PlayerPanel, TurnTimer, ExtensionVote
resources/js/lib/game/    Board geometry and tap mapping, API client, clock offset, sync helpers
routes/                   web.php (pages + JSON endpoints), channels.php, console.php (schedule)
docker/                   Dockerfile (dev, prod and web targets), nginx, Caddy, PHP config
deploy/deploy.sh          One-command production deploy for Ubuntu 24.04
docs/GAMEPLAY.md          Game rules
tasks/                    Spec, plan and task list
```

---

## Production on AWS EC2

The production stack (`docker-compose.prod.yml`) runs on a single Ubuntu host:

- **Caddy** serves HTTPS, static files and the PHP and WebSocket routes, and is the only service exposed (ports 80 and 443).
- **php-fpm, Reverb, the queue worker and the scheduler** run from one image built on the server.
- **MySQL** is reachable only from inside the Docker network.

`deploy/deploy.sh` does everything and is safe to run again at any time.

### 1. Launch an instance

| Setting  | Recommendation                                                                                      |
| -------- | --------------------------------------------------------------------------------------------------- |
| AMI      | **Ubuntu Server 24.04 LTS** (x86_64 or arm64/Graviton)                                              |
| Type     | **t3.small** (2 GB) or larger. A t3.micro works (the script adds swap) but the first build is slow. |
| Storage  | 20 GB gp3                                                                                           |
| Key pair | yours, for SSH                                                                                      |

### 2. Security group (inbound rules)

| Port    | Source          | Why                                    |
| ------- | --------------- | -------------------------------------- |
| 22/tcp  | **My IP**       | SSH                                    |
| 80/tcp  | 0.0.0.0/0, ::/0 | HTTP (and the Let's Encrypt challenge) |
| 443/tcp | 0.0.0.0/0, ::/0 | HTTPS                                  |
| 443/udp | 0.0.0.0/0, ::/0 | HTTP/3 (optional)                      |

Nothing else is needed. MySQL (3306) and Reverb (8080) are never exposed. The script also enables `ufw` with the same rules.

### 3. Allocate an Elastic IP

Allocate an **Elastic IP** and associate it with the instance. Without one, the public address changes every time the instance stops and starts, and the app's URL with it. A domain needs a stable address anyway.

### 4. Put the code on the server

SSH in (`ssh -i key.pem ubuntu@<elastic-ip>`), then either:

**Option A: git** (once the repository is hosted, e.g. on GitHub, using a read-only [deploy key](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys)):

```bash
sudo mkdir -p /opt/koridor && sudo chown ubuntu: /opt/koridor
git clone <your-repo-url> /opt/koridor
```

**Option B: copy from your machine** (run locally, from the project folder):

```bash
ssh -i key.pem ubuntu@<elastic-ip> 'sudo mkdir -p /opt/koridor && sudo chown ubuntu: /opt/koridor'
rsync -az --delete -e "ssh -i key.pem" \
  --exclude .git --exclude .env --exclude vendor --exclude node_modules \
  --exclude public/build --exclude public/hot --exclude 'storage/logs/*' \
  --exclude 'storage/framework/*/*' --exclude storage/app/seeded-credentials.txt \
  --exclude 'bootstrap/cache/*.php' --exclude 'database/*.sqlite' --exclude .idea \
  ./ ubuntu@<elastic-ip>:/opt/koridor/
```

(Excluded files are never deleted on the server, so its `.env` is safe.)

### 5. Deploy

```bash
cd /opt/koridor
sudo ./deploy/deploy.sh
```

On the first run this:

1. installs Docker Engine and the Compose plugin from Docker's official apt repository, plus `git`, `curl`, `openssl` and `ufw`
2. adds a 2 GB swap file on machines with less than 3 GB of RAM
3. enables the firewall (SSH, 80, 443)
4. creates `.env` with production settings and **fresh random secrets** (app key, database passwords, Reverb keys), readable only by root and the app containers
5. builds the images, starts MySQL, runs migrations and seeds the four users and the game
6. starts everything and waits for the health check (`/up`)

It finishes by printing the site address, e.g. `http://ec2-…compute.amazonaws.com`. Until you add a domain the site is served over plain HTTP.

### 6. Get the player logins

The seeder prints them during the first deploy. They are also kept on the server:

```bash
cd /opt/koridor
sudo docker compose -f docker-compose.prod.yml exec app cat storage/app/seeded-credentials.txt
```

Share each login privately with its player. Later deploys never change them.

### 7. Add a domain later (HTTPS)

1. In **Route 53** (or any DNS provider), create an **A record** for e.g. `game.example.com` pointing to the Elastic IP. Add an AAAA record too if you use IPv6.
2. Wait until it resolves: `dig +short game.example.com` should print the Elastic IP.
3. Run:
    ```bash
    sudo ./deploy/deploy.sh --domain game.example.com
    ```
    Caddy obtains a Let's Encrypt certificate automatically (ports 80 and 443 must be open), redirects HTTP to HTTPS, and renews the certificate on its own. The domain is remembered in `.env`, so later runs keep it. To go back to plain HTTP use `--http`.

No asset rebuild is involved: the browser always connects to WebSockets on the address it loaded the page from.

## Operating the production server

All commands are run on the server from `/opt/koridor`. For brevity:

```bash
alias dcp='sudo docker compose -f /opt/koridor/docker-compose.prod.yml'
```

### Update to a new version

```bash
sudo ./deploy/deploy.sh --pull        # git checkout: pull, rebuild, migrate, restart
# or rsync the new code (step 4, option B), then:
sudo ./deploy/deploy.sh
```

Each run rebuilds the images, runs new migrations and recreates the app containers. Data, `.env` and player logins are kept. Expect a few seconds of downtime while the containers restart.

### Status and logs

```bash
dcp ps                                  # all services should be "Up" (mysql "healthy")
dcp logs -f                             # everything
dcp logs -f web                         # Caddy: requests and certificate issuance
dcp logs -f queue                       # turn timeouts and vote windows
dcp exec app tail -f storage/logs/laravel-$(date +%F).log   # Laravel application log (daily files)
```

### Change settings

Edit `/opt/koridor/.env` (e.g. `GAME_EXTENSION_VOTE_SECONDS`), then re-run `sudo ./deploy/deploy.sh`.

Configuration is cached when the containers start, and Docker Compose does not notice edits to `.env`. The script always recreates the app containers so changes take effect. A plain `docker compose restart` is **not** enough.

### Artisan, shell, database

```bash
dcp exec app php artisan about
dcp exec app sh
dcp exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" koridor'
```

### Backups

Everything worth keeping is in Docker volumes:

| Volume                    | Contents                                           |
| ------------------------- | -------------------------------------------------- |
| `koridor-prod_mysql-data` | the database (accounts, games, move history)       |
| `koridor-prod_storage`    | the seeded logins file and application logs        |
| `koridor-prod_caddy-data` | TLS certificates (re-issued automatically if lost) |

Back up the database:

```bash
dcp exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction koridor' \
  | gzip > ~/koridor-$(date +%F).sql.gz
```

Run that daily from root's crontab (`sudo crontab -e`) and copy the files off the instance, e.g. to S3:

```
15 3 * * * cd /opt/koridor && docker compose -f docker-compose.prod.yml exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction koridor' | gzip > /root/koridor-$(date +\%F).sql.gz && find /root -name 'koridor-*.sql.gz' -mtime +14 -delete
```

Restore:

```bash
gunzip -c ~/koridor-2026-01-31.sql.gz | dcp exec -T mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" koridor'
```

Keep a copy of `/opt/koridor/.env` somewhere safe too. It holds the app key and database passwords.

An EBS snapshot of the instance's volume is a simple whole-machine alternative.

### Security notes

- Only ports 22, 80 and 443 are open, and SSH should be limited to your IP in the security group. The database and Reverb's server API are reachable only inside the Docker network.
- `APP_DEBUG=false` and `APP_ENV=production` are set automatically. Error pages show no stack traces.
- `.env` is `root:www-data` with mode `640`. The app containers refuse to start if they cannot read it, rather than silently falling back to defaults.
- With a domain, session cookies are `Secure`, `HttpOnly` and `SameSite=Lax`.
- Password reset is enabled but mail goes to the log (`MAIL_MAILER=log`). Configure a real mailer (e.g. Amazon SES) in `.env` if you want reset emails delivered.

## Troubleshooting

| Symptom                                                                                          | Fix                                                                                                                                                         |
| ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Local:** blank page, browser console shows requests to `0.0.0.0:5173`                          | `VITE_HMR_HOST` must reach the `node` container. It is set in `docker-compose.yml`, so run `docker compose up -d node` after pulling.                       |
| **Local:** `.env` change has no effect on timers or votes                                        | `docker compose restart queue reverb scheduler`                                                                                                             |
| **Local:** port already in use                                                                   | change `APP_PORT`, `VITE_PORT`, `REVERB_PORT` or `FORWARD_DB_PORT` in `.env`                                                                                |
| Moves only show after a reload ("Connection lost — reconnecting…")                               | Reverb is down. Locally: `docker compose logs reverb`. Production: `dcp logs reverb web`. Moves still work over HTTP, and clients catch up when it is back. |
| **Production:** `--domain` finishes with "Not answering on https://…"                            | DNS not pointing to the Elastic IP yet, or 80/443 blocked in the security group. Check `dig +short <domain>` and `dcp logs -f web`, then re-run the script. |
| **Production:** build killed or very slow on a small instance                                    | use t3.small or larger. The script adds 2 GB swap below 3 GB RAM unless `--skip-swap` is given.                                                             |
| **Production:** a container restarts with `FATAL: /var/www/html/.env is missing or not readable` | `.env` was replaced or its permissions changed. Re-run `sudo ./deploy/deploy.sh`, which sets `root:www-data 640`.                                           |
| A match is stuck and nobody can start a new one                                                  | the creator can end it from the board ("End this match"), or it ends automatically after `GAME_INACTIVITY_MINUTES`                                          |
