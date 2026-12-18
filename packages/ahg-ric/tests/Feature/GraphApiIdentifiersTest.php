<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Graph nodes carry the API @id of their entity (graph primitives, invariant 7), also when the IRI base has a path,
 * as https://w3id.org/openric has since 17 December 2026.
 */

namespace Tests\Feature;

use AhgRic\Http\Controllers\LinkedDataApiController;
use Tests\TestCase;

class GraphApiIdentifiersTest extends TestCase
{
    private function map(array $ids): array
    {
        $method = new \ReflectionMethod(LinkedDataApiController::class, 'apiIdentifiers');

        return $method->invoke(app(LinkedDataApiController::class), array_map(fn ($id) => ['id' => $id], $ids));
    }

    public function test_builder_ids_under_a_base_with_a_path_become_api_ids(): void
    {
        config(['ahg-ric.iri_base' => 'https://w3id.org/openric']);
        $this->assertSame([
            'https://w3id.org/openric/default/place/912324' => 'https://w3id.org/openric/place/912324',
            'https://w3id.org/openric/default/activity/7' => 'https://w3id.org/openric/activity/7',
        ], $this->map(['https://w3id.org/openric/default/place/912324', 'https://w3id.org/openric/default/activity/7', 'https://w3id.org/openric/default/term/3', 'https://example.org/default/place/1']));
    }

    public function test_builder_ids_under_a_bare_host_still_become_api_ids(): void
    {
        config(['ahg-ric.iri_base' => 'https://ric.example.org']);
        $this->assertSame(['https://ric.example.org/default/place/5' => 'https://ric.example.org/place/5'], $this->map(['https://ric.example.org/default/place/5']));
    }
}
