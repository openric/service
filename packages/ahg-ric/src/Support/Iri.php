<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The base of every entity IRI the service writes, kept apart from the address it answers on (move to
 * ric.openric.org, stage 2, 17 December 2026). RIC_BASE_URI gives it, for example https://w3id.org/openric,
 * whose redirects reach the service wherever it runs; without it, the service's own address, as before.
 */

namespace AhgRic\Support;

final class Iri
{
    public static function base(): string
    {
        $base = (string) config('ahg-ric.iri_base', '');

        return rtrim($base !== '' ? $base : url('/'), '/');
    }

    /** The IRI of an entity path such as /actor/{slug}. */
    public static function to(string $path): string
    {
        return self::base().'/'.ltrim($path, '/');
    }
}
