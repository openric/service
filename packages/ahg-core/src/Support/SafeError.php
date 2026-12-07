<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * What an API caller may see of an exception. Our own validation throws
 * plain InvalidArgumentException, RuntimeException or DomainException with a
 * message written for the caller, so that message is passed on. Anything
 * else (a database error, a file-system error, a library fault) can carry
 * SQL, table names or paths, so the caller gets a fixed sentence and a
 * reference, and the full text goes only to the log under that reference.
 * The match is on the exact class: QueryException is a RuntimeException too.
 */

namespace AhgCore\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SafeError
{
    public const GENERIC = 'The server could not complete this request. Quote the reference when you report it.';

    private const SAFE = [\InvalidArgumentException::class, \RuntimeException::class, \DomainException::class];

    public static function isSafe(\Throwable $e): bool
    {
        return in_array(get_class($e), self::SAFE, true) || $e instanceof ValidationException;
    }

    /** Logs the exception and returns the reference to give the caller. */
    public static function reference(\Throwable $e, string $context): string
    {
        $ref = Str::lower(Str::random(12));
        Log::error("[{$context}] reference {$ref}", [
            'class' => get_class($e),
            'error' => $e->getMessage(),
            'at'    => $e->getFile() . ':' . $e->getLine(),
        ]);

        return $ref;
    }

    /** The message the caller may see: the exception's own if safe, else the generic sentence with a logged reference. */
    public static function message(\Throwable $e, string $context): string
    {
        return self::isSafe($e) ? $e->getMessage() : self::GENERIC . ' Reference: ' . self::reference($e, $context) . '.';
    }
}
