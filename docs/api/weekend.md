# API contract – Weekend Sprint (Phase 11)

Backend: `App\Http\Controllers\Api\V1\Weekend\WeeklyPlanController`, `App\Services\Weekend\*` (`WeekCalendar`, `WeeklyPlanner`, `WeakTopics`, `WeeklyReportBuilder`, `WeeklyCoach`), Resource `App\Http\Resources\V1\Weekend\WeeklyPlanResource`.
Frontend: `frontend/src/features/weekend` (`types.ts`, `api/weekend.ts`).
All endpoints are under `/api/v1` and need `auth:sanctum`. Plans are private: another user's plan returns 404.

## How a week works
1. **Week:** Monday to Sunday in the user's time zone (`users.timezone`). One plan per user and week.
2. **Study days** (`users.study_weekdays`, ISO 1 = Monday … 7 = Sunday, default `[6, 7]`):
   - With two or more days, the **last** one is the **practice day**; the others are **learning days**.
   - With one day, it is both.
   - `users.study_minutes_per_day` (30–720, default 180) sizes the plan.
3. **Plan** (`POST /weekly-plans` with 1–3 focus paths, own or built-in):
   - **Learning days:** first, last week's learning topics **of these focus paths** that are still not completed (`carry_over`). Unfinished topics of other paths wait until their path is chosen again. Then the next top-level topics of the focus paths in reading order (module position, topic position), in-progress ones first (`continue`, then `new`), taking paths in turn. Topics are added while their minutes (`estimated_minutes`, 30 when unset) fit in the learning time: every learning day's minutes, or 60% of the only study day. At least one topic is always planned.
   - **Practice day:** up to 3 **weak topics** (`weak`) from the last 28 days: at least 2 graded answers (quiz answers, and mock-interview answers counted as score/10) with accuracy below 70%, or at least 2 "Again" ratings in revision. Subtopics count toward their top-level topic. Topics already on the learning days are left out.
   - Completed topics are skipped. A topic is done when the user marks it completed on the topic page (`user_topic_progress`); the plan stores no completion of its own.
   - Plans hold top-level topics; subtopics are studied with them and count in the assessment.
4. **Weekly assessment** (`POST /weekly-plans/{id}/assessment`): a quiz attempt in `assessment` mode, **20 questions, 30 minutes**, drawn from the plan's topics and their subtopics (approved questions the user can see). The attempt's scope is `{ "type": "weekly_plan", "id": <plan id>, "title": "Week of 7 Dec 2026" }`. It runs like any attempt ([quizzes.md](quizzes.md)). Asking again while it runs returns the same attempt; after it is submitted, a new call starts a retake that replaces it on the plan.
5. **Finish** (`POST /weekly-plans/{id}/complete`): writes the **report** and sets `status: "completed"`. The report is a snapshot; later activity doesn't change it.
6. **AI coach** (`POST /weekly-plans/{id}/coach`, optional): a short Markdown summary of the report (how the week went, focus for next weekend, practical tips), stored in `coach_summary`. Recorded as a `coach` AI generation; its tokens count toward the daily budget.

## Shapes

**WeeklyPlan**
```jsonc
{
  "id": 5,
  "week_start": "2026-12-07", "week_end": "2026-12-13",          // the user's local dates
  "learn_days": [{ "date": "2026-12-12", "weekday": "saturday" }],
  "practice_day": { "date": "2026-12-13", "weekday": "sunday" },
  "status": "active",                                              // active | completed
  "learning_paths": [{ "id": 3, "title": "JavaScript interview preparation" }],  // focus paths (deleted ones included)
  "topics": [ PlanTopic ],                                         // detail only (show, store, current, complete, coach)
  "topic_count": 4,                                                // history list only
  "assessment": null | {                                           // detail and list
    "attempt_id": 31, "status": "graded",                          // in_progress | submitted | graded
    "question_count": 20, "correct_count": 15, "percentage": 75.0, "expires_at": "2026-12-13T06:00:00Z"
  },
  "report": null | WeekReport,
  "coach_summary": null | "## How the week went\n…",
  "completed_at": null | "2026-12-13T12:00:00Z",
  "created_at": "2026-12-12T04:30:00Z"
}
```

**PlanTopic**
```jsonc
{
  "id": 12, "topic_id": 101, "title": "Closures", "summary": "…", "estimated_minutes": 40,
  "module": { "id": 11, "title": "Core JavaScript" }, "learning_path": { "id": 3, "title": "JavaScript interview preparation" },
  "is_deleted": false,                 // the topic was deleted after planning
  "day": "learn",                      // learn | practice
  "reason": "new",                     // new | continue | carry_over | weak
  "status": "not_started",             // the user's topic status: not_started | in_progress | completed
  "question_count": 6                  // approved questions on the topic and its subtopics
}
```

**WeekReport** (written once, when the week is finished)
```jsonc
{
  "week_start": "2026-12-07",
  "topics_planned": 4, "topics_completed": 3,
  "assessment": null | { "attempt_id": 31, "status": "graded", "score_percent": 75, "correct_count": 15, "question_count": 20 },
  "previous_score_percent": 60 | null,          // the previous plan's assessment score
  "reviews": { "count": 42, "again": 5 },       // revision reviews during the week
  "answers": 20,                                // graded quiz answers this week on the plan's topics
  "topics": [{ "topic_id": 101, "title": "Closures", "day": "learn", "reason": "new", "completed": true,
               "answered": 6, "accuracy": 0.8333 | null, "question_count": 6 }],
  "weak_topics": [{ "topic_id": 103, "title": "Indexes", "accuracy": 0.4 }],   // accuracy < 0.7 this week, weakest first
  "recommendations": [{ "type": "carry_over", "topic_id": 102, "text": "Finish “The event loop” next weekend. …" }]
}
```
Recommendation `type`, in this order:
- `carry_over`: an unfinished learning topic.
- `revise`: a weak topic.
- `add_questions`: a topic with no questions.
- `take_assessment`: no assessment this week.
- `keep_going`: only when there is nothing else.

## Endpoints

| Method | Path | Body / query | Success | Errors |
|---|---|---|---|---|
| GET | `/weekly-plans/current` | – | 200 `{ data: WeeklyPlan \| null, meta: { week_start, week_end, learn_days, practice_day, study_minutes_per_day } }` | – |
| GET | `/weekly-plans` | `page`, `per_page` 1–100 (default 20) | 200 paginated WeeklyPlan, newest week first, without `topics` | – |
| POST | `/weekly-plans` | `learning_path_ids`* (1–3 distinct ids of own or built-in paths) | **201** WeeklyPlan for the current week | 409 the week already has a plan; 422 invalid paths, or every topic in them is completed |
| GET | `/weekly-plans/{id}` | – | 200 WeeklyPlan | 404 |
| DELETE | `/weekly-plans/{id}` | – | 204 (re-plan the week; quiz attempts and progress stay) | 404; 409 the week is finished |
| POST | `/weekly-plans/{id}/assessment` | – | **201** `{ data: { attempt_id } }` new attempt; 200 the one still running | 404; 409 the week is finished; 422 `scope_id` no approved questions on the plan's topics |
| POST | `/weekly-plans/{id}/complete` | – | 200 WeeklyPlan with `report` | 404; 409 already finished, or the assessment is still running (an expired one is submitted first) |
| POST | `/weekly-plans/{id}/coach` **AI** | – | 200 WeeklyPlan with `coach_summary` | 404; 409 not finished; 429 rate limit or daily budget; 502 provider error; 503 AI not configured |

Settings (in [auth.md](auth.md)): `PATCH /me/settings` accepts `study_weekdays` (array of 1–7 distinct integers 1–7) and `study_minutes_per_day` (30–720). `User` returns both (`study_weekdays` sorted, `[6, 7]` when never set).

Quiz engine: `scope_type` also accepts `weekly_plan` (the plan's topics with their subtopics). Another user's plan is an invalid scope (422 `scope_id`).
