<?php

/*
 * OpenRiC - entity path content negotiation.
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Feature;

use Tests\TestCase;

/**
 * An entity's own address answers by Accept: a browser to the record page, anything else to the API record. Because
 * the answer depends on Accept, the spec (viewing-api §3.2) requires Vary: Accept, so a cache never hands a browser's
 * redirect to a machine client or the other way round.
 */
class EntityPathNegotiationTest extends TestCase
{
    public function test_a_machine_client_is_sent_to_the_api_record_with_vary_accept(): void
    {
        $response = $this->get('/informationobject/egret-at-golden-hour', ['Accept' => 'text/turtle']);

        $response->assertStatus(303);
        $this->assertStringEndsWith('/api/ric/v1/records/egret-at-golden-hour', $response->headers->get('Location'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }

    public function test_a_browser_is_sent_to_the_record_page_with_vary_accept(): void
    {
        $response = $this->get('/actor/stefan', ['Accept' => 'text/html']);

        $response->assertStatus(303);
        $this->assertStringContainsString('/actor/stefan', $response->headers->get('Location'));
        $this->assertStringNotContainsString('/api/ric/v1/', $response->headers->get('Location'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }
}
