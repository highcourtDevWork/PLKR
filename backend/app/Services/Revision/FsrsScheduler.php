<?php

namespace App\Services\Revision;

use App\Enums\Rating;
use App\Enums\ScheduleState;
use Carbon\CarbonImmutable;

/**
 * FSRS-5 inspired scheduler. Pure: no database, HTTP, facades or config.
 *
 * Memory model (FSRS-5, https://github.com/open-spaced-repetition/fsrs4anki/wiki/The-Algorithm):
 *   R(t, S) = (1 + F·t/S)^C                with C = -0.5, F = 19/81 (so R(S, S) = 0.9)
 *   I(r, S) = (S/F)·(r^(1/C) - 1)          interval in days for desired retention r
 *   S0(G)   = w[G-1]                       D0(G) = w4 - e^(w5·(G-1)) + 1
 *   D'      = w7·D0(4) + (1-w7)·(D + ΔD·(10-D)/9),  ΔD = -w6·(G-3)
 *   recall  S' = S·(1 + e^w8·(11-D)·S^-w9·(e^(w10·(1-R)) - 1)·[w15 if Hard]·[w16 if Easy])
 *   forget  S' = min(w11·D^-w12·((S+1)^w13 - 1)·e^(w14·(1-R)),  S / e^(w17·w18))
 *   short-term (same-day, learning steps) S' = S·e^(w17·(G-3+w18))
 *
 * Timing: new and relapsed items go through short learning steps (config, default 1 min and 10 min).
 * Again goes back to the first step, Hard repeats the current step, Good moves to the next step and
 * graduates after the last one, Easy graduates at once. Graduated (review) items get day intervals from
 * I(r, S), clamped to [1, maximumInterval] and fuzzed by ±fuzzRange. In the review state the intervals
 * are kept strictly increasing Hard < Good < Easy.
 */
final class FsrsScheduler
{
    public const DECAY = -0.5;

    public const FACTOR = 19 / 81;

    private const MIN_STABILITY = 0.01;

    public function __construct(private readonly FsrsParameters $params) {}

    public function schedule(CardState $card, Rating $rating, CarbonImmutable $now, float $desiredRetention): SchedulingResult
    {
        return $this->preview($card, $now, $desiredRetention)[$rating->value];
    }

    /**
     * The outcome of each rating, keyed by rating value (1-4). Used to show "Again 1m · Hard 2d · …".
     *
     * @return array<int, SchedulingResult>
     */
    public function preview(CardState $card, CarbonImmutable $now, float $desiredRetention): array
    {
        $elapsed = $this->elapsedDays($card, $now);
        $r = $card->state === ScheduleState::New ? null : $this->retrievabilityAt($elapsed, $card->stability);

        if ($card->state === ScheduleState::Review && $card->stability !== null && $card->difficulty !== null) {
            return $this->previewReview($card, $now, $desiredRetention, $elapsed, (float) $r);
        }

        $results = [];
        foreach (Rating::cases() as $rating) {
            if ($card->state === ScheduleState::New || $card->stability === null || $card->difficulty === null) {
                $stability = $this->initialStability($rating);
                $difficulty = $this->clampDifficulty($this->initialDifficulty($rating));
                $stepsState = ScheduleState::Learning;
                $currentStep = 0;
            } else {
                $stability = $this->shortTermStability($card->stability, $rating);
                $difficulty = $this->nextDifficulty($card->difficulty, $rating);
                $stepsState = $card->state === ScheduleState::Relearning ? ScheduleState::Relearning : ScheduleState::Learning;
                $currentStep = $card->step;
            }

            $results[$rating->value] = $this->stepOrGraduate($card, $rating, $now, $desiredRetention, $stepsState, $currentStep, $stability, $difficulty, $elapsed, $r, $card->lapses);
        }

        return $results;
    }

    /** R(now) of an item, or null for an item never reviewed. */
    public function retrievability(CardState $card, CarbonImmutable $now): ?float
    {
        if ($card->state === ScheduleState::New || $card->stability === null) {
            return null;
        }

        return $this->retrievabilityAt($this->elapsedDays($card, $now), $card->stability);
    }

    /** Forgetting risk = 1 - R(now), or null for an item never reviewed. */
    public function forgettingRisk(CardState $card, CarbonImmutable $now): ?float
    {
        $r = $this->retrievability($card, $now);

        return $r === null ? null : 1 - $r;
    }

    /**
     * Elapsed days / stability at which R falls to $r: R(t, S) = r  ⇔  t = S·(r^(1/C) - 1)/F.
     * Lets SQL filter by forgetting risk with a linear condition on elapsed time and stability.
     */
    public function elapsedRatioFor(float $r): float
    {
        return ($r ** (1 / self::DECAY) - 1) / self::FACTOR;
    }

    public function retrievabilityAt(float $elapsedDays, ?float $stability): ?float
    {
        if ($stability === null) {
            return null;
        }

        return (1 + self::FACTOR * $elapsedDays / max($stability, self::MIN_STABILITY)) ** self::DECAY;
    }

    /** Unrounded, unclamped interval in days for retention $r. */
    public function rawInterval(float $stability, float $r): float
    {
        return $stability / self::FACTOR * ($r ** (1 / self::DECAY) - 1);
    }

    public function initialStability(Rating $rating): float
    {
        return max($this->params->weights[$rating->value - 1], self::MIN_STABILITY);
    }

    /** D0(G), unclamped (mean reversion uses the unclamped D0(Easy)). */
    public function initialDifficulty(Rating $rating): float
    {
        $w = $this->params->weights;

        return $w[4] - exp($w[5] * ($rating->value - 1)) + 1;
    }

    public function nextDifficulty(float $difficulty, Rating $rating): float
    {
        $w = $this->params->weights;
        $delta = -$w[6] * ($rating->value - 3);
        $damped = $difficulty + $delta * (10 - $difficulty) / 9;

        return $this->clampDifficulty($w[7] * $this->initialDifficulty(Rating::Easy) + (1 - $w[7]) * $damped);
    }

    public function recallStability(float $difficulty, float $stability, float $r, Rating $rating): float
    {
        $w = $this->params->weights;
        $hardPenalty = $rating === Rating::Hard ? $w[15] : 1.0;
        $easyBonus = $rating === Rating::Easy ? $w[16] : 1.0;

        return max(self::MIN_STABILITY, $stability * (1
            + exp($w[8]) * (11 - $difficulty) * $stability ** -$w[9] * (exp($w[10] * (1 - $r)) - 1) * $hardPenalty * $easyBonus));
    }

    public function forgetStability(float $difficulty, float $stability, float $r): float
    {
        $w = $this->params->weights;
        $longTerm = $w[11] * $difficulty ** -$w[12] * (($stability + 1) ** $w[13] - 1) * exp($w[14] * (1 - $r));
        $shortTerm = $stability / exp($w[17] * $w[18]);

        return max(self::MIN_STABILITY, min($longTerm, $shortTerm));
    }

    public function shortTermStability(float $stability, Rating $rating): float
    {
        $w = $this->params->weights;

        return max(self::MIN_STABILITY, $stability * exp($w[17] * ($rating->value - 3 + $w[18])));
    }

    /**
     * Review state: Again lapses into relearning; Hard/Good/Easy get strictly increasing day intervals.
     *
     * @return array<int, SchedulingResult>
     */
    private function previewReview(CardState $card, CarbonImmutable $now, float $retention, float $elapsed, float $r): array
    {
        $s = (float) $card->stability;
        $d = (float) $card->difficulty;

        $results = [];
        $forget = $this->forgetStability($d, $s, $r);
        $results[Rating::Again->value] = $this->stepOrGraduate(
            $card, Rating::Again, $now, $retention, ScheduleState::Relearning, 0,
            $forget, $this->nextDifficulty($d, Rating::Again), $elapsed, $r, $card->lapses + 1,
        );

        $previous = 0;
        foreach ([Rating::Hard, Rating::Good, Rating::Easy] as $rating) {
            $stability = $this->recallStability($d, $s, $r, $rating);
            $days = max($this->intervalDays($stability, $retention, $card->fuzzSeed, $rating), $previous + 1);
            $days = min($days, $this->params->maximumInterval);
            $previous = $days;

            $results[$rating->value] = $this->result(
                $rating, ScheduleState::Review, 0, $stability, $this->nextDifficulty($d, $rating),
                $now, $days * 86400, $elapsed, $r, $card->reps + 1, $card->lapses,
            );
        }

        ksort($results);

        return $results;
    }

    private function stepOrGraduate(
        CardState $card, Rating $rating, CarbonImmutable $now, float $retention, ScheduleState $stepsState,
        int $currentStep, float $stability, float $difficulty, float $elapsed, ?float $r, int $lapses,
    ): SchedulingResult {
        $steps = $this->params->learningSteps;
        $last = count($steps) - 1;

        $step = match ($rating) {
            Rating::Again => 0,
            Rating::Hard => min($currentStep, max($last, 0)),
            Rating::Good => $currentStep + 1,
            Rating::Easy => null,
        };

        if ($steps === [] || $step === null || $step > $last) {
            $days = $this->intervalDays($stability, $retention, $card->fuzzSeed, $rating);

            return $this->result($rating, ScheduleState::Review, 0, $stability, $difficulty, $now, $days * 86400, $elapsed, $r, $card->reps + 1, $lapses);
        }

        return $this->result($rating, $stepsState, $step, $stability, $difficulty, $now, $steps[$step] * 60, $elapsed, $r, $card->reps + 1, $lapses);
    }

    /** Whole days: I(r, S), fuzzed, rounded and clamped to [1, maximumInterval]. */
    private function intervalDays(float $stability, float $retention, string $seed, Rating $rating): int
    {
        $interval = $this->rawInterval($stability, $retention);

        if ($this->params->enableFuzz && $interval >= 2.5) {
            // Deterministic per item and review: u ∈ [0, 1] → factor ∈ [1 - range, 1 + range].
            $u = (crc32($seed.':'.$rating->value) % 10001) / 10000;
            $interval *= 1 + (2 * $u - 1) * $this->params->fuzzRange;
        }

        return (int) min(max(round($interval), 1), $this->params->maximumInterval);
    }

    private function result(
        Rating $rating, ScheduleState $state, int $step, float $stability, float $difficulty,
        CarbonImmutable $now, int $seconds, float $elapsed, ?float $r, int $reps, int $lapses,
    ): SchedulingResult {
        return new SchedulingResult(
            rating: $rating,
            state: $state,
            step: $step,
            stability: $stability,
            difficulty: $difficulty,
            dueAt: $now->addSeconds($seconds),
            intervalSeconds: $seconds,
            scheduledDays: $seconds / 86400,
            elapsedDays: $elapsed,
            retrievability: $r,
            reps: $reps,
            lapses: $lapses,
        );
    }

    private function elapsedDays(CardState $card, CarbonImmutable $now): float
    {
        if ($card->lastReviewedAt === null) {
            return 0.0;
        }

        return max(0.0, $card->lastReviewedAt->diffInSeconds($now)) / 86400;
    }

    private function clampDifficulty(float $difficulty): float
    {
        return min(max($difficulty, 1.0), 10.0);
    }
}
