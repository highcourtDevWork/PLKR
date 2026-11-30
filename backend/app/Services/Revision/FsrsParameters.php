<?php

namespace App\Services\Revision;

use InvalidArgumentException;

/** Scheduler parameters (config/fsrs.php). A value object so FsrsScheduler never reads config itself. */
final readonly class FsrsParameters
{
    /**
     * @param  list<float>  $weights  the 19 FSRS-5 weights
     * @param  list<int>  $learningSteps  minutes
     */
    public function __construct(
        public array $weights,
        public array $learningSteps = [1, 10],
        public int $maximumInterval = 36500,
        public bool $enableFuzz = true,
        public float $fuzzRange = 0.05,
    ) {
        if (count($weights) !== 19) {
            throw new InvalidArgumentException('FSRS-5 needs exactly 19 weights.');
        }
    }

    /**
     * @param  array{weights: list<float|int>, learning_steps?: list<int>, maximum_interval?: int, enable_fuzz?: bool, fuzz_range?: float}  $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            weights: array_map('floatval', $config['weights']),
            learningSteps: array_map('intval', $config['learning_steps'] ?? [1, 10]),
            maximumInterval: (int) ($config['maximum_interval'] ?? 36500),
            enableFuzz: (bool) ($config['enable_fuzz'] ?? true),
            fuzzRange: (float) ($config['fuzz_range'] ?? 0.05),
        );
    }
}
