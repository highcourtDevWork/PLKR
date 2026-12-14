<?php

namespace App\Models;

use App\Enums\Level;
use Database\Factories\TopicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A topic, or a subtopic when parent_id is set. Depth is limited to 2.
 */
#[Fillable(['title', 'summary', 'level', 'estimated_minutes', 'position'])]
class Topic extends Model
{
    /** @use HasFactory<TopicFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'estimated_minutes' => 'integer',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'parent_id');
    }

    /** @return HasMany<Topic, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Topic::class, 'parent_id')->orderBy('position');
    }

    /** @return HasMany<LearningResource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(LearningResource::class)->orderBy('position');
    }

    /**
     * Users' own Mermaid diagrams on this topic. Private: always constrain to one user.
     *
     * @return HasMany<Diagram, $this>
     */
    public function diagrams(): HasMany
    {
        return $this->hasMany(Diagram::class);
    }

    /**
     * Users' own code solutions on this topic. Private: always constrain to one user.
     *
     * @return HasMany<CodeSolution, $this>
     */
    public function codeSolutions(): HasMany
    {
        return $this->hasMany(CodeSolution::class);
    }

    /**
     * Notes filed under this topic. Notes are private: always constrain to one user.
     *
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Questions on this topic: the system bank plus each user's own. Constrain to what a user can see.
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * Flashcards on this topic: system cards plus each user's own. Constrain to what a user can see.
     *
     * @return HasMany<Flashcard, $this>
     */
    public function flashcards(): HasMany
    {
        return $this->hasMany(Flashcard::class);
    }

    /**
     * Progress row. Always constrain it to one user when loading.
     *
     * @return HasOne<UserTopicProgress, $this>
     */
    public function progress(): HasOne
    {
        return $this->hasOne(UserTopicProgress::class);
    }

    public function isSubtopic(): bool
    {
        return $this->parent_id !== null;
    }
}
