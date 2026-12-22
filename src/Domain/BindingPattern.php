<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A pattern of event types as RabbitMQ's topic exchange binds them: words joined by dots, `*` for
 * exactly one word, `#` for any number of words, none included.
 */
final readonly class BindingPattern
{
    /** @param non-empty-list<string> $words */
    private function __construct(private array $words)
    {
    }

    public static function from(string $pattern): self|InvalidPattern
    {
        $words = explode('.', $pattern);
        foreach ($words as $word) {
            if ($word !== '*' && $word !== '#' && !Word::is($word)) {
                return new InvalidPattern($pattern);
            }
        }

        return new self($words);
    }

    public function matches(EventType $type): bool
    {
        return self::match($this->words, explode('.', $type->asString()));
    }

    /** Whether it has a word of its own; one of wildcards only is for every event. */
    public function namesSomething(): bool
    {
        return array_diff($this->words, ['*', '#']) !== [];
    }

    public function asString(): string
    {
        return implode('.', $this->words);
    }

    public function equals(self $other): bool
    {
        return $this->words === $other->words;
    }

    /**
     * @param list<string> $pattern
     * @param list<string> $words
     */
    private static function match(array $pattern, array $words): bool
    {
        if ($pattern === []) {
            return $words === [];
        }
        $rest = array_slice($pattern, 1);
        if ($pattern[0] === '#') {
            return self::match($rest, $words) || ($words !== [] && self::match($pattern, array_slice($words, 1)));
        }

        return $words !== []
            && ($pattern[0] === '*' || $pattern[0] === $words[0])
            && self::match($rest, array_slice($words, 1));
    }
}
