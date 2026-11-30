<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The rebuild compares what the store holds with what it wrote, on every run (30 November 2026). Until then a run that
 * found nothing changed in the API compared a local checksum only, so a graph altered or emptied in the store stayed
 * wrong while the service said it was current. The fake Fuseki keeps its graphs, so the tests read what is left in them.
 */

namespace Tests\Feature;

use AhgRic\Http\Controllers\LinkedDataApiController;
use AhgRic\Support\GraphDigest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GraphRebuildIntegrityTest extends TestCase
{
    private const DATASET = 'test-integrity';

    private const RICO = 'https://www.ica.org/standards/RiC/ontology#';

    private string $dir;

    private string $inbox;

    /** The fake store: graph => N-Triples. */
    private array $store = ['default' => '', 'staging' => ''];

    /** Published records: key => title. */
    private array $records = ['a' => 'Alpha', 'b' => 'Beta', 'c' => 'Gamma', 'd' => 'Delta'];

    /** Records left out of the list, and records whose page fails. */
    private array $unlisted = [];

    private array $failing = [];

    private bool $refuseStaging = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ahg-ric.fuseki.dataset' => self::DATASET, 'ahg-ric.fuseki.url' => 'http://fuseki.test']);
        $this->dir = storage_path('app/openric-graph/'.self::DATASET);
        @mkdir($this->dir, 0775, true);
        array_map('unlink', glob($this->dir.'/*') ?: []);
        $this->inbox = sys_get_temp_dir().'/openric-test-inbox-integrity-'.getmypid();
        @mkdir($this->inbox, 0775, true);
        putenv('WORKBENCH_NOTIFICATIONS_INBOX='.$this->inbox);
        $this->fakeApi();
        $this->fakeFuseki();
        $this->assertSame(0, $this->rebuild());
        $this->assertStringContainsString('Beta', $this->store['default']);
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

    private function iri(string $key): string
    {
        return "https://ric.example/informationobject/$key";
    }

    private function fakeApi(): void
    {
        $api = \Mockery::mock(LinkedDataApiController::class);
        foreach (['listAgents', 'listRepositories', 'listFunctions', 'listPlaces', 'listRules', 'listActivities', 'listInstantiations'] as $list) {
            $api->shouldReceive($list)->andReturnUsing(fn () => response()->json(['openric:items' => []]));
        }
        $api->shouldReceive('listRecords')->andReturnUsing(fn () => response()->json(['openric:items' => array_map(
            fn ($k) => ['@id' => $this->iri($k)], array_values(array_diff(array_keys($this->records), $this->unlisted)))]));
        $api->shouldReceive('showRecord')->andReturnUsing(function ($k) {
            if (in_array($k, $this->failing, true)) {
                throw new \RuntimeException('serializer error');
            }
            return isset($this->records[$k])
                ? response()->json(['@context' => ['rico' => self::RICO], '@id' => $this->iri($k), '@type' => 'rico:Record', 'rico:title' => $this->records[$k],
                    'rico:hasExtent' => ['rico:quantity' => $k]])
                : response()->json(['title' => 'gone'], 404);
        });
        $this->app->instance(LinkedDataApiController::class, $api);
    }

    /** The test's own small JSON-LD reading: a title, and an extent on a blank node numbered afresh at each load. */
    private function load(string $json): string
    {
        static $n = 0;
        $out = '';
        foreach (json_decode($json, true)['@graph'] as $doc) {
            $b = '_:b'.++$n;
            $out .= "<{$doc['@id']}> <".self::RICO."title> \"{$doc['rico:title']}\" .\n"
                ."<{$doc['@id']}> <".self::RICO."hasExtent> $b .\n"
                ."$b <".self::RICO."quantity> \"{$doc['rico:hasExtent']['rico:quantity']}\" .\n";
        }
        return $out;
    }

    private function fakeFuseki(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();
            $lines = fn (string $g) => substr_count($this->store[$g], "\n");
            if (str_contains($url, 'openric.org/ns/ext')) {
                return Http::response('', 404);
            }
            if (str_contains($url, '/data?')) {
                $g = str_contains($url, 'default') ? 'default' : 'staging';
                if ($request->method() === 'GET') {
                    return Http::response($this->store[$g], 200);
                }
                if ($g === 'staging' && $this->refuseStaging) {
                    return Http::response('no', 500);
                }
                $this->store[$g] = $g === 'staging' ? $this->load($request->body()) : $request->body();

                return Http::response('', 201);
            }
            if (str_contains($url, '/update')) {
                $this->store['default'] = str_starts_with($request['update'], 'MOVE') ? $this->store['staging'] : '';
                $this->store['staging'] = '';

                return Http::response('', 204);
            }
            $q = (string) $request['query'];
            if (! str_contains($q, 'COUNT')) {
                return Http::response(['head' => ['vars' => ['t']], 'results' => ['bindings' => []]]);
            }

            return Http::response(['head' => ['vars' => ['n']], 'results' => ['bindings' => [['n' => ['value' => (string) $lines(str_contains($q, 'GRAPH') ? 'staging' : 'default')]]]]]);
        });
    }

    private function rebuild(): int
    {
        return $this->artisan('openric:rebuild-graph', ['--dataset' => self::DATASET])->run();
    }

    /** Titles of the alerts raised, and the last outcome. */
    private function alerts(): array
    {
        return array_map(fn ($f) => json_decode(file_get_contents($f), true)['title'], glob($this->inbox.'/*.json') ?: []);
    }

    private function last(): array
    {
        return json_decode(file_get_contents($this->dir.'/last.json'), true);
    }

    private function outcome(): string
    {
        return json_decode(file_get_contents($this->dir.'/checked.json'), true)['outcome'];
    }

    public function test_an_unchanged_graph_is_left_alone(): void
    {
        $before = $this->store['default'];
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('no change', $this->outcome());
        $this->assertSame($before, $this->store['default']);
        $this->assertSame([], $this->alerts());
    }

    public function test_the_same_graph_in_another_order_with_other_blank_node_names_is_unchanged(): void
    {
        $lines = array_reverse(explode("\n", trim(str_replace('_:b', '_:other', $this->store['default']))));
        $this->store['default'] = implode("\n", $lines)."\n";
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('no change', $this->outcome());
    }

    public function test_a_changed_value_in_the_store_is_put_right_and_alerted(): void
    {
        $right = GraphDigest::of($this->store['default']);
        $this->store['default'] = str_replace('"Beta"', '"Forged"', $this->store['default']);
        $this->assertSame(0, $this->rebuild());
        $this->assertSame($right, GraphDigest::of($this->store['default']));
        $this->assertSame('replaced, the live graph had been altered', $this->outcome());
        $this->assertSame(['OpenRiC graph was altered'], $this->alerts());
        $this->assertStringContainsString('Forged', file_get_contents(glob($this->dir.'/altered-*.nt')[0]), 'the graph found is kept');
    }

    public function test_a_changed_value_on_a_blank_node_is_seen(): void
    {
        $this->store['default'] = str_replace('quantity> "c"', 'quantity> "z"', $this->store['default']);
        $this->assertSame(0, $this->rebuild());
        $this->assertStringNotContainsString('"z"', $this->store['default']);
        $this->assertSame(['OpenRiC graph was altered'], $this->alerts());
    }

    public function test_an_emptied_graph_is_restored(): void
    {
        $this->store['default'] = '';
        $this->assertSame(0, $this->rebuild());
        $this->assertStringContainsString('Beta', $this->store['default']);
        $this->assertSame(['OpenRiC graph was altered'], $this->alerts());
    }

    public function test_added_triples_are_removed(): void
    {
        $this->store['default'] .= "<urn:x> <urn:y> \"z\" .\n";
        $this->assertSame(0, $this->rebuild());
        $this->assertStringNotContainsString('urn:x', $this->store['default']);
    }

    public function test_an_alteration_and_a_withdrawal_together(): void
    {
        $this->store['default'] = str_replace('"Alpha"', '"Forged"', $this->store['default']);
        unset($this->records['b']);
        $this->assertSame(0, $this->rebuild());
        $this->assertStringContainsString('Alpha', $this->store['default']);
        $this->assertStringNotContainsString('Beta', $this->store['default']);
        $this->assertArrayHasKey('records/b', json_decode(file_get_contents($this->dir.'/withdrawn.json'), true));
    }

    public function test_an_entity_left_out_of_the_list_is_alerted_once(): void
    {
        $this->unlisted = ['b'];
        $this->assertSame(0, $this->rebuild());
        $this->assertSame(0, $this->rebuild());
        $this->assertSame(['OpenRiC graph: published entities missing'], $this->alerts());
        $this->assertSame(['records/b'], $this->last()['missing']);
    }

    public function test_an_entity_whose_page_fails_is_alerted_and_does_not_stop_the_build(): void
    {
        $this->failing = ['b'];
        $this->records['a'] = 'Alpha two';
        $this->assertSame(0, $this->rebuild());
        $this->assertStringContainsString('Alpha two', $this->store['default']);
        $this->assertSame(['OpenRiC graph: published entities missing'], $this->alerts());
    }

    public function test_an_entity_missed_and_later_withdrawn_gets_its_tombstone(): void
    {
        $this->unlisted = ['b'];
        $this->rebuild();
        unset($this->records['b']);
        $this->assertSame(0, $this->rebuild());
        $this->assertArrayHasKey('records/b', json_decode(file_get_contents($this->dir.'/withdrawn.json'), true));
    }

    public function test_a_missing_entity_does_not_hold_back_a_withdrawal(): void
    {
        $this->unlisted = ['b', 'c'];
        unset($this->records['d']);
        $this->assertSame(1, $this->rebuild(), 'a collapse: one record of four listed, two still answering');
        $this->assertStringContainsString('Beta', $this->store['default'], 'the old graph is kept');
        $this->assertStringNotContainsString('Delta', $this->store['default'], 'but not the withdrawn record');
        $this->assertStringNotContainsString('quantity> "d"', $this->store['default'], 'nor what hung from it');
        $this->assertArrayHasKey('records/d', json_decode(file_get_contents($this->dir.'/withdrawn.json'), true));
        $this->assertContains('OpenRiC graph rebuild failed', $this->alerts());
        $this->assertContains('OpenRiC graph: published entities missing', $this->alerts());

        // The lists work again: the next run builds normally and takes nothing for an alteration.
        $this->unlisted = [];
        array_map('unlink', glob($this->inbox.'/*') ?: []);
        $this->assertSame(0, $this->rebuild());
        $this->assertSame([], $this->alerts());
        $this->assertStringNotContainsString('Delta', $this->store['default']);
    }

    public function test_a_failed_load_does_not_hold_back_a_withdrawal(): void
    {
        $this->refuseStaging = true;
        unset($this->records['d']);
        $this->assertSame(1, $this->rebuild());
        $this->assertStringNotContainsString('Delta', $this->store['default']);
        $this->assertStringContainsString('Alpha', $this->store['default']);
    }

    public function test_an_empty_list_does_not_hold_back_a_withdrawal(): void
    {
        $this->unlisted = ['a', 'b', 'c'];
        unset($this->records['d']);
        $this->assertSame(1, $this->rebuild());
        $this->assertStringNotContainsString('Delta', $this->store['default']);
        $this->assertStringContainsString('Alpha', $this->store['default']);
    }

    public function test_a_refused_run_on_an_altered_graph_keeps_saying_so(): void
    {
        $this->store['default'] = str_replace('"Alpha"', '"Forged"', $this->store['default']);
        $this->refuseStaging = true;
        unset($this->records['d']);
        $this->assertSame(1, $this->rebuild());
        array_map('unlink', glob($this->inbox.'/*') ?: []);
        $this->refuseStaging = false;
        $this->assertSame(0, $this->rebuild());
        $this->assertSame(['OpenRiC graph was altered'], $this->alerts());
        $this->assertStringContainsString('Alpha', $this->store['default']);
    }

    public function test_triples_added_after_everything_was_withdrawn_are_cleared(): void
    {
        $this->records = [];
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('', $this->store['default']);
        $this->assertSame(0, $this->rebuild(), 'still nothing published');
        $this->store['default'] = "<urn:x> <urn:y> \"z\" .\n";
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('', $this->store['default']);
    }

    public function test_a_last_build_without_a_digest_is_replaced_once_without_an_alert(): void
    {
        $last = $this->last();
        unset($last['digest'], $last['iris'], $last['missing']);
        file_put_contents($this->dir.'/last.json', json_encode($last));
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('replaced', $this->outcome());
        $this->assertSame(0, $this->rebuild());
        $this->assertSame('no change', $this->outcome());
        $this->assertSame([], $this->alerts());
    }
}
