# LearnOS API – Endpoint Map (v1)

All paths are relative to `/api/v1`. Conventions are in [README.md](README.md). **Ph** = the implementation phase that delivers the endpoint ([roadmap](../roadmap.md)).

## Auth & account (Ph 0)
| Method | Path | Purpose |
|---|---|---|
| POST | `/auth/register` | Register (can be disabled by config) |
| POST | `/auth/login` | Session login (throttled) |
| POST | `/auth/logout` | Logout |
| POST | `/auth/forgot-password` · `/auth/reset-password` | Password reset |
| GET | `/me` | Current user + settings |
| PATCH | `/me/settings` | timezone, desired_retention, daily limits, ai_use_notes_context, study_weekdays, study_minutes_per_day |
| PUT | `/auth/user/password` | Change password (Fortify) |
| DELETE | `/me` | Delete account (password confirm) |

## Learning paths (Ph 1, built; exact contract in [learning-paths.md](learning-paths.md))
| Method | Path | Notes |
|---|---|---|
| GET | `/learning-paths` | Own + system. `filter[title]`, `filter[is_system]`, `sort`. Includes `modules_count`, `topics_count`, `completed_topics_count` |
| POST | `/learning-paths` | |
| POST | `/learning-paths/reorder` | `{ ids }` of all own paths |
| GET | `/learning-paths/{path}` | Always returns the modules → topics → subtopics tree with the user's progress |
| PATCH / DELETE | `/learning-paths/{path}` | DELETE soft-deletes children |
| POST | `/learning-paths/{path}/modules` | |
| POST | `/learning-paths/{path}/modules/reorder` | `{ ids }` |
| PATCH / DELETE | `/modules/{module}` | |
| POST | `/modules/{module}/topics` | `parent_id` optional (depth ≤ 2) |
| POST | `/modules/{module}/topics/reorder` | `{ ids }` of one sibling group |
| GET / PATCH / DELETE | `/topics/{topic}` | GET includes breadcrumb, progress, subtopics, own `resources_count` and `notes_count`, visible `questions_count` and `flashcards_count` |
| PUT | `/topics/{topic}/progress` | `{ status }` (manual completion; mastery is computed) |
| GET / POST | `/topics/{topic}/resources` | Own resources only |
| PATCH / DELETE | `/resources/{resource}` | |

## Tags & search (Ph 2, built; exact contract in [notes.md](notes.md))
| Method | Path | Notes |
|---|---|---|
| GET / POST | `/tags` | GET returns all own tags with `notes_count` |
| PATCH / DELETE | `/tags/{tag}` | |
| GET | `/search?q=` | Notes and questions (FULLTEXT) and topics (title). Top 5 per group |

## Notes (Ph 2, built; exact contract in [notes.md](notes.md))
| Method | Path | Notes |
|---|---|---|
| GET | `/notes` | `filter[topic_id]`, `filter[kind]`, `filter[tag_id]`, `filter[q]`, `filter[pinned]`; `sort=-updated_at\|created_at\|title`; pinned first; `excerpt` instead of `body` |
| POST | `/notes` | `tag_ids[]` |
| GET / PATCH / DELETE | `/notes/{note}` | |
| POST | `/notes/{note}/flashcards` | **Ph 4, built** ([revision.md](revision.md)). `{ cards: [{front, back, hint}] }` (1–50); filed under the note topic and enrolled |

## Questions (Ph 3, built; AI review Ph 7, built; exact contract in [questions.md](questions.md))
| Method | Path | Notes |
|---|---|---|
| GET | `/questions` | `filter[topic_id|module_id|learning_path_id]`, `filter[type]`, `filter[category]`, `filter[difficulty]`, `filter[status]`, `filter[source]`, `filter[ai_generation_id]`, `filter[owner]`, `filter[tag_id]`, `filter[q]`; `options_count` instead of options; archived and rejected hidden by default. Review queue = `filter[status]=pending_review` |
| POST | `/questions` | With `options[]` in one transaction |
| GET / PATCH / DELETE | `/questions/{question}` | GET includes options with `is_correct`; PATCH replaces options when sent |
| POST | `/questions/{question}/revision` | **Ph 4, built** ([revision.md](revision.md)). Add to revision; 201 added, 200 already enrolled |
| POST | `/questions/review` | **Ph 7, built.** `{ approve: [ids], reject: [ids] }` own `pending_review` questions (batch, transactional) |

## Revision (Ph 4, built; exact contract in [revision.md](revision.md))
| Method | Path | Notes |
|---|---|---|
| GET | `/flashcards` | Own + system. `filter[topic_id]`, `filter[note_id]`, `filter[q]`; `sort=created_at\|updated_at`. Each card has the user's `schedule` or null |
| POST | `/flashcards` | Also creates a revision schedule (state new, due now) |
| GET / PATCH / DELETE | `/flashcards/{card}` | System cards are read-only (403) |
| POST | `/revision/enroll` | `{ question_ids?, flashcard_ids? }` (≤ 100 each) → `{ enrolled, already_enrolled }`. For "add wrong answers to revision" after a quiz |
| GET | `/revision/queue` | `?limit=50&topic_id=\|learning_path_id=`. Learning steps first, then due reviews + new items (daily limits per local day) interleaved across topics. Each item: schedule with forgetting risk, content (no answers for choice questions), `projections` per rating. `meta.counts { due, new, total }`, `next_due_at` |
| POST | `/revision/reviews` | `{ schedule_id, rating 1-4, duration_ms, answer? }` → updated schedule + applied rating; for questions the answer reveal. A wrong choice answer forces Again. 409 if suspended |
| GET | `/revision/summary` | `{ due_now, new_available }` for the sidebar badge |
| GET | `/revision/schedules` | `filter[state]`, `filter[risk]`, `filter[type]`, `filter[topic_id]`, `filter[is_suspended]`; `sort=due_at\|-last_reviewed_at` |
| PATCH | `/revision/schedules/{schedule}` | `{ is_suspended?, reset? }` |
| DELETE | `/revision/schedules/{schedule}` | Remove the item from revision (logs go with it) |
| GET | `/revision/logs` | History: `filter[from]`, `filter[to]` (local dates), `filter[topic_id]` |
| GET | `/revision/forecast` | Due counts per local day for the next 30 days (overdue on day 0) |

## Quizzes (Ph 5, built; exact contract in [quizzes.md](quizzes.md))
| Method | Path | Notes |
|---|---|---|
| GET / POST | `/quizzes` | Saved quiz definitions (random questions from a scope on every attempt) |
| GET / PATCH / DELETE | `/quizzes/{quiz}` | |
| POST | `/quiz-attempts` | `{ quiz_id }` or a quick quiz `{ scope_type, scope_id, question_count, mode, time_limit_seconds, difficulty_min, difficulty_max, types }` → attempt with questions (**correct answers hidden**) |
| GET | `/quiz-attempts` | History: `filter[status]`, `filter[quiz_id]`, `sort=-started_at` |
| GET | `/quiz-attempts/{attempt}` | During the attempt: questions + saved answers + `server_now`. After submission: plus `result` per question. An expired attempt is submitted first |
| PUT | `/quiz-attempts/{attempt}/answers/{question}` | Save an answer (409 once submitted or after `expires_at` + 5 s) |
| POST | `/quiz-attempts/{attempt}/submit` | Auto-grades choice answers; written answers wait for self- or AI grading (status `submitted`) |
| POST | `/quiz-attempts/{attempt}/answers/{question}/self-grade` | `{ score: 0 \| 0.5 \| 1 }` for written answers; overrides an AI grade |
| POST | `/quiz-attempts/{attempt}/ai-grade` | **Ph 7, built** ([ai.md](ai.md)). Queues AI grading of the ungraded written answers → 202 generation (`kind: evaluation`) |

## Dashboard, progress & goals (Ph 6)
| Method | Path | Notes |
|---|---|---|
| GET | `/dashboard` | due_today, new_available, streak, goals progress, weak_topics[5], recent_topics[5], upcoming_interviews, retention summary, suggested assessment |
| GET | `/analytics/activity` | `?from=&to=` `study_days` series (heatmap) |
| GET | `/analytics/retention` | Retention by path and topic; forgetting-risk distribution |
| GET | `/analytics/quizzes` | Accuracy trend, by difficulty and by category |
| GET | `/analytics/weak-topics` | Paginated, with reasons |
| GET / POST | `/goals` | |
| PATCH / DELETE | `/goals/{goal}` | |

## AI (Ph 7, built; exact contract in [ai.md](ai.md); KB Q&A Ph 10)
Endpoints that call the model are rate-limited per user (429), return 503 without a provider key and 429 over the daily token budget.

| Method | Path | Notes |
|---|---|---|
| POST | `/ai/explain` | `{ topic_id and/or text, level: eli5|beginner|intermediate|advanced, save_as_note? }` (sync) → `{ explanation, note, generation_id, … }` |
| GET / POST | `/ai/conversations` | `purpose: assistant|explain|tutor`, optional context topic or note; list sorted by last activity |
| GET / PATCH / DELETE | `/ai/conversations/{conversation}` | GET includes the newest 100 messages, oldest first; PATCH renames; DELETE soft-deletes |
| POST | `/ai/conversations/{conversation}/messages` | Send a user turn → both messages (sync, throttled). `use_knowledge_base` flag (Ph 10) |
| POST | `/ai/generations` | `{ kind: questions|notes|flashcards|examples, topic_id, params }` → 202 generation |
| GET | `/ai/generations` · `/ai/generations/{generation}` | Status, params, output (created ids), error, tokens |
| GET | `/ai/usage` | `configured`, provider, model, today's tokens vs budget, `resets_at` |

## Topic workspace: Diagram and Code tabs (built; exact contract in [workspace.md](workspace.md))
| Method | Path | Purpose |
|---|---|---|
| GET · POST | `/topics/{topic}/diagrams` | Own Mermaid diagrams on a topic · create |
| PATCH · DELETE | `/diagrams/{id}` | Update · delete |
| POST | `/topics/{topic}/diagrams/draft` | **AI** Mermaid draft (not saved) |
| GET · POST | `/topics/{topic}/code-solutions` | Own code solutions on a topic · create |
| PATCH · DELETE | `/code-solutions/{id}` | Update · delete |
| POST | `/code-solutions/{id}/review` | **AI** code review (stored on the solution) |

## Weekend Sprint (Ph 11, built; exact contract in [weekend.md](weekend.md))
| Method | Path | Purpose |
|---|---|---|
| GET | `/weekly-plans/current` | This week's plan (or null) and study days |
| GET | `/weekly-plans` | Week history, newest first |
| POST | `/weekly-plans` | Plan the current week from 1–3 focus paths |
| GET · DELETE | `/weekly-plans/{id}` | Plan detail · discard an unfinished plan |
| POST | `/weekly-plans/{id}/assessment` | Start (or resume) the 20-question, 30-minute weekly assessment |
| POST | `/weekly-plans/{id}/complete` | Finish the week: report and recommendations |
| POST | `/weekly-plans/{id}/coach` | **AI** coaching summary of a finished week |

## Interviews (Ph 8)
| Method | Path | Notes |
|---|---|---|
| GET / POST | `/interview-profiles` | System templates + own |
| GET / PATCH / DELETE | `/interview-profiles/{profile}` | |
| POST | `/interview-sessions` | `{ profile_id, scheduled_at? }`. Starts now unless scheduled |
| GET | `/interview-sessions` | `filter[status]`, `sort=-started_at` |
| GET | `/interview-sessions/{session}` | Responses tree + report |
| POST | `/interview-sessions/{session}/start` | |
| POST | `/interview-sessions/{session}/responses` | Answer the current prompt → evaluation + next prompt (follow-up or new question) |
| POST | `/interview-sessions/{session}/finish` | Queues the report → 202 |
| POST | `/interview-sessions/{session}/recommendations/apply` | Adds the recommended topics' items to the revision queue |

## English (Ph 9)
| Method | Path | Notes |
|---|---|---|
| GET | `/english/daily-words` | Today's words (introduced lazily, idempotent per local day) |
| GET | `/vocabulary` | `filter[domain]`, `filter[cefr_level]`, `filter[status]`, `filter[q]` |
| POST | `/vocabulary` | Own word |
| PATCH | `/vocabulary/{word}/status` | `{ status }`; `learning` creates a flashcard + schedule |
| GET | `/practice-prompts` | `filter[kind]`, `filter[level]` |
| POST | `/practice-submissions` | `{ prompt_id?, kind, response_text | transcript }` → 202 when AI evaluation is queued |
| GET | `/practice-submissions` · `/practice-submissions/{submission}` | History + evaluation |
