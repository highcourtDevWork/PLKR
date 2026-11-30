# API contract – Question bank (Phase 3)

Backend: `App\Http\Controllers\Api\V1\Questions\QuestionController`, `App\Http\Requests\V1\Questions\QuestionRequest`, `App\Http\Resources\V1\Questions\QuestionResource`, `App\Services\Questions\QuestionService`.
Frontend: `frontend/src/features/questions` (`types.ts`, `schemas.ts`, `api/questions.ts`).
All endpoints are under `/api/v1` and need `auth:sanctum`.

## Access rules
| Content | Read | Write |
|---|---|---|
| Own questions | ✓ | ✓ |
| System bank (`is_system: true`, seeded) | ✓ | 403 |
| Another user's question | 404 | 404 |
| `topic_id` | – | any topic you can read (own or system); otherwise 422 on `topic_id` |
| `tag_ids` | – | your own tags only; otherwise 422 on `tag_ids.N` |

Questions on a deleted topic are hidden from lists. Deleting one of your topics, modules or paths soft-deletes your questions on it.

## Shape

**Question**:
```json
{ "id": 5, "topic_id": 100, "topic": { "id": 100, "title": "Eager loading and N+1" },
  "learning_path": { "id": 1, "title": "Laravel Fundamentals" },
  "type": "single_choice", "category": "concept", "difficulty": 2,
  "stem": "Which method **eager-loads** a relationship?",
  "expected_answer": null, "explanation": "…",
  "references": [{ "title": "Eager Loading", "url": "https://laravel.com/docs/…" }],
  "code_language": null, "starter_code": null,
  "status": "approved", "source": "seed", "ai_generation_id": null, "is_system": true, "can_edit": false,
  "options": [{ "id": 1, "body": "`with()`", "is_correct": true, "explanation": null, "position": 0 }],
  "tags": [{ "id": 3, "name": "Eloquent", "slug": "eloquent" }],
  "created_at": "…", "`include=options` (adds each question's `options`, with `is_correct`, for the review screen); `sort=created_at|updated_at|difficulty` (default `-created_at`); `per_page` 1–100 (default 20) | 200 paginated Question | Own + system. Archived": "…" }
```
- `options` (with `is_correct`) comes on show, store and update. Lists have `options_count` instead. This resource is for the bank only; quizzes never send `is_correct` before an attempt is submitted (Phase 5).
- `type` (answer format) = `single_choice|multi_choice|true_false|short_answer|long_answer|coding`.
- `category` (what it tests) = `concept|practical|scenario|debugging|architecture|interview|problem_solving|communication`.
- `difficulty` = 1–5. `stem`, `expected_answer`, `explanation` and option bodies are Markdown; render them sanitized.
- `status` = `draft|approved|archived` (users can set these with PATCH), plus `pending_review|rejected` for AI-generated questions. **Only `approved` questions are used in quizzes and can be added to revision.** AI questions arrive as `pending_review`; approve or reject them with `POST /questions/review` (or approve one with `PATCH {status: "approved"}`).
- `source` = `manual|ai|seed`, read-only. `ai_generation_id` is the generation that wrote an AI question (null otherwise), read-only.
- `code_language` and `starter_code` are kept only for `coding`; they are cleared for every other type.

## Option rules (checked on the server and mirrored in the Zod schema)
| Type | Options |
|---|---|
| `single_choice` | 2–10, exactly 1 correct |
| `multi_choice` | 2–10, at least 1 correct |
| `true_false` | exactly 2, exactly 1 correct |
| `short_answer`, `long_answer`, `coding` | none |

All errors are reported on the `options` key. On PATCH, the rules apply to the type the question will have:
- If `options` is sent, it replaces the whole set.
- If it isn't sent, a choice question keeps its stored options, and those are checked against the new type. For example, multi → single with 2 correct options is a 422.
- A question that becomes open loses its options.

## Endpoints
| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/questions` | `filter[topic_id]`, `filter[module_id]`, `filter[learning_path_id]`, `filter[type]`, `filter[category]`, `filter[difficulty]` (one value or a comma list, e.g. `3,4`), `filter[status]`, `filter[source]`, `filter[ai_generation_id]`, `filter[owner]` (`mine`\|`system`), `filter[tag_id]`, `filter[q]` (full-text on the stem); `include=options` (adds each question's `options`, with `is_correct`, for the review screen); `sort=created_at|updated_at|difficulty` (default `-created_at`); `per_page` 1–100 (default 20) | 200 paginated Question | Own + system. Archived\|updated_at\|difficulty` (default `-created_at`); `per_page` 1–100 (default 20) | 200 paginated Question | Own + system. Archived and rejected questions are left out unless `filter[status]` is given. The AI review queue is `filter[status]=pending_review` (optionally `&filter[ai_generation_id]=41`). Unknown filter/sort → 400 |
| POST | `/questions` | `topic_id`*, `type`*, `category`*, `difficulty`*, `stem`* (≤ 10 000), `expected_answer`, `explanation`, `references[]` (≤ 10, `{title, url}` with http(s) URLs), `code_language`, `starter_code`, `status` (default `approved`), `options[]` (`{body, is_correct, explanation}`), `tag_ids[]` | 201 Question | Question, options and tags are written in one transaction |
| GET | `/questions/{id}` | – | 200 Question | |
| PATCH | `/questions/{id}` | any of the POST fields | 200 Question | See the option rules above; `tag_ids` replaces the set |
| DELETE | `/questions/{id}` | – | 204 | Soft delete |
| POST | `/questions/review` | `approve[]` and/or `reject[]` (question ids, ≤ 100 each, at least one list non-empty) | 200 `{ data: { approved: number[], rejected: number[] } }` | Phase 7. Every id must be **your own** question with status `pending_review`, else 422 on `approve.N` / `reject.N` ("This question is not waiting for review."). An id in both lists → 422 on `reject`. One transaction. Approved → `approved` (enters quizzes and revision); rejected → `rejected` (hidden from the default list, kept for reference) |

`GET /search` now also returns `questions: [{ id, type, difficulty, excerpt }]` (own and system, not archived; see [notes.md](notes.md#search)). `GET /topics/{id}` includes `questions_count` (own + system, not archived).

`POST /questions/{id}/revision` (add to spaced repetition) and the bulk `POST /revision/enroll` are documented in [revision.md](revision.md) (Phase 4).

`*` = required. Errors follow [README.md](README.md): 401, 403 (system bank), 404 (not visible), 422 (`errors` per field), 400 (unknown filter/sort).

AI generation of questions (`POST /ai/generations` with `kind: "questions"`) is documented in [ai.md](ai.md). There is no separate review-queue endpoint: use `GET /questions?filter[status]=pending_review`.
