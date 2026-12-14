<?php

namespace App\Http\Requests\V1\Workspace;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** AI draft of a diagram for a topic the user can see, with an optional focus ("the request lifecycle"). */
class DraftDiagramRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('view', $this->route('topic'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'focus' => ['nullable', 'string', 'max:300'],
        ];
    }
}
