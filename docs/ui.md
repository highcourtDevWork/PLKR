# LearnOS – Pages, Navigation & User Workflows

## Layout

```
┌──────────────┬──────────────────────────────────────────────────────┐
│ LearnOS      │ Topbar: breadcrumbs · ⌘K search · AI ✦ · theme · user │
│──────────────├──────────────────────────────────────────────────────│
│ ▣ Dashboard  │                                                      │
│ ◷ Review (12)│                 page content                         │
│ ❏ Flashcards │                                                      │
│ ▤ Paths  ▸   │                                                      │
│   └ tree     │                                                      │
│ ✎ Notes      │                                                      │
│ ? Questions  │                                                      │
│ ✓ Quizzes    │                                                      │
│ ☺ Interviews │                                                      │
│ Aa English   │                                                      │
│ ✦ Assistant  │                                                      │
│ ▥ Analytics  │                                                      │
│──────────────│                                                      │
│ ⚙ Settings   │                                                      │
└──────────────┴──────────────────────────────────────────────────────┘
```
- The sidebar collapses to icons on tablets and becomes a drawer on mobile. The **Review** item opens the review session and shows the number of items a session would offer now (`due_now + new_available` from `GET /revision/summary`). **Flashcards** opens the revision hub: tabs "Scheduled items" (`/review/schedules`) and "Flashcards" (`/flashcards`).
- The Paths item expands into the subject → module → topic tree (lazy-loaded per path).
- ⌘K / Ctrl+K opens global search (topics, notes, questions).
- The AI ✦ button opens the assistant in a side panel with the current page's context (topic or note). *Not built yet (Phase 7 ships the full `/assistant` page and a topic page "Ask the assistant" entry instead).*
- **AI availability:** every AI action (Explain ✦, Generate ✦, Ask the assistant, New conversation, chat composer, Grade with AI ✦) is disabled while `GET /ai/usage` reports `configured: false`, with the hint "AI is off. Add ANTHROPIC_API_KEY to backend/.env to enable AI." Settings → AI shows status, model and today's tokens against the daily budget.
- Theme: light, dark or system, stored in `localStorage` via a Zustand store and applied as the `dark` class on `<html>`.

## Route map (each feature is lazy-loaded)

| Route | Page | Phase |
|---|---|---|
| `/login`, `/register`, `/forgot-password`, `/reset-password` | Auth (guest only) | 0 |
| `/` | Dashboard | 0 (shell) → 6 |
| `/weekend` | **Weekend Sprint**: plan form (choose 1–3 focus paths) until the week is planned; then the board: learning day column(s), practice day column with weak topics and a checklist (reviews, weekly assessment, finish), progress bar, report and AI coach when finished. "Weekend" tab right after Dashboard | 11 |
| `/weekend/history`, `/weekend/:planId` | Past weeks with score and change from the week before; one week's plan and report | 11 |
| `/paths` | Paths grid (own + system) | 1 |
| `/paths/:pathId` | Path overview: modules and topics tree, progress bars, levels | 1 |
| `/topics/:topicId` | **Topic workspace** with tabs: Overview · Notes · Resources · Flashcards · Questions · **Diagram** (Mermaid text + live preview, Draft diagram ✦) · **Code** (try-it editor: CodeMirror left, result right; Run for JavaScript and Python in a browser worker and HTML in a sandboxed frame; Review ✦). `?tab=diagram` / `?tab=code` open them directly | 1–5, workspace |
| `/notes`, `/notes/new`, `/notes/:id` | Knowledge base list and editor (split Markdown/preview) | 2 |
| `/questions`, `/questions/new`, `/questions/:id` | Question bank with a filter sidebar | 3 |
| `/questions/review` | AI-generated questions awaiting approval (`?generation=` limits it to one generation): each with options, answer and explanation; Approve / Reject / Edit, plus Approve all / Reject all for the shown page. The Questions page links to it ("N awaiting review") | 7 |
| `/review` | **Review session**: one card at a time, reveal, rate 1–4, progress bar | 4 |
| `/review/schedules` | Scheduled items, risk, suspend, reset, remove; 30-day forecast | 4 |
| `/flashcards`, `/flashcards/new`, `/flashcards/:id` | Flashcard list (topic and text filters) and editor; built-in cards read-only. `/flashcards/new?topic_id=` files the card under a topic | 4 |
| `/quizzes` | Saved quizzes + "Quick quiz" builder | 5 |
| `/quizzes/attempts/:id` | **Quiz player** (timer, navigator, autosave) → results | 5 |
| `/quizzes/history` | Attempt history | 5 |
| `/analytics` | Activity heatmap, retention, accuracy trends, weak topics | 6 |
| `/goals` | Goals (or inside Settings) | 6 |
| `/assistant`, `/assistant/:conversationId` | AI chat: conversation list (rename, delete) and thread. Modes: assistant, explain, tutor (ask my notes: Phase 10); optional topic context. `/assistant?topic_id=` opens "New conversation" with that topic. Replies are not streamed: a "writing…" indicator shows meanwhile, and a failed send puts the text back in the composer | 7 / 10 |
| `/interviews` | Start form (track, level, focus paths pre-selected by track, counts, coding, save as profile with a real interview date), upcoming and saved profiles with a countdown and Start, past interviews with scores | 8 |
| `/interviews/sessions/:id` | **Interview room**: conversation, the current prompt with an answer box and dictation (browser speech recognition, when supported), code editor with Run (JavaScript, Python) and complexity fields for coding prompts, timer, End interview. After the end: the report is written automatically (retry on failure), then score /100, rubric bars, summary, strengths, weaknesses, next steps, weak topics and each question with its score and feedback | 8 |
| `/english` | Today's words, practice types, link to the grammar and reading path, past texts | 9 |
| `/english/vocabulary` | All words with search and filters | 9 |
| `/english/practice/:kind` | Pick an exercise or your own text, then type or speak | 9 |
| `/english/submissions/:submissionId` | A saved text and its feedback | 9 |
| `/settings` | Profile, study settings, weekend sprint (study days, minutes per day), AI and privacy, theme, account deletion | 0 → 11 |

Every data view has **Skeleton** (loading), **ErrorState** with a retry button, and **EmptyState** with a primary call to action (e.g. "No notes yet — write your first note").

## Key screens

**Dashboard:** row 1: due today · streak · today's goal ring · retention %. Row 2: "Start review" call to action, weak topics (with "practise" buttons), recently studied. Row 3: upcoming interviews, suggested assessment, 30-day forecast.

**Topic workspace:** header with level badge, mastery ring, status toggle and the AI actions: "Explain ✦" (modal: level eli5 / beginner / intermediate / advanced, Markdown result, "Save as note" creates an `explanation` note from the shown text via `POST /notes`, no extra tokens), "Generate ✦" (modal: questions, flashcards, study notes or examples with their params; progress then shows inline under the header until done, with a link to the review screen, the flashcards or the note) and "Ask the assistant". Tabs reuse the feature lists filtered by `topic_id`.

**Review session:** a full-focus view (sidebar hidden) with the front of the card and an optional typed answer. On reveal it shows the back, the user's answer, and four buttons with the projected next interval ("Again <10m · Hard 2d · Good 5d · Easy 12d"). Keyboard shortcuts: Space to reveal, 1–4 to rate; they are ignored while typing in a text field. `/review?topic_id=` (or `?learning_path_id=`) limits the session to a topic ("Review this topic" on the topic page) or a path. **Choice questions** are answered first: pick the option(s), Check (Enter), then rate Hard / Good / Easy; the server grades the answer, a wrong one is recorded as Again, and the correct options and explanation are shown before Next. "Don't know" rates Again without an answer. The session works through one batch and refetches it when done; when nothing is left it shows "Next card due in …" or "All done for today".

**Quiz player:** question navigator, server-synced countdown, answers autosaved on change (debounced), submit confirmation listing unanswered questions. Results show per-question correctness and explanations, plus an "Add wrong ones to revision" button. With answered written answers still ungraded, "Grade with AI ✦" queues AI grading, follows the generation and refreshes the results; each AI-graded answer gets a "Graded by AI" badge and its feedback (Markdown), and the self-grade buttons still override.

## User workflows

1. **Onboarding:** register → set timezone and daily limits → choose "Start from a system path" (e.g. Laravel interview prep) or "Create my own path" → dashboard.
2. **Learn a topic:** Paths → path → topic → read resources → write notes in your own words (Feynman kind) → turn key points into flashcards → mark the topic "in progress".
3. **Daily loop:** dashboard → Start review (due + new, interleaved) → rate each card → dashboard updates streak and goals → do the weak-topic quick quiz.
4. **Quiz:** Quizzes → Quick quiz (scope, count, difficulty, timer) → answer → submit → review explanations → add misses to revision → mastery updates (async).
5. **AI generation:** topic → "Generate ✦" → Questions (count, difficulty, types) → inline status on the topic page (queued → generating → done) → "Review N questions" → review screen: edit, approve or reject each → approved questions enter the bank. The Questions page also shows "N awaiting review".
6. **Mock interview (Ph 8):** Interviews → choose profile (e.g. Laravel, mid-level, 30 min) → session: answer → AI follow-up → coding prompt with complexity fields → finish → report → "Add recommended topics to revision".
7. **English daily (Ph 9):** English → 5 daily words (Learn → flashcard in revision, or I know it) → pick an exercise → type or dictate → saved, then AI feedback (score, ratings, corrected version, corrections with reasons).
8. **Ask my notes (Ph 10):** Assistant → "Ask my knowledge base" → answer citing your notes → open a cited note.
