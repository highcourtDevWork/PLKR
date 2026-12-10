<?php

namespace App\Http\Requests\V1\Weekend;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plan the current week from 1 to 3 focus paths: the user's own or built-in ones. */
class StoreWeeklyPlanRequest extends FormRequest
{
    public const MAX_PATHS = 3;

    public function authorize(): bool
    {
        return true; // Only ever acts on the authenticated user; the paths are checked below.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'learning_path_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_PATHS],
            'learning_path_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('learning_paths', 'id')
                    ->whereNull('deleted_at')
                    ->where(fn (Builder $q) => $q->where('user_id', $this->user()->id)->orWhereNull('user_id')),
            ],
        ];
    }

    /** @return list<int> */
    public function pathIds(): array
    {
        return array_map('intval', array_values($this->validated('learning_path_ids')));
    }
}
