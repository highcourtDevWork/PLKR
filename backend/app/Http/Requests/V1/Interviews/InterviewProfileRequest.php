<?php

namespace App\Http\Requests\V1\Interviews;

use App\Services\Interviews\InterviewSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Create (POST /interview-profiles) or update (PATCH /interview-profiles/{profile}: the owner) a profile. */
class InterviewProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $profile = $this->route('profile');
        if ($profile) {
            Gate::authorize('update', $profile);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $partial = $this->route('profile') !== null;

        return [
            'name' => [...($partial ? ['sometimes', 'required'] : ['required']), 'string', 'max:150'],
            'target_date' => ['sometimes', 'nullable', 'date'],
            ...InterviewSettings::rules($this->user()->id, $partial),
        ];
    }
}
