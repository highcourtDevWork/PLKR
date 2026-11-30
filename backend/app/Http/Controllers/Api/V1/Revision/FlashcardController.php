<?php

namespace App\Http\Controllers\Api\V1\Revision;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Revision\FlashcardRequest;
use App\Http\Requests\V1\Revision\NoteFlashcardsRequest;
use App\Http\Resources\V1\Revision\FlashcardResource;
use App\Models\Flashcard;
use App\Models\Note;
use App\Models\User;
use App\Services\Revision\FlashcardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class FlashcardController extends Controller
{
    public function __construct(private FlashcardService $cards) {}

    /** Own cards plus system cards, newest first, each with the user's schedule (or null). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $cards = QueryBuilder::for(Flashcard::visibleTo($user)->with($this->relations($user)))
            ->allowedFilters(
                AllowedFilter::exact('topic_id'),
                AllowedFilter::exact('note_id'),
                AllowedFilter::callback('q', function (Builder $q, mixed $term) {
                    $like = '%'.addcslashes((string) $term, '\\%_').'%';
                    $q->where(fn (Builder $w) => $w->where('front', 'like', $like)->orWhere('back', 'like', $like));
                }),
            )
            ->allowedSorts('created_at', 'updated_at')
            ->defaultSort('-created_at')
            ->paginate(max(1, min($request->integer('per_page', 20), 100)))
            ->withQueryString();

        return FlashcardResource::collection($cards);
    }

    /** Creates the card and adds it to the author's revision (state new, due now). */
    public function store(FlashcardRequest $request): FlashcardResource
    {
        $user = $request->user();
        $card = $this->cards->create($user, $request->validated());

        return new FlashcardResource($card->load($this->relations($user)));
    }

    public function show(Request $request, Flashcard $flashcard): FlashcardResource
    {
        Gate::authorize('view', $flashcard);

        return new FlashcardResource($flashcard->load($this->relations($request->user())));
    }

    public function update(FlashcardRequest $request, Flashcard $flashcard): FlashcardResource
    {
        $card = $this->cards->update($flashcard, $request->validated());

        return new FlashcardResource($card->load($this->relations($request->user())));
    }

    /** Soft delete: the card's schedules drop out of the queue. */
    public function destroy(Flashcard $flashcard): Response
    {
        Gate::authorize('delete', $flashcard);
        $flashcard->delete();

        return response()->noContent();
    }

    /** POST /notes/{note}/flashcards: cards written from a note, filed under its topic and enrolled. */
    public function storeFromNote(NoteFlashcardsRequest $request, Note $note): JsonResponse
    {
        $user = $request->user();
        $cards = $this->cards->createFromNote($user, $note, $request->cards());
        $cards = (new Collection($cards->all()))->load($this->relations($user));

        return FlashcardResource::collection($cards)->response()->setStatusCode(201);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function relations(User $user): array
    {
        return [
            'topic:id,title',
            'schedules' => fn ($query) => $query->where('user_id', $user->id),
        ];
    }
}
