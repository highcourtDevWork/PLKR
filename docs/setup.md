# Set up LearnOS on another machine

You need PHP 8.4+, Composer, Node.js with npm, Git, and MySQL 8+ (XAMPP works).

## 1. Get the code
```bash
git clone https://github.com/highcourtDevWork/PLKR.git
cd PLKR
git checkout phase-9-english      # until it is merged into main
```

## 2. Create the databases
In phpMyAdmin or the `mysql` client:
```sql
CREATE DATABASE learnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE learnos_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- used by the tests
```

## 3. Backend
```bash
cd backend
composer install
cp .env.example .env        # then set DB_USERNAME / DB_PASSWORD, and GEMINI_API_KEY for the AI features
php artisan key:generate
php artisan migrate --seed
composer run dev            # API on :8000 and the queue worker
```

`migrate` creates every table. `--seed` adds:

| Seeder | Adds |
|---|---|
| `SystemContentSeeder`, `SystemQuestionSeeder` | The read-only "Laravel Fundamentals" path and its 25 questions |
| `EnglishContentSeeder` | 100 words, 35 practice prompts, and the read-only path "English for software developers" with 34 questions |
| `AiRoadmapSeeder` | The read-only path "AI weekend roadmap": 24 weekends with 96 topics (lessons, exercises, projects, milestones) and 288 questions |
| `DatabaseSeeder` | A development login: `test@example.com` / `password` |
| `LearningPathSeeder` | 14 editable paths (110 modules, 622 topics, 5 questions) for every user in the database |
| `InterviewBankSeeder` | 29 more DSA topics and 110 interview questions with answers (85 DSA, 25 system design), in those paths |

## 4. Frontend
In a second terminal:
```bash
cd frontend
npm install
npm run dev
```
Open **http://localhost:5173** (not 127.0.0.1, or sign-in fails). If you use another port, change `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` in `backend/.env` to match.

## 5. Use your own account
Register in the app, then copy the paths into the new account:
```bash
php artisan db:seed --class=LearningPathSeeder
php artisan db:seed --class=InterviewBankSeeder
```
Both are safe to run again: anything the user already has, or has deleted, is skipped by its title or question text. Rewording a seeded question makes the next run add the original again.

## 6. Get new built-in content after a pull
```bash
php artisan migrate
php artisan db:seed --class=EnglishContentSeeder
php artisan db:seed --class=AiRoadmapSeeder
```
Both seeders are safe to run again. `AiRoadmapSeeder` updates the roadmap in place, so progress, notes and quiz results stay. Its first run also removes the older path "AI & LLM application development" from accounts that never used it (a soft delete, so it can be restored in the database). To change the roadmap, edit the files in `backend/database/seeders/data/ai_roadmap/` and run the seeder again.

## What is not copied
The repository is public, so accounts, passwords, sessions, API keys, progress, weekend plans, interviews and AI history are not in it. The seeder is a snapshot: later edits on one machine do not reach the other until `backend/database/seeders/data/learning_paths.json` is updated and pushed.

Do not run plain `php artisan db:seed` in production: it creates the test login. See [deployment.md](deployment.md).
