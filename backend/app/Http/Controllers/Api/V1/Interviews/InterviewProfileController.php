<?php

namespace App\Http\Controllers\Api\V1\Interviews;

use App\Enums\InterviewTrack;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Interviews\InterviewProfileRequest;
use App\Http\Resources\V1\Interviews\InterviewProfileResource;
use App\Models\InterviewProfile;
use App\Services\Interviews\InterviewSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Saved interview setups. Upcoming real interviews (by target date) come first. */
class InterviewProfileController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return InterviewProfileResource::collection(
            $request->user()->interviewProfiles()
                ->withCount('sessions')
                ->orderByRaw('target_date IS NULL')
                ->orderBy('target_date')
                ->latest('id')
                ->get()
        );
    }

    public function store(InterviewProfileRequest $request): JsonResponse
    {
        $data = $request->validated();
        $track = InterviewTrack::from($data['track']);

        $profile = new InterviewProfile([
            'name' => $data['name'],
            'track' => $track,
            'seniority' => $data['seniority'],
            'target_date' => $data['target_date'] ?? null,
            'settings' => InterviewSettings::resolve($track, $data),
        ]);
        $profile->user_id = $request->user()->id;
        $profile->save();

        return (new InterviewProfileResource($profile))->response()->setStatusCode(201);
    }

    public function update(InterviewProfileRequest $request, InterviewProfile $profile): InterviewProfileResource
    {
        $data = $request->validated();
        $track = isset($data['track']) ? InterviewTrack::from($data['track']) : $profile->track;

        $profile->fill(array_intersect_key($data, array_flip(['name', 'seniority', 'target_date'])));
        $profile->track = $track;
        $profile->settings = InterviewSettings::resolve($track, $data, $profile->settings);
        $profile->save();

        return new InterviewProfileResource($profile);
    }

    public function destroy(InterviewProfile $profile): Response
    {
        Gate::authorize('delete', $profile);
        $profile->delete();

        return response()->noContent();
    }
}
