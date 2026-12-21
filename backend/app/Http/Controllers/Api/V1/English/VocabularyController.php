<?php

namespace App\Http\Controllers\Api\V1\English;

use App\Enums\VocabularyDomain;
use App\Enums\VocabularyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\English\VocabularyStatusRequest;
use App\Http\Resources\V1\English\VocabularyWordResource;
use App\Models\User;
use App\Models\VocabularyWord;
use App\Services\English\VocabularyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class VocabularyController extends Controller
{
    public function __construct(private VocabularyService $vocabulary) {}

    /** Today's words. The first request of the user's local day introduces them. */
    public function daily(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $words = $this->vocabulary->dailyWords($user);

        return VocabularyWordResource::collection($words)->additional([
            'meta' => ['date' => $this->vocabulary->today($user), 'remaining' => $this->vocabulary->remaining($user)],
        ]);
    }

    /** All words, A to Z, with the user's status. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $filters = $request->validate([
            'filter' => ['array:domain,status,q'],
            'filter.domain' => [Rule::enum(VocabularyDomain::class)],
            'filter.status' => [Rule::in(['unseen', ...array_column(VocabularyStatus::cases(), 'value')])],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];

        $words = VocabularyWord::query()
            ->with($this->progress($user))
            ->when($filters['domain'] ?? null, fn (Builder $q, string $domain) => $q->where('domain', $domain))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $status === 'unseen'
                ? $q->whereDoesntHave('userWords', fn (Builder $u) => $u->where('user_id', $user->id))
                : $q->whereHas('userWords', fn (Builder $u) => $u->where('user_id', $user->id)->where('status', $status)))
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('word', 'like', $like)->orWhere('definition', 'like', $like));
            })
            ->orderBy('word')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return VocabularyWordResource::collection($words);
    }

    public function updateStatus(VocabularyStatusRequest $request, VocabularyWord $word): VocabularyWordResource
    {
        $this->vocabulary->setStatus($request->user(), $word, $request->status());

        return new VocabularyWordResource($word->load($this->progress($request->user())));
    }

    /**
     * @return array<string, \Closure>
     */
    private function progress(User $user): array
    {
        return ['progress' => fn ($q) => $q->where('user_id', $user->id)];
    }
}
