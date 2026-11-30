<?php

use App\Enums\ForgettingRisk;
use App\Enums\Rating;
use App\Enums\ScheduleState;
use App\Services\Revision\CardState;
use App\Services\Revision\FsrsParameters;
use App\Services\Revision\FsrsScheduler;
use Carbon\CarbonImmutable;

const FSRS5_WEIGHTS = [
    0.40255, 1.18385, 3.173, 15.69105, 7.1949, 0.5345, 1.4604, 0.0046, 1.54575, 0.1192,
    1.01925, 1.9395, 0.11, 0.29605, 2.2698, 0.2315, 2.9898, 0.51655, 0.6621,
];

function scheduler(bool $fuzz = false, int $maxInterval = 36500): FsrsScheduler
{
    return new FsrsScheduler(new FsrsParameters(FSRS5_WEIGHTS, [1, 10], $maxInterval, $fuzz, 0.05));
}

function now0(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC');
}

/** A graduated card last reviewed $days days before now0(). */
function reviewCard(float $stability = 10, float $difficulty = 5, float $days = 10, string $seed = 's'): CardState
{
    return new CardState(ScheduleState::Review, 0, $stability, $difficulty, now0()->subSeconds((int) round($days * 86400)), 5, 0, $seed);
}

function learningCard(int $step = 0, ScheduleState $state = ScheduleState::Learning, int $lapses = 0): CardState
{
    return new CardState($state, $step, 3.173, 5.282434, now0()->subMinutes(10), 1, $lapses);
}

describe('new cards', function () {
    // S0(G) = w[G-1];  D0(G) = w4 - e^(w5·(G-1)) + 1
    //   D0(1) = 7.1949 - e^0 + 1                 = 7.194900
    //   D0(2) = 7.1949 - e^0.5345 + 1 = 8.1949 - 1.706595 = 6.488305
    //   D0(3) = 8.1949 - e^1.069      = 8.1949 - 2.912466 = 5.282434
    //   D0(4) = 8.1949 - e^1.6035     = 8.1949 - 4.970398 = 3.224502
    it('rates a new card', function (Rating $rating, ScheduleState $state, int $step, int $seconds, float $s, float $d) {
        $result = scheduler()->schedule(new CardState, $rating, now0(), 0.9);

        expect($result->state)->toBe($state)
            ->and($result->step)->toBe($step)
            ->and($result->intervalSeconds)->toBe($seconds)
            ->and($result->dueAt->equalTo(now0()->addSeconds($seconds)))->toBeTrue()
            ->and($result->stability)->toEqualWithDelta($s, 1e-6)
            ->and($result->difficulty)->toEqualWithDelta($d, 1e-6)
            ->and($result->reps)->toBe(1)
            ->and($result->lapses)->toBe(0)
            ->and($result->retrievability)->toBeNull()
            ->and($result->elapsedDays)->toBe(0.0);
    })->with([
        'again: first step (1 min)' => [Rating::Again, ScheduleState::Learning, 0, 60, 0.40255, 7.1949],
        'hard: repeats the first step' => [Rating::Hard, ScheduleState::Learning, 0, 60, 1.18385, 6.488305],
        'good: next step (10 min)' => [Rating::Good, ScheduleState::Learning, 1, 600, 3.173, 5.282434],
        // At r = 0.9 the interval equals S: (S/F)(0.9^-2 - 1) = S·(81/19)·(19/81) = S → round(15.69105) = 16 days
        'easy: graduates at once' => [Rating::Easy, ScheduleState::Review, 0, 16 * 86400, 15.69105, 3.224502],
    ]);
});

describe('learning and relearning steps', function () {
    // Short-term stability S' = S·e^(w17·(G - 3 + w18)), S = 3.173
    //   Again: 3.173·e^(0.51655·(-1.3379)) = 3.173·e^-0.691092 = 3.173·0.501029 = 1.589764
    //   Good:  3.173·e^(0.51655·0.6621)    = 3.173·1.407771 = 4.466858
    //   Easy:  3.173·e^(0.51655·1.6621)    = 3.173·2.359755 = 7.487502 → round = 7 days
    it('moves through the steps', function (int $step, Rating $rating, ScheduleState $state, int $newStep, int $seconds, float $s) {
        $result = scheduler()->schedule(learningCard($step), $rating, now0(), 0.9);

        expect($result->state)->toBe($state)
            ->and($result->step)->toBe($newStep)
            ->and($result->intervalSeconds)->toBe($seconds)
            ->and($result->stability)->toEqualWithDelta($s, 1e-5)
            ->and($result->reps)->toBe(2);
    })->with([
        'again from step 1 goes back to step 0' => [1, Rating::Again, ScheduleState::Learning, 0, 60, 1.589764],
        'hard repeats step 0' => [0, Rating::Hard, ScheduleState::Learning, 0, 60, 3.173 * exp(0.51655 * (-1 + 0.6621))],
        'hard repeats step 1' => [1, Rating::Hard, ScheduleState::Learning, 1, 600, 3.173 * exp(0.51655 * (-1 + 0.6621))],
        'good advances to step 1' => [0, Rating::Good, ScheduleState::Learning, 1, 600, 4.466858],
        'good after the last step graduates' => [1, Rating::Good, ScheduleState::Review, 0, 4 * 86400, 4.466858],
        'easy graduates from any step' => [0, Rating::Easy, ScheduleState::Review, 0, 7 * 86400, 7.487502],
    ]);

    it('keeps relearning cards in relearning until they graduate, without adding lapses', function () {
        $card = learningCard(0, ScheduleState::Relearning, lapses: 2);
        $s = scheduler();

        expect($s->schedule($card, Rating::Again, now0(), 0.9)->state)->toBe(ScheduleState::Relearning)
            ->and($s->schedule($card, Rating::Good, now0(), 0.9)->state)->toBe(ScheduleState::Relearning)
            ->and($s->schedule($card, Rating::Good, now0(), 0.9)->lapses)->toBe(2)
            ->and($s->schedule(learningCard(1, ScheduleState::Relearning), Rating::Good, now0(), 0.9)->state)->toBe(ScheduleState::Review)
            ->and($s->schedule($card, Rating::Easy, now0(), 0.9)->state)->toBe(ScheduleState::Review);
    });

    it('updates difficulty during the steps', function () {
        // D' = w7·D0(4) + (1 - w7)·(D + ΔD·(10 - D)/9), ΔD = -w6·(G - 3); Good: ΔD = 0
        // D' = 0.0046·3.224502 + 0.9954·5.282434 = 5.272968
        expect(scheduler()->schedule(learningCard(), Rating::Good, now0(), 0.9)->difficulty)->toEqualWithDelta(5.272968, 1e-5);
    });
});

describe('review cards', function () {
    // S = 10, D = 5, 10 days elapsed: R = (1 + (19/81)·10/10)^-0.5 = (100/81)^-0.5 = 0.9
    it('computes recall stability for Hard, Good and Easy (FSRS-5)', function () {
        // S' = S·(1 + e^w8·(11 - D)·S^-w9·(e^(w10·(1 - R)) - 1)·[w15|w16])
        //    e^1.54575 = 4.691725, 6, 10^-0.1192 = 0.760123, e^0.101925 - 1 = 0.107300
        //    increment = 4.691725·6·0.760123·0.107300 = 2.295426
        //   Good: 10·(1 + 2.295426)          = 32.954264 → 33 days
        //   Hard: 10·(1 + 2.295426·0.2315)   = 15.313912 → 15 days
        //   Easy: 10·(1 + 2.295426·2.9898)   = 78.628658 → 79 days
        $p = scheduler()->preview(reviewCard(), now0(), 0.9);

        expect($p[2]->stability)->toEqualWithDelta(15.313912, 1e-5)
            ->and($p[3]->stability)->toEqualWithDelta(32.954264, 1e-5)
            ->and($p[4]->stability)->toEqualWithDelta(78.628658, 1e-5)
            ->and($p[2]->intervalSeconds)->toBe(15 * 86400)
            ->and($p[3]->intervalSeconds)->toBe(33 * 86400)
            ->and($p[4]->intervalSeconds)->toBe(79 * 86400)
            ->and($p[3]->retrievability)->toEqualWithDelta(0.9, 1e-9)
            ->and($p[3]->elapsedDays)->toEqualWithDelta(10.0, 1e-9)
            ->and($p[3]->state)->toBe(ScheduleState::Review)
            // D'(Good) = 0.0046·3.224502 + 0.9954·5 = 4.991833
            ->and($p[3]->difficulty)->toEqualWithDelta(4.991833, 1e-5);
    });

    it('lapses on Again into relearning with the forget stability', function () {
        // long-term: w11·D^-w12·((S+1)^w13 - 1)·e^(w14·(1 - R)) = 1.9395·5^-0.11·(11^0.29605 - 1)·e^0.22698 = 2.107696
        // short-term cap: S / e^(w17·w18) = 10 / e^0.342008 = 7.103427  → min = 2.107696
        // D'(Again) = 0.0046·3.224502 + 0.9954·(5 + 2.9208·5/9) = 6.607035
        $result = scheduler()->schedule(reviewCard(), Rating::Again, now0(), 0.9);

        expect($result->state)->toBe(ScheduleState::Relearning)
            ->and($result->step)->toBe(0)
            ->and($result->intervalSeconds)->toBe(60)
            ->and($result->lapses)->toBe(1)
            ->and($result->reps)->toBe(6)
            ->and($result->stability)->toEqualWithDelta(2.107696, 1e-5)
            ->and($result->difficulty)->toEqualWithDelta(6.607035, 1e-5);
    });

    it('keeps intervals strictly increasing Again < Hard < Good < Easy', function (float $s, float $d, float $days) {
        $p = scheduler(fuzz: true)->preview(reviewCard($s, $d, $days, "seed-$s-$d"), now0(), 0.9);

        expect($p[1]->intervalSeconds)->toBeLessThan($p[2]->intervalSeconds)
            ->and($p[2]->intervalSeconds)->toBeLessThan($p[3]->intervalSeconds)
            ->and($p[3]->intervalSeconds)->toBeLessThan($p[4]->intervalSeconds);
    })->with([
        'young card' => [1.0, 5, 1],
        'tiny stability, hard card' => [0.05, 10, 0.5],
        'mature card' => [120, 3, 150],
        'reviewed early' => [30, 6, 2],
    ]);

    it('gives shorter intervals for a higher desired retention', function () {
        // I(r, S) = (S/F)·(r^-2 - 1) with S = 32.954264 (Good): r = 0.8 → 79.02, 0.9 → 32.95, 0.95 → 15.18
        $s = scheduler();
        $at = fn (float $r) => $s->schedule(reviewCard(), Rating::Good, now0(), $r)->intervalSeconds / 86400;

        expect($at(0.95))->toBe(15)
            ->and($at(0.9))->toBe(33)
            ->and($at(0.8))->toBe(79)
            ->and($at(0.97))->toBeLessThan($at(0.9));
    });

    it('clamps intervals to [1 day, maximum]', function () {
        $long = scheduler()->schedule(reviewCard(50000, 1, 50000), Rating::Easy, now0(), 0.7);
        $capped = scheduler(maxInterval: 100)->schedule(reviewCard(500, 5, 500), Rating::Good, now0(), 0.9);
        $short = scheduler()->schedule(new CardState, Rating::Easy, now0(), 0.97); // I ≈ 15.69·0.39 still ≥ 1
        $tiny = scheduler()->schedule(learningCard(1), Rating::Good, now0(), 0.97);

        expect($long->intervalSeconds)->toBe(36500 * 86400)
            ->and($capped->intervalSeconds)->toBe(100 * 86400)
            ->and($short->intervalSeconds)->toBeGreaterThanOrEqual(86400)
            ->and($tiny->intervalSeconds)->toBeGreaterThanOrEqual(86400);
    });

    it('keeps difficulty within [1, 10]', function () {
        $s = scheduler();

        expect($s->schedule(reviewCard(10, 10), Rating::Again, now0(), 0.9)->difficulty)->toBeLessThanOrEqual(10.0)
            ->and($s->schedule(reviewCard(10, 1), Rating::Easy, now0(), 0.9)->difficulty)->toBeGreaterThanOrEqual(1.0);
    });
});

describe('fuzz', function () {
    it('is deterministic per seed and within ±5%', function () {
        $s = scheduler(fuzz: true);
        $a = $s->schedule(reviewCard(seed: 'one'), Rating::Good, now0(), 0.9)->intervalSeconds / 86400;
        $again = $s->schedule(reviewCard(seed: 'one'), Rating::Good, now0(), 0.9)->intervalSeconds / 86400;

        $seen = [];
        foreach (range(1, 40) as $i) {
            $days = $s->schedule(reviewCard(seed: "card-$i"), Rating::Good, now0(), 0.9)->intervalSeconds / 86400;
            expect($days)->toBeGreaterThanOrEqual(31)->toBeLessThanOrEqual(35); // 32.95 ± 5% = [31.31, 34.60], rounded
            $seen[$days] = true;
        }

        expect($a)->toBe($again)->and(count($seen))->toBeGreaterThan(1);
    });

    it('matches the preview exactly', function () {
        $s = scheduler(fuzz: true);
        $card = reviewCard(25, 4, 30, 'preview');
        $preview = $s->preview($card, now0(), 0.9);

        foreach (Rating::cases() as $rating) {
            expect($s->schedule($card, $rating, now0(), 0.9)->intervalSeconds)->toBe($preview[$rating->value]->intervalSeconds);
        }
    });

    it('leaves learning steps alone', function () {
        expect(scheduler(fuzz: true)->schedule(new CardState(fuzzSeed: 'x'), Rating::Good, now0(), 0.9)->intervalSeconds)->toBe(600);
    });
});

describe('retrievability and forgetting risk', function () {
    it('computes R(t, S) = (1 + F·t/S)^C', function () {
        $s = scheduler();

        // R(10, 10) = 0.9; R(20, 10) = (1 + 38/81)^-0.5 = 0.825029
        expect($s->retrievability(reviewCard(10, 5, 10), now0()))->toEqualWithDelta(0.9, 1e-9)
            ->and($s->retrievability(reviewCard(10, 5, 20), now0()))->toEqualWithDelta(0.825029, 1e-6)
            ->and($s->forgettingRisk(reviewCard(10, 5, 20), now0()))->toEqualWithDelta(0.174971, 1e-6)
            ->and($s->retrievability(reviewCard(10, 5, 0), now0()))->toEqualWithDelta(1.0, 1e-9)
            ->and($s->retrievability(new CardState, now0()))->toBeNull()
            ->and($s->forgettingRisk(new CardState, now0()))->toBeNull();
    });

    it('buckets risk as low < 0.1 ≤ medium < 0.3 ≤ high', function (float $risk, ForgettingRisk $bucket) {
        expect(ForgettingRisk::fromRisk($risk))->toBe($bucket);
    })->with([
        [0.0, ForgettingRisk::Low],
        [0.0999, ForgettingRisk::Low],
        [0.1, ForgettingRisk::Medium],
        [0.2999, ForgettingRisk::Medium],
        [0.3, ForgettingRisk::High],
        [0.9, ForgettingRisk::High],
    ]);

    it('converts a retrievability threshold into an elapsed/stability ratio', function () {
        // t/S = (r^-2 - 1)/F: r = 0.9 → 1 exactly; r = 0.7 → (1/0.49 - 1)·81/19 = 4.437164
        $s = scheduler();

        expect($s->elapsedRatioFor(0.9))->toEqualWithDelta(1.0, 1e-9)
            ->and($s->elapsedRatioFor(0.7))->toEqualWithDelta(4.437164, 1e-6)
            ->and($s->retrievabilityAt(4.437164 * 10, 10))->toEqualWithDelta(0.7, 1e-6);
    });
});

it('rejects a parameter set without 19 weights', function () {
    new FsrsParameters([1.0, 2.0]);
})->throws(InvalidArgumentException::class);
