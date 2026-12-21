<?php

namespace App\Models;

use App\Enums\VocabularyDomain;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A seeded word. Content only: per-user progress lives in user_vocabulary.
 *
 * @property VocabularyDomain $domain
 */
#[Fillable(['word', 'part_of_speech', 'cefr_level', 'domain', 'ipa', 'definition', 'example'])]
class VocabularyWord extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['domain' => VocabularyDomain::class];
    }

    /**
     * Rows of every user.
     *
     * @return HasMany<UserVocabulary, $this>
     */
    public function userWords(): HasMany
    {
        return $this->hasMany(UserVocabulary::class);
    }

    /**
     * Progress row. Always constrain it to one user when loading.
     *
     * @return HasOne<UserVocabulary, $this>
     */
    public function progress(): HasOne
    {
        return $this->hasOne(UserVocabulary::class);
    }
}
