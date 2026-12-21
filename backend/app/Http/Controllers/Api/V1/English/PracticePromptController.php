<?php

namespace App\Http\Controllers\Api\V1\English;

use App\Enums\PracticeKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\English\PracticePromptResource;
use App\Models\PracticePrompt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** The seeded exercises, with how often the user has done each. A short, fixed list, so it isn't paginated. */
class PracticePromptController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $kind = $request->validate([
            'filter' => ['array:kind'],
            'filter.kind' => [Rule::enum(PracticeKind::class)],
        ])['filter']['kind'] ?? null;

        return PracticePromptResource::collection(PracticePrompt::query()
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->withCount(['submissions' => fn ($q) => $q->where('user_id', $request->user()->id)])
            ->orderBy('id')
            ->get());
    }
}
