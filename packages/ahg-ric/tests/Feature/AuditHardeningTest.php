<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The three service findings of the 5 December 2026 five-repository audit:
 * SVC-01 uploads keep only allowlisted types, read from the content;
 * SVC-02 a caller never sees internal exception text;
 * SVC-03 open write fails closed when its inventory cannot be used.
 */

namespace Tests\Feature;

use AhgRic\Support\ProblemDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('ahg_api_key', function ($t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->default(1);
            $t->string('name');
            $t->string('api_key', 64);
            $t->string('api_key_prefix', 16)->nullable();
            $t->text('scopes');
            $t->integer('rate_limit')->nullable();
            $t->dateTime('expires_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->dateTime('last_used_at')->nullable();
            $t->timestamps();
        });
    }

    private function key(): string
    {
        $raw = 'test-' . bin2hex(random_bytes(8));
        DB::table('ahg_api_key')->insert([
            'name' => 'test', 'api_key' => hash('sha256', $raw), 'api_key_prefix' => substr($raw, 0, 8),
            'scopes' => json_encode(['read', 'write']), 'is_active' => 1,
        ]);

        return $raw;
    }

    // SVC-02

    public function test_internal_exception_text_is_replaced_by_a_reference(): void
    {
        $res = ProblemDetails::fromException(new \PDOException('SQLSTATE[42S02]: table heratio.secret_table missing'), 'test');
        $body = $res->getData(true);

        $this->assertSame(500, $res->getStatusCode());
        $this->assertStringNotContainsString('SQLSTATE', json_encode($body));
        $this->assertStringNotContainsString('secret_table', json_encode($body));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{12}$/', $body['reference']);
    }

    public function test_messages_written_for_the_caller_still_come_through(): void
    {
        $bad = ProblemDetails::fromException(new \InvalidArgumentException('Record requires a "title" field.'), 'test');
        $this->assertSame(422, $bad->getStatusCode());
        $this->assertSame('Record requires a "title" field.', $bad->getData(true)['detail']);

        $busy = ProblemDetails::fromException(new \RuntimeException('Cannot delete record 5: it has descendants.'), 'test', 409);
        $this->assertSame(409, $busy->getStatusCode());
    }

    public function test_a_subclass_of_runtime_exception_is_not_trusted(): void
    {
        // QueryException is a RuntimeException; its text holds the SQL.
        $e = new \Illuminate\Database\QueryException('mysql', 'select * from user where password = ?', [], new \Exception('boom'));
        $res = ProblemDetails::fromException($e, 'test', 409);

        $this->assertSame(500, $res->getStatusCode());
        $this->assertStringNotContainsString('password', json_encode($res->getData(true)));
    }

    // SVC-03

    private function openWriteStandIn(): void
    {
        config(['ahg-api.open_write.enabled' => true]);
        Schema::dropIfExists('openric_open_write'); // each test sets up the inventory it needs
        Schema::create('stand_in_thing', fn ($t) => $t->id());
        Route::post('api/ric/v1/records', function () {
            $id = DB::table('stand_in_thing')->insertGetId([]);

            return response()->json(['id' => $id], 201);
        })->middleware('api.auth:write');
    }

    public function test_open_write_is_refused_when_the_inventory_is_missing(): void
    {
        $this->openWriteStandIn();

        $this->postJson('/api/ric/v1/records', ['title' => 'x'])->assertStatus(503);
        $this->assertSame(0, DB::table('stand_in_thing')->count());
    }

    public function test_open_write_rolls_back_when_the_inventory_row_fails(): void
    {
        $this->openWriteStandIn();
        // The cap can be read, but the row cannot be written (no entity_id column).
        Schema::create('openric_open_write', function ($t) {
            $t->id();
            $t->string('ip');
            $t->dateTime('created_at');
        });

        $this->postJson('/api/ric/v1/records', ['title' => 'x'])->assertStatus(503);
        $this->assertSame(0, DB::table('stand_in_thing')->count());
    }

    public function test_open_write_still_works_with_its_inventory(): void
    {
        $this->openWriteStandIn();
        Schema::create('openric_open_write', function ($t) {
            $t->id();
            $t->unsignedBigInteger('entity_id');
            $t->string('entity_type');
            $t->string('ip');
            $t->dateTime('created_at');
        });

        $this->postJson('/api/ric/v1/records', ['title' => 'x'])->assertStatus(201);
        $this->assertSame(1, DB::table('openric_open_write')->count());
    }

    // SVC-01

    /** A real temp file, so the type is read from its content as in production (fake files guess from the name). */
    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function test_html_dressed_as_an_image_is_refused(): void
    {
        $file = $this->upload('photo.png', '<html><script>alert(1)</script></html>');

        $this->post('/api/ric/v1/upload', ['file' => $file], ['X-API-Key' => $this->key(), 'Accept' => 'application/json'])
            ->assertStatus(415)
            ->assertJsonPath('code', 'type_not_allowed');
    }

    public function test_svg_and_php_are_refused(): void
    {
        $svg = $this->upload('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $php = $this->upload('a.jpg', "<?php echo 'x'; ?>\n");

        foreach ([$svg, $php] as $file) {
            $this->post('/api/ric/v1/upload', ['file' => $file], ['X-API-Key' => $this->key(), 'Accept' => 'application/json'])
                ->assertStatus(415);
        }
    }

    public function test_a_real_image_is_kept_under_its_detected_extension(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $file = $this->upload('scan.html', $png);

        $res = $this->post('/api/ric/v1/upload', ['file' => $file], ['X-API-Key' => $this->key(), 'Accept' => 'application/json'])
            ->assertSuccessful();

        $this->assertSame('image/png', $res->json('mime'));
        $this->assertStringEndsWith('.png', $res->json('url'));
        @unlink(storage_path('app/uploads/' . substr($res->json('url'), strpos($res->json('url'), '/uploads/') + 9)));
    }
}
