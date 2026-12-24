# Deploying LearnOS (Vercel + Laravel Cloud)

```
Browser ──► Vercel: React app (frontend/)            https://<project>.vercel.app
               │  /api/* and /sanctum/* are proxied (frontend/vercel.json)
               ▼
            Laravel Cloud: API + queue worker (backend/)   https://<app>.laravel.cloud
               ▼
            Laravel MySQL (managed)
```

- The browser only ever talks to the Vercel domain. Vercel forwards `/api` and `/sanctum` to Laravel, so the session and XSRF cookies are first-party and no CORS setup is needed.
- `frontend/vercel.json` turns off Vercel's caching of these forwarded responses (`x-vercel-enable-rewrite-caching: 0`). On projects created after 6 April 2026, Vercel caches them by default.
- Laravel does not run on Vercel. It needs a long-running queue worker for AI jobs (up to 180 s each), a database for sessions, and MySQL FULLTEXT search.

Decisions (2026-12-10): backend on Laravel Cloud; sign-up closed (only the owner's account); the owner's local data is moved to production.

## 0. Before you start
- Accounts: GitHub (the repo), [Vercel](https://vercel.com) (Hobby is free for personal use), [Laravel Cloud](https://cloud.laravel.com) (Starter plan, see pricing).
- Pick the branch to deploy. Both platforms deploy a branch and redeploy on every push to it. Recommended: merge the stacked feature branches into `main` and deploy `main`.
- Choose your Vercel project name now (e.g. `learnos-yourname`). The app's address will be `https://learnos-yourname.vercel.app`, and the backend needs it in step 1.

## 1. Backend on Laravel Cloud
1. **New application** → connect GitHub → choose the repo and branch. When Cloud lists the apps it found, choose the **`backend`** directory (monorepo root directory).
2. **Region:** the one closest to you.
3. **Database:** on the environment canvas, **Add database** → new **Laravel MySQL** cluster (smallest size). Cloud injects `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
4. **Build commands** (replace the defaults). This backend has no Blade views or frontend assets, so use the individual cache commands instead of `php artisan optimize`, which fails on the missing `resources/views` directory:
   ```
   composer install --no-dev --optimize-autoloader
   php artisan config:cache
   php artisan route:cache
   php artisan event:cache
   ```
5. **Deploy command:** `php artisan migrate --force`
   - Never run plain `php artisan db:seed` in production: `DatabaseSeeder` creates a `test@example.com` user.
6. **Queue worker:** Environment → **Background processes** → **New background process** → queue worker (or custom command):
   ```
   php artisan queue:work database --tries=1 --timeout=180 --sleep=3
   ```
   - Not Cloud's managed queue: Flex jobs there stop after 90 seconds, and AI generation may take up to 180.
   - The worker only runs while the environment is awake. On Starter it sleeps when idle and wakes on the next request; using the app keeps it awake, including the page that polls a generation's status.
7. **Environment variables** (Environment → Environment variables; redeploy after changes). Mark keys as secrets:

   | Variable | Value |
   |---|---|
   | `APP_NAME` | `LearnOS` |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_KEY` | If Cloud doesn't set one: run `php artisan key:generate --show` locally and paste the output (secret). Never reuse your local `.env` key |
   | `FRONTEND_URL` | `https://<project>.vercel.app` |
   | `SANCTUM_STATEFUL_DOMAINS` | `<project>.vercel.app` (host only, no `https://`) |
   | `SESSION_DRIVER` | `database` |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `SESSION_DOMAIN` | leave unset |
   | `CACHE_STORE` | `database` |
   | `QUEUE_CONNECTION` | `database` |
   | `REGISTRATION_ENABLED` | `false` (your account comes with the data import in step 2) |
   | `LEARNOS_AI_PROVIDER` | `gemini` (or `openai`, `anthropic`, …) |
   | `LEARNOS_AI_MODEL` | `gemini-3.1-flash-lite` |
   | `GEMINI_API_KEY` | your key (secret) |
   | `MAIL_MAILER` | `log` for now. Password-reset emails are not sent until a mail service (e.g. Resend, Postmark) is configured |

8. **Deploy.** Cloud gives the environment a free `*.laravel.cloud` domain after the first successful deploy. Open `https://<app>.laravel.cloud/up`: it should return 200.

## 2. Import your data (once, right after the first deploy)
The export of your account is `backend/storage/app/private/learnos-export.sql`. It holds your user row, 15 learning paths, modules, topics, questions, progress and AI history; framework tables and the test user are left out. The file is git-ignored and contains your password hash: keep it private and delete it after the import.

1. Do this **before** logging in or creating anything in production, so ids don't clash. The migrations from step 1 have already created the tables.
2. Cloud: Resources → Databases → `…` → Edit settings → **Enable public endpoint**, then **View credentials**.
3. From `backend/` in Git Bash (the XAMPP client and Git's CA bundle):
   ```bash
   /c/xampp/mysql/bin/mysql.exe --host=<host> --port=<port> --user=<user> -p \
     --ssl-mode=VERIFY_IDENTITY --ssl-ca="/c/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt" \
     <database> < storage/app/private/learnos-export.sql
   ```
   `-p` prompts for the password, so it doesn't land in your shell history. If the CA path differs on your machine, find `ca-bundle.crt` under your Git install.
4. Disable the public endpoint again, and delete the export file.
5. Optional built-in content (the "Laravel Fundamentals" path and its 25 questions), from Cloud's command runner:
   `php artisan db:seed --class=SystemContentSeeder --force` then `php artisan db:seed --class=SystemQuestionSeeder --force`
6. The English module needs its content: `php artisan db:seed --class=EnglishContentSeeder --force`
7. The AI weekend roadmap: `php artisan db:seed --class=AiRoadmapSeeder --force`. Run it again after a release that changes the roadmap; progress stays.

## 3. Frontend on Vercel
1. In `frontend/vercel.json`, replace both `REPLACE-WITH-LARAVEL-CLOUD-DOMAIN` with your `<app>.laravel.cloud` host, commit and push.
2. Vercel → **Add New… → Project** → import the GitHub repo.
   - **Root Directory:** `frontend`
   - Framework preset: **Vite** (detected). Build `npm run build`, output `dist`.
   - No environment variables are needed.
3. Deploy, then make sure the production domain matches what you set as `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` in step 1. If it doesn't, update those and redeploy the backend.

## 4. Check it works
Open `https://<project>.vercel.app` and log in with your existing account and local password. In the browser's DevTools Network tab:
- `GET /sanctum/csrf-cookie` → 204 with a `Set-Cookie: XSRF-TOKEN` header.
- `POST /api/v1/auth/login` → 200 (or 204).
- `GET /api/v1/me` → 200 with your user.

Then set **Settings → Timezone** (e.g. `Asia/Kolkata`; the account still says UTC) and try **Generate ✦** on a topic: the job should move from queued to succeeded, which proves the worker runs.

## Troubleshooting
- **419 (CSRF token mismatch) or 401 right after login:**
  - Check that `SANCTUM_STATEFUL_DOMAINS` is exactly the domain in the address bar, without `https://`.
  - Then check in DevTools that the `XSRF-TOKEN` and `learnos-session` cookies are stored for the Vercel domain. Vercel does not document how it handles cookies on forwarded requests.
  - If cookies don't survive the proxy, use one custom domain for both: e.g. `app.example.com` on Vercel and `api.example.com` on Cloud, with `SESSION_DOMAIN=.example.com`, `SANCTUM_STATEFUL_DOMAINS=app.example.com` and CORS for that origin. Ask before switching: it changes the frontend's API base URL.
- **500 errors:** see Cloud's logs. Keep `APP_DEBUG=false`, even while debugging.
- **AI buttons say "AI is off":** the key or provider variable is missing; redeploy after setting it.
- **Generation stays "queued":** the background process isn't running, or the environment was asleep. Open the app to wake it.

## Updating
Push to the deployed branch. Vercel rebuilds the frontend, and Cloud rebuilds the backend and runs `migrate --force` before switching traffic. Run the backend test suite locally first; it refuses to run on any database but `learnos_test`.

## Costs (checked 2026-12-10, verify on the pricing pages)
- Vercel Hobby: free for personal, non-commercial use.
- Laravel Cloud Starter: $5/month including $5 of usage credit (first month free for new subscriptions). Compute isn't charged while the app sleeps; attached resources such as the database are billed on their own, and a Flex database cluster can scale to zero after an idle timeout.
- AI: billed by your provider (Gemini has a free tier with rate limits). The app caps each user's tokens per day (`LEARNOS_AI_DAILY_TOKENS`).
