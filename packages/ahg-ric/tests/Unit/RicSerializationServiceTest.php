<?php

/**
 * RicSerializationServiceTest - Unit tests for RIC-O Serialization
 *
 * Copyright (C) 2026 Johan Pieterse
 * Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 *
 * This file is kept in the OpenRiC reference service (github.com/openric/service).
 * It came from Heratio, whose licence and notices it keeps.
 *
 * Heratio is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Heratio is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with Heratio. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Tests\Unit;

use AhgRic\Services\RicSerializationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RicSerializationServiceTest extends TestCase
{
    use RefreshDatabase;

    private RicSerializationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        // The empty AtoM tables these lookups read, so the not-found paths run on the in-memory
        // test database as they do in CI (27 Nov 2026; until then the file was left out of CI).
        $tables = [
            'information_object' => ['source_culture', 'level_of_description_id'],
            'actor' => ['entity_type_id'],
            'function_object' => ['source_culture'],
            'term' => [],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach ($columns as $c) {
                    $t->string($c)->nullable();
                }
            });
        }
        foreach (['information_object_i18n', 'actor_i18n', 'function_object_i18n', 'repository_i18n', 'term_i18n'] as $name) {
            Schema::create($name, function ($t) {
                $t->unsignedBigInteger('id');
                $t->string('culture');
                $t->string('name')->nullable();
            });
        }
        Schema::create('slug', function ($t) {
            $t->unsignedBigInteger('object_id');
            $t->string('slug');
        });
        $this->service = new RicSerializationService();
    }

    /**
     * Test that service can be instantiated.
     */
    public function test_can_instantiate(): void
    {
        $this->assertInstanceOf(RicSerializationService::class, $this->service);
    }

    /**
     * Test serialization returns array.
     */
    public function test_serialize_record_returns_array(): void
    {
        // Test with non-existent ID returns error array
        $result = $this->service->serializeRecord(999999);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
    }

    /**
     * A record names the record set it sits in, so a store with no reasoner holds the hierarchy (29 Nov 2026: the
     * public SPARQL graph had no hierarchy at all). AtoM's root is not a parent.
     */
    public function test_a_record_names_its_parent_and_the_root_is_not_one(): void
    {
        foreach (['parent_id', 'lft', 'rgt', 'identifier'] as $c) {
            if (! Schema::hasColumn('information_object', $c)) {
                Schema::table('information_object', fn ($t) => $t->string($c)->nullable());
            }
        }
        DB::table('information_object')->insert([['id' => 1, 'parent_id' => null], ['id' => 10, 'parent_id' => 1], ['id' => 11, 'parent_id' => 10]]);
        DB::table('slug')->insert([['object_id' => 10, 'slug' => 'the-fonds'], ['object_id' => 11, 'slug' => 'the-file']]);
        $file = $this->withEmptyTables(fn () => $this->service->serializeRecord(11));
        $this->assertSame(['@id' => url('/informationobject/the-fonds')], $file['rico:isOrWasIncludedIn'] ?? null, json_encode($file));
        $this->assertSame($file['rico:isOrWasIncludedIn'], $file['rico:isDirectlyIncludedIn']);
        $fonds = $this->withEmptyTables(fn () => $this->service->serializeRecord(10));
        $this->assertArrayNotHasKey('rico:isOrWasIncludedIn', $fonds);
    }

    /**
     * Test agent serialization returns array.
     */
    /**
     * With RIC_BASE_URI the IRIs are minted under it, apart from the service's address (move to ric.openric.org,
     * 17 Dec 2026); without it, under the address as before. A hidden entity's IRI under the base is still the
     * service's own, so it is still withheld.
     */
    public function test_iris_are_minted_under_the_iri_base_when_one_is_given(): void
    {
        $this->assertSame(rtrim(url('/'), '/').'/actor/x', \AhgRic\Support\Iri::to('/actor/x'));
        config(['ahg-ric.iri_base' => 'https://w3id.org/openric/']);
        $this->assertSame('https://w3id.org/openric/actor/x', \AhgRic\Support\Iri::to('/actor/x'));
        foreach (['parent_id', 'lft', 'rgt', 'identifier'] as $c) {
            if (! Schema::hasColumn('information_object', $c)) {
                Schema::table('information_object', fn ($t) => $t->string($c)->nullable());
            }
        }
        DB::table('information_object')->insert([['id' => 1, 'parent_id' => null], ['id' => 10, 'parent_id' => 1], ['id' => 11, 'parent_id' => 10]]);
        DB::table('slug')->insert([['object_id' => 10, 'slug' => 'the-fonds'], ['object_id' => 11, 'slug' => 'the-file']]);
        $file = $this->withEmptyTables(fn () => (new RicSerializationService())->serializeRecord(11));
        $this->assertSame('https://w3id.org/openric/informationobject/the-file', $file['@id'] ?? null);
        $this->assertSame(['@id' => 'https://w3id.org/openric/informationobject/the-fonds'], $file['rico:isOrWasIncludedIn'] ?? null);
        $this->assertFalse(\AhgRic\Support\Visibility::isHiddenIri('https://elsewhere.example/informationobject/the-file'), 'not ours');
    }

    public function test_serialize_agent_returns_array(): void
    {
        // Test with non-existent ID returns error array
        $result = $this->service->serializeAgent(999999);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
    }

    /**
     * Test function serialization returns array.
     */
    public function test_serialize_function_returns_array(): void
    {
        // Test with non-existent ID returns error array
        $result = $this->service->serializeFunction(999999);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
    }

    /**
     * Test repository serialization returns array.
     */
    public function test_serialize_repository_returns_array(): void
    {
        // Test with non-existent ID returns error array
        $result = $this->service->serializeRepository(999999);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
    }

    /**
     * Test ISCAP compliance addition.
     */
    public function test_add_iscap_compliance(): void
    {
        $entity = [
            '@id' => 'http://example.org/test',
            '@type' => 'rico:Record',
        ];

        $result = $this->service->addIscapCompliance($entity, 1, 'information_object');
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('@id', $result);
    }

    /**
     * Test record set export returns array.
     */
    public function test_export_record_set_returns_array(): void
    {
        // Test with non-existent ID
        $result = $this->service->exportRecordSet(999999);
        
        $this->assertIsArray($result);
    }
    /**
     * Runs $call, creating each AtoM table or column it reads as an empty one, until it runs. The serializer reads
     * some thirty tables; the test is about the hierarchy, so the rest only have to exist.
     */
    private function withEmptyTables(callable $call)
    {
        for ($i = 0; $i < 80; $i++) {
            try {
                return $call();
            } catch (\Illuminate\Database\QueryException $e) {
                if (preg_match('/no such table: (\w+)/', $e->getMessage(), $m)) {
                    Schema::create($m[1], function ($t) {
                        $t->id();
                    });
                } elseif (preg_match('/no such column: (?:(\w+)\.)?(\w+)/', $e->getMessage(), $m) && preg_match('/from "(\w+)"(?: as "'.preg_quote($m[1] ?: 'x', '/').'")?/', $e->getSql(), $from)) {
                    $table = $this->tableFor($e->getSql(), $m[1]);
                    Schema::table($table, fn ($t) => $t->string($m[2])->nullable());
                } else {
                    throw $e;
                }
            }
        }
        $this->fail('too many missing tables');
    }

    /** The table an alias in $sql stands for ("from x as a", "join x as a"), or the alias itself. */
    private function tableFor(string $sql, string $alias): string
    {
        if ($alias !== '' && preg_match('/"(\w+)" as "'.preg_quote($alias, '/').'"/', $sql, $m)) {
            return $m[1];
        }
        if ($alias !== '') {
            return $alias;
        }
        preg_match('/from "(\w+)"/', $sql, $m);

        return $m[1];
    }

    private function callPrivate(string $method, array $args): array
    {
        $m = new \ReflectionMethod($this->service, $method);
        $m->setAccessible(true);

        return $m->invokeArgs($this->service, $args);
    }

    /**
     * A digital file's instantiation carries a title, as the spec's InstantiationShape requires
     * (the exchange test of 16 Dec 2026 found 1,211 without one).
     */
    public function test_a_digital_file_instantiation_has_a_title(): void
    {
        Schema::create('digital_object', function ($t) {
            $t->id();
            $t->unsignedBigInteger('object_id');
            $t->string('name');
            $t->string('mime_type')->nullable();
            $t->unsignedBigInteger('byte_size')->nullable();
        });
        DB::table('digital_object')->insert(['object_id' => 7, 'name' => 'letter-1902.png', 'mime_type' => 'image/png', 'byte_size' => 10]);

        $inst = $this->callPrivate('getInstantiationsForRecord', [7]);

        $this->assertCount(1, $inst);
        $this->assertSame('rico:Instantiation', $inst[0]['@type']);
        $this->assertSame('letter-1902.png', $inst[0]['rico:title']);
        $this->assertSame('letter-1902.png', $inst[0]['rico:identifier']);
    }

    /**
     * An access restriction rule carries a title, as RuleShape requires.
     */
    public function test_an_access_restriction_rule_has_a_title(): void
    {
        Schema::create('icip_access_restriction', function ($t) {
            $t->id();
            $t->unsignedBigInteger('information_object_id');
            $t->string('restriction_type')->nullable();
            $t->string('custom_restriction_text')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('applies_to_descendants')->default(false);
        });
        DB::table('icip_access_restriction')->insert(['information_object_id' => 7, 'restriction_type' => 'community_permission_required']);

        $rules = $this->callPrivate('getAccessRestrictions', ['information_object', 7]);

        $this->assertCount(1, $rules);
        $this->assertSame('rico:Rule', $rules[0]['@type']);
        $this->assertSame('Community permission required', $rules[0]['rico:title']);
    }
    /**
     * A record's creator is referred to by the agent's own @id (its slug) and its class from the entity type id, so
     * the spec's creator shape sees a Person, CorporateBody or Family and the graph holds one node per agent (the
     * exchange test of 16 Dec 2026 found every creator a bare rico:Agent under /actor/{id}).
     */
    public function test_a_creator_reference_has_its_class_and_the_agents_own_id(): void
    {
        Schema::table('actor_i18n', function ($t) {
            $t->string('authorized_form_of_name')->nullable();
        });
        Schema::create('event', function ($t) {
            $t->id();
            $t->unsignedBigInteger('object_id');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->unsignedBigInteger('type_id');
        });
        DB::table('actor')->insert([
            ['id' => 830, 'entity_type_id' => \AhgCore\Constants\TermId::ACTOR_ENTITY_FAMILY],
            ['id' => 831, 'entity_type_id' => null],
        ]);
        DB::table('actor_i18n')->insert([
            ['id' => 830, 'culture' => 'en', 'authorized_form_of_name' => 'Engelbrecht Family'],
            ['id' => 831, 'culture' => 'en', 'authorized_form_of_name' => 'Unknown hand'],
        ]);
        DB::table('slug')->insert(['object_id' => 830, 'slug' => 'engelbrecht-family']);
        DB::table('event')->insert([
            ['object_id' => 7, 'actor_id' => 830, 'type_id' => \AhgCore\Constants\TermId::EVENT_TYPE_CREATION],
            ['object_id' => 7, 'actor_id' => 831, 'type_id' => \AhgCore\Constants\TermId::EVENT_TYPE_CREATION],
        ]);

        $creators = collect($this->callPrivate('getCreatorsForRecord', [7]))->keyBy('rico:name');

        $this->assertSame('rico:Family', $creators['Engelbrecht Family']['@type']);
        $this->assertStringEndsWith('/actor/engelbrecht-family', $creators['Engelbrecht Family']['@id']);
        // No type recorded: still the general class, and the id when there is no slug.
        $this->assertSame('rico:Agent', $creators['Unknown hand']['@type']);
        $this->assertStringEndsWith('/actor/831', $creators['Unknown hand']['@id']);
    }

    /**
     * Spec v0.63.0 removed the three forms deprecated in v0.61.0. A repository's conditions of access go out only as a
     * Rule it is regulated by, and an agent's mandate only by rico:authorizedBy, never as a node on rico:authorizingMandate.
     */
    public function test_the_forms_removed_in_v0_63_0_are_not_sent(): void
    {
        Schema::table('information_object', fn ($t) => $t->unsignedBigInteger('repository_id')->nullable());
        Schema::table('actor_i18n', function ($t) {
            foreach (['authorized_form_of_name', 'mandates', 'places', 'history', 'dates_of_existence'] as $c) {
                $t->text($c)->nullable();
            }
        });
        Schema::table('repository_i18n', fn ($t) => $t->text('access_conditions')->nullable());
        Schema::table('information_object_i18n', fn ($t) => $t->string('title')->nullable());
        Schema::table('function_object_i18n', fn ($t) => $t->string('authorized_form_of_name')->nullable());
        Schema::create('contact_information', fn ($t) => $t->unsignedBigInteger('actor_id'));
        Schema::create('mandate', function ($t) {
            $t->unsignedBigInteger('actor_id');
            $t->text('description')->nullable();
        });
        Schema::create('relation', function ($t) {
            $t->unsignedBigInteger('subject_id');
            $t->unsignedBigInteger('object_id');
            $t->unsignedBigInteger('type_id');
        });
        DB::table('actor')->insert([['id' => 840], ['id' => 841]]);
        DB::table('actor_i18n')->insert([
            ['id' => 840, 'culture' => 'en', 'authorized_form_of_name' => 'Riverside Archives', 'mandates' => null],
            ['id' => 841, 'culture' => 'en', 'authorized_form_of_name' => 'Licensing Office', 'mandates' => 'Licensing Act 3 of 1902'],
        ]);
        DB::table('repository_i18n')->insert(['id' => 840, 'culture' => 'en', 'access_conditions' => 'By appointment']);

        $repository = $this->service->serializeRepository(840);
        $this->assertArrayNotHasKey('rico:conditionsOfAccess', $repository);
        $this->assertSame('By appointment', $repository['rico:isOrWasRegulatedBy'][0]['rico:generalDescription']);

        $agent = $this->service->serializeAgent(841);
        $this->assertArrayNotHasKey('rico:authorizingMandate', $agent);
        $this->assertSame('rico:Mandate', $agent['rico:authorizedBy'][0]['@type']);
    }
}
