<?php

namespace App\Tickets;

/**
 * The two ways to identify a ticket: the secret inside its QR code and the
 * short code printed under it.
 */
class TicketCode
{
    /** Marks a scanned value as one of ours, and which format it is in. */
    private const PREFIX = 'GTR1.';

    /** No 0/O, 1/I/L or U, so codes survive being read aloud or typed. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const LENGTH = 10;

    /** 256 random bits: nothing about the ticket can be read from or guessed for it. */
    public static function newToken(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function newCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isToken(string $value): bool
    {
        return preg_match('/^GTR1\.[A-Za-z0-9_-]{43}$/', $value) === 1;
    }

    /** What someone typed, as it is stored. Null when it can't be a ticket code. */
    public static function normalize(string $typed): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $typed));

        return strlen($code) === self::LENGTH && strspn($code, self::ALPHABET) === self::LENGTH ? $code : null;
    }

    /** ABCDE-FGHJK, the way it is printed. */
    public static function display(string $code): string
    {
        return implode('-', str_split($code, 5));
    }
}
