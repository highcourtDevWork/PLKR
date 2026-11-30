---
name: conventional-commit
description: Write and create git commits for LearnOS in the Conventional Commits format (type(scope): subject). Use whenever committing changes in this repo, or when asked for a commit message.
---

# Conventional commits for LearnOS

Every commit message follows [Conventional Commits 1.0](https://www.conventionalcommits.org/en/v1.0.0/).

## Format

```
<type>(<scope>): <subject>

<body>

<footer>
```

- **Subject:** imperative mood, lowercase first word, no trailing period, at most 72 characters. Example: `feat(notes): add full-text search to the notes list`.
- **Body** (optional, wrapped at 72): explain *what* and *why*, not how. Use `-` bullets for several changes.
- **Footer:** `BREAKING CHANGE: <what breaks and how to migrate>` when needed, then the attribution lines from the system reminder (e.g. `Co-Authored-By: …`).

## Types

| Type | Use for |
|---|---|
| `feat` | A new user-visible feature or endpoint |
| `fix` | A bug fix |
| `refactor` | A code change that neither fixes a bug nor adds a feature |
| `perf` | A performance improvement (indexes, query count) |
| `test` | Adding or fixing tests only |
| `docs` | `docs/`, `CLAUDE.md`, comments only |
| `build` | Dependencies, Vite/Composer config |
| `ci` | CI pipelines |
| `chore` | Tooling, agents, skills and other maintenance |
| `style` | Formatting only (Pint, no logic change) |

## Scopes

Use the module the change belongs to: `auth`, `settings`, `learning-paths`, `notes`, `tags`, `search`, `questions`, `quizzes`, `revision`, `interviews`, `english`, `ai`, `analytics`, `dashboard`.
For changes that aren't module-specific, use the layer: `backend`, `frontend`, `db` (migrations), `api` (contract in `docs/api/`), `deps`.
Leave the scope out only when a change spans most of the app.

A breaking API contract change (a changed or removed field, route or validation rule) gets a `!` after the scope, for example `feat(api)!: …`, plus a `BREAKING CHANGE:` footer.

## One commit per logical change

- A whole phase is a sequence of commits (e.g. `feat(db): …`, `feat(notes): …`, `test(search): …`, `docs(api): …`), not one large commit. If the work is already mixed, split it by staging paths with `git add <paths>`.
- A change to the API contract ships in the same commit as the matching `docs/api/` and frontend type changes (CLAUDE.md rule).

## Steps

1. Run `git status` and `git diff --staged` (or `git diff`) and read what actually changed.
2. Never stage `.env`, credentials or `.claude/settings.local.json`.
3. Pick the type and scope from the table above, and write the message.
4. Commit from a message file, never from an inline multi-line argument (PowerShell breaks `-m`/`-F -` here-strings):
   - Write the message to the scratchpad with the Write tool, e.g. `<scratchpad>/commit-msg.txt`. Not with PowerShell `Set-Content -Encoding utf8`/`Out-File`: Windows PowerShell 5.1 adds a byte-order mark, which ends up in the subject line.
   - `git commit -F "<scratchpad>/commit-msg.txt"`
5. Don't use `--no-verify` or `--amend` on pushed commits. Don't rewrite pushed history.
6. Work on a phase branch (`phase-N-<name>`), not `main`. Push only when the user asks, and never `--force` without explicit confirmation.

## Examples

```
feat(notes): add markdown editor with live preview

- toolbar for bold, italic, headings, lists, links and code blocks
- split, write and preview layouts; Ctrl+S saves
- unsaved-changes guard on navigation
```

```
perf(db): index notes by (user_id, is_pinned, updated_at)

The list sorts pinned notes first, so the old (user_id, updated_at)
index forced a filesort.
```

```
fix(search): drop InnoDB stopwords from boolean-mode queries

A required "+the*" term never matches because stopwords aren't indexed.
```
