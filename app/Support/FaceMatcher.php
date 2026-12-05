<?php

namespace App\Support;

class FaceMatcher
{
    public const EMBEDDING_LENGTH = 128;

    public static function matches(array $candidate, array $reference, float $threshold): bool
    {
        if (count($candidate) !== self::EMBEDDING_LENGTH || count($reference) !== self::EMBEDDING_LENGTH) {
            return false;
        }

        $similarity = 0.0;
        foreach ($candidate as $index => $value) {
            if (! is_numeric($value) || ! is_numeric($reference[$index])) {
                return false;
            }

            $similarity += (float) $value * (float) $reference[$index];
        }

        return $similarity >= $threshold;
    }
}
