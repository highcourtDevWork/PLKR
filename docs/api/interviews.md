# API contract – Interview prep (Phase 8)

Backend: `App\Http\Controllers\Api\V1\Interviews\{InterviewProfileController, InterviewSessionController}`, `App\Services\Interviews\{InterviewConductor, InterviewContext, InterviewReportBuilder, InterviewSettings}`, Resources in `App\Http\Resources\V1\Interviews\*`.
Frontend: `frontend/src/features/interviews` (`types.ts`, `schemas.ts`, `api/interviews.ts`).
All endpoints are under `/api/v1` and need `auth:sanctum`. Profiles and sessions are private: another user's returns 404.

## How a mock interview works
1. **Setup:** a track, a level and settings. Optionally save it as a **profile**, with the date of a real interview.
   - Tracks: php, laravel, mysql, javascript, react, typescript, dsa, rest_api, system_design, architecture, devops, security, testing, problem_solving, communication, mixed.
   - Levels: junior, mid, senior.
   - Settings: `question_count` 1–10 (default 5), `follow_up_depth` 0–3 (default 2), `duration_minutes` 10–90 (default 30), `include_coding` (default on for dsa, php, javascript and problem_solving), and `learning_path_ids` (0–3 focus paths, own or built-in).
2. **Start** (`POST /interview-sessions`):
   - The server picks the interview's material **once**: up to 40 top-level topics of the focus paths, with ones the user has studied first, and up to 10 approved bank questions on them.
   - The AI interviewer asks the first question. Nothing is saved if that call fails.
   - Without focus paths, the interviewer uses general knowledge of the track.
3. **Each answer** (`POST .../answer`) is one synchronous AI call that **scores the answer** (0–10, with feedback, strengths and gaps) and **writes the next message**. The server decides which kinds of message are allowed, and the AI can only choose among them; a turn outside them is rejected (502) and the answer isn't saved:
   - a `follow_up` while the current question has follow-ups left;
   - a new `question` while questions are left and time remains;
   - otherwise `end` (the closing line).
   Time is enforced by `expires_at`: after it, only `end` is allowed, so the last answer is still scored. A follow-up keeps its question's topic.
4. **Coding questions** (only when `include_coding` is on) come with a `code_language`. The answer may include `code`, `code_language`, `time_complexity` and `space_complexity`. The frontend runs JavaScript and Python in the browser (see [workspace.md](workspace.md)); the AI judges correctness and the stated complexity.
5. **End:** the interviewer ends it, or the user ends early (`POST .../end`), and the status becomes `evaluating`. The report (`POST .../report`) makes one AI call for the rubric (correctness, depth, communication, problem_solving, each 1–5), the summary, strengths, weaknesses and recommendations. If that call fails, the session stays `evaluating` and the report can be asked for again. The status becomes `completed`.
   - `overall_score` (0–100) is the mean answer score × 10, computed by the server.
   - `weak_topics` are topics whose answers average below 6/10.
   - With no answers, there's no AI call and a short report.
6. **Scores and feedback are hidden** (`null`) until the report is written, as in a real interview.
7. **Weekend Sprint:** interview answers count toward the weak-topic finder (score/10 as accuracy, at least 2 answers on a topic in 28 days), so weak interview topics land on the next weekend's practice day.

AI calls (start, answer, report) are rate-limited (`throttle:ai`), return 503 without a provider key and 429 over the daily budget. They are recorded as `ai_generations` of kind `interview` (each turn) and `interview_report`. Topics, bank questions and the transcript go to the model as `<user_data>`.

## Shapes

**InterviewProfile**
```json
{ "id": 4, "name": "Acme – Laravel developer", "track": "laravel", "track_label": "Laravel", "seniority": "senior",
  "target_date": "2027-01-10",
  "settings": { "question_count": 5, "follow_up_depth": 2, "duration_minutes": 30, "include_coding": false, "learning_path_ids": [3] },
  "sessions_count": 2, "created_at": "…", "updated_at": "…" }
```

**InterviewSession**
```jsonc
{
  "id": 9, "track": "php", "track_label": "PHP", "seniority": "mid",
  "status": "in_progress",                       // in_progress | evaluating | completed
  "profile": { "id": 4, "name": "Acme" } | null,
  "settings": { "question_count": 5, "follow_up_depth": 2, "duration_minutes": 30, "include_coding": true, "learning_path_ids": [2] },
  "started_at": "…", "expires_at": "…", "ended_at": null, "server_now": "…",
  "overall_score": null | 60.0,                  // 0-100, once completed
  "report": null | InterviewReport,              // once completed
  "current_turn_id": 12 | null,                  // detail only: the prompt waiting for an answer
  "turns": [ InterviewTurn ]                      // detail only
}
```

**InterviewTurn**
```jsonc
{ "id": 12, "position": 0, "kind": "question",   // question | follow_up
  "prompt": "What problem do traits solve?", "is_coding": false, "code_language": null,
  "answer_text": null, "code": null, "time_complexity": null, "space_complexity": null, "answered_at": null,
  "topic": { "id": 50, "title": "Traits" } | null,
  "score": null,                                  // 0-10, once completed
  "evaluation": null }                            // { feedback, strengths[], gaps[] }, once completed
```

**InterviewReport**
```json
{ "closing": "Thanks, that's all.", "answered": 4, "asked": 5,
  "weak_topics": [{ "topic_id": 50, "title": "Traits", "average": 2.5 }],
  "rubric": { "correctness": 3, "depth": 2, "communication": 4, "problem_solving": 3 },
  "summary": "…", "strengths": ["…"], "weaknesses": ["…"], "recommendations": ["…"] }
```
`rubric` is null when nothing was answered.

## Endpoints

| Method | Path | Body | Success | Errors |
|---|---|---|---|---|
| GET | `/interview-profiles` | – | 200 `{ data: InterviewProfile[] }`, real interview dates first (soonest first), then the rest newest first | – |
| POST | `/interview-profiles` | `name`*, `track`*, `seniority`*, `target_date`, settings | **201** InterviewProfile | 422 |
| PATCH | `/interview-profiles/{id}` | any of the above | 200 InterviewProfile (unsent settings are kept) | 404, 422 |
| DELETE | `/interview-profiles/{id}` | – | 204 (soft delete; its sessions stay) | 404 |
| GET | `/interview-sessions` | `page`, `per_page` 1–100 | 200 paginated InterviewSession (no turns), newest first | – |
| POST | `/interview-sessions` **AI** | `profile_id` (own) **or** `track`*, `seniority`*, settings | **201** InterviewSession with the first question | 422, 429, 502, 503 |
| GET | `/interview-sessions/{id}` | – | 200 InterviewSession | 404 |
| POST | `/interview-sessions/{id}/answer` **AI** | `answer_text` (≤10 000; required without `code`), `code` (≤50 000), `code_language` (with `code`), `time_complexity`, `space_complexity` (≤64) | 200 InterviewSession: the next prompt, or `evaluating` after the last | 404, 409 ended or nothing to answer, 422, 429, 502, 503 |
| POST | `/interview-sessions/{id}/end` | – | 200 InterviewSession (`evaluating`) | 404, 409 already ended |
| POST | `/interview-sessions/{id}/report` **AI** | – | 200 InterviewSession (`completed`, with report, scores and feedback) | 404, 409 still in progress or already written, 429, 502, 503 |
