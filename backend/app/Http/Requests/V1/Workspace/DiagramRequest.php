<?php

namespace App\Http\Requests\V1\Workspace;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Create (POST /topics/{topic}/diagrams: anyone who can see the topic, also a system topic)
 * or update (PATCH /diagrams/{diagram}: the owner) a diagram.
 */
class DiagramRequest extends FormRequest
{
    public const MAX_SOURCE = 20000;

    public function authorize(): bool
    {
        $diagram = $this->route('diagram');
        $diagram ? Gate::authorize('update', $diagram) : Gate::authorize('view', $this->route('topic'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->route('diagram') ? ['sometimes', 'required'] : ['required'];

        return [
            'title' => [...$required, 'string', 'max:150'],
            'source' => [...$required, 'string', 'max:'.self::MAX_SOURCE],
        ];
    }
}
