<?php

namespace App\Services\Ai;

use App\Models\Note;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Prompts\PromptLibrary;
use Illuminate\Support\Str;

/**
 * Turns study material into delimited prompt data. Note bodies are included only when the user allows it
 * (users.ai_use_notes_context); otherwise nothing from their notes reaches the model.
 */
class ContextBuilder
{
    /** Topic title, summary and where it sits (path › module). Optionally the user's latest notes on it. */
    public function topic(Topic $topic, User $user, bool $withNotes = false): string
    {
        $topic->loadMissing('module.learningPath');
        $lines = [
            'Topic: '.$topic->title,
            'Learning path: '.$topic->module->learningPath->title.' › '.$topic->module->title,
        ];
        if (filled($topic->summary)) {
            $lines[] = 'Summary: '.$topic->summary;
        }

        $parts = [PromptLibrary::data('topic', implode("\n", $lines))];

        if ($withNotes && $user->ai_use_notes_context) {
            $notes = $user->notes()
                ->where('topic_id', $topic->id)
                ->latest('updated_at')
                ->limit((int) config('learnos_ai.context_notes'))
                ->get(['id', 'title', 'body']);

            foreach ($notes as $note) {
                $parts[] = $this->noteData($note);
            }
        }

        return implode("\n\n", $parts);
    }

    /** The note as data, or null when the user doesn't share notes with the AI. */
    public function note(Note $note, User $user): ?string
    {
        return $user->ai_use_notes_context ? $this->noteData($note) : null;
    }

    private function noteData(Note $note): string
    {
        $body = Str::limit((string) $note->body, (int) config('learnos_ai.context_note_chars'), ' […]');

        return PromptLibrary::data('note', "Note: {$note->title}\n\n{$body}");
    }
}
