<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * A visitor sees published descriptions only (Support\Visibility). A draft, or
 * a description with no publication status, is left out of lists and answers
 * 404 exactly as a missing one does, and nested references to it are removed.
 * On 26 October 2026 a draft was readable anonymously at /api/ric/v1/records/{slug}.
 * From 27 November 2026 the same holds for OAI-PMH and for the document the SPARQL graph is rebuilt from.
 * From 28 November 2026 one test follows a published record through its withdrawal, surface by surface.
 */

namespace Tests\Feature;

use AhgRic\Http\Controllers\LinkedDataApiController;
use AhgRic\Services\RicSerializationService;
use AhgRic\Support\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublishedOnlyTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLISHED = 101;
    private const DRAFT = 102;
    private const NO_STATUS = 103;
    private const PUBLISHED_CHILD = 104;
    public const DRAFT_IMAGE = 201;
    private const CHILD_IMAGE = 202;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('object', function ($t) {
            $t->id();
            $t->string('class_name');
        });
        Schema::create('slug', function ($t) {
            $t->unsignedBigInteger('object_id');
            $t->string('slug');
        });
        Schema::create('information_object', function ($t) {
            $t->id();
            $t->string('identifier')->nullable();
            $t->unsignedBigInteger('level_of_description_id')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->integer('lft')->default(0);
            $t->string('source_culture')->default('en');
        });
        Schema::create('information_object_i18n', function ($t) {
            $t->unsignedBigInteger('id');
            $t->string('culture')->default('en');
            $t->string('title')->nullable();
        });
        Schema::create('term', fn ($t) => $t->id());
        Schema::create('term_i18n', function ($t) {
            $t->unsignedBigInteger('id');
            $t->string('culture');
            $t->string('name');
        });
        Schema::create('status', function ($t) {
            $t->id();
            $t->unsignedBigInteger('object_id');
            $t->unsignedBigInteger('type_id');
            $t->unsignedBigInteger('status_id');
        });
        Schema::create('digital_object', function ($t) {
            $t->id();
            $t->unsignedBigInteger('object_id');
            $t->string('path')->nullable();
            $t->string('mime_type')->nullable();
        });

        // AtoM's root (id 1) above a fonds; under the fonds a published file,
        // a draft and a description with no status, in that tree order.
        $tree = [
            1 => ['root-slug', null],
            self::PUBLISHED => ['published-fonds', 1],
            self::PUBLISHED_CHILD => ['published-file', self::PUBLISHED],
            self::DRAFT => ['draft-file', self::PUBLISHED],
            self::NO_STATUS => ['unmarked-item', self::PUBLISHED],
        ];
        $lft = 0;
        foreach ($tree as $id => [$slug, $parent]) {
            DB::table('object')->insert(['id' => $id, 'class_name' => 'QubitInformationObject']);
            DB::table('slug')->insert(['object_id' => $id, 'slug' => $slug]);
            DB::table('information_object')->insert(['id' => $id, 'parent_id' => $parent, 'lft' => ++$lft]);
            if ($id !== 1) {
                DB::table('information_object_i18n')->insert(['id' => $id, 'title' => ucfirst(str_replace('-', ' ', $slug))]);
            }
        }
        foreach ([1, self::PUBLISHED, self::PUBLISHED_CHILD] as $id) {
            DB::table('status')->insert(['object_id' => $id, 'type_id' => 158, 'status_id' => 160]);
        }
        DB::table('status')->insert(['object_id' => self::DRAFT, 'type_id' => 158, 'status_id' => 159]);
        DB::table('object')->insert(['id' => self::DRAFT_IMAGE, 'class_name' => 'QubitDigitalObject']);
        DB::table('digital_object')->insert(['id' => self::DRAFT_IMAGE, 'object_id' => self::DRAFT, 'path' => 'a.jpg', 'mime_type' => 'image/jpeg']);
        DB::table('object')->insert(['id' => self::CHILD_IMAGE, 'class_name' => 'QubitDigitalObject']);
        DB::table('digital_object')->insert(['id' => self::CHILD_IMAGE, 'object_id' => self::PUBLISHED_CHILD, 'path' => 'b.jpg', 'mime_type' => 'image/jpeg']);
        Visibility::forget();
    }

    public function test_lists_hold_published_descriptions_only(): void
    {
        // The root is published in AtoM but is the tree's anchor, not a description.
        $r = $this->getJson('/api/ric/v1/records')->assertOk();
        $this->assertSame(2, $r->json('openric:total'));
        $this->assertSame(['Published fonds', 'Published file'], array_column($r->json('openric:items'), 'rico:title'));
        $this->getJson('/api/ric/v1/records/root-slug')->assertNotFound();

        $this->assertSame(['Published fonds', 'Published file'],
            array_column($this->getJson('/api/ric/v1/autocomplete?q=published&types=Record')->assertOk()->json(), 'label'));
        $this->assertSame([], $this->getJson('/api/ric/v1/autocomplete?q=draft&types=records')->assertOk()->json());
    }

    public function test_hierarchy_follows_the_tree_and_shows_visible_descriptions_only(): void
    {
        $fonds = $this->getJson('/api/ric/v1/hierarchy/' . self::PUBLISHED)->assertOk();
        $this->assertNull($fonds->json('parent'));
        $this->assertSame(['published-file'], array_column($fonds->json('children'), 'slug'));
        $this->assertSame(url('/informationobject/published-file'), $fonds->json('children.0.@id'));

        $file = $this->getJson('/api/ric/v1/hierarchy/' . self::PUBLISHED_CHILD)->assertOk();
        $this->assertSame('Published fonds', $file->json('parent.title'));
        $this->assertSame([], $file->json('siblings'));
    }

    /**
     * A published record set's export holds its published descendants and none
     * of its hidden ones, in every format. Turtle and RDF/XML are not JSON, so the
     * middleware's scrub does not reach them; the controller scrubs before it
     * converts. Heratio's export checks only the root (heratio-dev, 26 Nov 2026).
     */
    public function test_a_published_sets_export_leaves_out_hidden_descendants_in_every_format(): void
    {
        // The serializer reads some thirty AtoM tables; a stub hands the controller the
        // graph it would build (every descendant, as getAllDescendants returns them).
        $serializer = new class extends RicSerializationService {
            public function __construct()
            {
            }

            public function exportRecordSet(int $fondsId, array $options = []): array
            {
                $node = fn (string $slug) => ['@id' => url("/informationobject/{$slug}"), '@type' => 'rico:Record', 'rico:title' => $slug];
                $draft = $node('draft-file') + ['rico:hasInstantiation' => ['@id' => url('/instantiation/'.PublishedOnlyTest::DRAFT_IMAGE), 'rico:title' => 'a.jpg']];

                return ['@context' => ['rico' => 'https://www.ica.org/standards/RiC/ontology#'],
                    '@graph' => [$node('published-fonds'), $node('published-file'), $draft, $node('unmarked-item')]];
            }
        };
        $controller = new LinkedDataApiController();
        \Closure::bind(fn () => $this->serializer = $serializer, $controller, LinkedDataApiController::class)();
        $this->app->instance(LinkedDataApiController::class, $controller);

        foreach (['jsonld', 'ttl', 'rdf'] as $format) {
            $body = $this->get("/api/ric/v1/records/published-fonds/export?format={$format}")->assertOk()->getContent();
            $this->assertStringContainsString('/published-file', $body, $format);
            foreach (['/draft-file', '/unmarked-item', 'a.jpg'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $body, "{$format}: {$hidden}");
            }
        }
    }

    public function test_hidden_descriptions_answer_404_as_missing_ones_do(): void
    {
        $missing = $this->getJson('/api/ric/v1/records/no-such-record')->assertNotFound()->json();
        foreach (['draft-file', 'unmarked-item', (string) self::DRAFT] as $key) {
            $hidden = $this->getJson("/api/ric/v1/records/{$key}")->assertNotFound()->json();
            $this->assertSame(array_diff_key($missing, ['instance' => 1]), array_diff_key($hidden, ['instance' => 1]), $key);
        }
        $this->getJson('/api/ric/v1/records/draft-file/export')->assertNotFound();
        $this->getJson('/api/ric/v1/thumbnail/' . self::DRAFT_IMAGE)->assertNotFound();
        foreach (['relations-for', 'hierarchy', 'entities'] as $endpoint) {
            $path = $endpoint === 'entities' ? 'records/%d/entities' : "{$endpoint}/%d";
            $this->assertSame(
                array_diff_key($this->getJson('/api/ric/v1/' . sprintf($path, 999))->assertNotFound()->json(), ['instance' => 1]),
                array_diff_key($this->getJson('/api/ric/v1/' . sprintf($path, self::DRAFT))->assertNotFound()->json(), ['instance' => 1]),
                $endpoint
            );
        }
    }

    public function test_scrub_removes_nested_references_and_keeps_external_links(): void
    {
        $base = config('app.url');
        $doc = [
            '@id' => "{$base}/informationobject/published-fonds",
            'rico:hasOrHadPart' => [
                ['@id' => "{$base}/informationobject/draft-file", 'rico:title' => 'Draft file'],
                ['@id' => "{$base}/informationobject/unmarked-item"],
                ['@id' => "{$base}/informationobject/" . self::PUBLISHED],
            ],
            'rico:isRelatedTo' => "{$base}/informationobject/draft-file",
            'openric:edges' => [['source' => "{$base}/x/recordset/" . self::DRAFT, 'target' => "{$base}/informationobject/published-fonds"]],
            'rows' => [['id' => 5, 'subject_id' => self::DRAFT], ['id' => self::DRAFT_IMAGE]],
            'rdfs:seeAlso' => 'https://example.org/archive/draft-file',
        ];

        $clean = Visibility::scrub($doc);

        $this->assertSame([['@id' => "{$base}/informationobject/" . self::PUBLISHED]], $clean['rico:hasOrHadPart']);
        $this->assertArrayNotHasKey('rico:isRelatedTo', $clean);
        $this->assertSame([], $clean['openric:edges']);
        $this->assertSame([], $clean['rows']);
        $this->assertSame('https://example.org/archive/draft-file', $clean['rdfs:seeAlso']);
        $this->assertNull(Visibility::scrub(['@id' => "{$base}/informationobject/draft-file"]));
        $this->assertNull(Visibility::scrub(['entity_id' => self::NO_STATUS, 'children' => []]));
    }

    /** OAI-PMH lists published descriptions only and answers for a hidden one as for a missing one (27 Nov 2026). */
    public function test_oai_pmh_lists_and_serves_published_descriptions_only(): void
    {
        Schema::table('information_object_i18n', fn ($t) => $t->text('scope_and_content')->nullable());
        Schema::table('object', fn ($t) => $t->nullableTimestamps());

        $xml = $this->get('/api/ric/v1/oai?verb=ListIdentifiers&metadataPrefix=oai_dc')->assertOk()->getContent();
        preg_match_all('#<identifier>oai:[^:<]+:(\d+)</identifier>#', $xml, $m);
        $listed = array_map('intval', $m[1]);
        $this->assertContains(self::PUBLISHED, $listed);
        $this->assertContains(self::PUBLISHED_CHILD, $listed);
        $this->assertNotContains(self::DRAFT, $listed);
        $this->assertNotContains(self::NO_STATUS, $listed);

        $host = parse_url(url('/'), PHP_URL_HOST);
        $this->assertStringContainsString('idDoesNotExist',
            $this->get("/api/ric/v1/oai?verb=GetRecord&metadataPrefix=oai_dc&identifier=oai:{$host}:".self::DRAFT)->getContent());
    }

    /**
     * The document the public SPARQL graph is rebuilt from leaves out what the API hides: openric:rebuild-graph takes
     * the API's lists and scrubs nested references to hidden descriptions, as HideUnpublished does (27 Nov 2026).
     */
    public function test_the_graph_rebuild_leaves_out_hidden_descriptions(): void
    {
        $api = \Mockery::mock(LinkedDataApiController::class);
        $empty = fn () => response()->json(['openric:items' => []]);
        foreach (['listAgents', 'listRepositories', 'listFunctions', 'listPlaces', 'listRules', 'listActivities', 'listInstantiations'] as $list) {
            $api->shouldReceive($list)->andReturnUsing($empty);
        }
        $api->shouldReceive('listRecords')->andReturnUsing(fn () => response()->json(['openric:items' => [['@id' => url('/informationobject/published-fonds')]]]));
        $api->shouldReceive('showRecord')->with('published-fonds')->andReturnUsing(fn () => response()->json([
            '@context' => ['rico' => 'https://www.ica.org/standards/RiC/ontology#'],
            '@id' => url('/informationobject/published-fonds'), '@type' => 'rico:RecordSet',
            'rico:hasOrHadPart' => [['@id' => url('/informationobject/published-file')], ['@id' => url('/informationobject/draft-file')]],
        ]));
        $this->app->instance(LinkedDataApiController::class, $api);

        $out = tempnam(sys_get_temp_dir(), 'graph');
        $this->artisan('openric:rebuild-graph', ['--dry-run' => true, '--out' => $out, '--dataset' => 'test-published-only'])->assertExitCode(0);
        $doc = (string) file_get_contents($out);
        @unlink($out);
        array_map('unlink', glob(storage_path('app/openric-graph/test-published-only/*')) ?: []);
        @rmdir(storage_path('app/openric-graph/test-published-only'));

        $this->assertStringContainsString('/informationobject/published-file', $doc);
        $this->assertStringNotContainsString('/informationobject/draft-file', $doc);
    }
    /**
     * Withdrawal: a published record that is set back to draft leaves every public surface at once, on the next
     * request, with no cache to clear (28 Nov 2026). Before, each surface shows it; after, each answers as for a
     * record that never existed, and the record it sits under no longer names it. The SPARQL graph is the one
     * surface with a delay: it changes at the next successful rebuild (test_the_graph_rebuild_leaves_out_hidden_descriptions).
     */
    public function test_a_withdrawn_record_leaves_every_public_surface(): void
    {
        Schema::table('information_object_i18n', fn ($t) => $t->text('scope_and_content')->nullable());
        Schema::table('object', fn ($t) => $t->nullableTimestamps());
        // The serializer reads some thirty AtoM tables; a stub gives the record answer, with the fonds naming its
        // parts as the real one does. The visibility gate and the scrub under test are the real ones.
        $serializer = new class extends RicSerializationService {
            public function __construct()
            {
            }

            public function serializeRecord(int $id, array $options = []): array
            {
                $slug = DB::table('slug')->where('object_id', $id)->value('slug');
                $parts = DB::table('information_object')->join('slug', 'slug.object_id', '=', 'information_object.id')
                    ->where('parent_id', $id)->pluck('slug')->map(fn ($s) => ['@id' => url("/informationobject/{$s}")])->all();

                return ['@id' => url("/informationobject/{$slug}"), '@type' => 'rico:Record', 'rico:hasOrHadPart' => $parts];
            }

            public function addIscapCompliance(array $data, int $id, string $type): array
            {
                return $data;
            }
        };
        $controller = new LinkedDataApiController();
        \Closure::bind(fn () => $this->serializer = $serializer, $controller, LinkedDataApiController::class)();
        $this->app->instance(LinkedDataApiController::class, $controller);
        $host = parse_url(url('/'), PHP_URL_HOST);
        $child = self::PUBLISHED_CHILD;
        $oaiIds = function () {
            preg_match_all('#<identifier>oai:[^:<]+:(\d+)</identifier>#', $this->get('/api/ric/v1/oai?verb=ListIdentifiers&metadataPrefix=oai_dc')->assertOk()->getContent(), $m);

            return array_map('intval', $m[1]);
        };
        $surfaces = function () use ($host, $child, $oaiIds) {
            return [
                'record' => $this->getJson('/api/ric/v1/records/published-file')->status(),
                'record by id' => $this->getJson("/api/ric/v1/records/{$child}")->status(),
                'list' => in_array('Published file', array_column($this->getJson('/api/ric/v1/records')->json('openric:items'), 'rico:title'), true),
                'autocomplete' => in_array('Published file', array_column($this->getJson('/api/ric/v1/autocomplete?q=published&types=Record')->json(), 'label'), true),
                'parent names it' => in_array('published-file', array_column($this->getJson('/api/ric/v1/hierarchy/'.self::PUBLISHED)->json('children') ?? [], 'slug'), true),
                'hierarchy' => $this->getJson("/api/ric/v1/hierarchy/{$child}")->status(),
                'relations' => $this->getJson("/api/ric/v1/relations-for/{$child}")->status(),
                '/id/ for data' => $this->get('/id/record/published-file', ['Accept' => 'application/ld+json'])->status(),
                '/id/ for a browser' => $this->get("/id/record/{$child}", ['Accept' => 'text/html'])->status(),
                'its IRI' => $this->get("/{$host}/informationobject/published-file", ['Accept' => 'application/ld+json'])->status(),
                'OAI list' => in_array($child, $oaiIds(), true),
                'OAI record' => !str_contains($this->get("/api/ric/v1/oai?verb=GetRecord&metadataPrefix=oai_dc&identifier=oai:{$host}:{$child}")->getContent(), 'idDoesNotExist'),
                'its image' => Visibility::isHidden(self::CHILD_IMAGE) ? 404 : 'visible',
                'its image by URL' => $this->getJson('/api/ric/v1/thumbnail/'.self::CHILD_IMAGE)->status() === 404 ? 404 : 'served',
            ];
        };

        $before = $surfaces();
        $this->assertSame([200, 200, true, true, true, 200], [$before['record'], $before['record by id'], $before['list'], $before['autocomplete'], $before['parent names it'], $before['hierarchy']]);
        $this->assertSame([303, 303, 303], [$before['/id/ for data'], $before['/id/ for a browser'], $before['its IRI']]);
        $this->assertTrue($before['OAI list'] && $before['OAI record']);
        $this->assertSame('visible', $before['its image']);

        // The archivist sets the record back to draft. Nothing else is done: no cache is cleared.
        DB::table('status')->where('object_id', $child)->update(['status_id' => 159]);

        $after = $surfaces();
        $this->assertSame([
            'record' => 404, 'record by id' => 404, 'list' => false, 'autocomplete' => false, 'parent names it' => false,
            'hierarchy' => 404, 'relations' => 404, '/id/ for data' => 404, '/id/ for a browser' => 404, 'its IRI' => 404,
            'OAI list' => false, 'OAI record' => false, 'its image' => 404, 'its image by URL' => 404,
        ], $after);
        $fonds = json_encode($this->getJson('/api/ric/v1/records/published-fonds')->assertOk()->json());
        $this->assertStringNotContainsString('published-file', $fonds, 'the parent record no longer names it');
    }

    /**
     * A record that was published and then withdrawn answers 410 with a stub, at the API, at /id/ and at its IRI; a
     * draft that was never published still answers 404 like a missing record (29 Nov 2026, Support\Tombstones).
     */
    public function test_a_withdrawn_record_answers_410_and_a_never_published_draft_404(): void
    {
        config(['ahg-ric.fuseki.dataset' => 'test-tombstones']);
        $dir = storage_path('app/openric-graph/test-tombstones');
        @mkdir($dir, 0775, true);
        \AhgRic\Support\Tombstones::record('test-tombstones', ['records/published-file'], []);
        DB::table('status')->where('object_id', self::PUBLISHED_CHILD)->update(['status_id' => 159]);
        $host = parse_url(url('/'), PHP_URL_HOST);

        try {
            $gone = $this->getJson('/api/ric/v1/records/published-file')->assertStatus(410);
            $this->assertSame('https://openric.org/errors/withdrawn', $gone->json('type'));
            $this->assertSame('records/published-file', $gone->json('entity'));
            $this->assertArrayNotHasKey('rico:title', $gone->json());
            $this->assertStringNotContainsString('Published file', $gone->getContent(), 'the stub names no content');
            $this->get('/id/record/published-file', ['Accept' => 'application/ld+json'])->assertStatus(410);
            $this->get("/{$host}/informationobject/published-file", ['Accept' => 'application/ld+json'])->assertStatus(410);

            $this->getJson('/api/ric/v1/records/draft-file')->assertNotFound();
            $this->get('/id/record/draft-file', ['Accept' => 'application/ld+json'])->assertNotFound();
            $this->getJson('/api/ric/v1/records/no-such-record')->assertNotFound();

            // Published again: the register drops it, and the record answers once more.
            \AhgRic\Support\Tombstones::record('test-tombstones', [], ['records' => ['published-file']]);
            $this->assertNull(\AhgRic\Support\Tombstones::withdrawnAt('records', 'published-file'));

            // Withdrawn since the last build and not registered yet: the build's own list says it was published.
            $this->getJson('/api/ric/v1/records/published-file')->assertNotFound();
            file_put_contents($dir.'/last.json', json_encode(['ids' => ['records' => ['published-fonds', 'published-file']]]));
            $gone = $this->getJson('/api/ric/v1/records/published-file')->assertStatus(410);
            $this->assertSame('records/published-file', $gone->json('entity'));
            $this->assertArrayNotHasKey('withdrawn', $gone->json(), 'no date is known yet');
            $this->assertStringNotContainsString('Published file', $gone->getContent());
            $this->get('/id/record/published-file', ['Accept' => 'application/ld+json'])->assertStatus(410);
            $this->get("/{$host}/informationobject/published-file", ['Accept' => 'application/ld+json'])->assertStatus(410);
            $this->getJson('/api/ric/v1/records/draft-file')->assertNotFound();
            $this->getJson('/api/ric/v1/records/no-such-record')->assertNotFound();
            $this->get('/id/record/published-fonds', ['Accept' => 'application/ld+json'])->assertStatus(303);

            // Published again before a rebuild: it answers at once, whatever the files say.
            DB::table('status')->where('object_id', self::PUBLISHED_CHILD)->update(['status_id' => 160]);
            Visibility::forget(); // a new request in production
            $this->get('/id/record/published-file', ['Accept' => 'application/ld+json'])->assertStatus(303);
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
    }

    /**
     * Restore (15 Dec 2026): last.json and withdrawn.json are the only record that a withdrawn record was ever
     * published. Lost, it answers 404 and is never noted again; restored from a backup, it answers 410 with its date.
     */
    public function test_a_withdrawn_record_answers_410_again_after_its_state_files_are_restored(): void
    {
        config(['ahg-ric.fuseki.dataset' => 'test-tombstone-restore']);
        $dir = storage_path('app/openric-graph/test-tombstone-restore');
        $backup = storage_path('app/openric-graph/test-tombstone-restore-backup');
        @mkdir($dir, 0775, true);
        @mkdir($backup, 0775, true);
        file_put_contents($dir.'/last.json', json_encode(['ids' => ['records' => ['published-fonds']]]));
        \AhgRic\Support\Tombstones::record('test-tombstone-restore', ['records/published-file'], []);
        $date = \AhgRic\Support\Tombstones::withdrawnAt('records', 'published-file');
        DB::table('status')->where('object_id', self::PUBLISHED_CHILD)->update(['status_id' => 159]);

        try {
            $this->getJson('/api/ric/v1/records/published-file')->assertStatus(410);
            foreach (['last.json', 'withdrawn.json'] as $name) {
                copy($dir.'/'.$name, $backup.'/'.$name);
                unlink($dir.'/'.$name);
            }

            // Lost: the service no longer knows the record was published.
            $this->getJson('/api/ric/v1/records/published-file')->assertNotFound();

            foreach (['last.json', 'withdrawn.json'] as $name) {
                copy($backup.'/'.$name, $dir.'/'.$name);
            }
            $gone = $this->getJson('/api/ric/v1/records/published-file')->assertStatus(410);
            $this->assertSame('records/published-file', $gone->json('entity'));
            $this->assertSame($date, $gone->json('withdrawn'), 'the restored register keeps the date');
            $this->assertStringNotContainsString('Published file', $gone->getContent());
            $this->get('/id/record/published-file', ['Accept' => 'application/ld+json'])->assertStatus(410);
            $this->getJson('/api/ric/v1/records/draft-file')->assertNotFound();
            $this->get('/id/record/published-fonds', ['Accept' => 'application/ld+json'])->assertStatus(303);
        } finally {
            foreach ([$dir, $backup] as $d) {
                array_map('unlink', glob($d.'/*') ?: []);
                @rmdir($d);
            }
        }
    }
}
