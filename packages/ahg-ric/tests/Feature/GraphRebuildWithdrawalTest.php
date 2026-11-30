<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * A large withdrawal must leave the public SPARQL graph (29 November 2026). Until then the rebuild refused any new
 * graph under half the last one's size, and kept the old graph when the API listed nothing, so withdrawing most
 * records kept them queryable in SPARQL with no end. A shrink is now accepted when every entity that dropped out
 * answers 404 (withdrawn or deleted); if one still answers, the lists broke, and the old graph is kept as before.
 * Fuseki is faked: the test reads which SPARQL Update the command sends. The Workbench inbox is a temporary folder:
 * the refused rebuilds raise an alert, and until 30 Nov 2026 those went to the real inbox and became CallHub calls
 * (CH-001090, CH-001091).
 */

namespace Tests\Feature;

use AhgRic\Http\Controllers\LinkedDataApiController;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GraphRebuildWithdrawalTest extends TestCase
{
    private const DATASET = 'test-withdrawal';

    private string $dir;

    /** SPARQL Updates the command sent to the faked Fuseki. */
    private array $updates = [];

    private string $inbox;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ahg-ric.fuseki.dataset' => self::DATASET, 'ahg-ric.fuseki.url' => 'http://fuseki.test']);
        $this->dir = storage_path('app/openric-graph/'.self::DATASET);
        @mkdir($this->dir, 0775, true);
        array_map('unlink', glob($this->dir.'/*') ?: []);
        $this->inbox = sys_get_temp_dir().'/openric-test-inbox-'.getmypid();
        @mkdir($this->inbox, 0775, true);
        putenv('WORKBENCH_NOTIFICATIONS_INBOX='.$this->inbox);
        // The last build: four records, 1000 triples.
        file_put_contents($this->dir.'/last.json', json_encode([
            'checksum' => 'old', 'triples' => 1000, 'built_at' => '2026-11-28T01:00:00+00:00',
            'ids' => ['records' => ['a', 'b', 'c', 'd']],
        ]));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        array_map('unlink', glob($this->inbox.'/*') ?: []);
        @rmdir($this->inbox);
        putenv('WORKBENCH_NOTIFICATIONS_INBOX');
        parent::tearDown();
    }

    /**
     * @param  string[]  $listed  records the API lists now
     * @param  int  $showStatus  what showRecord answers for a record no longer listed
     * @param  int  $stagingTriples  what the staging graph holds after the load
     */
    private function rebuild(array $listed, int $showStatus, int $stagingTriples): int
    {
        $api = \Mockery::mock(LinkedDataApiController::class);
        foreach (['listAgents', 'listRepositories', 'listFunctions', 'listPlaces', 'listRules', 'listActivities', 'listInstantiations'] as $list) {
            $api->shouldReceive($list)->andReturnUsing(fn () => response()->json(['openric:items' => []]));
        }
        $api->shouldReceive('listRecords')->andReturnUsing(fn () => response()->json(['openric:items' => array_map(fn ($k) => ['@id' => url("/informationobject/{$k}")], $listed)]));
        $api->shouldReceive('showRecord')->andReturnUsing(fn ($k) => in_array($k, $listed, true)
            ? response()->json(['@context' => ['rico' => 'https://www.ica.org/standards/RiC/ontology#'], '@id' => url("/informationobject/{$k}"), '@type' => 'rico:Record'])
            : response()->json(['title' => 'gone'], $showStatus));
        $this->app->instance(LinkedDataApiController::class, $api);

        $default = 1000;
        Http::fake(function ($request) use ($stagingTriples, &$default) {
            $url = $request->url();
            if (str_contains($url, 'openric.org/ns/ext')) {
                return Http::response('', 404);
            }
            if ($request->method() === 'GET' && str_contains($url, '/data?')) {
                return Http::response("<urn:s> <urn:p> <urn:o> .\n", 200);
            }
            if (str_contains($url, '/data?graph=')) {
                return Http::response('', 201);
            }
            if (str_contains($url, '/update')) {
                $this->updates[] = $request['update'];
                $default = str_starts_with($request['update'], 'MOVE') ? $stagingTriples : 0;

                return Http::response('', 204);
            }
            $q = (string) $request['query'];
            $n = str_contains($q, 'COUNT') ? (str_contains($q, 'GRAPH <urn:openric:staging>') ? $stagingTriples : $default) : null;

            return Http::response(['head' => ['vars' => [$n === null ? 't' : 'n']], 'results' => ['bindings' => $n === null ? [] : [['n' => ['value' => (string) $n]]]]]);
        });

        return $this->artisan('openric:rebuild-graph', ['--dataset' => self::DATASET])->run();
    }

    public function test_a_large_withdrawal_replaces_the_graph(): void
    {
        $this->assertSame(0, $this->rebuild(['a'], 404, 300));
        $this->assertSame(['MOVE <urn:openric:staging> TO DEFAULT'], $this->updates);
        $this->assertSame(['a'], json_decode(file_get_contents($this->dir.'/last.json'), true)['ids']['records']);
        $this->assertSame(['records/b', 'records/c', 'records/d'], array_keys(json_decode(file_get_contents($this->dir.'/withdrawn.json'), true)), 'the withdrawn records get tombstones');
    }

    public function test_a_collapse_with_records_still_answering_keeps_the_old_graph(): void
    {
        $this->assertSame(1, $this->rebuild(['a'], 200, 300));
        $this->assertSame([], $this->updates);
        $this->assertCount(2, glob($this->inbox.'/openric-rebuild-graph-*.json'), 'one alert for the refusal and one for the records that still answer, in the test inbox');
    }

    public function test_withdrawing_everything_clears_the_graph(): void
    {
        $this->assertSame(0, $this->rebuild([], 404, 0));
        $this->assertSame(['CLEAR DEFAULT'], $this->updates);
    }

    public function test_an_empty_list_with_records_still_answering_keeps_the_old_graph(): void
    {
        $this->assertSame(1, $this->rebuild([], 200, 0));
        $this->assertSame([], $this->updates);
    }
}
