# Rust port – R0 feasibility spike

**Paused (2026-12-10):** feature work resumed on the PHP backend (weekend learning cycle, see [prd.md](prd.md)). The port resumes later from this plan.

**Status (2026-12-03):** spike done on branch `rust-r0-spike`, nothing committed. The PHP backend is untouched and still serves the app on :8000.
**Question:** can `backend/` (Laravel 13 PHP) be ported, module by module, to Laravel for Rust (`laravel-rust` 0.1.5, Axum/Tokio) without changing the API contract the React SPA depends on?
**Short answer:** yes for the HTTP and database layer, which matched PHP byte for byte on the slice built. The risks are the cutover period (two backends sharing one SPA session) and a 0.1 framework with no soft deletes, no SMTP transport and a young ecosystem. Details and the plan follow.

## 1. What was built

`backend-rs/` is a pure JSON API: no Inertia, Vite or React. The crate uses `default-features = false, features = ["minijinja", "database-mysql"]`. It runs on **:8001** (`SERVER_PORT`).

| Endpoint | Notes |
|---|---|
| `GET /sanctum/csrf-cookie` | 204. The `web` group's `PreventRequestForgery` sets `XSRF-TOKEN` |
| `POST /api/v1/auth/login` | Fortify-compatible: lowercased email, `remember`, 200 `{two_factor:false}`, 422 on `email`, 429 after 5 attempts per minute per email and IP (successful attempts count too, like `throttle:login`), 302 for an already logged-in user (`guest` middleware) |
| `POST /api/v1/auth/logout` | 204, or 401 for a guest |
| `GET /api/v1/me` | `UserResource` shape |
| `GET /api/v1/learning-paths` | Own and system paths. Counts, `filter[title]` and `filter[is_system]`, `sort` (multi-field, `-`), `per_page` clamped to 1–100 with PHP `(int)` semantics, 400 on an unknown filter or sort with spatie's message. Laravel resource-collection `data/links/meta` |
| `GET /api/v1/learning-paths/{id}` | Module → topic → subtopic tree with progress, in 4 queries. 404 bodies match PHP (model-binding message vs `denyAsNotFound`) |

Code: `src/routes/web.rs`, `src/http/handlers/{sessions,me,csrf_cookie,learning_paths}.rs`, `src/models/{user,learning_path}.rs`, `src/support.rs` (ISO date and resource-collection helpers), `src/config/{database,cors}.rs`.

**Schema ownership.** There are no Rust migrations. `database/schema/mysql-schema.sql` is a `--no-data` dump of `learnos` that only the tests load. Refresh it with `laravel schema:dump --without-migration-data`, which was verified to work on this GTID-enabled MySQL 9.7. The PHP and Rust `migrations` tables have the same shape (`id, migration, batch`).

**Verification**
- `cargo build`, `cargo clippy --all-targets` (clean), `cargo fmt`.
- `cargo test`: 13 feature tests, all passing (`tests/auth.rs`, `tests/learning_paths.rs`). One of them logs in with a `$2y$` hash made by PHP's `password_hash`. The tests use per-test copies `learnos_rs_cargo_N` built from the schema dump, so they need `mysql.exe` on `PATH`.
- `contract-tests/run.mjs`: **49/49 scenarios identical** between PHP (:8002) and Rust (:8001) on `learnos_rs_test`. The scenarios cover 401, 419, 422 (empty body and wrong password), login, 302, `/me`, 12 list variants (filters, sorts, pagination, bad `per_page`, page past the end), 400s, 3 trees, 5 kinds of 404, logout, and throttling on both failed and successful logins. Only the origin in pagination URLs and debug-only error keys are normalized.

## 2. Findings: what works

- **bcrypt:** `$2y$`, `$2a$` and `$2b$` hashes all verify. Rust writes `$2y$` hashes and rehashes on login when `BCRYPT_ROUNDS` changes. Existing accounts work unchanged.
- **Sanctum-style SPA auth works as-is** if the API routes go in the **`web` group** with the `/api/v1` prefix. The `api` group is stateless (no session, so `attempt`/`logout` fail there). `PreventRequestForgery` uses Laravel's scheme: an encrypted `XSRF-TOKEN` cookie, accepted back in `X-XSRF-TOKEN`, with a 419 on mismatch. Axios's `withXSRFToken` therefore works unchanged. `Authenticate` returns 401 `{"message":"Unauthenticated."}` for JSON requests.
- **Error shapes match by default:** 422 `{message, errors}` uses Laravel's wording ("The email field is required. (and 1 more error)", "These credentials do not match our records."). `abort!(status, msg)` returns `{message}`. A 429 says "Too Many Attempts.". `errors.render` and `errors.respond` in `with_errors` allow full customization (for example the AI 429 with `retry_after`, or 502/503).
- **Query builder:** typed `col(..)` conditions, `when`/`when_some`, `db::raw!` with bound captures, subselect counts, `is_in`, `paginate().with_query_string()`, and `lock_for_update()`/`shared_lock()`/`skip_locked()` in `db::transaction`. FULLTEXT is `db::search(cols, terms).boolean()` (`MATCH … AGAINST … IN BOOLEAN MODE`) and can also be used in `order_by`. `Paginator` builds the same `links` array as PHP, and a 15-line helper reshapes it into the resource-collection format.
- **The HTTP client** (enough for Anthropic) has timeouts, retries, concurrent requests, streaming and SSE, faking, and sequences.
- **Testing:** `#[laravel::test]`, `acting_as`, `assert_exact_json`/`assert_json_path`, a fresh DB copy per test with transaction rollback, `travel` for time, and fakes for the queue, mail and HTTP.
- **Windows:** builds and runs. `laravel dev` (nodemon + concurrently) started the server on Windows 11. The queue worker exits immediately with `QUEUE_CONNECTION=sync`, as expected.
- **CORS** is configurable per path and origin with credentials (set to `http://localhost:5173` only).

## 3. Gaps vs Laravel PHP

| # | Gap | Severity | Workaround |
|---|---|---|---|
| G1 | **MySQL time zone.** PHP writes UTC wall-clock values into `TIMESTAMP` columns under the server's `SYSTEM` (IST) session zone, so the stored instants are 5h30 early. SQLx runs in `+00:00` and would read every timestamp 5h30 off (verified: 09:00 reads back as 03:30). | **High** (silent data skew) | Done: `initialize("SET time_zone = 'SYSTEM'")` in `config/database.rs`. Long term: set `'timezone' => '+00:00'` in PHP's `config/database.php` together with a one-off `UPDATE … = CONVERT_TZ(col, '+05:30', '+00:00')` on every `TIMESTAMP` column, then drop the init SQL. `DATETIME` columns are unaffected. |
| G2 | **No soft deletes in the ORM.** No `SoftDeletes`, global scopes or `withTrashed`. | Medium (affects notes, questions, flashcards, paths, modules, topics, resources) | Filter `deleted_at IS NULL` explicitly (`learning_path::query()`) and write `deleted_at` on delete. Needs discipline: one forgotten filter leaks deleted rows. Use a per-table base-query helper and test it. |
| G3 | **The session and cookies can't be shared with PHP.** Both use Laravel's cookie encryption format, but the stores differ (PHP `sessions.last_activity` is an int, Rust uses a timestamp; the payload serialization differs), and the default cookie names collide (`learnos_session`, `XSRF-TOKEN`) on `localhost`. | **High for the cutover**, none after it | See §5. The spike uses `SESSION_COOKIE=learnos_rs_session` and the `file` session driver. |
| G4 | **No route-model binding for scoped or soft-deleted rows, and no API Resources.** | Low | Handlers bind `Params<String>` and query explicitly. Resources are plain `json!` builders (`to_resource`). That is verbose but explicit. |
| G5 | **`FromRow` needs every field's column to be selected.** There is no `#[db(default)]`, so `whenCounted`-style optional fields need `null AS col` selects or separate structs. | Low | `null` aliases (see `show`). |
| G6 | **No SMTP mail transport** (only Resend, SES, log and failover; custom transports are possible). Password-reset tokens live in the cache store, not `password_reset_tokens`, and the reset link is built from a marked route, not `FRONTEND_URL`. | Medium | Write a custom transport (or use Resend or SES), and build the SPA reset URL ourselves with `Passwords` (the docs show `route!(…)` being replaced in a custom mailable). Resets in flight at cutover are lost (they have a short TTL). |
| G7 | **Queue tables are incompatible.** The Rust `jobs` table uses `TIMESTAMP` columns and different payloads, while PHP uses int epochs. | Low | Use separate tables (`DB_QUEUE_TABLE=rs_jobs`, `rs_failed_jobs`, plus `job_batches`/`job_batch_jobs` from a Rust migration) and run one worker per backend while both exist. Durable workflows are a bonus. |
| G8 | **The rate limiter is a token bucket**, not PHP's fixed window. The 6th request inside a minute is blocked on both, but recovery is gradual. Throttle state lives in the cache (`memory` in the spike). | Low | Accept the difference. Use `CACHE_STORE=database` with a Rust-shaped cache table (PHP's `cache.expiration` is an int) or Redis in production. |
| G9 | **FULLTEXT tests.** Every test runs inside a rolled-back transaction, and InnoDB FULLTEXT can't see uncommitted rows (PHP keeps these tests in `tests/FullText` with `DatabaseTruncation`). The framework has no committed-mode test database. | Medium (affects only notes search) | A separate test app without `refresh_database` on a dedicated database with manual cleanup, or the contract tests. |
| G10 | **Ecosystem.** Nothing replaces spatie/laravel-query-builder, Fortify, Sanctum tokens, Larastan or Pint. The framework is 0.1, with expected API churn (`UPGRADE.md` exists already). | Medium | Our own small `ListParams` (filters/sorts allow-list; done here), `cargo clippy` and `rustfmt`. Pin `laravel-rust = "=0.1.x"` and upgrade deliberately. |
| G11 | **Throttling runs after validation.** PHP's `throttle:login` runs before validation, so a 422 for an empty body counts toward the limit in PHP but not in Rust. | Negligible | — |
| G12 | **Windows builds:** `cargo build` can't overwrite a running `backend-rs.exe` (os error 5). `laravel dev` handles this by restarting. Compiling the crate cold takes several minutes; app rebuilds take about 10–60 s. | Low | Stop the server before building by hand. |

The 404 messages copy PHP's leaky `No query results for model [App\Models\LearningPath] 7` for contract parity. Consider changing the contract to plain "Not Found." once PHP is gone.

## 4. Auth and session decision

- **During the port:** keep PHP the **owner of login**. Each backend has its own session (different cookie names). See §5 for how the SPA keeps both alive.
- **In Rust:** the `session` guard plus `model::Users<User>` (existing `users` table and hashes), with all API routes in the `web` group under `/api/v1` (session, encrypted cookies, CSRF) and `/sanctum/csrf-cookie` kept as a 204 so the SPA's interceptor is unchanged. Use `SESSION_DRIVER=database` in production with its own table (`SESSION_TABLE=rs_sessions`, created by a Rust migration, since PHP's `sessions` has an int `last_activity`). Remember-me uses `users.remember_token`, a 400-day cookie; PHP and Rust tokens are interchangeable strings, but their cookies are not.
- **After cutover:** keep the Rust names (`SESSION_COOKIE=learnos_session` can be reclaimed). Users log in again once.

## 5. Cutover strategy (Vite proxy, described only)

The SPA calls same-origin `/api/v1/*` and `/sanctum/csrf-cookie`, and `frontend/vite.config.ts` proxies them to :8000. During the incremental port:

1. **Route by path.** Order the proxy entries most-specific first: ported prefixes go to :8001, and everything else (including `/api/v1/auth/*` at first) goes to :8000. For example, `'/api/v1/learning-paths': 'http://localhost:8001'` followed by `'/api/v1': 'http://localhost:8000'`. Production does the same with Nginx `location` blocks.
2. **Auth across both.** The SPA logs in once, through PHP. A Rust route then needs to know the user, and there are three options. We choose (a):
   - **(a) Rust trusts PHP's session.** A Rust `RequestGuard` (documented API) reads PHP's `learnos_session` cookie, decrypts it with the shared `APP_KEY` (both use Laravel's `{iv,value,mac,tag}` format: same `APP_KEY`, same cipher), loads the PHP `sessions` row and reads `login_web_<sha1>` from the PHP-serialized payload. That is about 150 lines, read-only, and needs `SESSION_DRIVER=database` on PHP. CSRF: Rust uses `PreventRequestForgery::origin_only()` or validates the same `XSRF-TOKEN` against PHP's session token. This keeps one login and one logout.
   - (b) Double login: the SPA's login call goes to both backends. It is fragile (two expiries, two CSRF tokens under the same `XSRF-TOKEN` cookie name).
   - (c) Port auth first and make Rust the session owner, so PHP needs the reverse guard. That means more PHP work while it is being retired.
3. **Port order:** `/me` and settings, then learning paths and topics, then notes, tags and search, then questions, then quizzes, then revision, then AI. Move `/api/v1/auth/*` and `/sanctum/csrf-cookie` last and drop the guard from (a).
4. **Gate each step** with `contract-tests/run.mjs` (extended per module) against both servers on `learnos_rs_test`, plus the module's `cargo test`.

## 6. Module-by-module port plan

Sizes: S ≤ 1 day, M 2–4 days, L 1–2 weeks. Each includes Rust feature tests and contract scenarios.

| Module | PHP surface | Rust notes | Size |
|---|---|---|---|
| Auth and account (Fortify: register, login, logout, forgot/reset password, password and profile update; `/me`, `PATCH /me/settings`, `DELETE /me`) | Fortify actions and 2 controllers | Login, logout and `/me` are done. Register is `create!` plus `auth.login`. Settings need `Sometimes<T>` partial updates, IANA timezone validation and decimal ranges. Account deletion is a transaction that deletes revision schedules first (MySQL 9 cascade quirk, see `User::booted`). Password reset needs a mail transport (G6). | M |
| Learning paths, modules, topics, resources, topic progress | 5 controllers, 3 services, about 20 endpoints | The read side is done. Writes: create (append position), PATCH, reorder (full-set validation), cascading soft deletes in one transaction, the depth-2 `parent_id` rule, the 403-vs-404 policy (`#[policy]` returning `Access`), and progress upsert with `completed_at`. | M |
| Notes, tags, search | 3 controllers, polymorphic `taggables`, FULLTEXT search | `db::search(..).boolean()` with escaping of user input (the docs warn that boolean mode errors on `C++`), the morph relation (`MorphType`), and FULLTEXT tests (G9). | M |
| Questions (bank, review state) | 2 controllers, `QuestionService` | Options sync in a transaction, `include=` allow-list, status workflow, and system vs own visibility. | M |
| Quizzes and attempts | 3 controllers, 4 services (picker, grader, attempt service with `lockForUpdate`) | `lock_for_update` in `db::transaction`, 409 on resubmission, `withTrashed` questions during an attempt (G2: query without the `deleted_at` filter). | L |
| Revision / FSRS | 5 controllers, about 860 lines of services (pure `FsrsScheduler`) | Port the scheduler as a pure Rust module with unit tests reusing PHP's test vectors, plus the review queue, logs and lock-for-update review. The pure-logic port is ideal for Rust. | L |
| AI layer and queue jobs | 5 controllers, about 1.4k lines (driver contract, prompts, budget, context builder), `RunAiGeneration` job | The HTTP client covers Anthropic (including streaming). Use a `trait LlmClient` with one driver, versioned prompt templates, a `throttle:ai` equivalent (`Throttle` keyed by user), 429/502/503 renderers, a queued generation job on `rs_jobs` (G7), and polling. | L |
| Cross-cutting: `ListParams` (filters, sorts, includes, `per_page`), resource and collection helpers, soft-delete helpers, error renderers | — | Promote this spike's `ListParams` into `src/support`, with tests. | S |

Total: about 6–9 weeks for one developer, with PHP still serving until each step's contract tests pass.

## 7. Verdict

Laravel for Rust 0.1 **is viable for this app**. The parts that matter most, session and CSRF auth compatible with the SPA, Laravel's error and pagination shapes, the MySQL query builder with locks and FULLTEXT, and PHP bcrypt hashes, behaved like Laravel PHP on every contract scenario.

It is not free. G1 (time zone) would have silently corrupted every timestamp. G2 (no soft deletes) and G3 (no shared session) need deliberate engineering. Being at 0.1 means API churn and few answers on the internet, and the framework docs bundled in the crate are the main resource. Port only if Rust brings a concrete benefit (performance, type safety in FSRS and quizzes, a single binary to deploy). Keep the contract tests as the gate.

## 8. Not verified in the spike

- The real SPA in a browser through the Vite proxy against :8001. Only Node `fetch` with the SPA's headers and cookie flow was tested.
- Rust **writes** to `TIMESTAMP` columns under `SET time_zone='SYSTEM'` and with `time_precision(0)`. They are inferred to match PHP, but the spike only reads.
- The remember-me cookie restoring a session after it expires.
- Queue workers, mail, the Anthropic HTTP calls and FULLTEXT were checked in the docs and framework source only, not built.
- Anything against the dev database `learnos`. The spike only read its schema (`mysqldump --no-data`). No user data was read or written.
