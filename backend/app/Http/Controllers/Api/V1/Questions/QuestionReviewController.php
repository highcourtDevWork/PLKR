<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Enums\QuestionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Questions\ReviewQuestionsRequest;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class QuestionReviewController extends Controller
{
    /** Approves and rejects AI-generated questions in one go. Approved questions enter quizzes and revision. */
    public function __invoke(ReviewQuestionsRequest $request): JsonResponse
    {
        $approve = $request->ids('approve');
        $reject = $request->ids('reject');

        DB::transaction(function () use ($approve, $reject) {
            if ($approve !== []) {
                Question::whereKey($approve)->update(['status' => QuestionStatus::Approved]);
            }
            if ($reject !== []) {
                Question::whereKey($reject)->update(['status' => QuestionStatus::Rejected]);
            }
        });

        return response()->json(['data' => ['approved' => $approve, 'rejected' => $reject]]);
    }
}
