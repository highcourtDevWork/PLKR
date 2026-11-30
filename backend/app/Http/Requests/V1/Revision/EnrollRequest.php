<?php

namespace App\Http\Requests\V1\Revision;

use App\Enums\QuestionStatus;
use App\Models\Flashcard;
use App\Models\Question;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * POST /revision/enroll: add many visible items at once (e.g. the wrong answers of a quiz).
 * Every id must be an approved question / a card the user can see, otherwise the whole request is a 422.
 */
class EnrollRequest extends FormRequest
{
    /** @var Collection<int, int|null> question id => topic id */
    private Collection $questionTopics;

    /** @var Collection<int, int|null> flashcard id => topic id */
    private Collection $flashcardTopics;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question_ids' => ['required_without:flashcard_ids', 'array', 'max:100'],
            'question_ids.*' => ['integer', 'distinct'],
            'flashcard_ids' => ['required_without:question_ids', 'array', 'max:100'],
            'flashcard_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $this->questionTopics = new Collection;
            $this->flashcardTopics = new Collection;
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user();
            $questionIds = array_map('intval', $this->input('question_ids', []));
            $flashcardIds = array_map('intval', $this->input('flashcard_ids', []));

            if ($questionIds !== []) {
                $this->questionTopics = Question::visibleTo($user)->whereIn('id', $questionIds)
                    ->where('status', QuestionStatus::Approved)->pluck('topic_id', 'id');
                if ($this->questionTopics->count() !== count($questionIds)) {
                    $validator->errors()->add('question_ids', 'Some questions are not available for revision.');
                }
            }

            if ($flashcardIds !== []) {
                $this->flashcardTopics = Flashcard::visibleTo($user)->whereIn('id', $flashcardIds)->pluck('topic_id', 'id');
                if ($this->flashcardTopics->count() !== count($flashcardIds)) {
                    $validator->errors()->add('flashcard_ids', 'Some flashcards are not available.');
                }
            }
        }];
    }

    /** @return Collection<int, int|null> */
    public function questionTopics(): Collection
    {
        return $this->questionTopics;
    }

    /** @return Collection<int, int|null> */
    public function flashcardTopics(): Collection
    {
        return $this->flashcardTopics;
    }
}
