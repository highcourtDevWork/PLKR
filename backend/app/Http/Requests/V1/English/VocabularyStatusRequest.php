<?php

namespace App\Http\Requests\V1\English;

use App\Enums\VocabularyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Words are shared content, so any signed-in user can set their own status. `new` is only set by daily words. */
class VocabularyStatusRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(VocabularyStatus::class)->except(VocabularyStatus::New)]];
    }

    public function status(): VocabularyStatus
    {
        return VocabularyStatus::from($this->validated('status'));
    }
}
