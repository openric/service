<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Tombstones (29 Nov 2026): an entity that was in the published graph and has since been withdrawn or deleted answers
 * 410 Gone with a short stub, not 404, so a reference to it says what happened (Kuboyama, Records in Contexts: An
 * Introduction, 7.8: "keeping a response at the IRI that says it has been removed"). The register is written by
 * openric:rebuild-graph, which alone knows what was published before: an entity that dropped out of the last build and
 * now answers 404. Until the next rebuild has registered it (up to a day) the last build's own list says it was
 * published, so it answers 410 from the moment it is withdrawn (30 Nov 2026), without a date, which nothing records
 * yet. A draft that was never published is in neither, so it still answers 404 like a missing one.
 * The stub names no title or other content, only the identifier the caller already used and the date.
 */

namespace AhgRic\Support;

use Illuminate\Http\JsonResponse;

final class Tombstones
{
    /** API types the register covers, as openric:rebuild-graph names them. */
    public const TYPES = ['records', 'agents', 'repositories', 'functions', 'places', 'rules', 'activities', 'instantiations'];

    private static function file(?string $dataset = null, string $name = 'withdrawn.json'): string
    {
        return storage_path('app/openric-graph/' . ($dataset ?? (string) config('ahg-ric.fuseki.dataset')) . '/' . $name);
    }

    /** @return array<string, string> "type/key" => date first found withdrawn */
    public static function all(?string $dataset = null): array
    {
        $file = self::file($dataset);
        return is_readable($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /** The date an entity was found withdrawn, or null when it never was published and withdrawn. */
    public static function withdrawnAt(string $type, string $key): ?string
    {
        return self::all()["$type/$key"] ?? null;
    }

    /** Whether the last build published the entity. */
    private static function inLastBuild(string $type, string $key): bool
    {
        $file = self::file(null, 'last.json');
        $last = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        return in_array($key, array_map('strval', $last['ids'][$type] ?? []), true);
    }

    /** The 410 for an entity that answers 404 now but was published, or null when it never was. */
    public static function answer(string $type, string $key): ?JsonResponse
    {
        $date = self::withdrawnAt($type, $key);
        return $date !== null || self::inLastBuild($type, $key) ? self::gone($type, $key, $date) : null;
    }

    /**
     * Add the entities found withdrawn in this build, and drop any that are published again.
     *
     * @param  string[]  $withdrawn  "type/key" each
     * @param  array<string, string[]>  $published  type => keys in this build
     */
    public static function record(string $dataset, array $withdrawn, array $published): void
    {
        $all = self::all($dataset);
        foreach ($withdrawn as $entry) {
            $all[$entry] ??= date('Y-m-d');
        }
        foreach ($published as $type => $keys) {
            foreach ($keys as $key) {
                unset($all["$type/$key"]);
            }
        }
        ksort($all);
        file_put_contents(self::file($dataset), json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public static function gone(string $type, string $key, ?string $date): JsonResponse
    {
        return ProblemDetails::build(ProblemDetails::TYPE_BASE . 'withdrawn', 'Withdrawn', 410,
            'This entity was published and has since been withdrawn.', ['entity' => "$type/$key"] + ($date ? ['withdrawn' => $date] : []));
    }
}
