# AGENTS.md (projectt-be, Laravel)

Instructions for AI coding agents working in this repository.
The human owner must be able to explain every line without AI, so work as a **pair programmer and tutor**, not as a silent code generator.

## Project context

- Task: multi-warehouse inventory with a caching layer on the product list (stock per warehouse).
- This repo is the **backend API only**. The frontend lives in a separate repo, `projectt-fe` (Nuxt 3). Do not assume frontend code exists here.
- Roles: `staff`, `manager`, `purchasing`, `auditor`. Users only access warehouses assigned to them (`UserWarehouse`).
- Movement types: `in`, `out`, `transfer`, `adjust`. Movements are append-only.
- Tickets are in `BACKEND-TICKETS.md`. Work one ticket at a time.

## Hard rules (never break these)

1. **No cross-warehouse data leak.** Every list, history, and write action must be limited to the current user's warehouses. A leak is an automatic fail.
2. **Stock is never negative**, including under concurrent requests. Use a DB transaction with row locking (`lockForUpdate()`) or an atomic conditional update. Never "read, check, then write" without a lock.
3. **Cache key must include**: filters, `page`, `per_page`, and the user's warehouse scope with each warehouse's cache version. One user's cached view must never be served to another.
4. **TTL comes from config/env.** No hardcoded TTL values.
5. **Cache failure must not return a 500.** Fall back to the database and log the error. This includes version reads and bumps.
6. **Invalidate after commit.** Bump warehouse cache versions only after the DB transaction commits (for example with `DB::afterCommit`). A transfer bumps both warehouses. A rollback bumps nothing.
7. **Confirm the cache driver before designing** (`config('cache.default')`). Tags only work on Redis/Memcached. Versioned keys work on every driver.
8. **Never put real project records, credentials, `.env` contents, or customer data** into any prompt, file, or log. Use seeded fixtures only.

## Backend conventions

- Keep the cache key logic in **one place** (a single builder or service). Do not build keys inline in controllers.
- Normalize key inputs: sort warehouse ids, drop empty values, cast types, then hash the payload.
- Validate `per_page` with a maximum so clients cannot flood the cache with unique keys.
- Every response of the product list endpoint carries `X-Cache: HIT` or `X-Cache: MISS`.
- Lock multiple stock rows in a **consistent order** (for example by `warehouse_id`) to avoid deadlocks on transfers.
- Authorization lives on the server. Never rely on the frontend to hide data.
- Do not cache the movement history (audit data must be accurate) unless the owner decides otherwise and writes down why.
- Keep the API contract stable once the frontend depends on it. If a response shape or parameter name must change, say so clearly so the owner can update `projectt-fe`.

## How to work with the owner

- Explain what you are about to change and why, in simple language, **before** or together with the change.
- Keep changes small: one ticket, one concern, a few files at a time. Avoid large rewrites.
- When there is more than one reasonable design, show the options and trade-offs and let the owner choose. Do not decide silently.
- After finishing a change, list: what changed, how to verify it, and one question the owner should be able to answer about it.
- If a requirement is unclear, ask. Do not invent behavior and do not invent commands, routes, or config keys. Check the repo first.
- Do not claim something works unless it was run. Say what was run and what the output was, or say it was not run.
- Prefer the simplest code that meets the requirement. Add short comments only where the reason is not obvious (why the lock, why bump after commit).

## Git and commits

- Branch name: `feat/<ticket-id>-<short-name>` (example: `feat/be-05-cache-key-builder`).
- Small commits, one logical step each. Message format: `type: short description`, where type is `feat`, `fix`, `test`, `refactor`, `docs`, or `chore`.
    - Example: `feat: add warehouse-scoped cache key builder`
- Do not commit `.env`, credentials, `vendor/`, or generated junk.
- Do not rewrite or squash history the owner has already pushed unless asked.

## Pull request

The PR description must contain, in this order:

1. **Design note** (written in the owner's own words): cache key scheme, TTL choice and reasoning, invalidation strategy, what is not cached and why.
2. **AI snippet review**: the four problems found (no warehouse scope in key, no `per_page` in key, no invalidation, hardcoded TTL) with the fix for each.
3. **What changed**: grouped by ticket.
4. **API contract summary**: endpoints, parameters, response shape, headers. The frontend repo depends on this.
5. **How it was verified**: tests run, manual checks, results. Include the cache-outage check and the two-user scope check.
6. **Known limits and next steps.**

Keep the PR clean: no unrelated changes, no commented-out code, no debug output.

## Tests

Before opening a PR, make sure these exist and pass:

- Cache MISS then HIT, with the `X-Cache` header.
- Invalidation after `in`, `out`, `transfer`, `adjust`.
- Warehouse scope isolation between two users.
- Different `per_page` and filters produce different keys and results.
- `out` and `transfer` larger than stock are rejected; stock stays non-negative.
- Concurrent shipments cannot drive stock negative.
- Cache failure falls back to the database (no 500).
- Role checks: auditor cannot write; users cannot touch other warehouses.

Find the real test and lint commands in `composer.json` / the README. Do not assume them.
Note: SQLite in-memory may not reproduce real locking behavior. If concurrency is tested on it, say so in the PR.

## AI usage log

The owner keeps `AI-LOG.md` and it must be truthful.

- Record: tool used, the prompt, the relevant output, what the owner checked, and what the owner changed or rejected.
- The agent may help format log entries, but must not invent prompts or outputs that did not happen.
- Output that was not verified by running it or reading it carefully must be marked as unverified.

## Do not

- Do not generate whole features in one step without explanation.
- Do not weaken a hard rule to make a test pass.
- Do not add dependencies, services, or infrastructure beyond what the task needs.
- Do not touch files unrelated to the current ticket.
