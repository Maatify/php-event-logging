<?php

declare(strict_types=1);

namespace Maatify\EventLogging\Common;

/**
 * Recognizes names of one-time codes and session secrets.
 *
 * Only the last words of a name count, because `session_id` holds a secret and `session_count` does not.
 *
 * @internal
 */
final class SecretKeyName
{
    /** Matches the words of a name, in lowercase and joined with `_`. */
    private const string PATTERN = '/
        (?:^|_)(?:
            [th]?otps?
            | pins?
            | pass_?codes?
            | one_?time_?(?:code|pass|pin)s?
            | (?:otp|pin|verification|verify|confirmation|confirm|authentication|auth|authorization|login|sign_?in|access
                |security|recovery|backup|reset|activation|sms|mfa|2_?fa|tfa|two_?fa(?:ctor)?|step_?up)_?codes?
            | session
            | (?:php|j)?sess(?:ion)?_?(?:id|key|cookie)s?
        )$
        | ^(?:connect_)?sid$
        | ^(?:set_)?cookie$
        /x';

    /** A flag or null cannot hold a secret, so `require_otp => true` is no secret. */
    public static function holdsSecret(string $key, mixed $value): bool
    {
        return $value !== null && ! is_bool($value) && self::matches($key);
    }

    /** Words end at any other character and where the letter case shows it, as in `sessionId`. A number at the end is ignored. */
    public static function matches(string $name): bool
    {
        $words = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|[^A-Za-z0-9]+/', '_', $name);

        return preg_match(self::PATTERN, trim(rtrim(strtolower($words), '0..9_'), '_')) === 1;
    }
}
