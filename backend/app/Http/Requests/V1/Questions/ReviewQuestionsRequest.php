<?php

namespace App\Http\Requests\V1\Questions;

use App\Enums\QuestionStatus;
use App\Models\Question;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** POST /questions/review: approve and/or reject own questions that are pending review. */
class ReviewQuestionsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approve' => ['array', 'max:100', 'required_without:reject'],
            'approve.*' => ['integer', 'distinct'],
            'reject' => ['array', 'max:100', 'required_without:approve'],
            'reject.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $approve = $this->ids('approve');
            $reject = $this->ids('reject');
            if (array_intersect($approve, $reject) !== []) {
                $validator->errors()->add('reject', 'A question can\'t be approved and rejected at once.');

                return;
            }

            // Only the user's own questions that wait for review; anything else is invalid (no existence leak).
            $pending = Question::where('user_id', $this->user()->id)
                ->where('status', QuestionStatus::PendingReview)
                ->whereKey([...$approve, ...$reject])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach (['approve' => $approve, 'reject' => $reject] as $field => $ids) {
                foreach ($ids as $i => $id) {
                    if (! in_array($id, $pending, true)) {
                        $validator->errors()->add("{$field}.{$i}", 'This question is not waiting for review.');
                    }
                }
            }
        }];
    }

    /** @return list<int> */
    public function ids(string $field): array
    {
        return array_values(array_map('intval', (array) $this->input($field, [])));
    }
}
