<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * /health asks the triple store a trivial ASK and reports the service degraded when the store does not
 * answer within a short bound (15 December 2026). On 4 December the store hung while /health said ok.
 */

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreHealthTest extends TestCase
{
    public function test_a_store_that_answers_is_ok(): void
    {
        Http::fake(['*' => Http::response(['boolean' => true])]);
        $this->getJson('/api/ric/v1/health')->assertOk()
            ->assertJsonPath('status', 'ok')->assertJsonPath('store.status', 'ok');
    }

    public function test_a_store_that_is_down_makes_the_service_degraded(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('refused')]);
        $this->getJson('/api/ric/v1/health')->assertOk()
            ->assertJsonPath('status', 'degraded')->assertJsonPath('store.status', 'unreachable');
    }

    public function test_a_store_that_hangs_is_reported_within_the_bound(): void
    {
        // A socket that accepts the connection and never answers, as the hung store did.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT);
        config(['ahg-ric.fuseki_endpoint' => "http://127.0.0.1:{$port}/openric"]);

        $started = microtime(true);
        $this->getJson('/api/ric/v1/health')->assertOk()->assertJsonPath('status', 'degraded');
        $this->assertLessThan(5, microtime(true) - $started, 'health answers within its bound');
        fclose($server);
    }
}
