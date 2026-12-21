# API contract – English (Phase 9)

Backend: `App\Http\Controllers\Api\V1\English\*`, `App\Services\English\{VocabularyService, PracticeCoach}`, Resources in `App\Http\Resources\V1\English\*`.
Frontend: `frontend/src/features/english`.
All endpoints are under `/api/v1` and need `auth:sanctum`.

## How it works
- **Content is seeded and shared** (`EnglishContentSeeder`): 100 words, 35 practice prompts, and the read-only path "English for software developers" (17 grammar, communication and reading topics with 34 questions). The path uses the normal learning-path, question and quiz endpoints.
- **Daily words:** the first request of the user's local day introduces the next 5 words they have not met. Later requests that day return the same words. When the list runs out, the result is empty.
- **Learning a word** creates one flashcard and adds it to revision. Marking it `known` pauses the card, and `learning` resumes it. If the card was deleted, a new one is made.
- **Practice has two steps.** Saving a text never calls the AI, so nothing is lost when AI is off or fails. Feedback is a second request, given once per text and safe to retry after a failure.
- **Score:** the AI rates grammar, vocabulary, clarity and tone from 1 to 5. The server computes the score (0-100) as their average × 20.
- **Speech stays in the browser:** dictation uses the Web Speech API (Chrome and Edge send audio to their own service) and 🔊 uses `speechSynthesis`. The server only receives text. For dictated text, the AI ignores punctuation and spelling, and does not judge pronunciation.

The feedback call is rate-limited (`throttle:ai`), returns 503 without a provider key and 429 over the daily budget, and is recorded as an `ai_generations` row of kind `english_feedback`. The exercise and the text go to the model as `<user_data>`.

## Shapes

**VocabularyWord** (`status` is the user's own: `new`, `learning`, `known`, or null when not met yet)
```json
{ "id": 1, "word": "trade-off", "part_of_speech": "noun", "cefr_level": "B2", "domain": "it", "ipa": "/ˈtreɪd ɒf/",
  "definition": "A choice where …", "example": "Caching is a trade-off …", "status": "new" }
```
`domain`: `it`, `professional` or `interview`.

**PracticePrompt** (`body` is Markdown; `submissions_count`, the user's own, is only in the prompt list)
```json
{ "id": 7, "kind": "email", "title": "Ask for leave", "level": "beginner", "body": "Ask your manager …", "submissions_count": 0 }
```
`kind`: `sentence`, `paragraph`, `email`, `speaking` or `interview`.

**PracticeSubmission** (`prompt` is null for the user's own text; `score`, `feedback` and `evaluated_at` are null until there is feedback)
```json
{ "id": 30, "kind": "email", "prompt": { }, "response_text": "I want take leave …", "is_spoken": false, "score": 75,
  "feedback": {
    "ratings": { "grammar": 3, "vocabulary": 4, "clarity": 5, "tone": 3 },
    "summary": "…", "corrected_text": "…",
    "corrections": [{ "original": "I want take", "corrected": "I would like to take", "reason": "…" }],
    "strengths": ["…"], "improvements": ["…"] },
  "evaluated_at": "2026-12-21T10:00:05Z", "created_at": "2026-12-21T10:00:00Z" }
```

## Endpoints

| Method | Path | Body / query | Response |
|---|---|---|---|
| GET | `/english/daily-words` | | 200 `{ data: VocabularyWord[], meta: { date, remaining } }`; `remaining` = words not met yet |
| GET | `/vocabulary` | `filter[domain]`, `filter[status]` (also `unseen`), `filter[q]`, `page`, `per_page` | 200 paginated, A to Z |
| PATCH | `/vocabulary/{word}/status` | `{ status: "learning" \| "known" }` | 200 VocabularyWord |
| GET | `/practice-prompts` | `filter[kind]` | 200 `{ data: PracticePrompt[] }`, not paginated |
| GET | `/practice-submissions` | `page`, `per_page` | 200 paginated, newest first |
| POST | `/practice-submissions` | `{ practice_prompt_id?, kind?, response_text (10-3000), is_spoken? }` | 201 PracticeSubmission. The prompt decides the kind; without a prompt, `kind` is required |
| GET | `/practice-submissions/{id}` | | 200; another user's: 404 |
| POST | `/practice-submissions/{id}/feedback` | | **AI** 200; 409 when it already has feedback; 502 when the AI answer is invalid (nothing saved) |
