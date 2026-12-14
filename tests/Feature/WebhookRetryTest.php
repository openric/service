<?php

// OpenRiC - a webhook delivery that failed is tried again when due, and only then.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WebhookRetryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDriverName(), 'never the live database');
        Schema::create('ahg_webhook', function (Blueprint $t) {
            $t->id();
            $t->string('url');
            $t->string('secret');
            $t->boolean('is_active');
            $t->integer('failure_count')->default(0);
        });
        Schema::create('ahg_webhook_delivery', function (Blueprint $t) {
            $t->id();
            $t->integer('webhook_id');
            $t->text('payload');
            $t->integer('response_code')->nullable();
            $t->text('response_body')->nullable();
            $t->integer('attempt_count');
            $t->string('status');
            $t->dateTime('next_retry_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
        });
        DB::table('ahg_webhook')->insert([['id' => 1, 'url' => 'https://up.example.org/hook', 'secret' => 's', 'is_active' => 1],
            ['id' => 2, 'url' => 'https://off.example.org/hook', 'secret' => 's', 'is_active' => 0], ['id' => 3, 'url' => 'https://down.example.org/hook', 'secret' => 's', 'is_active' => 1]]);
    }

    private function delivery(int $webhook, int $attempts, string $due, string $status = 'failed'): int
    {
        return DB::table('ahg_webhook_delivery')->insertGetId(['webhook_id' => $webhook, 'payload' => '{"event":"item.updated"}', 'attempt_count' => $attempts, 'status' => $status, 'next_retry_at' => now()->modify($due)]);
    }

    public function test_only_what_failed_and_is_due_is_tried_again(): void
    {
        Http::fake(['up.example.org/*' => Http::response('ok'), 'down.example.org/*' => Http::response('no', 500)]);
        $due = $this->delivery(1, 1, '-1 minute');
        $later = $this->delivery(1, 1, '+5 minutes');
        $spent = $this->delivery(1, 5, '-1 minute');
        $off = $this->delivery(2, 1, '-1 minute');
        $last = $this->delivery(3, 4, '-1 minute');

        $this->artisan('ahg:webhook-retry')->expectsOutput('2 webhook deliveries tried again.')->assertSuccessful();

        $row = fn (int $id) => DB::table('ahg_webhook_delivery')->find($id);
        $this->assertSame(['success', 2], [$row($due)->status, (int) $row($due)->attempt_count]);
        $this->assertNotNull($row($due)->delivered_at);
        foreach ([$later, $spent, $off] as $id) {
            $this->assertSame('failed', $row($id)->status);
        }
        $this->assertSame(['failed', 5, null], [$row($last)->status, (int) $row($last)->attempt_count, $row($last)->next_retry_at], 'given up after the fifth');
        Http::assertSentCount(2);
        $this->artisan('ahg:webhook-retry')->expectsOutput('0 webhook deliveries tried again.');
    }
}
