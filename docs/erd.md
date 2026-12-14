# LearnOS – ER Diagram & Table Definitions

Target: **MySQL 8.0** (InnoDB, utf8mb4_unicode_ci). Laravel default tables (`password_reset_tokens`, `sessions`, `cache`, `jobs`, `job_batches`, `failed_jobs`) are not repeated here.

## Conventions
- PK `id BIGINT UNSIGNED AUTO_INCREMENT`. Ownership is enforced by policies, so sequential IDs are acceptable.
- **Content vs progress.** Content tables (`learning_paths`, `modules`, `topics`, `flashcards`, `questions`, `question_options`, `vocabulary_words`, `practice_prompts`, `interview_profiles`) never hold per-user performance. Per-user state lives in `revision_*`, `quiz_attempts`, `user_answers`, `user_topic_progress`, `user_vocabulary`, `study_days`, `interview_*`, `practice_submissions`.
- **System content:** content tables with a nullable `user_id` treat `NULL` as seeded, read-only content visible to everyone. Users can read it and practise it (progress is theirs), but can't edit it.
- **Soft deletes** on user-authored content (marked SD). History tables are append-only or cascade with their parent.
- **Deleting a user** cascades through every user-owned row.
- Enums are stored as `VARCHAR(32)` backed by PHP enums, not MySQL `ENUM`, so new values don't need `ALTER TABLE`.
- "Index" lists are derived from the queries in [api/endpoints.md](api/endpoints.md).

---

## 1. Learning structure & knowledge

```mermaid
erDiagram
  users ||--o{ learning_paths : owns
  learning_paths ||--o{ modules : contains
  modules ||--o{ topics : contains
  topics ||--o{ topics : "subtopic of"
  topics ||--o{ resources : has
  topics ||--o{ notes : "notes about"
  users ||--o{ notes : writes
  users ||--o{ tags : owns
  tags ||--o{ taggables : "applied via"
  users ||--o{ user_topic_progress : tracks
  topics ||--o{ user_topic_progress : "progress on"

  learning_paths {
    bigint id PK
    bigint user_id FK "null = system"
    varchar title
    varchar level
    int position
  }
  modules {
    bigint id PK
    bigint learning_path_id FK
    varchar title
    int position
  }
  topics {
    bigint id PK
    bigint module_id FK
    bigint parent_id FK "null = top-level"
    varchar title
    varchar level
    int position
  }
  resources {
    bigint id PK
    bigint user_id FK
    bigint topic_id FK
    varchar type
    varchar url
  }
  notes {
    bigint id PK
    bigint user_id FK
    bigint topic_id FK "nullable"
    varchar kind
    mediumtext body
  }
  tags {
    bigint id PK
    bigint user_id FK
    varchar slug
  }
  taggables {
    bigint tag_id FK
    varchar taggable_type
    bigint taggable_id
  }
  user_topic_progress {
    bigint user_id FK
    bigint topic_id FK
    varchar status
    decimal mastery
  }
```

## 2. Questions, revision & quizzes

```mermaid
erDiagram
  topics ||--o{ questions : "belongs to"
  topics ||--o{ flashcards : "belongs to"
  questions ||--o{ question_options : has
  users ||--o{ revision_schedules : has
  flashcards ||--o| revision_schedules : "scheduled as"
  questions ||--o| revision_schedules : "scheduled as"
  revision_schedules ||--o{ revision_logs : logs
  users ||--o{ quizzes : defines
  quizzes ||--o{ quiz_questions : "fixed set"
  questions ||--o{ quiz_questions : in
  quizzes ||--o{ quiz_attempts : "attempted as"
  users ||--o{ quiz_attempts : takes
  quiz_attempts ||--o{ user_answers : contains
  questions ||--o{ user_answers : answered
  ai_generations ||--o{ questions : produced

  questions {
    bigint id PK
    bigint user_id FK "null = system"
    bigint topic_id FK
    varchar type
    varchar category
    tinyint difficulty
    varchar status
    varchar source
  }
  question_options {
    bigint id PK
    bigint question_id FK
    bool is_correct
  }
  flashcards {
    bigint id PK
    bigint user_id FK "null = system"
    bigint topic_id FK "nullable"
    text front
    text back
  }
  revision_schedules {
    bigint id PK
    bigint user_id FK
    bigint flashcard_id FK "xor"
    bigint question_id FK "xor"
    tinyint state
    double stability
    double difficulty
    datetime due_at
  }
  revision_logs {
    bigint id PK
    bigint revision_schedule_id FK
    tinyint rating
    datetime reviewed_at
  }
  quizzes {
    bigint id PK
    bigint user_id FK
    varchar scope_type
    varchar selection
    json config
  }
  quiz_attempts {
    bigint id PK
    bigint user_id FK
    bigint quiz_id FK "nullable"
    varchar status
    datetime expires_at
  }
  user_answers {
    bigint id PK
    bigint quiz_attempt_id FK
    bigint question_id FK
    bool is_correct
    decimal score
  }
```

## 3. Interview, English, AI, goals

```mermaid
erDiagram
  users ||--o{ interview_profiles : configures
  interview_profiles ||--o{ interview_sessions : "run as"
  users ||--o{ interview_sessions : attends
  interview_sessions ||--o{ interview_responses : contains
  interview_responses ||--o{ interview_responses : "follow-up of"
  questions ||--o{ interview_responses : "asked from bank"
  vocabulary_words ||--o{ user_vocabulary : "learned as"
  users ||--o{ user_vocabulary : learns
  user_vocabulary |o--o| flashcards : "reviewed via"
  practice_prompts ||--o{ practice_submissions : answers
  users ||--o{ practice_submissions : submits
  users ||--o{ ai_conversations : has
  ai_conversations ||--o{ ai_messages : contains
  users ||--o{ ai_generations : requests
  users ||--o{ learning_goals : sets
  users ||--o{ study_days : "activity per day"

  interview_profiles {
    bigint id PK
    bigint user_id FK "null = system"
    varchar track
    date target_date
  }
  interview_sessions {
    bigint id PK
    bigint user_id FK
    bigint interview_profile_id FK
    varchar status
    datetime scheduled_at
    json report
  }
  interview_responses {
    bigint id PK
    bigint interview_session_id FK
    bigint parent_id FK
    bigint question_id FK "nullable"
    json evaluation
  }
  vocabulary_words {
    bigint id PK
    bigint user_id FK "null = system"
    varchar word
    varchar domain
  }
  user_vocabulary {
    bigint user_id FK
    bigint vocabulary_word_id FK
    bigint flashcard_id FK
    date introduced_on
  }
  practice_prompts {
    bigint id PK
    varchar kind
  }
  practice_submissions {
    bigint id PK
    bigint user_id FK
    varchar kind
    json evaluation
  }
  ai_conversations {
    bigint id PK
    bigint user_id FK
    varchar purpose
  }
  ai_messages {
    bigint id PK
    bigint ai_conversation_id FK
    varchar role
  }
  ai_generations {
    bigint id PK
    bigint user_id FK
    varchar kind
    varchar status
  }
  learning_goals {
    bigint id PK
    bigint user_id FK
    varchar period
    varchar metric
  }
  study_days {
    bigint user_id FK
    date date
    int reviews_count
  }
```

---

## Table definitions

Legend: **FK→x (C)** = cascade on delete, **(N)** = set null, **(R)** = restrict. SD = soft deletes. All tables have `created_at` and `updated_at` unless noted.

### users
| Column | Type | Notes |
|---|---|---|
| name, email, password, remember_token, email_verified_at | Laravel default | `email` UNIQUE |
| timezone | VARCHAR(64) | default `UTC`; defines the "day" for streaks and goals |
| desired_retention | DECIMAL(3,2) | default 0.90, range 0.70–0.97 |
| daily_new_limit | SMALLINT UNSIGNED | default 20 |
| daily_review_limit | SMALLINT UNSIGNED | default 200 |
| ai_use_notes_context | BOOL | default true; privacy toggle |
| study_weekdays | JSON NULL | ISO weekdays 1–7 the user studies on; NULL = Saturday and Sunday (Phase 11) |
| study_minutes_per_day | SMALLINT UNSIGNED | default 180, range 30–720; sizes the weekly plan (Phase 11) |
| settings | JSON NULL | UI preferences only (never queried) |

### learning_paths (SD)
| Column | Type | Notes |
|---|---|---|
| user_id | FK→users (C) NULL | NULL = system |
| title | VARCHAR(150) | |
| description | TEXT NULL | |
| level | VARCHAR(32) | beginner / intermediate / advanced |
| color, icon | VARCHAR(32) NULL | UI |
| position | INT UNSIGNED | |
Indexes: `(user_id, position)`.

### modules (SD)
`learning_path_id` FK (C), `title` VARCHAR(150), `description` TEXT NULL, `level` VARCHAR(32) NULL, `position` INT.
Indexes: `(learning_path_id, position)`.

### topics (SD)
`module_id` FK (C), `parent_id` FK→topics (C) NULL, `title` VARCHAR(150), `summary` TEXT NULL, `level` VARCHAR(32), `estimated_minutes` SMALLINT NULL, `position` INT.
Indexes: `(module_id, parent_id, position)`. **Depth is limited to 2** (topic → subtopic) in validation, which keeps tree queries to one query per path.

### resources (SD)
`user_id` FK (C), `topic_id` FK (C), `type` VARCHAR(32) (link, article, video, book, course, doc), `title` VARCHAR(200), `url` VARCHAR(2048), `description` TEXT NULL, `position` INT.
Indexes: `(topic_id, user_id, position)` (every read is per topic *and* user, since resources are private on shared system topics), `(user_id)`.
Model class: `LearningResource` (`Resource` clashes with the PHP pseudo-type in docblocks).

### tags / taggables
`tags`: `user_id` FK (C), `name` VARCHAR(50), `slug` VARCHAR(60), with **UNIQUE `(user_id, slug)`**.
`taggables`: `tag_id` FK (C), `taggable_type` VARCHAR(64), `taggable_id` BIGINT. PK `(tag_id, taggable_type, taggable_id)`; index `(taggable_type, taggable_id)`. No timestamps. These polymorphic rows have no FK on the target, so they're cleaned up in model `forceDeleted` events (the `HasTags` trait).
`taggable_type` holds a morph alias (`note`, later `question`), not a class name: `Relation::enforceMorphMap` in `AppServiceProvider`.
Tags are owned by a user; deleting a tag or a user cascades through `tag_id`. Tags have no soft deletes.

### notes (SD)
| Column | Type | Notes |
|---|---|---|
| user_id | FK (C) | |
| topic_id | FK→topics (N) NULL | Notes may be unfiled |
| title | VARCHAR(200) | |
| kind | VARCHAR(32) | general, explanation, example, snippet, mistake, feynman, summary |
| body | MEDIUMTEXT | Markdown source of truth |
| is_pinned | BOOL | |
| source | VARCHAR(16) | manual / ai |
Indexes: `(user_id, topic_id)`, `(user_id, is_pinned, updated_at)` (the list order: pinned first, then newest), **FULLTEXT `(title, body)`**.
Notes are always private, also on system topics. Deleting a topic (soft) leaves `topic_id` in place and the API shows `topic: null`; a hard delete sets it to NULL.

### questions (SD)
| Column | Type | Notes |
|---|---|---|
| user_id | FK (C) NULL | NULL = system bank |
| topic_id | FK→topics (C) | Subject and module are derived through topic, not duplicated |
| type | VARCHAR(32) | Answer format: `single_choice`, `multi_choice`, `true_false`, `short_answer`, `long_answer`, `coding` |
| category | VARCHAR(32) | Purpose: `concept`, `practical`, `scenario`, `debugging`, `architecture`, `interview`, `problem_solving`, `communication` |
| difficulty | TINYINT UNSIGNED | 1–5 |
| stem | TEXT | Markdown |
| expected_answer | MEDIUMTEXT NULL | Model answer / rubric |
| explanation | TEXT NULL | |
| references | JSON NULL | `[{title,url}]`, read only as a unit |
| code_language | VARCHAR(32) NULL | coding |
| starter_code | TEXT NULL | coding |
| status | VARCHAR(16) | draft, pending_review, approved, rejected, archived (default approved; only approved questions go into quizzes) |
| source | VARCHAR(16) | manual, ai, seed |
| ai_generation_id | FK→ai_generations (N) NULL | Added in Phase 7 together with `ai_generations` |
Indexes: `(topic_id, status, difficulty)`, `(user_id, status, created_at)`, **FULLTEXT `(stem)`**.
Users may add their own questions to system topics; those stay private. Deleting a topic, module or path through `LearningContentService` soft-deletes its questions, and lists also skip questions whose topic is gone (`whereHas('topic')`).

> The spec lists "scenario / debugging / architecture / interview" as question *types*. They're modelled as `category` because they're independent of answer *format*: a debugging question can be MCQ or long-answer.

### question_options
`question_id` FK (C), `body` TEXT, `is_correct` BOOL, `explanation` TEXT NULL, `position` TINYINT. Index `(question_id, position)`. No SD and no timestamps: the whole set is replaced when a question's options are saved. The correctness rules per type are enforced in `QuestionRequest` (see [api/questions.md](api/questions.md)).

### flashcards (SD)
`user_id` FK (C) NULL, `topic_id` FK (N) NULL, `note_id` FK→notes (N) NULL (card made from a note), `front` TEXT, `back` TEXT, `hint` VARCHAR(255) NULL, `source` VARCHAR(16).
Indexes: `(user_id, topic_id)`.

### revision_schedules (per user, per reviewable item)
| Column | Type | Notes |
|---|---|---|
| user_id | FK (C) | |
| flashcard_id | FK→flashcards (C) NULL | exactly one of flashcard_id / question_id |
| question_id | FK→questions (C) NULL | |
| topic_id | FK→topics (N) NULL | **Denormalized** copy of the item's topic so weak-topic aggregation avoids a two-way join |
| state | TINYINT | 0 new, 1 learning, 2 review, 3 relearning |
| step | TINYINT UNSIGNED | current learning step (0-based) while learning/relearning; added in Phase 4 because Hard repeats the current step and Good advances it |
| stability | DOUBLE NULL | FSRS S (days) |
| difficulty | DOUBLE NULL | FSRS D (1–10) |
| due_at | DATETIME | UTC |
| last_reviewed_at | DATETIME NULL | |
| reps, lapses | INT UNSIGNED | |
| is_suspended | BOOL | |
Constraints: **UNIQUE `(user_id, flashcard_id)`**, **UNIQUE `(user_id, question_id)`** (MySQL allows multiple NULLs, so both work), CHECK `(flashcard_id IS NULL) <> (question_id IS NULL)`.
Indexes: `(user_id, is_suspended, due_at)` for the review queue, `(user_id, topic_id)` for weak topics.
> **Verified in Phase 4 (MySQL 9.7):** MySQL only rejects CHECK columns whose FK action *rewrites* them (`ON DELETE SET NULL`, `ON UPDATE CASCADE`: error 3823). `ON DELETE CASCADE` is accepted, because it deletes the row rather than changing the column. RESTRICT would block account deletion (error 1451: the user's cards and questions cascade before their schedules). So the item FKs use `ON DELETE CASCADE`, and the CHECK is kept (`revision_schedules_one_item_check`, added with `ALTER TABLE`). Soft deletes remain the normal path. Schedules of soft-deleted items, items on deleted topics, and non-approved questions are filtered out (`RevisionSchedule::active()`).
>
> **Cascade-order bug:** MySQL 9's SQL-layer foreign keys (`innodb_native_foreign_keys=OFF`, the default in 9.x) leave orphaned schedules when a user is deleted. Schedules are reachable three ways (user, flashcard, question) and have logs one level below. So `User::deleting` deletes the user's schedules first, which cascades their logs, and account deletion runs in a transaction. This is covered by a feature test.

Filtering: the queue, the schedule list, the counts and the forecast all start with `user_id, is_suspended = 0, due_at` on the composite index. `EXPLAIN` picks `revision_schedules_user_id_is_suspended_due_at_index` (range), and a feature test checks this.

Why not a polymorphic `reviewable_type/id`? Two typed FKs keep referential integrity and use plain indexes; there are only two reviewable types (vocabulary is reviewed as flashcards).

### revision_logs (append-only, `reviewed_at` only, no updated_at)
`user_id` FK (C), `revision_schedule_id` FK (C), `rating` TINYINT (1 Again, 2 Hard, 3 Good, 4 Easy = the confidence rating), `source` VARCHAR(16) (review, quiz), `state_before` TINYINT, `stability_before` DOUBLE NULL / `stability_after` DOUBLE, `difficulty_before` DOUBLE NULL / `difficulty_after` DOUBLE (before = NULL for a new item), `retrievability` DOUBLE NULL (R at review time), `elapsed_days` DOUBLE, `scheduled_days` DOUBLE, `duration_ms` INT UNSIGNED, `reviewed_at` DATETIME.
Indexes: `(user_id, reviewed_at)`, `(revision_schedule_id, reviewed_at)`. Daily limits count today's logs by `state_before` (new = introduced, review = reviews) over `(user_id, reviewed_at)`.

### quizzes (SD)
`user_id` FK (C), `title` VARCHAR(150), `scope_type` VARCHAR(32) (topic, module, learning_path), `scope_id` BIGINT (path, module or topic id; checked for visibility when the quiz is saved and when questions are picked), `mode` VARCHAR(16) (practice, assessment), `question_count` SMALLINT, `time_limit_seconds` INT NULL, `config` JSON NULL (`difficulty_min`, `difficulty_max`, `types`).
Indexes: `(user_id, created_at)`.
Built in Phase 5 with random selection only. Hand-picked quizzes (`selection` = fixed with a `quiz_questions` table), a `mixed` scope across paths, category filters and interleaving are future work.

### quiz_attempts
`user_id` FK (C), `quiz_id` FK (N) NULL (quick quizzes have none), `title` VARCHAR(150) (kept for the history), `scope_type`, `scope_id`, `mode` VARCHAR(16), `status` VARCHAR(16) (in_progress, submitted, graded; `grading` arrives with AI grading in Phase 7), `timed_out` BOOL, `started_at`, `expires_at` NULL (**the server enforces the time limit**, with a 5 s grace period), `submitted_at` NULL, `question_count` SMALLINT, `correct_count` SMALLINT NULL, `score` DECIMAL(7,2) NULL, `max_score` DECIMAL(7,2) NULL.
Indexes: `(user_id, status)`, `(user_id, started_at)` (history order), `(quiz_id)`.
An expired attempt is submitted (`timed_out`, `submitted_at = expires_at`) the next time it is opened or answered, so no scheduler is needed.

### user_answers
`quiz_attempt_id` FK (C), `question_id` FK (C), `position` SMALLINT, `selected_option_ids` JSON NULL, `answer_text` MEDIUMTEXT NULL, `is_correct` BOOL NULL, `score` DECIMAL(5,4) NULL (0–1), `graded_by` VARCHAR(16) NULL (auto, self, ai), `ai_feedback` TEXT NULL (Phase 7), `answered_at` DATETIME NULL.
Constraints: **UNIQUE `(quiz_attempt_id, question_id)`**; index `(question_id)`.
Rows are created at attempt start, which freezes the question set and order. `selected_option_ids` is JSON because it is always read and written as a unit and is small.
`question_id` cascades instead of restricting: deleting a user removes their questions and their attempts in one statement, and MySQL doesn't order those cascades. Questions are otherwise only soft-deleted, so answers keep pointing at them (the relation loads trashed questions).
`feedback` (AI), `confidence` and `time_spent_ms` are added when Phases 7 and 6 need them.

### user_topic_progress
`user_id` FK (C), `topic_id` FK (C), `status` VARCHAR(16) (not_started, in_progress, completed), `mastery` DECIMAL(5,2) (0–100), `retention` DECIMAL(5,4) NULL, `accuracy` DECIMAL(5,4) NULL, `coverage` DECIMAL(5,4) NULL, `last_studied_at` DATETIME NULL, `completed_at` DATETIME NULL.
Constraints: **UNIQUE `(user_id, topic_id)`**; index `(user_id, mastery)` for weak topics, `(user_id, last_studied_at)` for recent topics.
Soft-deleting a topic keeps its progress row (so a restore keeps it), so **every query that lists progress must go through `whereHas('topic')`** (the SoftDeletes scope then hides deleted topics; the services soft-delete all topics under a deleted path or module).

### study_days (daily rollup, written by `ProgressRecorder`)
`user_id` FK (C), `date` DATE (user-local), `reviews_count`, `new_items_count`, `questions_answered`, `correct_answers`, `study_seconds`, `notes_created` (INT UNSIGNED, default 0).
**UNIQUE `(user_id, date)`**; updated through `INSERT … ON DUPLICATE KEY UPDATE` (`upsert`). Powers streaks, goals and heatmaps without scanning logs.

### learning_goals
`user_id` FK (C), `period` VARCHAR(16) (daily, weekly), `metric` VARCHAR(32) (reviews, questions_answered, study_minutes, new_items, topics_completed), `target` INT UNSIGNED, `learning_path_id` FK (C) NULL, `is_active` BOOL.
Index `(user_id, is_active)`.

### interview_profiles (SD, Phase 8 as built)
`user_id` FK (C), `name` VARCHAR(150), `track` VARCHAR(32) (php, laravel, mysql, javascript, react, typescript, dsa, rest_api, system_design, architecture, devops, security, testing, problem_solving, communication, mixed), `seniority` VARCHAR(16) (junior, mid, senior), `target_date` DATE NULL (a real upcoming interview), `settings` JSON (question_count, follow_up_depth, duration_minutes, include_coding, learning_path_ids).
Index `(user_id, target_date)`. Always user-owned: there are no system profiles (the track list lives in code).

### interview_sessions (Phase 8 as built)
`user_id` FK (C), `interview_profile_id` FK (N) NULL, `track`, `seniority`, `settings` JSON (the profile settings snapshot plus the `topic_ids` and `question_ids` chosen at the start), `status` VARCHAR(16) (in_progress, evaluating, completed), `started_at`, `expires_at` (started_at + duration; after it the interviewer may only end), `ended_at` NULL, `overall_score` DECIMAL(5,2) NULL (0-100, mean answer score × 10), `report` JSON NULL (closing, rubric, summary, strengths, weaknesses, recommendations, weak_topics).
Index `(user_id, started_at)` for the history.

### interview_responses (Phase 8 as built)
`interview_session_id` FK (C), `parent_id` FK→self (C) NULL (follow-ups), `question_id` FK (N) NULL (when asked from the bank), `topic_id` FK (N) NULL (weak-topic mapping; a follow-up keeps its question's topic), `position` SMALLINT, `kind` VARCHAR(16) (question, follow_up), `prompt` TEXT, `is_coding` BOOL, `code_language` VARCHAR(16) NULL, `answer_text` MEDIUMTEXT NULL, `code` MEDIUMTEXT NULL, `stated_time_complexity` / `stated_space_complexity` VARCHAR(64) NULL, `evaluation` JSON NULL (feedback, strengths, gaps), `score` TINYINT UNSIGNED NULL (0-10), `answered_at`, `evaluated_at` NULL.
UNIQUE `(interview_session_id, position)`; index `(topic_id, score)` for weak topics.

### vocabulary_words
`user_id` FK (C) NULL, `word` VARCHAR(100), `part_of_speech` VARCHAR(32) NULL, `definition` TEXT, `example` TEXT NULL, `ipa` VARCHAR(100) NULL, `cefr_level` VARCHAR(4) NULL, `domain` VARCHAR(32) (general, it, professional, interview).
Indexes: `(domain, cefr_level)`, `(user_id, word)`.

### user_vocabulary
`user_id` FK (C), `vocabulary_word_id` FK (C), `flashcard_id` FK (N) NULL, `status` VARCHAR(16) (new, learning, known), `introduced_on` DATE.
**UNIQUE `(user_id, vocabulary_word_id)`**; index `(user_id, introduced_on)` for "today's words".

### practice_prompts (SD)
`user_id` FK (C) NULL, `topic_id` FK (N) NULL, `kind` VARCHAR(32) (feynman, sentence, paragraph, reading, speaking, pronunciation, professional_writing), `title` VARCHAR(200), `body` MEDIUMTEXT (passage or instructions), `level` VARCHAR(16) NULL.
Index `(kind, level)`.

### practice_submissions
`user_id` FK (C), `practice_prompt_id` FK (N) NULL, `topic_id` FK (N) NULL, `kind` VARCHAR(32), `response_text` MEDIUMTEXT NULL, `transcript` TEXT NULL, `audio_path` VARCHAR(255) NULL, `status` VARCHAR(16) (submitted, evaluating, evaluated, failed), `evaluation` JSON NULL, `score` DECIMAL(5,2) NULL.
Index `(user_id, kind, created_at)`.

### ai_conversations (SD)
`user_id` FK (C), `purpose` VARCHAR(32) (assistant, explain, kb_qa, interview, tutor), `title` VARCHAR(200) NULL, `context_type` / `context_id` NULL (morph to topic or note, loose context so no FK), `provider`, `model` VARCHAR(64).
Index `(user_id, updated_at)`.

### ai_messages (append-only, `created_at` only)
`ai_conversation_id` FK (C), `role` VARCHAR(16) (user, assistant), `content` MEDIUMTEXT, `input_tokens` / `output_tokens` INT UNSIGNED NULL (set on assistant messages), `meta` JSON NULL (finish reason, model, prompt version; cited note ids in Ph 10).
Index `(ai_conversation_id, id)`. A conversation's `updated_at` is touched with every message, so the daily budget sums messages through `ai_conversations (user_id, updated_at)` (soft-deleted conversations included).

### ai_generations (AI work and its result)
`user_id` FK (C), `kind` VARCHAR(32) (questions, notes, flashcards, examples, explain, evaluation, coach, diagram, code_review, interview, interview_report; interview_report, feynman_eval later), `topic_id` FK (N) NULL, `subject_type` / `subject_id` NULL (`quiz_attempt` for an evaluation, which grades a whole attempt's written answers), `params` JSON (validated params + `prompt` version), `status` VARCHAR(16) (queued, running, succeeded, failed), `output` JSON NULL (created ids), `error` TEXT NULL, `provider` VARCHAR(32), `model` VARCHAR(64), `input_tokens` / `output_tokens` INT UNSIGNED default 0, `completed_at` NULL.
Index `(user_id, status, created_at)`, `(user_id, created_at)` for the list and the daily token budget.
`explain` rows record the synchronous `POST /ai/explain` (status succeeded at once) so its tokens count and the prompt version is kept.

Phase 7 also added `questions.ai_generation_id` (FK (N)) and `user_answers.ai_feedback` TEXT NULL (Markdown from AI grading; kept when the user overrides with a self-grade).

### weekly_plans (Phase 11, per user and local week)
`user_id` FK (C), `week_start` DATE (Monday of the user's local week), `learning_path_ids` JSON (the 1–3 focus paths), `status` VARCHAR(16) (active, completed), `assessment_attempt_id` FK→quiz_attempts (N) NULL, `report` JSON NULL (snapshot written when the week is finished), `coach_summary` MEDIUMTEXT NULL (AI), `completed_at` NULL.
UNIQUE `(user_id, week_start)`: one plan per week; also serves the history (newest first) and the current-week lookup.

### diagrams (SD, topic workspace)
`user_id` FK (C), `topic_id` FK (C), `title` VARCHAR(150), `source` MEDIUMTEXT (Mermaid). Index `(topic_id, user_id)` for the topic tab. Always user-owned, also on system topics.

### code_solutions (SD, topic workspace)
`user_id` FK (C), `topic_id` FK (C), `title` VARCHAR(150), `language` VARCHAR(16) (php, javascript, typescript, python, html, sql, java, cpp), `code` MEDIUMTEXT, `review` MEDIUMTEXT NULL (latest AI review), `reviewed_at` NULL. Index `(topic_id, user_id)`. Code runs only in the browser, never on the server.

### weekly_plan_topics (Phase 11, no timestamps)
`weekly_plan_id` FK (C), `topic_id` FK (C), `day` VARCHAR(16) (learn, practice), `reason` VARCHAR(16) (new, continue, carry_over, weak), `position` SMALLINT UNSIGNED.
UNIQUE `(weekly_plan_id, topic_id)`, index `topic_id`. Holds top-level topics only. Completion is read from `user_topic_progress`, never copied (content vs progress rule).

## Transactions (where they're required)
| Operation | Tables written atomically |
|---|---|
| Record review | revision_schedules (update, row locked), revision_logs (insert), study_days (upsert, from Phase 6) |
| Start quiz attempt | quiz_attempts + N × user_answers |
| Submit attempt / auto-grade | user_answers, quiz_attempts, study_days |
| Approve AI questions (batch) | questions (status) |
| AI generation result | all created questions + options, or flashcards + revision_schedules (nothing when any item is invalid) |
| AI grading of an attempt | user_answers (rows locked), quiz_attempts |
| Create question with options | questions + question_options |
| Plan a week | weekly_plans + N × weekly_plan_topics |
| Finish a week | weekly_plans (report, status) |
| AI coach summary | ai_generations, weekly_plans |
| Delete learning path | soft-delete path, modules, topics (cascade in service) |
| Introduce daily vocabulary | user_vocabulary + flashcards + revision_schedules |

Mastery recompute runs **after commit** in a queued job (`afterCommit`).
