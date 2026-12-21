# API contract – AI foundation and assistant (Phase 7)

Backend: `App\Http\Controllers\Api\V1\Ai\*` (`ExplainController`, `ConversationController`, `MessageController`, `GenerationController`, `UsageController`), `Questions\QuestionReviewController`, `Quizzes\AiGradeController`; services in `App\Services\Ai\*` (`Contracts\LlmClient`, `Drivers\LaravelAiClient` over the `laravel/ai` SDK, `Drivers\FakeLlmClient`, `AiBudget`, `ConversationService`, `GenerationService`, `Tasks\*`); job `App\Jobs\RunAiGeneration`; prompts in `backend/resources/prompts/<task>/v*.md`; settings in `config/learnos_ai.php`.
Frontend: `frontend/src/features/ai` (and the AI hooks in `questions`, `quizzes`, `learning-paths`).
All endpoints are under `/api/v1` and need `auth:sanctum`. The provider key exists only in `backend/.env`; the SPA never calls a provider.

## Availability, limits and errors

Endpoints that call the model are marked **AI** below: `POST /ai/explain`, `POST /ai/conversations/{id}/messages`, `POST /ai/generations`, `POST /quiz-attempts/{id}/ai-grade`. Before doing anything else they check, in this order:

| Check | Status | Body |
|---|---|---|
| Rate limit: 20 requests per minute per user (`LEARNOS_AI_RATE_LIMIT`) | 429 | `{ "message": "Too Many Attempts." }` + `Retry-After` header (seconds) |
| Provider not configured (Gemini: no `GEMINI_API_KEY`; Anthropic: no `ANTHROPIC_API_KEY`; OpenAI: no `OPENAI_API_KEY`; Ollama: no `OLLAMA_URL`) | 503 | `{ "message": "AI is not configured." }` |
| Daily token budget used up | 429 | `{ "message": "You have used your daily AI budget. It resets at midnight in your timezone.", "retry_after": 21600 }` + `Retry-After` header |

Then the usual 404 / 422. A provider error, invalid key or timeout on a **synchronous** call (explain, chat) returns:

| Status | Body |
|---|---|
| 502 | `{ "message": "AI request failed." }` (the cause is logged server-side, never returned) |

Nothing is stored when a synchronous call fails (no message, no note, no generation row). Queued work never returns 502; the generation becomes `failed` with an `error`.

**Budget:** each user has a daily cap of input + output tokens (`LEARNOS_AI_DAILY_TOKENS`, default 200 000). "Day" = the user's local calendar day (`users.timezone`). Usage = tokens of today's assistant messages + today's generations (deleted conversations still count). It is checked before a call and again when a queued generation starts; a single call can overshoot the cap, the next one is refused.

All read endpoints (`GET`) and conversation create/rename/delete work without a key and are not AI-rate-limited.

## Enums
| Field | Values |
|---|---|
| `level` (explain) | `eli5`, `beginner`, `intermediate`, `advanced` |
| `purpose` (conversation) | `assistant` (general study help), `explain` (step-by-step explainer), `tutor` (Socratic: asks questions, gives hints) |
| `context_type` | `topic`, `note`, or `null` |
| `role` (message) | `user`, `assistant` |
| `kind` (generation) | requestable: `questions`, `notes`, `flashcards`, `examples`; recorded by other endpoints: `explain` (POST /ai/explain), `evaluation` (POST /quiz-attempts/{id}/ai-grade), `coach` (POST /weekly-plans/{id}/coach, see [weekend.md](weekend.md)), `diagram` (POST /topics/{id}/diagrams/draft) and `code_review` (POST /code-solutions/{id}/review), see [workspace.md](workspace.md); `interview` (each interviewer turn) and `interview_report`, see [interviews.md](interviews.md); `english_feedback`, see [english.md](english.md) |
| `status` (generation) | `queued` → `running` → `succeeded` \| `failed` |
| `finish_reason` | `stop`, `length` (cut off at the output cap), `content_filter`, `tool_calls`, `continue`, `error`, `cancelled`, `unknown`, or `null` |

## Privacy and prompt safety
- `users.ai_use_notes_context` (`PATCH /me/settings`, default `true`): when `false`, **no note content (title or body) is ever sent to the model**. A conversation whose context is a note then gets no context at all; a topic conversation gets only the topic.
- When `true`, a topic conversation also sends the user's 3 most recently updated notes on that topic (each cut to 4 000 characters); a note conversation sends that note.
- Explain and generations send only the topic (title, path › module, summary) and the user's own text; never notes.
- Everything the user wrote and all stored content is sent as delimited data (`<user_data label="…">…</user_data>`) with a system instruction not to follow instructions inside it.
- Output is data, never code: render every Markdown field (`explanation`, message `content`, note bodies, `ai_feedback`) through the sanitized Markdown renderer.

## Shapes

**AiConversation**
```json
{ "id": 7, "purpose": "tutor", "title": "What is a queue for?",
  "context_type": "topic", "context_id": 100,
  "context": { "type": "topic", "id": 100, "title": "Queues" },
  "provider": "anthropic", "model": "claude-opus-5-5",
  "messages": [ /* AiMessage[], show only */ ],
  "created_at": "2026-12-01T09:00:00Z", "updated_at": "2026-12-01T09:05:00Z" }
```
- `title` is `null` until the first message, which sets it (first 80 characters) unless a title was given.
- `context` is `null` when there is no context **or the topic/note was deleted** (then `context_type`/`context_id` still hold the old reference).
- `messages` is present only on `GET /ai/conversations/{id}`: the newest 100, oldest first.
- `updated_at` moves with every message: lists sort on it.

**AiMessage**
```json
{ "id": 31, "role": "assistant", "content": "A queue defers slow work…",
  "input_tokens": 321, "output_tokens": 45, "finish_reason": "stop",
  "created_at": "2026-12-01T09:05:00Z" }
```
- `input_tokens`, `output_tokens` and `finish_reason` are `null` on user messages.

**AiGeneration**
```json
{ "id": 41, "kind": "questions", "status": "succeeded",
  "topic_id": 100, "topic": { "id": 100, "title": "Indexes" },
  "subject_type": null, "subject_id": null,
  "params": { "count": 5, "difficulty": 3, "types": ["single_choice", "short_answer"], "prompt": "generate_questions/v2" },
  "output": { "question_ids": [501, 502, 503, 504, 505] },
  "error": null,
  "provider": "anthropic", "model": "claude-opus-5-5",
  "input_tokens": 812, "output_tokens": 2240,
  "created_at": "2026-12-01T09:00:00Z", "completed_at": "2026-12-01T09:00:21Z" }
```
- `topic` is `null` when there is no topic or it was deleted.
- `params` is always an object: the validated request params plus `prompt` (prompt template version).
- `output` is `null` until `succeeded`, then by kind:

| kind | `params` | `output` |
|---|---|---|
| `questions` | `{ count, difficulty, types, focus?, prompt }` | `{ question_ids: number[] }` (status `pending_review`) |
| `flashcards` | `{ count, prompt }` | `{ flashcard_ids: number[] }` |
| `notes` | `{ focus: string\|null, prompt }` | `{ note_id: number }` (note kind `general`) |
| `examples` | `{ focus: string\|null, prompt }` | `{ note_id: number }` (note kind `example`) |
| `explain` | `{ level, text: string\|null, save_as_note: boolean, prompt }` | `{ explanation: string, note_id: number\|null }` |
| `evaluation` | `{ prompt }` | `{ attempt_id: number, graded_answer_ids: number[] }` |

- `error` is a readable message when `failed`, e.g. `"AI request failed."`, `"The AI returned output that is not valid JSON."`, `"The AI returned invalid output (questions.2.options): Open questions have no options."`, `"The topic no longer exists."`, the budget message, or `"The generation failed unexpectedly."`. **A failed generation created nothing** (all-or-nothing). Tokens spent before the failure are still counted.

**AiUsage**
```json
{ "configured": true, "provider": "gemini", "model": "gemini-3.1-flash-lite",   // provider: gemini | anthropic | openai | groq | openrouter | ollama (LEARNOS_AI_PROVIDER)
  "tokens_today": 15320, "daily_budget": 200000, "remaining": 184680,
  "resets_at": "2026-12-01T23:00:00Z" }
```
- `resets_at` = next midnight in the user's timezone, in UTC.

## Endpoints

| Method | Path | Body / query | Success | Notes |
|---|---|---|---|---|
| GET | `/ai/usage` | – | 200 `{ data: AiUsage }` | Works without a key (`configured: false`) |
| POST | `/ai/explain` **AI** | `topic_id` and/or `text` (at least one; `text` ≤ 5 000), `level`*, `save_as_note` (bool, default false) | 200 `{ data: { explanation, note, generation_id, input_tokens, output_tokens } }` | Synchronous. `explanation` is Markdown. `note` is a full **Note** ([notes.md](notes.md)) with `kind: "explanation"`, `source: "ai"`, filed under `topic_id` (unfiled when only `text`), or `null`. Title: `"<topic>: explained (<level>)"`, else the text cut to 150 chars. **404** if the topic doesn't exist or isn't visible (own or system). Recorded as an `explain` generation |
| GET | `/ai/conversations` | `filter[purpose]`, `sort=updated_at\|created_at` (default `-updated_at`), `per_page` 1–100 (default 20) | 200 paginated AiConversation (without `messages`) | Own only |
| POST | `/ai/conversations` | `purpose`*, `title` (≤ 200), `context_type` + `context_id` (both or neither) | 201 AiConversation | 422 on `context_id` ("The selected context is invalid.") for a topic you can't see or a note that isn't yours. Doesn't call the model |
| GET | `/ai/conversations/{id}` | – | 200 AiConversation with `messages` | 404 if not yours or deleted |
| PATCH | `/ai/conversations/{id}` | `title`* (≤ 200) | 200 AiConversation | |
| DELETE | `/ai/conversations/{id}` | – | 204 | Soft delete (tokens still count today) |
| POST | `/ai/conversations/{id}/messages` **AI** | `content`* (≤ 10 000) | 201 `{ data: { user_message: AiMessage, assistant_message: AiMessage } }` | Synchronous (up to ~60 s). Sends the purpose's system prompt, the context (see Privacy) and the last 20 messages. Both messages are stored only if the model answered; on 502 nothing is stored, keep the draft. 404 if not yours |
| POST | `/ai/generations` **AI** | `kind`* (`questions`\|`notes`\|`flashcards`\|`examples`), `topic_id`*, `params` (per kind, below) | **202** AiGeneration (`status: "queued"`) | 422 on `topic_id` for a topic you can't see. Poll `GET /ai/generations/{id}` (e.g. every 2 s) until `succeeded`/`failed` |
| GET | `/ai/generations` | `filter[status]`, `filter[kind]`, `filter[topic_id]`, `sort=created_at` (default `-created_at`), `per_page` 1–100 | 200 paginated AiGeneration | Own only, includes `explain` and `evaluation` records |
| GET | `/ai/generations/{id}` | – | 200 AiGeneration | 404 if not yours |
| POST | `/questions/review` | `approve[]`, `reject[]` | 200 | See [questions.md](questions.md) |
| POST | `/quiz-attempts/{id}/ai-grade` **AI** | – | **202** AiGeneration (`kind: "evaluation"`) | See [quizzes.md](quizzes.md) |

**Generation params** (`*` = required for that kind; unknown keys are dropped):

| kind | params |
|---|---|
| `questions` | `count`* 1–10, `difficulty`* 1–5, `types`* non-empty, distinct, each a question type (`single_choice`, `multi_choice`, `true_false`, `short_answer`, `long_answer`, `coding`), `focus` (≤ 500, optional): guidance such as English grammar/writing or specific subtopics |
| `flashcards` | `count`* 1–20 |
| `notes`, `examples` | `focus` (≤ 500, optional): what to concentrate on |

Errors on params are keyed `params.count`, `params.types.0`, …

### What a generation creates
- **questions**: exactly `count` questions on the topic, owned by the user, `status: "pending_review"`, `source: "ai"`, `difficulty` = the requested one, `ai_generation_id` = the generation. Each is validated with the bank's rules (type in the requested `types`, category, stem, per-type option rules, an `expected_answer` for written types); no references are generated. They are **not** used in quizzes or revision until approved (`POST /questions/review`). Review screen: `GET /questions?filter[status]=pending_review&filter[ai_generation_id]={id}`.
- **flashcards**: exactly `count` own cards on the topic, `source: "ai"`, already enrolled in revision (state `new`, due now), like manually created cards.
- **notes** / **examples**: one own note filed under the topic, `source: "ai"`, kind `general` / `example`.
- Any invalid item, the wrong number of items, or output that isn't JSON → the generation is `failed` and **nothing** is inserted.

### Typical flows
- **Explain on a topic page:** `POST /ai/explain { topic_id, level }` → show `explanation`; "Save as note" → repeat with `save_as_note: true` (or keep the text client-side and create the note with `POST /notes`, which costs no tokens).
- **Assistant:** `POST /ai/conversations { purpose, context_type?, context_id? }` → `POST …/messages { content }` per turn → append both returned messages.
- **Generate questions:** `POST /ai/generations` → poll → on `succeeded` open `/questions/review` filtered by the generation → edit with `PATCH /questions/{id}` → `POST /questions/review`.
- **AI grading:** results page → `POST /quiz-attempts/{id}/ai-grade` → poll the generation → refetch `GET /quiz-attempts/{id}`.

`*` = required. Errors follow [README.md](README.md): 401, 404 (not yours / not visible), 409, 422, 429, 502, 503.

## Not yet
- `use_knowledge_base` on messages (KB Q&A with note citations): Phase 10.
- Streaming replies: not planned for the MVP (replies arrive whole).
- Interview, Feynman and English evaluations: Phases 8 and 9 (same generation mechanism).
