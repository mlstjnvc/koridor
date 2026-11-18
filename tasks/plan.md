# Plan: Koridor — real-time wall-and-pawn race game

Source: `spec.md`. This plan fills in the gaps in `spec.md` with the assumptions and decisions below. **Nothing gets built until you approve it.**

---

## 1. Assumptions (correct any that are wrong)

| # | Assumption | Why |
|---|---|---|
| A1 | **Laravel (latest stable) + PHP 8.4, MySQL 8.4 LTS, Vue 3 + TypeScript, Tailwind v4, Vite** | Matches spec. Exact versions get pinned at scaffold time. |
| A2 | **Inertia.js** connects Laravel and Vue, starting from the official Laravel Vue starter kit (it already has TS, Tailwind and auth) | One codebase and session auth, so no separate SPA/API token layer is needed. |
| A3 | **Login only, no public registration.** The 4 seeded users are the only accounts for now. | Spec says "login and a seeder". |
| A4 | The seeder generates random emails and passwords, **prints them once to the console** and writes them to `storage/app/seeded-credentials.txt` (gitignored) | Passwords are hashed, so this is the only chance to see them. |
| A5 | **Laravel Reverb** (first-party WebSocket server) + Laravel Echo handle real-time sync | No third-party service like Pusher, and it runs as its own container. |
| A6 | **The server is authoritative.** Moves are sent over HTTP, validated by a PHP rules engine, saved, then broadcast to everyone in the game. The client never decides whether a move is legal. | Prevents desyncs and cheating, and keeps a single source of truth. |
| A7 | **There is one rules engine, written in PHP.** With every state update the server sends the current player's legal pawn moves and legal wall placements, and the UI only highlights those. | Avoids writing the rules twice (PHP + TS) and having the two copies drift apart. |
| A8 | **Pass-and-play is a normal game where one logged-in user controls every seat** on one device. It uses the same engine and endpoints but **has no timer**. | No second code path to maintain. *(confirmed)* |
| A9 | **Timeout = pause and vote, never skip.** When the deadline passes, the game becomes `awaiting_extension`. Every *other* player gets an approve/decline prompt. **Once all of them approve, the timed-out player finishes the turn with no time limit.** The default is 30s, configurable per game (global default in `.env`). The server enforces deadlines with a delayed queued job, and clients only display the countdown. See open question Q1 for what happens on a decline. | *(confirmed)* |
| A10 | **Lobby lists active games, and there is one for now.** A seeder creates the game **"Luzeri pobedjuju"** with `is_active = true`. After login the user lands on the lobby, which lists every game with `is_active = true` (just that one for now). Nobody creates games through the UI. **A game is a persistent room, and each play-through is a *match*:** when you open the game and no match is running, the first player picks the player count (2/3/4) and the mode (online or pass-and-play) and starts one. Others join seats, and the match starts when full. After a win, a new match can start in the same game. | *(confirmed)* Adding more games later means seeding or adding more rows. |
| A11 | **Production:** one EC2 Ubuntu 24.04 LTS host running the same Docker Compose stack with a prod override. **Caddy** is the reverse proxy. **No domain yet**, so `deploy.sh` serves HTTP on the instance's public IP/DNS by default. Passing `--domain` later (e.g. a Route 53 record) makes Caddy get Let's Encrypt HTTPS automatically. MySQL runs in a container with a named volume (no RDS). | *(confirmed: AWS domain to come later)* |
| A12 | Local development uses our own `docker-compose.yml`, **not Sail** | Sail only covers development. One compose file plus a prod override keeps dev and prod alike. |

### Naming and look *(decided)*
The display name is **Trio Fantasticus**. The game reproduces the Quoridor **rules and mechanics** with an original visual design (no Quoridor/Gigamic name, logo, board art or styling). The gameplay README describes the mechanics in our own words. `koridor` stays as the internal repo name only.

---

## 2. Rules to implement (to be confirmed by research in task T2)

- 9×9 board. Each pawn starts at the centre of its own edge and wins by reaching any square on the opposite edge.
- **Walls per player:** 2p = 10, 3p = **6** (from your spec, since the official rules have no 3-player variant), 4p = 5.
- **3-player seating:** pawns on three sides (S, N, W), each aiming for the opposite side. The 4th side is empty.
- On your turn you do **one** of these: move your pawn one square orthogonally, **or** place a wall.
- **Walls** cover 2 squares and sit in the grooves between squares, horizontal or vertical. They can't overlap, cross another wall at its midpoint, or go off the board. They can't be moved once placed.
- **Path rule:** a wall is illegal if it leaves *any* pawn with no path to its goal. Checked with a BFS over the 81 squares for every pawn.
- **Jumps:** if an opponent is directly next to you, you can jump straight over them. If a wall or the board edge is behind them, you can move diagonally to either side of them instead, unless a wall blocks that.
- **More than one pawn adjacent (3–4p):** you can never jump over two pawns in a row. If another pawn is directly behind the one you're jumping, that blocks the straight jump the same way a wall would, so diagonal jumps apply.
- **Turn order:** clockwise by seat. Whoever reaches their goal first wins, and **the game ends immediately** (no play for placings). *(confirmed)*
- **3 players:** 6 walls each, pawns on S, N, W. *(confirmed)*

### Turn-timeout state machine (online games only)
```
playing ──deadline passes──► awaiting_extension (votes from all other seated players, 30s vote window)
   ▲                              │ all approve, or 30s passes      │ any decline
   │                              ▼   (missing votes = approve)     ▼
   └──── move made ◄──── extended_turn (no deadline)        turn passes to next player ──► playing
```
- **Any decline** passes the turn to the next player right away. *(confirmed)*
- **The vote window is 30s** (configurable, `.env`). When it ends, anyone who hasn't voted counts as approving. A queued `ResolveExtensionVote` job enforces this. *(confirmed)*
- Votes are stored in a `turn_extension_votes` table (match_id, turn_number, voter_seat, decision).
- While the game is in `awaiting_extension`, the timed-out player can't move. Once it's `extended_turn`, they can move with no deadline. The next turn goes back to the normal timer.
- Each vote is broadcast, so everyone sees the pending/approved status live.

---

## 3. Architecture

```
Browser (Vue 3 + TS + Tailwind, Inertia pages)
  │  HTTP: POST /matches/{id}/moves  (pawn move | wall place)
  │  WS  : private-match.{id} channel  ← GameStateUpdated, TurnTimedOut, GameFinished
  ▼
Caddy ──► nginx/php-fpm (Laravel) ──► MySQL
            │        ▲
            │        └── queue worker (turn timeout jobs, broadcasts)
            └──► Reverb (WebSocket server, proxied at /app)
         scheduler (Laravel schedule: stale game cleanup)
```

**Containers:** `app` (php-fpm), `web` (nginx), `mysql`, `reverb`, `queue`, `scheduler`, `node` (Vite dev server, dev only), `caddy` (prod only).

**Backend layout:**
- `app/Domain/Game/`: rules engine with no framework dependencies. It contains `Board`, `Position`, `Wall`, `GameState` (immutable), `MoveValidator`, `PathFinder` (BFS), `LegalMoves`, and `Engine::apply(state, action): state`.
- `app/Models/`:
  - `Game`: the room (name, slug, is_active, turn_seconds, default 30)
  - `GameMatch`: one play-through (game_id, status, player_count, mode, current_seat, turn_number, turn_deadline_at, vote_deadline_at, state JSON, version, winner_seat). It's named `GameMatch` because `match` is a reserved word in PHP.
  - `MatchPlayer`: seat, user_id, walls_left
  - `MatchMove`: an append-only log of every move
  - `TurnExtensionVote`
  - A partial unique rule (enforced in the app, since MySQL has no partial unique index) allows at most one unfinished match per game.
- `app/Http/Controllers/`: `LobbyController`, `GameController`, `MoveController`.
- `app/Events/`: broadcast events. `app/Jobs/EnforceTurnTimeout`.
- **Concurrency:** every move runs inside a DB transaction with `SELECT … FOR UPDATE` on the game row, plus an optimistic `version` check. A late timeout job does nothing if the turn has already moved on.

**Frontend layout:**
- `resources/js/pages/`: `Lobby.vue`, `Game.vue`, plus the auth pages from the starter kit.
- `resources/js/components/game/`: `Board.vue` (SVG, scales to the viewport), `WallGhost.vue`, `PlayerPanel.vue`, `TurnTimer.vue`.
- `resources/js/composables/useGameChannel.ts` (Echo subscription, reconnect and resync) and `useBoardInput.ts` (tap/drag input that works on touch screens).
- **Mobile-first:** an SVG board that fits the screen width, tap a square to move, tap a groove and then confirm to place a wall (so a fat finger doesn't place one by accident), and nothing that only works on hover.

---

## 4. Implementation order (vertical slices)

| Phase | Slice | Checkpoint |
|---|---|---|
| **P0 Foundation** | T1 Docker dev stack + Laravel/Vue/TS/Tailwind scaffold. T2 rules research + gameplay README draft. | `docker compose up` serves the app at localhost, and the rules README is reviewed **by you** |
| **P1 Auth** | T3 Login only, no registration, user seeder | Can log in as each of the 4 seeded users |
| **P2 Rules engine** | T4 Board/walls/path rule. T5 Pawn moves + jumps (2–4p). T6 Turn order, win detection, legal-move listing. | Pest unit tests cover every rule (target ≥95% line coverage on `app/Domain`) |
| **P3 Playable pass-and-play** | T7 Game model + persistence + move endpoint. T8 Board UI (responsive) + pass-and-play flow. | Full 2/3/4-player game playable on one phone-sized viewport |
| **P4 Online multiplayer** | T9 Lobby (create/join/start). T10 Reverb broadcasting + client sync/resync. | Two browsers see each other's moves in under 1s |
| **P5 Timer** | T11 Server-enforced turn deadline + countdown UI. T11b Extension vote flow (pause, vote UI, untimed turn). | At the deadline the game pauses, the others are prompted, unanimous approval unlocks an untimed turn, and all clients show the same countdown |
| **P6 Production** | T12 Prod compose + Caddy + `deploy.sh` for EC2. T13 Main README. | Fresh Ubuntu 24.04 VM/EC2: running the script serves the app over HTTP on the instance IP, and `--domain` turns on HTTPS |
| **P7 Hardening** | T14 E2E test (Playwright, 2 browser contexts), mobile layout pass, a11y basics | E2E suite is green and Lighthouse mobile scores ≥90 for a11y |

**Parallel work:** T2 (research) can run alongside T1. The rules engine (T4–T6) depends on nothing except PHP, so it can be built at the same time as the auth/UI scaffold. Everything else runs in order.

---

## 5. Commands (target)

```
Dev up:        docker compose up -d
First setup:   docker compose exec app composer install && docker compose exec app php artisan migrate --seed
Frontend dev:  (node container runs `npm run dev` automatically)
PHP tests:     docker compose exec app php artisan test --coverage
JS tests:      docker compose exec node npm run test        (Vitest)
Type check:    docker compose exec node npm run typecheck   (vue-tsc)
Lint/format:   docker compose exec app ./vendor/bin/pint && docker compose exec node npm run lint
E2E:           npm run test:e2e                              (Playwright, host)
Prod deploy:   sudo ./deploy/deploy.sh --domain example.com --email you@example.com
```

## 6. Testing strategy
- **Pest (unit):** the rules engine, with each rule covered by named scenarios (jump straight, jump diagonal when there's a wall behind, the double-pawn case, wall cross/overlap, the path rule blocking a wall, and the 3-player goal edges).
- **Pest (feature):** auth, lobby, the move endpoint (accepts valid moves, rejects illegal ones, rejects moves out of turn, handles concurrent moves), the timeout job, and broadcast payloads.
- **Vitest:** board input mapping (which tap becomes which wall/square), the timer display, and channel resync logic.
- **Playwright:** one full online game across 2 browser contexts plus one pass-and-play game, run at a mobile viewport.

## 7. Boundaries
- **Always:** validate every action on the server, run tests before handing back a task, keep the domain engine free of framework code, and keep secrets in `.env` only.
- **Ask first:** adding dependencies beyond the ones listed here, schema changes after P3, and changing the timeout rule.
- **Never:** commit anything (per your instruction), commit `.env` or seeded credentials, or use the original game's name or art in the UI.

## 8. Risks
| Risk | Mitigation |
|---|---|
| Edge cases in the 3–4 player jump rules | Research them in T2, get your sign-off on the gameplay README before T5, and write scenario tests |
| Timer drift between clients | The server sends the absolute `turn_deadline_at` plus its current time, and clients work out the clock offset |
| WebSocket drop on mobile (backgrounded tab) | On reconnect or when the tab becomes visible again, refetch the full state, using `version` to detect stale data |
| Race between a move and the timeout | Row lock plus a version check, and the timeout job does nothing if the turn already advanced |
| Deploy script not idempotent | Make every step safe to re-run, and test it on a clean Ubuntu VM via multipass/Docker before EC2 |

## 8b. Decisions made during implementation
- **Ending matches early** *(confirmed after T8)*: the match creator can abandon; unfinished matches with no activity for 60 min (`GAME_INACTIVITY_MINUTES`) are auto-ended by a scheduled command. Stored as `end_reason` (won / abandoned / inactive) with status `finished`.
- **One open match per game** is enforced by the database (a generated `open_game_id` column with a unique index), not only in app code.

## 9. Open questions
None blocking. The game/match split in A10 is the one structural choice that wasn't explicitly confirmed (it follows from having a permanent, seeded game).
