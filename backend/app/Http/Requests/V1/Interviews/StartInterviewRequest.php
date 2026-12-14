<?php

namespace App\Http\Requests\V1\Interviews;

use App\Models\InterviewProfile;
use App\Services\Interviews\InterviewSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Start a mock interview from a saved profile (`profile_id`) or from settings given directly. */
class StartInterviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->has('profile_id')) {
            return [
                'profile_id' => ['required', 'integer', Rule::exists('interview_profiles', 'id')->where('user_id', $this->user()->id)->whereNull('deleted_at')],
            ];
        }

        return InterviewSettings::rules($this->user()->id);
    }

    public function profile(): ?InterviewProfile
    {
        return $this->has('profile_id') ? InterviewProfile::find($this->integer('profile_id')) : null;
    }
}
