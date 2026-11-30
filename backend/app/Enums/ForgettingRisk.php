<?php

namespace App\Enums;

/** Forgetting risk (1 − R) bucketed for the UI: low < 0.1 ≤ medium < 0.3 ≤ high. */
enum ForgettingRisk: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public static function fromRisk(float $risk): self
    {
        return match (true) {
            $risk < 0.1 => self::Low,
            $risk < 0.3 => self::Medium,
            default => self::High,
        };
    }

    /** Lower bound of the bucket's risk (inclusive), and upper bound (exclusive, null = none). */
    public function lowerBound(): float
    {
        return match ($this) {
            self::Low => 0.0,
            self::Medium => 0.1,
            self::High => 0.3,
        };
    }

    public function upperBound(): ?float
    {
        return match ($this) {
            self::Low => 0.1,
            self::Medium => 0.3,
            self::High => null,
        };
    }
}
