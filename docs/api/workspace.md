# API contract – Topic workspace: Diagram and Code tabs

Backend: `App\Http\Controllers\Api\V1\Workspace\{DiagramController, CodeSolutionController}`, AI tasks `App\Services\Ai\Tasks\{DraftDiagram, ReviewCode}`, Resources in `App\Http\Resources\V1\Workspace\*`.
Frontend: `frontend/src/features/workspace` (`types.ts`, `api/workspace.ts`, `runners/`).
All endpoints are under `/api/v1` and need `auth:sanctum`.

## How it works
- **Diagrams and code solutions are always the user's own**, also on built-in (system) topics. Anyone who can see a topic can add their own; another user's diagram or solution returns **404**. Both are soft-deleted.
- **Diagram tab:** Mermaid text with a live preview. The frontend renders it with Mermaid in `securityLevel: "strict"` (no click handlers, sanitized labels). **Draft diagram ✦** asks the AI for a Mermaid draft of the topic. The draft is returned, not saved: the user edits it and saves.
- **Code tab** (like a "try it" editor): CodeMirror on the left, the result on the right.
  - **Run happens only in the browser.** The server never executes code.
    - JavaScript runs in a module Web Worker (5 s limit).
    - Python runs with Pyodide 314 (Python 3.14) in a module Web Worker (10 s limit, after the runtime has loaded). Its files are served by the app from `/pyodide/` (about 13 MB, downloaded on the first Python run, then cached by the browser).
    - HTML/CSS/JS renders in an `<iframe sandbox="allow-scripts allow-modals">` without `allow-same-origin`, so it can't read the app's cookies or call its API.
    - Runaway code is stopped by terminating the worker.
    - PHP, TypeScript, SQL, Java and C++ have the editor and AI review but no Run. PHP in the browser is pending: the only maintained runtime (`@php-wasm/web`) depends on all eight PHP versions (about 360 MB).
  - **Review ✦** sends the saved code to the AI for correctness, complexity, edge cases, improvements and interview tips. The review is stored on the solution, and the frontend saves unsaved code first.
- AI calls are synchronous, rate-limited (`throttle:ai`), return 503 without a provider key and 429 over the daily token budget. They are recorded as `ai_generations` of kind `diagram` and `code_review`. Topic text, titles, code and focus go to the model as `<user_data>`.

## Shapes

**Diagram**
```json
{ "id": 5, "topic_id": 100, "title": "Request flow", "source": "flowchart LR\n  A --> B",
  "created_at": "2026-12-14T10:00:00Z", "updated_at": "2026-12-14T10:00:00Z" }
```

**CodeSolution**
```json
{ "id": 7, "topic_id": 100, "title": "Two sum", "language": "python", "code": "print(1)",
  "review": "## Verdict\n…" , "reviewed_at": "2026-12-14T10:05:00Z",
  "created_at": "2026-12-14T10:00:00Z", "updated_at": "2026-12-14T10:05:00Z" }
```
- `language`: `php`, `javascript`, `typescript`, `python`, `html`, `sql`, `java` or `cpp`.
- `review` is null until the first review. Editing the code keeps the last review; `updated_at` later than `reviewed_at` means the code changed since.

`TopicDetail` (`GET /topics/{id}`) also carries `diagrams_count` and `code_solutions_count` (the user's own).

## Endpoints

| Method | Path | Body | Success | Errors |
|---|---|---|---|---|
| GET | `/topics/{topic}/diagrams` | – | 200 `{ data: Diagram[] }` own, most recently updated first | 404 topic not visible |
| POST | `/topics/{topic}/diagrams` | `title`* (≤150), `source`* (≤20 000) | **201** Diagram | 404, 422 |
| PATCH | `/diagrams/{id}` | any of `title`, `source` | 200 Diagram | 404, 422 |
| DELETE | `/diagrams/{id}` | – | 204 (soft delete) | 404 |
| POST | `/topics/{topic}/diagrams/draft` **AI** | `focus` (optional, ≤300) | 200 `{ data: { source, generation_id } }` (not saved; Markdown code fences stripped) | 404, 422, 429, 502, 503 |
| GET | `/topics/{topic}/code-solutions` | – | 200 `{ data: CodeSolution[] }` own, most recently updated first | 404 |
| POST | `/topics/{topic}/code-solutions` | `title`* (≤150), `language`*, `code`* (≤50 000) | **201** CodeSolution | 404, 422 |
| PATCH | `/code-solutions/{id}` | any of `title`, `language`, `code` | 200 CodeSolution | 404, 422 |
| DELETE | `/code-solutions/{id}` | – | 204 (soft delete) | 404 |
| POST | `/code-solutions/{id}/review` **AI** | – | 200 CodeSolution with `review` and `reviewed_at` | 404, 429, 502, 503 |
