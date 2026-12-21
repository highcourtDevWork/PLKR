<?php

namespace App\Models;

use App\Enums\VocabularyStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A word a user has met, with its flashcard once they started learning it.
 *
 * @property VocabularyStatus $status
 * @property Carbon|null $introduced_on
 */
#[Fillable(['vocabulary_word_id', 'status', 'introduced_on'])]
class UserVocabulary extends Model
{
    protected $table = 'user_vocabulary';

    /**
     * Mirrors the column defaults so a freshly created row has them in memory (strict mode).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['flashcard_id' => null, 'introduced_on' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VocabularyStatus::class,
            'introduced_on' => 'date',
        ];
    }

    /** @return BelongsTo<VocabularyWord, $this> */
    public function word(): BelongsTo
    {
        return $this->belongsTo(VocabularyWord::class, 'vocabulary_word_id');
    }

    /** @return BelongsTo<Flashcard, $this> */
    public function flashcard(): BelongsTo
    {
        return $this->belongsTo(Flashcard::class);
    }
}
