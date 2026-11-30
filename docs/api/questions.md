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
  "status": "approved", "source": "seed", "is_system": true, "can_edit": false,
  "options": [{ "id": 1, "body": "`with()`", "is_correct": true, "explanation": null, "position": 0 }],
  "tags": [{ "id": 3, "name": "Eloquent", "slug": "eloquent" }],
  "created_at": "…", "updated_at": "…" }
```
- `options` (with `is_correct`) comes on show, store and update. Lists have `options_count` instead. This resource is for the bank only; quizzes never send `is_correct` before an attempt is submitted (Phase 5).
- `type` (answer format) = `single_choice|multi_choice|true_false|short_answer|long_answer|coding`.
- `category` (what it tests) = `concept|practical|scenario|debugging|architecture|interview|problem_solving|communication`.
- `difficulty` = 1–5. `stem`, `expected_answer`, `explanation` and option bodies are Markdown; render them sanitized.
- `status` = `draft|approved|archived` (users can set these), plus `pending_review|rejected` for AI questions (Phase 7). **Only `approved` questions are used in quizzes.**
- `source` = `manual|ai|seed`, read-only.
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
| GET | `/questions` | `filter[topic_id]`, `filter[module_id]`, `filter[learning_path_id]`, `filter[type]`, `filter[category]`, `filter[difficulty]` (one value or a comma list, e.g. `3,4`), `filter[status]`, `filter[source]`, `filter[owner]` (`mine`\|`system`), `filter[tag_id]`, `filter[q]` (full-text on the stem); `sort=created_at\|updated_at\|difficulty` (default `-created_at`); `per_page` 1–100 (default 20) | 200 paginated Question | Own + system. Archived questions are left out unless `filter[status]` is given. Unknown filter/sort → 400 |
| POST | `/questions` | `topic_id`*, `type`*, `category`*, `difficulty`*, `stem`* (≤ 10 000), `expected_answer`, `explanation`, `references[]` (≤ 10, `{title, url}` with http(s) URLs), `code_language`, `starter_code`, `status` (default `approved`), `options[]` (`{body, is_correct, explanation}`), `tag_ids[]` | 201 Question | Question, options and tags are written in one transaction |
| GET | `/questions/{id}` | – | 200 Question | |
| PATCH | `/questions/{id}` | any of the POST fields | 200 Question | See the option rules above; `tag_ids` replaces the set |
| DELETE | `/questions/{id}` | – | 204 | Soft delete |

`GET /search` now also returns `questions: [{ id, type, difficulty, excerpt }]` (own and system, not archived; see [notes.md](notes.md#search)). `GET /topics/{id}` includes `questions_count` (own + system, not archived).

`POST /questions/{id}/revision` (add to spaced repetition) and the bulk `POST /revision/enroll` are documented in [revision.md](revision.md) (Phase 4).

`*` = required. Errors follow [README.md](README.md): 401, 403 (system bank), 404 (not visible), 422 (`errors` per field), 400 (unknown filter/sort).

## Not yet
- `GET /questions/review-queue` and `POST /questions/review` (AI-generated questions): Phase 7.
