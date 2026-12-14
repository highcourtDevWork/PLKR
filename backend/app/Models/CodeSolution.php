<?php

namespace App\Models;

use App\Enums\CodeLanguage;
use Database\Factories\CodeSolutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A piece of code a user writes on a topic (e.g. a DSA solution), with its latest AI review.
 * The review is set by ReviewCode only, so it is not mass-assignable.
 *
 * @property CodeLanguage $language
 * @property string|null $review
 * @property Carbon|null $reviewed_at
 */
#[Fillable(['title', 'language', 'code'])]
class CodeSolution extends Model
{
    /** @use HasFactory<CodeSolutionFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'language' => CodeLanguage::class,
            'reviewed_at' => 'datetime',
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
}
