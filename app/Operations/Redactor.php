<?php

namespace App\Operations;

/** Takes personal data and secrets out of anything that is about to be written down. */
class Redactor
{
    private const SECRET_KEYS = '/pass(word|key)?|secret|token|authori[sz]ation|cookie|credential|api.?key|csrf|xsrf|otp|^code$|^ticket$|phone|e?mail/i';

    private const PATTERNS = [
        // Ticket tokens first: whoever has one can walk in.
        '/GTR1\.[A-Za-z0-9_-]+/' => '[ticket]',
        '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i' => '$1 [secret]',
        '/([a-z][a-z0-9+.-]*:\/\/)[^\s\/@:]+:[^\s\/@]+@/i' => '$1[secret]@',
        '/\b(password|passkey|secret|token|api_?key|consumer_?key|signature)(["\']?\s*[=:]\s*["\']?)[^\s"\'&,;]+/i' => '$1$2[secret]',
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i' => '[email]',
        '/(?<![\w.-])(?:\+?254|0)[17]\d{8}(?!\d)/' => '[phone]',
        '/\bbase64:[A-Za-z0-9+\/=]{20,}/' => '[secret]',
    ];

    public static function text(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function data(array $data, int $depth = 0): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $clean[$key] = match (true) {
                $depth > 6 => '[nested]',
                is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1 && ! is_bool($value) && $value !== null => '[removed]',
                is_array($value) => self::data($value, $depth + 1),
                is_string($value) => self::text($value),
                default => $value,
            };
        }

        return $clean;
    }
}
