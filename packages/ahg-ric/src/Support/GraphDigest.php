<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * What a graph says, independent of triple order and blank node labels (30 Nov 2026). openric:rebuild-graph compares
 * the live graph with the last build by this, so a changed value is seen even when the number of triples is the same.
 * Both sides are N-Triples written by the same Fuseki, so literals are spelled alike.
 */

namespace AhgRic\Support;

final class GraphDigest
{
    /** Each blank node is described by its neighbourhood this many steps out. */
    private const ROUNDS = 6;

    /** @return array<int, array{string, string, string}> subject, predicate, object as written */
    public static function triples(string $ntriples): array
    {
        $out = [];
        foreach (explode("\n", $ntriples) as $line) {
            if (preg_match('/^(\S+)\s+(\S+)\s+(.+?)\s*\.\s*$/u', $line, $m) && $line[0] !== '#') {
                $out[] = [$m[1], $m[2], $m[3]];
            }
        }
        return $out;
    }

    // ponytail: holds the whole graph in memory, fine at tens of thousands of triples; compare in SPARQL past a million.
    public static function of(string $ntriples): string
    {
        $triples = self::triples($ntriples);
        $colour = [];
        foreach ($triples as [$s, , $o]) {
            foreach ([$s, $o] as $t) {
                if (str_starts_with($t, '_:')) {
                    $colour[$t] = 'b';
                }
            }
        }
        for ($i = 0; $i < self::ROUNDS && $colour; $i++) {
            $near = array_fill_keys(array_keys($colour), []);
            foreach ($triples as [$s, $p, $o]) {
                if (isset($colour[$s])) {
                    $near[$s][] = "> $p " . ($colour[$o] ?? $o);
                }
                if (isset($colour[$o])) {
                    $near[$o][] = "< $p " . ($colour[$s] ?? $s);
                }
            }
            foreach ($near as $b => $lines) {
                sort($lines, SORT_STRING);
                $colour[$b] = '_:' . hash('sha256', implode("\n", $lines));
            }
        }
        $lines = array_map(fn ($t) => ($colour[$t[0]] ?? $t[0]) . " $t[1] " . ($colour[$t[2]] ?? $t[2]), $triples);
        sort($lines, SORT_STRING);
        return hash('sha256', implode("\n", $lines));
    }

    /**
     * The graph without these entities: every triple that names one, and every blank node attached to one, with what
     * hangs from it. A blank node that only points at a withdrawn entity goes too, since it may repeat its name.
     *
     * @param  string[]  $iris
     */
    public static function without(string $ntriples, array $iris): string
    {
        $triples = self::triples($ntriples);
        $drop = array_fill_keys(array_map(fn ($i) => "<$i>", $iris), true);
        foreach ($triples as [$s, , $o]) {
            if (isset($drop[$o]) && str_starts_with($s, '_:')) {
                $drop[$s] = true;
            }
        }
        do {
            $before = count($drop);
            foreach ($triples as [$s, , $o]) {
                if (isset($drop[$s]) && str_starts_with($o, '_:')) {
                    $drop[$o] = true;
                }
            }
        } while (count($drop) > $before);
        $keep = array_filter($triples, fn ($t) => !isset($drop[$t[0]]) && !isset($drop[$t[2]]));
        return implode('', array_map(fn ($t) => "$t[0] $t[1] $t[2] .\n", $keep));
    }
}
