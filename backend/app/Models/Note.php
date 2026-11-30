<?php

namespace App\Models;

use App\Enums\ContentSource;
use App\Enums\NoteKind;
use App\Models\Concerns\FullTextSearch;
use App\Models\Concerns\HasTags;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A Markdown note, always private to its author. topic_id is optional (unfiled notes).
 *
 * @property NoteKind $kind
 * @property ContentSource $source
 */
#[Fillable(['topic_id', 'title', 'kind', 'body', 'is_pinned'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use FullTextSearch, HasFactory, HasTags, SoftDeletes;

    /**
     * Mirrors the column defaults so a freshly created note has them in memory (strict mode).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => 'general',
        'is_pinned' => false,
        'source' => 'manual',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => NoteKind::class,
            'source' => ContentSource::class,
            'is_pinned' => 'boolean',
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

    protected static function fullTextColumns(): array
    {
        return ['title', 'body'];
    }

    protected static function fullTextFallbackColumn(): string
    {
        return 'title';
    }
}
