<?php

declare(strict_types=1);

namespace App\Domain;

/** One word of an event type or a pattern: a-z, A-Z, 0-9, `_` and `-`, at least one. */
final readonly class Word
{
    private const string LETTERS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';

    public static function is(string $word): bool
    {
        return $word !== '' && strspn($word, self::LETTERS) === strlen($word);
    }
}
