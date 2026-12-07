<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The one base of every identifier (IRI) the service sends. It is the setting
 * ahg-ric.base_uri (RIC_BASE_URI), falling back to the service's address
 * (APP_URL), and never the host a request came in on: a second name for the
 * service, or a forged Host header, must not mint a second set of identifiers.
 * The base may differ from the address, as https://w3id.org/openric does.
 */

namespace AhgRic\Support;

final class Iri
{
    /** The base, without a trailing slash. */
    public static function base(): string
    {
        return rtrim((string) (config('ahg-ric.base_uri') ?: config('app.url')), '/');
    }

    /** The IRI of a path under the base, such as for('/actor/'.$slug). */
    public static function for(string $path): string
    {
        return self::base() . '/' . ltrim($path, '/');
    }

    /** Whether an absolute IRI is this service's own: under the identifier base or the service's address. */
    public static function isOurs(string $value): bool
    {
        $host = parse_url($value, PHP_URL_HOST);

        return is_string($host) && in_array($host, [
            parse_url(self::base(), PHP_URL_HOST),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ], true);
    }
}
