<?php

namespace App\Http\Requests\V1\Revision;

use App\Models\RevisionSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** PATCH /revision/schedules/{schedule}: suspend/unsuspend and/or reset. */
class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('schedule');
        if ($schedule instanceof RevisionSchedule) {
            Gate::authorize('update', $schedule);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_suspended' => ['required_without:reset', 'boolean'],
            'reset' => ['required_without:is_suspended', 'boolean'],
        ];
    }

    /** @return array{is_suspended?: bool, reset?: bool} */
    public function changes(): array
    {
        $changes = [];
        if ($this->has('is_suspended')) {
            $changes['is_suspended'] = $this->boolean('is_suspended');
        }
        if ($this->has('reset')) {
            $changes['reset'] = $this->boolean('reset');
        }

        return $changes;
    }
}
