<?php

namespace App\Models;

use App\Enums\PracticeKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A text a user wrote or dictated. Feedback and score are set by PracticeCoach only, so they are not mass-assignable.
 *
 * @property PracticeKind $kind
 * @property bool $is_spoken
 * @property array<string, mixed>|null $feedback
 * @property int|null $score
 * @property Carbon|null $evaluated_at
 */
#[Fillable(['practice_prompt_id', 'kind', 'response_text', 'is_spoken'])]
class PracticeSubmission extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'practice_prompt_id' => null,
        'is_spoken' => false,
        'feedback' => null,
        'score' => null,
        'evaluated_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PracticeKind::class,
            'is_spoken' => 'boolean',
            'feedback' => 'array',
            'score' => 'integer',
            'evaluated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PracticePrompt, $this> */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(PracticePrompt::class, 'practice_prompt_id');
    }
}
