# API contract – Quiz engine (Phase 5)

Backend: `App\Http\Controllers\Api\V1\Quizzes\*`, `App\Services\Quizzes\*` (`QuizAttemptService`, `QuestionPicker`, `AnswerGrader`), Resources in `App\Http\Resources\V1\Quizzes\*`.
Frontend: `frontend/src/features/quizzes` (`types.ts`, `schemas.ts`, `api/quizzes.ts`).
All endpoints are under `/api/v1` and need `auth:sanctum`. Quizzes and attempts are private: another user's quiz or attempt returns 404.

## How a quiz works
1. **Start** an attempt, from a saved quiz or as a quick quiz. The server picks up to `question_count` random **approved** questions that the user can see (their own and the built-in bank) within the scope.
   - Scope: a topic (including its subtopics), a module or a learning path.
   - Optional filters: difficulty range and answer formats.
   - The question set and order are frozen in the attempt. Options are shuffled per attempt but stay in a stable order within it.
2. **Answer**: each answer is saved on its own (autosave).
3. **Submit**:
   - Choice questions are graded automatically, all-or-nothing: the selected set must equal the correct set.
   - Unanswered questions score 0.
   - Written answers (short, long, coding) wait for **self-grading**: the user compares their answer with the expected answer and scores it 0, 0.5 or 1.
   - Or the user asks for **AI grading** (Phase 7, queued): every answered written answer still without a score gets 0, 0.5 or 1 and Markdown feedback (`graded_by: "ai"`). A self-grade later overrides an AI grade; the AI feedback stays.
4. **Status:** `in_progress` → `submitted` (written answers still to grade) → `graded`. Score = sum of answer scores; `max_score` = number of questions.

**Modes:**
- `practice` is always untimed; any time limit is ignored.
- `assessment` may set `time_limit_seconds` (60–14 400).

**Time limit (enforced by the server):**
- An answer saved more than 5 seconds (the grace period) after `expires_at` is rejected with **409**.
- The attempt is then submitted, with `timed_out: true` and `submitted_at = expires_at`. Opening (GET) or submitting an expired attempt does the same.
- `server_now` in the attempt lets the client run its countdown on the server's clock.

**Nothing about correctness is sent before submission:**
- While an attempt is `in_progress`, the response has no `is_correct`, no correct option ids, and no expected answer, explanation or references. A feature test enforces this.
- Those fields arrive in `result` once the attempt is submitted.

## Shapes

**Quiz** (saved definition):
```json
{ "id": 3, "title": "Weekly Laravel check", "scope": { "type": "learning_path", "id": 1, "title": "Laravel Fundamentals" },
  "mode": "assessment", "question_count": 10, "time_limit_seconds": 600,
  "difficulty_min": 2, "difficulty_max": 4, "types": ["single_choice"], "attempts_count": 4,
  "created_at": "…", "updated_at": "…" }
```
`scope.title` is `null` when the topic, module or path was deleted. `types: null` means all formats.

**QuizAttempt** (history item):
```json
{ "id": 7, "quiz_id": 3, "title": "Weekly Laravel check", "scope": { "type": "learning_path", "id": 1, "title": "Laravel Fundamentals" },
  "mode": "assessment", "status": "graded", "timed_out": false,
  "started_at": "…", "expires_at": "…", "submitted_at": "…",
  "question_count": 10, "correct_count": 7, "score": 7.5, "max_score": 10, "percentage": 75 }
```
`title` is kept on the attempt ("Quick quiz" by default), so the history doesn't change when the quiz is renamed or deleted.

**QuizAttemptDetail** = QuizAttempt + `server_now`, `answered_count`, `questions[]`:
```json
{ "position": 0,
  "question": { "id": 11, "type": "single_choice", "category": "concept", "difficulty": 2, "stem": "…",
                "code_language": null, "starter_code": null,
                "options": [{ "id": 101, "body": "`with()`" }] },
  "answer": { "selected_option_ids": [101], "answer_text": null, "answered_at": "…" },
  "result": null }
```
After submission:
- Each option also has `explanation`.
- `result` = `{ is_correct, score (0–1 or null while waiting for a grade), graded_by (auto|self|ai|null), ai_feedback (Markdown or null), correct_option_ids, expected_answer, explanation, references }`.
- `ai_feedback` is set by AI grading and kept when the user then self-grades (so `graded_by: "self"` may come with feedback). Render it sanitized.

## Endpoints
| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/quizzes` | – | 200 `{ data: Quiz[] }` | Own saved quizzes, newest first (not paginated) |
| POST | `/quizzes` | `title`* (≤ 150) + the settings below | 201 Quiz | 422 on `scope_id` if the scope doesn't exist or isn't visible |
| GET | `/quizzes/{id}` | – | 200 Quiz | |
| PATCH | `/quizzes/{id}` | all fields, as for POST | 200 Quiz | |
| DELETE | `/quizzes/{id}` | – | 204 | Soft delete; its attempts stay in the history |
| POST | `/quiz-attempts` | `{ quiz_id }`, or a quick quiz: `title` (optional) + the settings below | 201 QuizAttemptDetail | 422 on `scope_id` if the scope is invalid or has no matching approved questions; on `quiz_id` if it isn't yours |
| GET | `/quiz-attempts` | `filter[status]`, `filter[quiz_id]`, `sort=started_at\|submitted_at` (default `-started_at`), `per_page` 1–100 | 200 paginated QuizAttempt | History |
| GET | `/quiz-attempts/{id}` | – | 200 QuizAttemptDetail | Submits the attempt first if its time is up |
| PUT | `/quiz-attempts/{id}/answers/{question}` | `selected_option_ids[]` (choice) or `answer_text` (≤ 100 000, written) | 200 `{ data: { question_id, selected_option_ids, answer_text, answered_at } }` | **409** once submitted or after the time limit; 404 if the question isn't in the attempt; 422 for options of another question or more than one option on single choice / true-false. An empty answer clears it |
| POST | `/quiz-attempts/{id}/submit` | – | 200 QuizAttemptDetail | 409 if already submitted |
| POST | `/quiz-attempts/{id}/answers/{question}/self-grade` | `score`* (`0`, `0.5` or `1`) | 200 QuizAttemptDetail | Only after submission, only for answered written questions (else 409); can be changed later, and overrides an AI grade |
| POST | `/quiz-attempts/{id}/ai-grade` | – | **202** AiGeneration (`kind: "evaluation"`, `subject_type: "quiz_attempt"`, `subject_id`: the attempt id) | Phase 7, see [ai.md](ai.md). Queues grading of all answered written answers without a score. **409** while in progress ("Submit the quiz before grading your answers."), when none are waiting ("No written answers are waiting for a grade.") or while a grading of this attempt is queued/running ("These answers are already being graded."). AI limits apply (429/503). Poll `GET /ai/generations/{id}`; on `succeeded` refetch the attempt. On `failed` nothing was graded |

**Settings** (saved quizzes and quick quizzes):

| Field | Rule |
|---|---|
| `scope_type`* | `topic`, `module`, `learning_path`, or `weekly_plan` (a weekend plan's topics with their subtopics, see [weekend.md](weekend.md)) |
| `scope_id`* | id of a topic, module or path the user can see |
| `mode`* | `practice` or `assessment` |
| `question_count`* | 1–50 (fewer if the scope has fewer matching questions) |
| `time_limit_seconds` | 60–14 400; assessment only |
| `difficulty_min`, `difficulty_max` | 1–5; max ≥ min |
| `types[]` | question types; empty or null = all |

`*` = required. Errors follow [README.md](README.md): 401, 404 (not yours), 409 (attempt closed), 422 (`errors` per field), 400 (unknown filter/sort).

## Not yet
- "Add wrong answers to revision" in the results UI. The API exists since Phase 4: `POST /revision/enroll { question_ids }` ([revision.md](revision.md)).
- Hand-picked (fixed) quizzes and mixed scopes across paths: future.
