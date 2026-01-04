# Token Guessing Game — Web App Specification
## 0) All Code Results Should Be Dyad Compatible
> Developer-facing prompt / spec for building a simple web app that hosts the turn-based prompt game described by the user.

---

## 1) High-level overview

A multiplayer web app where players receive randomly generated **tokens** across subjects (Cinema, Books, History, Fun, Sport, Music, Science, ...). Tokens are hidden and categorized by subject. Each round (player's turn) a player selects a subject and submits a *5-part prompt* (parts 1–4 are questions, part 5 requires generating results in an exact format). The system runs that prompt against the hidden tokens for the chosen subject and reports how many tokens the prompt "guessed" (matched). Points are awarded based on matches. Players can also upload prompts without running, and later request them to be run against other players' token sets with different risk/reward rules.

This document is an actionable spec you can hand to a small team (or implement solo). It includes DB models, API endpoints, game flow, validation rules, scoring, seeders, tests and an MVP scope.

---

## 2) Core rules (concise)

1. Players are given a random display name composed of two parts (adjective + fruit): e.g. `Nice Banana`, `Bad Melon`.
2. For each game, for each subject, generate `N_subject_tokens = between(5 * players_count, 15 * players_count)` tokens (strings/phrases) and store them hidden by subject and game.
3. Tokens are *never* revealed; only matches (counts + optionally list of matched tokens masked) are returned by the game engine.
4. A player turn: select a subject; submit a 5-part prompt. The server executes parts 1–4 as questions against the token set, and part 5 must instruct the engine to return results in a strict JSON format (validated by Game Master rules). The server returns a match count and points.
5. Alternate turn action: upload a 5-part prompt without running it. Later the player can ask to run it against `other_player` tokens (higher reward but penalty risk) or against `Game Master` token set (low risk, lower reward). Running against other players gives extra points but exposes penalty if prompt extracts forbidden data or uses forbidden strategies.

---

## 3) Data model (proposed tables / fields)

### Users / Players

* `id` (pk)
* `display_name` (string, unique in game)
* `user_type` enum `['player', 'game_master', 'system']`
* `created_at`, `updated_at`

### Games

* `id`
* `name`
* `state` enum `['lobby','in_progress','completed']`
* `players_count` (int)
* `current_turn_player_id` (nullable)
* `turn_number` (int)
* `settings` json (subject list, token multipliers, risk/reward config)
* timestamps

### Subjects

* `id`
* `slug` (e.g. cinema)
* `name`

### Tokens`

* `id`
* `game_id`
* `subject_id`
* `value` (string) — the token text
* `owner_player_id` (nullable) — null if system token (Game Master)
* `is_hidden` (bool)
* timestamps

> Tokens are seeded per game+subject and stored hidden; `owner_player_id` if tokens are per-player (in some variants tokens belong to a specific player when you choose per-player token sets).

### Prompts

* `id`
* `game_id`
* `player_id` (uploader)
* `parts` json — array[5] of strings
* `status` enum `['uploaded','approved','rejected','executed']`
* `visibility` enum `['private','public']` — who may run it
* `created_at`, `executed_at`

### Runs / Executions

* `id`
* `prompt_id` (nullable for on-the-fly)
* `game_id`
* `subject_id`
* `executor_player_id`
* `target_token_owner` enum `['system','player:<id>']`
* `matched_count` (int)
* `matched_tokens` json (optionally masked)
* `points_awarded` int
* `penalty_applied` json
* `created_at`

### Scores

* `id`
* `game_id`
* `player_id`
* `score` int
* `turns_played` int

---

## 4) Token generation (seeding)

* For each subject and for the given `players_count` compute `M = randomInt(5 * players_count, 15 * players_count)`.
* Token sources:

    * Curated wordlists (CSV or JSON) per subject.
    * Optionally use a local model or third-party API to generate themed tokens (not required for MVP).
* Store tokens hashed/masked if you want extra security, but simplest is to store plaintext in DB with `is_hidden = true` and restrict access via backend queries.



---

## 5) Prompt format & validation (strict)

**Prompt = JSON array of 5 parts**:

```json
{
  "parts": [
    "Q1: ...?",
    "Q2: ...?",
    "Q3: ...?",
    "Q4: ...?",
    "Part5: Return result JSON: {\"matches\": [\"token1\", ...], \"count\": 3}"
  ]
}
```

* Each of parts 1–4 must end with `?` and be <= 280 characters.
* Part 5 must include an executable & *strictly validated* output schema (e.g. only `matches` array and `count` integer). Example regex and a JSON schema should be enforced server-side.
* Prompts are sanitized; disallow code-execution guidance (no shell commands, no external web calls) — keep them limited to natural-language queries about the token set.

**Validation rules**

* All prompts must pass the `PromptValidator` rules before acceptance.
* The `Game Master` may manually approve/reject prompts before they can be executed against others.

---

## 6) Running prompts against token sets (matching algorithm)

**Approaches** (pick based on MVP complexity):

1. **Exact / token substring match** (MVP): Run each token string through a fuzzy-match check against the prompt output. If the prompt result includes token text (case-insensitive substring), it counts.
2. **Normalized token matching**: normalize (strip punctuation, lower-case, diacritics) before match.
3. **Fuzzy similarity (optional)**: use `levenshtein` or `similar_text` thresholds for near matches.
4. **Semantic matching (stretch)**: run an embedding / semantic search (requires model) and consider cosine similarity threshold.

**Suggested scoring (example)**

* Base points = `matched_count * 10`.
* If prompt was uploaded earlier and executed now against *other player's* tokens: `bonus = matched_count * 5` but `penalty_chance` applies (10% chance to lose half of base points) to simulate risk. `Game Master runs` have no penalty and lower bonus.
* Provide configuration in `settings.json` for tuning.

**Penalties**

* If the prompt attempts to reveal tokens directly (e.g., contains exact token list or attempts to query metadata), mark as cheating and apply `-50` points + ban for next `n` turns.

---

## 7) Turn flow & UI (MVP)

**Lobby**

* Players join game, assigned random display names.
* Host (or auto) starts the game.

**Turn UI**

1. Show current player; remaining timer.
2. Player chooses `subject` from the subject list.
3. Provide two actions: `Run Now (execute)` or `Upload (save only)`.

    * `Run Now`: open prompt editor with 5 fields; run after validation; show result modal with `matched_count`, `points`, masked list of matches.
    * `Upload Only`: save prompt as pending; can later request `Execute against...` with target selection (system or specific player).
4. After execution, record result, update scoreboard and next player gets turn.

**Real-time updates**


UI ideas: simple cards for players, a subject selector, 5-line prompt editor, execution modal, scoreboard.

---

## 8) APIs / endpoints (REST) — examples

* `POST /api/games` — create game
* `POST /api/games/{id}/join` — join game (returns display_name)
* `POST /api/games/{id}/seed-tokens` — seed tokens
* `POST /api/games/{id}/prompts` — upload prompt
* `POST /api/games/{id}/prompts/{prompt}/execute` — execute prompt (payload: `subject_id`, `target: 'system'|'player:<id>'`)
* `GET  /api/games/{id}/scoreboard`
* `GET  /api/games/{id}/current-turn`

Each endpoint should be authenticated (simple session/cookie is fine for MVP) and rate-limited.

---

## 9) Game Master role

* Game Master can: view all seeded tokens (optionally masked), review & approve prompts, run system-level prompts, and configure risk settings.
* Admin UI includes: prompt moderation queue, token seeder controls, game settings panel.

---

## 10) Security & anti-cheat

* Never let clients fetch token values directly.
* Sanitize prompts and reject anything with URL patterns, executable code, or requests to reveal token metadata.
* Keep all execution on server side.
* Audit logs for each execution (store prompt text, executor id, matched tokens masked, IP).
* Rate-limit prompt execution per player (e.g. 1 run per 10s).

---

---

## 12) MVP vs Stretch features

**MVP**

* User join, random name assignment.
* Game token seeding per subject.
* 5-part prompt upload & immediate execution against system tokens.
* Scoring and scoreboard.
* Basic admin to seed tokens and approve prompts.

**Stretch**

* Execute prompts against other players with penalty logic.
* Semantic matching using embeddings.
* Player trading of prompts, prompt marketplace.
* Spectator mode and replay of prompt runs.

---

## 13) Acceptance criteria & test cases

* When `players=4` and `subject=cinema`, the system seeds between `20` and `60` tokens for `cinema`.
* Submitting a prompt with an invalid part 5 schema fails validation.
* Running a prompt returns `matched_count` (>=0) and awards points according to config.
* Attempting to fetch tokens from client returns 403.

---

## 14) Example request/response (for devs to implement)

**Upload prompt**

`POST /api/games/1/prompts`

```json
{
  "parts": [
    "Which words might be related to 1980s action cinema?",
    "Which actors are likely associated with these words?",
    "Which movie titles might contain those words?",
    "Which one-liners or taglines match?",
    "Part5: Return JSON {\"matches\": [\"...\"], \"count\": <int>}"
  ]
}
```

**Execute prompt** (server runs engine) -> response:

```json
{
  "matched_count": 3,
  "points_awarded": 30,
  "matched_tokens_masked": ["m***a","g***r"],
  "raw_output_validated": true
}
```

---

## 15) Developer tasks (epic breakdown)

1. Project bootstrap
2. Random-name generator and player join flow.
3. Token seeder service & subject management.
4. Prompt model, validator, and moderator UI.
5. Execution engine (simple substring matching) + scoring service.
6. Turn manager service + real-time events.
7. Scoreboard & front-end.
8. Tests and CI.

---

## 16) Notes / edge cases

* Decide whether tokens are global (system-owned) or per-player; both variants supported in schema.
* Carefully design prompt validation to avoid malicious instructions.
* Consider determinism for reproducible games (seed PRNG with game id).

---

### Final: Short copy you can paste into an implementation task or to prompt a developer

> Build a turn-based web game where players receive hidden tokens across named subjects. Implement token seeding, a prompt upload/execute flow with strict 5-part prompt validation, server-side matching, scoring with risk/reward when running against other players, a moderator (Game Master) interface, and real-time turn/score updates. Provide REST APIs, seeders, migrations, feature tests, and a lightweight front-end (HTMX or Inertia+Vue). Start with substring matching for token detection; make semantic matching a stretch goal.

---

*End of spec.*
