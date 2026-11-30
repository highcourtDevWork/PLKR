<?php

namespace App\Enums;

/**
 * Where an item is in the revision cycle. Stored as a TINYINT; the API sends the lowercase name.
 */
enum ScheduleState: int
{
    case New = 0;
    case Learning = 1;
    case Review = 2;
    case Relearning = 3;

    /** The API name: new, learning, review, relearning. */
    public function label(): string
    {
        return strtolower($this->name);
    }

    public static function fromLabel(string $label): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->label() === $label) {
                return $case;
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function labels(): array
    {
        return array_map(fn (self $s) => $s->label(), self::cases());
    }

    /** Short-term steps (minutes apart), before the item graduates to day intervals. */
    public function isInSteps(): bool
    {
        return $this === self::Learning || $this === self::Relearning;
    }
}
