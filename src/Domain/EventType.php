<?php

declare(strict_types=1);

namespace App\Domain;

/** An event's type, `service.entity.pastTenseAction` (contract/events.md): words joined by dots. */
final readonly class EventType
{
    public const int LONGEST = 255;

    private function __construct(private string $type)
    {
    }

    public static function from(string $type): self|InvalidEvent
    {
        $words = explode('.', $type);
        if (count($words) < 2 || strlen($type) > self::LONGEST) {
            return new InvalidEvent('its type is not words joined by dots, at most 255 characters');
        }
        foreach ($words as $word) {
            if (!Word::is($word)) {
                return new InvalidEvent('its type has a word that is not a-z, A-Z, 0-9, _ or -');
            }
        }

        return new self($type);
    }

    /** What happened: the last word (`imported`, `failed`). */
    public function action(): string
    {
        $words = explode('.', $this->type);

        return $words[count($words) - 1];
    }

    public function asString(): string
    {
        return $this->type;
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type;
    }
}
