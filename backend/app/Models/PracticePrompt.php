<?php

namespace App\Models;

use App\Enums\PracticeKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A seeded writing, speaking or interview exercise.
 *
 * @property PracticeKind $kind
 */
#[Fillable(['kind', 'title', 'level', 'body'])]
class PracticePrompt extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => PracticeKind::class];
    }

    /**
     * Submissions of every user. Always constrain to one user.
     *
     * @return HasMany<PracticeSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(PracticeSubmission::class);
    }
}
