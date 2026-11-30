# API contract – Revision engine (Phase 4)

Backend: `App\Http\Controllers\Api\V1\Revision\*` (`FlashcardController`, `EnrollmentController`, `RevisionController`, `ScheduleController`, `RevisionLogController`), `App\Services\Revision\*` (`FsrsScheduler`, `ReviewService`, `ReviewQueueService`, `FlashcardService`), Resources in `App\Http\Resources\V1\Revision\*`, scheduler parameters in `config/fsrs.php`.
Frontend: `frontend/src/features/revision` (`types.ts`, `schemas.ts`, `api/revision.ts`).
All endpoints are under `/api/v1` and need `auth:sanctum`.

## Concepts
- **Flashcard**: content (front, back, optional hint), optionally filed under a topic and/or made from a note. Own cards are editable. System cards (`user_id` null) are read-only.
- **Schedule**: one user's memory state for one item. An item is a flashcard **or** a question, never both. Schedules are private, and progress never lives on the content tables.
- **Log**: one review, append-only.
- **Enrolling** an item creates its schedule in state `new`, due now. This is idempotent.
  - Creating a flashcard enrolls it for its author.
  - Questions are enrolled explicitly, one at a time or in bulk (e.g. a quiz's wrong answers).
  - System cards can be enrolled with `POST /revision/enroll`.
- **Deleted items drop out.** When a card or question is soft-deleted, or its topic is deleted, its schedules disappear from the queue, the schedule list, the counts and the forecast. Reviewing them returns 404. The same applies to questions that are no longer `approved` (e.g. archived). The schedules themselves are kept, so restoring the item brings them back.

### Access rules
| Content | Read | Write |
|---|---|---|
| Own flashcards | ✓ | ✓ |
| System flashcards (`is_system: true`) | ✓ | 403 |
| Another user's flashcard | 404 | 404 |
| Own schedules and logs | ✓ | ✓ |
| Another user's schedule | 404 | 404 |
| `topic_id` on a card | – | any topic you can read (own or system); otherwise 422 on `topic_id` |

### Enums
| Field | Values | JSON type |
|---|---|---|
| `state` | `new`, `learning`, `review`, `relearning` | string |
| `rating` | `1` Again, `2` Hard, `3` Good, `4` Easy | **number** |
| `risk` | `low` (forgetting risk < 0.1), `medium` (< 0.3), `high` (≥ 0.3) | string or `null` |
| `item_type` | `flashcard`, `question` | string |
| `source` (flashcard) | `manual`, `ai`, `seed` | string |
| `source` (log) | `review`, `quiz` (`quiz` is reserved for later) | string |

### Scheduling (FSRS-5 inspired)
- **New and relearning items** go through short **learning steps**: 1 min, then 10 min.
  - Again goes back to step 1.
  - Hard repeats the current step.
  - Good moves to the next step, and graduates after the last one.
  - Easy graduates at once.
- **Graduated items** (`review`) get day intervals from the user's `desired_retention`:
  - The interval is `I = (S / F) · (r^(1/C) − 1)` with `C = −0.5`, `F = 19/81`. At `r = 0.9` the interval equals the stability.
  - It is clamped to 1–36 500 days and fuzzed by ±5%.
  - In review, the intervals always increase: Again < Hard < Good < Easy.
  - Again in review is a **lapse**: `lapses + 1`, and the item goes to `relearning`.
- **Fuzz is deterministic** for a given schedule and rep count. The `projections` shown in the queue are exactly what the review will schedule.
- **`retrievability`** is `R(now) = (1 + F · elapsed_days / S)^C`. **`forgetting_risk`** is `1 − R`. Both are `null` for `new` items.
- **Choice questions** (`single_choice`, `multi_choice`, `true_false`) are auto-checked when an `answer` is sent.
  - A wrong answer **forces rating 1 (Again)**, whatever rating was submitted.
  - For a right answer the submitted rating is kept. The UI should offer Hard / Good / Easy.

## Shapes

**Flashcard**
```json
{ "id": 12, "topic_id": 100, "topic": { "id": 100, "title": "Eager loading" }, "note_id": 7,
  "front": "What does `with()` do?", "back": "Eager-loads a relation in one extra query.", "hint": "N+1",
  "source": "manual", "is_system": false, "can_edit": true,
  "schedule": { "id": 40, "state": "new", "due_at": "2026-11-30T20:00:00Z", "is_suspended": false },
  "created_at": "2026-11-30T20:00:00Z", "updated_at": "2026-11-30T20:00:00Z" }
```
- `topic_id`, `topic`, `note_id` and `hint` may be `null`. `topic` is `null` when the card is unfiled.
- `schedule` is **the current user's** schedule for the card, or `null` if the card isn't in their revision (e.g. a system card they haven't enrolled).
- `front`, `back` and `hint` are Markdown; render them sanitized.

**Schedule**
```json
{ "id": 40, "item_type": "flashcard", "flashcard_id": 12, "question_id": null, "topic_id": 100,
  "state": "review", "step": 0, "stability": 32.954264, "difficulty": 4.991833,
  "due_at": "2026-12-30T20:00:00Z", "last_reviewed_at": "2026-11-27T20:00:00Z",
  "reps": 4, "lapses": 0, "is_suspended": false,
  "retrievability": 0.9895, "forgetting_risk": 0.0105, "risk": "low",
  "item": { "id": 12, "text": "What does `with()` do?", "question_type": null },
  "topic": { "id": 100, "title": "Eager loading" },
  "created_at": "2026-11-20T09:00:00Z" }
```
- Exactly one of `flashcard_id` and `question_id` is set, matching `item_type`.
- `step` is the 0-based learning step. It is only meaningful in `learning` or `relearning`, and is 0 otherwise.
- These fields are `null` for a `new` item: `stability` (days), `difficulty` (1–10), `last_reviewed_at`, `retrievability`, `forgetting_risk` and `risk`. `retrievability` and `forgetting_risk` are rounded to 4 decimals.
- `item` and `topic` are **optional**. They are present on `GET /revision/schedules` and inside queue items, and absent from the enrol and review responses and from `PATCH`.
  - `item.text` is the card front or the question stem, truncated to 200 characters. `item.question_type` is the question's `type`, or `null` for a card.
  - `topic` is `{ id, title }` or `null`.

**QueueItem**
```json
{ "schedule": { "…": "Schedule (with item and topic)" },
  "topic": { "id": 100, "title": "Eager loading" },
  "flashcard": { "id": 12, "front": "…", "back": "…", "hint": null, "note_id": null },
  "question": null,
  "projections": [
    { "rating": 1, "state": "relearning", "interval_seconds": 60, "due_at": "2026-11-30T20:01:00Z" },
    { "rating": 2, "state": "review", "interval_seconds": 1296000, "due_at": "2026-12-15T20:00:00Z" },
    { "rating": 3, "state": "review", "interval_seconds": 2851200, "due_at": "2027-01-02T20:00:00Z" },
    { "rating": 4, "state": "review", "interval_seconds": 6825600, "due_at": "2027-02-17T20:00:00Z" }
  ] }
```
- `projections` always has 4 entries, for ratings 1–4 in order. Format `interval_seconds` for the buttons, e.g. "Again 1m · Hard 15d · Good 33d · Easy 79d".
- **Flashcards:** `flashcard` is set and `question` is `null`. `back` is included; the client reveals it.
- **Questions:** `question` is set and `flashcard` is `null`:
  ```json
  { "id": 5, "type": "single_choice", "category": "concept", "difficulty": 2, "stem": "…",
    "code_language": null, "starter_code": null,
    "options": [{ "id": 101, "body": "`with()`" }],
    "expected_answer": null, "explanation": null }
  ```
  - **Choice questions:** `options` have only `id` and `body`. There is no `is_correct`, no correct ids, and `expected_answer` and `explanation` are always `null`. The answer is revealed by the review response. A feature test enforces this.
  - **Open questions** (`short_answer`, `long_answer`, `coding`): `options` is `[]`. `expected_answer` and `explanation` are included, because the user rates themselves against the model answer (it is the "back" of the card).

**ReviewOutcome** (response of `POST /revision/reviews`)
```json
{ "schedule": { "…": "Schedule, updated (next due_at)" },
  "rating": 1, "submitted_rating": 4, "forced_again": true,
  "result": {
    "is_correct": false,
    "correct_option_ids": [101],
    "options": [{ "id": 101, "body": "…", "is_correct": true, "explanation": "…" }],
    "expected_answer": null, "explanation": "…",
    "references": [{ "title": "Docs", "url": "https://…" }] } }
```
- `rating` is the rating that was applied. `forced_again` is `rating !== submitted_rating`.
- `result` is `null` for flashcards. For questions:
  - `is_correct` is `null` when nothing was auto-checked: an open question, or no `answer` sent.
  - For open questions, `correct_option_ids` and `options` are `[]`.

**Log**
```json
{ "id": 9, "schedule_id": 40, "item_type": "question",
  "item": { "id": 5, "text": "Which method eager-loads…", "is_deleted": false }, "topic_id": 100,
  "rating": 3, "source": "review", "state_before": "new",
  "stability_before": null, "stability_after": 3.173, "difficulty_before": null, "difficulty_after": 5.282434,
  "retrievability": null, "elapsed_days": 0, "scheduled_days": 0.006944, "duration_ms": 4200,
  "reviewed_at": "2026-11-30T20:00:00Z" }
```
- These are `null` when `state_before` is `new`: `stability_before`, `difficulty_before` and `retrievability` (R at review time).
- `elapsed_days` and `scheduled_days` are fractional days: 10 min is `0.006944`.
- `item.is_deleted` is `true` when the card or question has since been deleted. The history still shows it.

## Endpoints

### Flashcards
| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/flashcards` | `filter[topic_id]`, `filter[note_id]`, `filter[q]` (substring of front or back); `sort=created_at\|updated_at` (default `-created_at`); `per_page` 1–100 (default 20) | 200 paginated Flashcard | Own + system cards. Cards on a deleted topic are hidden. Unknown filter/sort → 400 |
| POST | `/flashcards` | `front`* (≤ 10 000), `back`* (≤ 10 000), `hint` (≤ 255), `topic_id` (nullable) | 201 Flashcard | Card and schedule (state `new`, due now) are created in one transaction. `schedule` is set in the response |
| GET | `/flashcards/{id}` | – | 200 Flashcard | |
| PATCH | `/flashcards/{id}` | any POST field | 200 Flashcard | 403 system card. Changing `topic_id` moves the card's schedules to the new topic |
| DELETE | `/flashcards/{id}` | – | 204 | Soft delete. 403 system card |
| POST | `/notes/{note}/flashcards` | `cards`* (1–50) of `{ front*, back*, hint }` | 201 `{ data: Flashcard[] }` | Own notes only (404 otherwise). Cards get `note_id` and the note's `topic_id` (`null` if the note is unfiled or its topic was deleted) and are enrolled. Errors are keyed `cards`, `cards.N.front`, … |

### Enrolling
| Method | Path | Body | Success | Notes |
|---|---|---|---|---|
| POST | `/questions/{question}/revision` | – | **201** Schedule (added) or **200** Schedule (already enrolled) | Own or system question. 404 for another user's. 422 on `question` if the question isn't `approved` or its topic was deleted |
| POST | `/revision/enroll` | `question_ids` (≤ 100, distinct) and/or `flashcard_ids` (≤ 100, distinct); at least one is required | 200 `{ data: { enrolled: int, already_enrolled: int } }` | All ids must be visible (questions must also be `approved`), else 422 on `question_ids` / `flashcard_ids` and nothing is enrolled. Use it for "add wrong answers to revision" after a quiz |

### Review session
| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/revision/queue` | `limit` 1–100 (default 50); `topic_id` (includes its subtopics) **or** `learning_path_id` | 200 `{ data: QueueItem[], meta: { counts: { due, new, total }, next_due_at, server_now } }` | 422 on `topic_id` / `learning_path_id` when not visible, or when both are sent |
| POST | `/revision/reviews` | `schedule_id`*, `rating`* (1–4), `duration_ms`* (0–86 400 000), `answer` (option ids, ≤ 10; choice questions only) | 200 `{ data: ReviewOutcome }` | **404**: another user's schedule, or one whose item is deleted. **409**: suspended schedule. **422** on `answer`: sent for a flashcard or an open question, or it contains options of another question |
| GET | `/revision/summary` | – | 200 `{ data: { due_now: int, new_available: int } }` | For the sidebar badge (2 queries). Same numbers as the queue's `counts.due` / `counts.new` without a scope |
| GET | `/revision/forecast` | – | 200 `{ data: [{ date: "YYYY-MM-DD", due: int }] × 30, meta: { timezone } }` | Next 30 local days, starting today. Overdue items count on day 0. Counts `learning`, `review` and `relearning` items; `new` items are not forecast (they come in through the daily new limit). Suspended items are excluded |

**How the queue is built.** "Today" is the user's local day in `users.timezone`. Order:
1. **Learning steps:** due `learning` and `relearning` items, oldest due first. They are time-sensitive and don't count against any limit.
2. **Due reviews** (`review` state): up to `daily_review_limit` minus the reviews logged today with `state_before = review`.
3. **New items:** up to `daily_new_limit` minus the new items introduced today (logs today with `state_before = new`), in enrolment order.

- Groups 2 and 3 are **interleaved round-robin across topics**. Topics are taken in the order of their most overdue item; within a topic, reviews come before new items.
- The list is cut at `limit`.
- `counts.due` = due learning-step items + due reviews within the limit. `counts.new` = new items available within the limit. `counts.total = due + new`. Counts cover everything due, not only the returned page.
- `next_due_at` is the earliest due date in the future of a non-new item in the same scope, or `null`. A learning step is usually minutes away; the session can wait for it and refetch.
- **Refetch the queue** after the returned items are done. Items that come due during the session (learning steps) appear in the next fetch.

### Schedules and history
| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/revision/schedules` | `filter[state]` (one or a comma list of states), `filter[risk]` (`low`, `medium`, `high`, or a comma list), `filter[type]` (`flashcard`\|`question`), `filter[topic_id]`, `filter[is_suspended]` (`true`\|`false`); `sort=due_at|last_reviewed_at`, prefix `-` for descending (default `due_at`)\|last_reviewed_at` (default `due_at`); `per_page` 1–100 (default 20) | 200 paginated Schedule (with `item` and `topic`) | Own schedules of items that still exist. An invalid `state`, `risk` or `type` value → 422 on `filter.state` / `filter.risk` / `filter.type`. Unknown filter/sort → 400 |
| PATCH | `/revision/schedules/{id}` | `is_suspended` (bool) and/or `reset` (bool); at least one | 200 Schedule | `reset: true` sets the state to `new`: `step`, `reps` and `lapses` become 0; `stability`, `difficulty` and `last_reviewed_at` become `null`; it is due now. The logs are kept |
| DELETE | `/revision/schedules/{id}` | – | 204 | Removes the item from revision. Its logs are deleted too; the card or question stays |
| GET | `/revision/logs` | `filter[from]`, `filter[to]` (`YYYY-MM-DD`, local days in `users.timezone`, both inclusive), `filter[topic_id]`; `sort=reviewed_at` (default `-reviewed_at`); `per_page` 1–100 | 200 paginated Log | Logs of deleted items are kept (`item.is_deleted`). A badly formatted date → 422 on `filter.from` / `filter.to` |

**Risk filter.** Forgetting risk falls into buckets at R = 0.9 and R = 0.7. With `R(t, S) = r ⇔ t = S · (r⁻² − 1)/F`, each bucket is a range of `elapsed_days / stability`:

| Bucket | Range of `elapsed_days / stability` |
|---|---|
| `low` | < 1 |
| `medium` | 1 to < 4.437 |
| `high` | ≥ 4.437 |

The filter runs in SQL on all rows, not on a page. `new` items have no risk and never match.

`*` = required. Errors follow [README.md](README.md): 401, 403 (system card), 404 (not yours / item deleted), 409 (suspended), 422 (`errors` per field), 400 (unknown filter/sort).

## Related changes
- `GET /topics/{id}` now includes `flashcards_count`: own and system cards on the topic, not deleted.
- Deleting a topic, module or learning path also soft-deletes your flashcards on it, as it does for questions.
- Changing a question's `topic_id` moves its schedules to the new topic.

## Not yet
- **`study_days` writes are deferred to Phase 6.** In Phase 6, a review will also upsert the user's `study_days` row (reviews and new items) in the same transaction.
- Quiz answers feeding the scheduler (`source: quiz`), per-user FSRS parameter optimisation, tags on flashcards, and AI-generated cards (Phase 7) are not built yet.
