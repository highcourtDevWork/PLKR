<?php

namespace App\Services\Interviews;

use App\Enums\InterviewTrack;
use App\Enums\Seniority;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/** Validation rules and defaults for a mock interview's settings (shared by profiles and quick starts). */
final class InterviewSettings
{
    public const DEFAULTS = ['question_count' => 5, 'follow_up_depth' => 2, 'duration_minutes' => 30];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $userId, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'track' => [...$required, Rule::enum(InterviewTrack::class)],
            'seniority' => [...$required, Rule::enum(Seniority::class)],
            'question_count' => ['sometimes', 'integer', 'between:1,10'],
            'follow_up_depth' => ['sometimes', 'integer', 'between:0,3'],
            'duration_minutes' => ['sometimes', 'integer', 'between:10,90'],
            'include_coding' => ['sometimes', 'boolean'],
            'learning_path_ids' => ['sometimes', 'array', 'max:3'],
            'learning_path_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('learning_paths', 'id')
                    ->whereNull('deleted_at')
                    ->where(fn (Builder $q) => $q->where('user_id', $userId)->orWhereNull('user_id')),
            ],
        ];
    }

    /**
     * Settings with defaults filled in.
     *
     * @param  array<string, mixed>  $input  validated input
     * @param  array<string, mixed>  $base  existing settings (when updating a profile)
     * @return array{question_count: int, follow_up_depth: int, duration_minutes: int, include_coding: bool, learning_path_ids: list<int>}
     */
    public static function resolve(InterviewTrack $track, array $input, array $base = []): array
    {
        $pick = fn (string $key, mixed $default) => $input[$key] ?? $base[$key] ?? $default;

        return [
            'question_count' => (int) $pick('question_count', self::DEFAULTS['question_count']),
            'follow_up_depth' => (int) $pick('follow_up_depth', self::DEFAULTS['follow_up_depth']),
            'duration_minutes' => (int) $pick('duration_minutes', self::DEFAULTS['duration_minutes']),
            'include_coding' => (bool) $pick('include_coding', $track->codingByDefault()),
            'learning_path_ids' => array_values(array_map('intval', (array) $pick('learning_path_ids', []))),
        ];
    }
}
