# Tasks — see `tasks/plan.md`. Do not start until the plan is approved. No commits.

## P0 Foundation
- [x] T1: Docker dev stack + scaffold (Laravel Vue starter kit, TS, Tailwind v4, MySQL, Reverb, queue, scheduler, node/Vite)
  - Acceptance: `docker compose up -d` → app at http://localhost, Vite HMR works, `php artisan test` passes
  - Verify: open in browser, edit a .vue file and see it hot-reload, run the test suite
  - Files: `docker-compose.yml`, `docker/` (php, nginx Dockerfiles/config), `.env.example`, scaffolded app
- [x] T2: Rules research + `docs/GAMEPLAY.md` written in our own words (2/3/4p, jumps, wall legality, 3p seating)
  - Acceptance: every rule in plan §2 is confirmed against several sources and the 3–4p edge cases are written down with diagrams
  - Verify: **user reviews and approves the doc before T5**
  - Files: `docs/GAMEPLAY.md`

## P1 Auth
- [x] T3: Login only (registration routes removed/disabled) + `UserSeeder` (4 random users, credentials printed and written to a gitignored file)
  - Acceptance: `migrate --seed` prints 4 credentials, each can log in, `/register` returns 404
  - Verify: Pest feature tests for login, no registration, and seeder count
  - Files: `routes/auth.php`, `database/seeders/*`, `tests/Feature/Auth*`, `.gitignore`

## P2 Rules engine (pure PHP, `app/Domain/Game`)
- [x] T4: Board, Position, Wall, wall legality (bounds, overlap, crossing) + BFS path rule
  - Acceptance: illegal walls are rejected with a reason code, and a wall that would block any pawn's path is rejected
  - Verify: `php artisan test --filter=Wall`
- [x] T5: Pawn moves including straight and diagonal jumps and the multi-pawn cases for 2/3/4 players
  - Acceptance: every scenario in GAMEPLAY.md has a passing test
  - Verify: `php artisan test --filter=PawnMove`
- [x] T6: GameState + Engine::apply, turn order, walls-left counts, win detection, legal move/wall listing
  - Acceptance: a scripted full game reaches the right winner, and the legal listing matches what apply() accepts
  - Verify: `php artisan test --coverage --min=95` on Domain

## P3 Pass-and-play
- [x] T7: Migrations/models (`games`, `game_matches`, `match_players`, `match_moves`) + `POST /matches/{id}/moves` with row lock + version check
  - Acceptance: rejects illegal and out-of-turn moves (422/409), and the move log is appended
  - Verify: Pest feature tests, including a concurrent double-submit
- [x] T8: Responsive SVG board UI + pass-and-play creation flow (one user controls all seats)
  - Acceptance: a full 2/3/4p game can be played at a 375px width, walls use a tap-then-confirm flow, legal targets are highlighted
  - Verify: Vitest for input mapping, then manual play-through on mobile emulation

## P4 Online
- [x] T9: `GameSeeder` creates "Luzeri pobedjuju" (`is_active = true`). The lobby is the landing page after login and lists active games. Inside a game: if no match is running, start one (2/3/4 players, online or pass-and-play). Others join seats, the match auto-starts when full, and after a win a new match can start.
  - Acceptance: the lobby shows exactly the active seeded game, inactive games are hidden, a game can't have two unfinished matches at once, and `/dashboard` redirects to the lobby
  - Verify: Pest feature tests, then manual test with 2 users
- [x] T10: Reverb broadcast (`GameStateUpdated`, `GameFinished`), private channel auth, client resync on reconnect/visibility
  - Acceptance: a move shows up in the other browser in under 1s, and a reconnecting client catches up
  - Verify: Pest broadcast assertions + manual test in 2 browsers

## P5 Timer
- [x] T11: `turn_deadline_at`, delayed `EnforceTurnTimeout` job (moves the game to `awaiting_extension`, does nothing if stale), `TurnTimer.vue` with server clock offset. Pass-and-play games get no deadline.
  - Acceptance: at the deadline the game pauses (no skip), clients' countdowns agree within ±1s, timeout is configurable per game and via .env
  - Verify: Pest test with time travel + manual test
- [x] T11b: Extension vote: `turn_extension_votes` table, `POST /matches/{id}/extension-votes`, broadcast each vote, vote prompt UI for the other players, status UI for the timed-out player. Unanimous approval → `extended_turn` (no deadline), and the next turn goes back to the timer. Any decline → the turn passes to the next player. 30s vote window (`.env`), then `ResolveExtensionVote` counts missing votes as approvals.
  - Acceptance: the timed-out player can't move until the vote resolves, a decline passes the turn, a silent voter is auto-approved at 30s, and duplicate or out-of-turn votes are rejected
  - Verify: Pest feature tests (2p, 3p, 4p vote counts) + manual test in 3 browsers
  - Files: migration, `ExtensionVoteController`, events, `ExtensionVotePrompt.vue`

## P6 Production
- [x] T12: `docker-compose.prod.yml` (built assets, opcache, Caddy, no node/Vite) + `deploy/deploy.sh` (installs Docker, firewall, clones/pulls, generates .env, builds, migrates, seeds once, starts services, is safe to re-run). HTTP on the instance IP by default. Passing an optional `--domain` turns on Let's Encrypt HTTPS.
  - Verify: run on a clean Ubuntu 24.04 VM, then run it a second time and confirm nothing changes
- [x] T13: `README.md`: local setup, commands, architecture, EC2 steps (security group, DNS, running the script, updates, backups, logs)
  - Verify: follow the README from a fresh clone

## P7 Hardening
- [x] T14: Playwright E2E (online 2-player game in 2 browser contexts + pass-and-play at a mobile viewport), mobile/a11y polish
  - Verify: `npm run test:e2e` green, Lighthouse mobile a11y ≥90
