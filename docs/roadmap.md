# LearnOS – Development Roadmap

Each phase follows the per-phase checklist in `CLAUDE.md` and ends with: tests green, `schema-reviewer` + `contract-auditor` run, `docs/api/<module>.md` written, and **your approval before the next phase**.

**MVP = Phases 0–7.**

**Build order (changed 2026-12-10):** 0, 1, 2, 3, **5**, 4, 7, then technology paths (seeded content), **11 (Weekend Sprint)**, 8, 9, 6, 10. Feature work is back on the PHP backend; the Rust port ([rust-port.md](rust-port.md)) is paused. See [prd.md §2a](prd.md) for the weekend cycle.

**Build order (2026-11-30):** 0, 1, 2, 3, **5**, 4, then **7, 8, 9** before 6. Quizzes don't depend on the revision engine; "add misses to revision" and `POST /questions/{id}/revision` arrived in Phase 4. Because Phase 6 comes later, Phase 4 does not write `study_days` yet; Phase 6 adds that write (and the quiz one) in `ProgressRecorder`.

| Phase | Name | Modules | Tables | Deliverables | Exit criteria |
|---|---|---|---|---|---|
| **0** | Foundation | CORE | users (+ settings cols), Laravel defaults | `git init`; Laravel 13 API scaffold (`install:api`, Sanctum, Fortify headless), Pest, Pint, Larastan; Vite React-TS with Tailwind, Router, Query, Zustand, RHF+Zod, Axios, oxlint (Vite template default), Vitest+RTL+MSW; Vite proxy; error renderer; auth pages; app shell (sidebar, topbar, theme, protected routes); settings page; Commands section in CLAUDE.md | Register → login → see empty dashboard → logout, in both themes; auth feature tests; CSRF/419 flow works |
| **1** | Learning paths | B, PROG (basic) | learning_paths, modules, topics, resources, user_topic_progress (tags moved to Phase 2: nothing to tag before notes) | CRUD + reorder + tree endpoint; topic workspace (Overview, Resources tabs); manual completion; system-content visibility rules + one seeded system path | Tree loads in ≤ 3 queries; 403/404 tests for other users and system edits |
| **2** | Knowledge base | C, TAG | notes, tags, taggables | Notes CRUD, kinds, pinning, tags, FULLTEXT search, ⌘K global search; Markdown editor + sanitized viewer | XSS test (script in note not executed); search finds by title and body |
| **3** | Question bank | E | questions, question_options | CRUD with options (transactional), all types and categories, filters, topic Questions tab | Option correctness rules validated per type (e.g. single_choice exactly 1 correct) |
| **4** | Revision engine | D | flashcards, revision_schedules, revision_logs | `FsrsScheduler` (pure) + reference-vector tests; ReviewService; queue with daily limits and interleaving; review session UI; schedules browser; forecast; forgetting risk | Scheduler unit tests pass; review → log + schedule + study_days in one transaction; queue query uses the index (EXPLAIN) |
| **5** | Quiz engine | F | quizzes, quiz_questions, quiz_attempts, user_answers | QuizBuilder (scope, difficulty, interleave), attempts with server-enforced timer, autosave, auto-grading, self-grading, results, history, "add misses to revision" | Expired attempt rejects answers (409); correct answers never sent before submit |
| **6** | Dashboard & analytics | A, PROG | study_days, learning_goals (+ mastery job) | ProgressRecorder, MasteryCalculator, StreakCalculator, RecalculateTopicMastery job, rebuild command; dashboard; analytics pages; goals | Dashboard ≤ 6 queries; streak correct across timezones (tests with `travelTo`) |
| **7** | AI foundation | I (+ C, E, F hooks) | ai_conversations, ai_messages, ai_generations | LlmClient + driver + fake; budget and throttle; explain topic (by level) and save as note; generate notes, flashcards and questions (queued) → review queue; AI evaluation of open quiz answers; assistant chat | All AI tests run on the fake; malformed AI JSON → generation `failed` with no partial inserts; no key in the frontend bundle |
| — | **MVP release** | | | Deployment guide, prod config, backup note | |
| **8** | Interview prep (**built**, [api/interviews.md](api/interviews.md)) | G | interview_profiles, interview_sessions, interview_responses | Own profiles with real interview dates; AI interviewer asking from the focus paths' topics (and bank questions), follow-ups to a set depth, coding prompts with complexity and in-browser Run, a time limit enforced by the server; report with rubric, score, weak topics mapped to real topic ids; weak interview topics feed the weekend plan; dictation via browser speech recognition | All AI tests on the fake LLM; the server, not the AI, enforces question count, follow-up depth and time; scores hidden until the report; a failed AI call saves nothing |
| **9** | English (**built**, [api/english.md](api/english.md)) | H | vocabulary_words, user_vocabulary, practice_prompts, practice_submissions | Seeded IT and professional vocabulary + English path (grammar and reading as topics and questions); daily words; vocabulary → flashcards; writing, sentence and professional-email practice with AI feedback; speaking via Web Speech API | Daily words idempotent per local day; a text is saved before the AI is called; feature-detects speech support (graceful fallback to typing) |
| **11** | Weekend Sprint (**built**, [api/weekend.md](api/weekend.md)) | WEEK (+ B, F, D, PROG) | weekly_plans, weekly_plan_topics; users.study_weekdays, users.study_minutes_per_day | Study days in settings; weekly plan from 1–3 focus paths (learning days: carry-over, in-progress, next topics within the study time; practice day: weak topics); 20-question 30-minute weekly assessment over the plan's topics; report with weak topics and recommendations; optional AI coach summary; week history | One plan per user and local week (unique, 409); assessment draws only from the plan's topics and subtopics; report is a snapshot |
| **10** | Assistant+ & assessments | I, A | (none new) | KB Q&A with citations; knowledge-gap report per path; Feynman evaluation; periodic comprehensive assessment suggestions; performance and security pass; Playwright E2E for core flows | Prompt-injection test: note text can't change assistant instructions |

## Built-in AI weekend roadmap (seeded content, 2026-12-24)
A read-only learning path for every user, seeded by `AiRoadmapSeeder` from `backend/database/seeders/data/ai_roadmap/` (one file per phase). It replaces the older path "AI & LLM application development". Every weekend is one module of 180 minutes, which is one learning day of the weekly plan: two lessons with an exercise (45 each), one build for the project "AI Help Desk" (75) and a milestone with a progress check (15). Its 288 questions feed the weekly assessment, quizzes and mock interviews.

| Weekends | Phase | Content |
|---|---|---|
| 1–4 | Foundations | AI terms, tokens and cost, vectors, a little Python, classic machine learning, neural networks and transformers |
| 5–8 | LLM applications | LLM APIs in Laravel, prompt engineering, structured output, chat with memory and streaming |
| 9–12 | Search and RAG | Embeddings, preparing documents, RAG with sources, hybrid search and evaluation |
| 13–16 | Agents and tools | Tool calling, agents with approval, MCP, workflows and frameworks |
| 17–20 | Images, speech and own models | Vision and image generation, speech, local models, fine-tuning |
| 21–24 | Production | Tests and evaluation, security and privacy, cost and monitoring, deployment and portfolio |

## Sizing (rough, one developer working with Claude)
Phase 0: 1–2 days · Phases 1–3: 2–3 days each · Phase 4: 3–4 days · Phase 5: 3 days · Phase 6: 2–3 days · Phase 7: 3–4 days · Phases 8–10: 3–5 days each.

## Deferred (future backlog)
Embeddings and semantic search · sandboxed code runner · FSRS parameter optimization · pronunciation scoring provider · Anki/CSV import and JSON export · content sharing and cloning · email and push reminders · Reverb realtime + streaming AI responses · PWA/offline · admin content UI · resource file uploads · question versioning.
