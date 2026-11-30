<?php

namespace App\Models;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use Database\Factories\AiGenerationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A unit of AI work and its result: queued generations (questions, notes, flashcards, examples, evaluation)
 * and recorded synchronous ones (explain). Every column is set by the AI services, so nothing is mass-assignable.
 *
 * @property AiGenerationKind $kind
 * @property AiGenerationStatus $status
 * @property array<string, mixed> $params
 * @property array<string, mixed>|null $output
 * @property Carbon|null $completed_at
 */
class AiGeneration extends Model
{
    /** @use HasFactory<AiGenerationFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'queued',
        'topic_id' => null,
        'subject_type' => null,
        'subject_id' => null,
        'output' => null,
        'error' => null,
        'input_tokens' => 0,
        'output_tokens' => 0,
        'completed_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AiGenerationKind::class,
            'status' => AiGenerationStatus::class,
            'params' => 'array',
            'output' => 'array',
            'subject_id' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [AiGenerationStatus::Succeeded, AiGenerationStatus::Failed], true);
    }
}
