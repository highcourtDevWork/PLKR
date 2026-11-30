<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * `->search($term)` over a MySQL FULLTEXT index, best matches first. Every word must match, as a prefix
 * (search-as-you-type). Falls back to a LIKE on one column when no word is long enough for the index.
 *
 * The model defines which columns are indexed and which one the LIKE fallback uses.
 */
trait FullTextSearch
{
    /** InnoDB ignores shorter words (innodb_ft_min_token_size = 3). */
    private const MIN_FULLTEXT_WORD = 3;

    /**
     * InnoDB's default stopword list (INFORMATION_SCHEMA.INNODB_FT_DEFAULT_STOPWORD). These are never indexed,
     * so a required "+the*" term would match nothing; they are dropped from the query.
     */
    private const STOPWORDS = [
        'a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in',
        'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who',
        'will', 'with', 'und', 'www',
    ];

    /** @return list<string> the columns of the FULLTEXT index, in index order */
    abstract protected static function fullTextColumns(): array;

    abstract protected static function fullTextFallbackColumn(): string;

    /**
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        // Keep letters, digits and underscores only, so the user can't inject boolean-mode operators.
        $words = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\p{N}_\s]+/u', ' ', $term) ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter($words, fn (string $w) => mb_strlen($w) >= self::MIN_FULLTEXT_WORD
            && ! in_array(mb_strtolower($w), self::STOPWORDS, true)));

        if ($words === []) {
            $query->whereLike(static::fullTextFallbackColumn(), self::containsPattern($term));

            return;
        }

        $columns = static::fullTextColumns();
        $against = implode(' ', array_map(fn (string $w) => '+'.$w.'*', $words));
        $query->whereFullText($columns, $against, ['mode' => 'boolean'])
            ->orderByRaw('MATCH ('.implode(', ', $columns).') AGAINST (? IN BOOLEAN MODE) DESC', [$against]);
    }

    /** A LIKE pattern matching the term anywhere, with LIKE wildcards in the term escaped. */
    public static function containsPattern(string $term): string
    {
        return '%'.addcslashes(trim($term), '%_\\').'%';
    }
}
