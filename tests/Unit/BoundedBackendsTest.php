<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Bounded backends (15 Dec 2026): nothing the service calls out to can hold a worker for good. Every outside program
 * runs under a time limit and leaves no process behind; every HTTP call has a timeout; and every socket a test binds
 * is closed again. The scans read the source, so a new call without a limit fails here before it reaches the site.
 */

namespace Tests\Unit;

use AhgCore\Support\Bounded;
use PHPUnit\Framework\TestCase;

class BoundedBackendsTest extends TestCase
{
    /** Program launches allowed without a limit, and why. */
    private const UNBOUNDED_ALLOWED = [
        "'which " => 'looks up a path, returns at once',
        "'command -v " => 'looks up a path, returns at once',
        'pgrep -f ' => 'lists processes, returns at once',
        // The admin sync is started in the background on purpose and runs for as long as the sync takes.
        'shell_exec($cmd));' => 'RicController::ajaxSync, admin only, background by design',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, string> path => source, for the service's own code */
    private static function sources(): array
    {
        $out = [];
        foreach ([...glob(self::root().'/packages/*/src', GLOB_ONLYDIR), self::root().'/app'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->getExtension() === 'php') {
                    $out[substr($f->getPathname(), strlen(self::root()) + 1)] = (string) file_get_contents($f->getPathname());
                }
            }
        }

        return $out;
    }

    /** @return int[] pids whose command line contains $needle */
    private static function processesWith(string $needle): array
    {
        $found = [];
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $file) {
            $cmd = str_replace("\0", ' ', (string) @file_get_contents($file));
            if (str_contains($cmd, $needle) && ! str_contains($cmd, 'timeout -k')) {
                $found[] = (int) basename(dirname($file));
            }
        }

        return $found;
    }

    public function test_a_hanging_program_is_stopped_at_its_limit(): void
    {
        $t = microtime(true);
        exec(Bounded::command('sleep 30', 1), $out, $rc);
        $this->assertLessThan(5, microtime(true) - $t);
        $this->assertSame(124, $rc, 'timeout reports that it stopped the program');
    }

    public function test_a_program_that_ignores_term_is_killed_and_leaves_nothing_behind(): void
    {
        $marker = sprintf('29.%06d', random_int(1, 999999)); // a sleep length no other process uses
        $t = microtime(true);
        exec(Bounded::command("sh -c 'trap \"\" TERM; exec sleep $marker'", 1).' 2>&1', $out, $rc);
        $this->assertLessThan(8, microtime(true) - $t);
        $this->assertSame(137, $rc, 'killed two seconds after TERM was ignored');
        $this->assertSame([], self::processesWith("sleep $marker"), 'no child process is left running');
    }

    public function test_every_program_the_service_starts_has_a_limit(): void
    {
        $bare = [];
        foreach (self::sources() as $path => $src) {
            foreach (explode("\n", $src) as $n => $line) {
                if (! preg_match('/(?<![\w>:])(exec|shell_exec|system|passthru|proc_open|popen)\(/', $line)) {
                    continue;
                }
                if (str_contains($line, 'Bounded::command(')) {
                    continue;
                }
                foreach (array_keys(self::UNBOUNDED_ALLOWED) as $allowed) {
                    if (str_contains($line, $allowed)) {
                        continue 2;
                    }
                }
                $bare[] = "$path:".($n + 1).': '.trim($line);
            }
        }
        $this->assertSame([], $bare, 'wrap each in AhgCore\Support\Bounded::command()');
    }

    public function test_every_http_call_has_a_timeout(): void
    {
        $missing = [];
        foreach (self::sources() as $path => $src) {
            if (substr_count($src, 'curl_init(') > substr_count($src, 'CURLOPT_TIMEOUT ') + substr_count($src, 'CURLOPT_TIMEOUT=')) {
                $missing[] = "$path: a curl call without CURLOPT_TIMEOUT";
            }
            // Each Http:: chain, up to the end of its statement, sets a timeout.
            preg_match_all('/Http::[^;]*;/s', $src, $m);
            foreach ($m[0] as $chain) {
                if (! str_contains($chain, 'timeout(') && ! str_contains($chain, '::fake(')) {
                    $missing[] = "$path: ".strtok($chain, "\n");
                }
            }
            preg_match_all('/new (?:\\\\?GuzzleHttp\\\\)?Client\(\[[^\]]*\]/s', $src, $m);
            foreach ($m[0] as $client) {
                if (! str_contains($client, "'timeout'")) {
                    $missing[] = "$path: a Guzzle client without a timeout";
                }
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_every_socket_a_test_binds_is_closed(): void
    {
        $open = [];
        foreach ([...glob(self::root().'/tests/*/*.php'), ...glob(self::root().'/packages/*/tests/*/*.php')] as $file) {
            $src = (string) file_get_contents($file);
            if (substr_count($src, 'stream_socket_server(') + substr_count($src, 'socket_bind(') > substr_count($src, 'fclose(') + substr_count($src, 'socket_close(')) {
                $open[] = substr($file, strlen(self::root()) + 1);
            }
        }
        $this->assertSame([], $open);
    }
}
