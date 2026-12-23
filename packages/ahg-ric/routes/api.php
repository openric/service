<?php

/**
 * RIC Linked Data API Routes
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

use Illuminate\Support\Facades\Route;
use AhgRic\Http\Controllers\LinkedDataApiController;
use AhgRic\Http\Controllers\OaiPmhController;
use AhgRic\Http\Controllers\KeyRequestController;
use AhgRic\Http\Controllers\ImportController;
use AhgRic\Http\Controllers\SparqlController;
use AhgRic\Http\Controllers\WizardSuggestController;
use AhgRic\Http\Controllers\UsageController;
use AhgRic\Http\Controllers\AskController;
use AhgRic\Http\Controllers\StatsController;
use AhgRic\Http\Middleware\HideUnpublished;
use AhgRic\Http\Middleware\ProfileNegotiation;

/*
|--------------------------------------------------------------------------
| RIC-O Linked Data API Routes
|--------------------------------------------------------------------------
|
| These routes provide Linked Data publication endpoints for RIC-O
| compliant serialization of archival entities.
|
| Endpoints:
| - /api/ric/v1/agents - List/search agents
| - /api/ric/v1/records - List/search records
| - /api/ric/v1/functions - List/search functions
| - /api/ric/v1/repositories - List/search repositories
| - /api/ric/v1/sparql - SPARQL query endpoint
| - /api/ric/v1/graph - Entity relationship graph
| - /api/ric/v1/validate - SHACL validation
| - /api/ric/v1/vocabulary - RIC-O vocabulary
|
*/

// HideUnpublished: a visitor sees published descriptions only (Support\Visibility).
// ProfileNegotiation: Accept-Profile / ?_profile= (OpenRiC or plain RiC-O 1.1), openric/service#13.
Route::prefix('api/ric/v1')->middleware(['throttle:60,1', 'api.cors', ProfileNegotiation::class, HideUnpublished::class])->group(function () {
    // Browser preflights: ApiCors answers them (see AhgApiServiceProvider).
    Route::options('{any?}', fn () => response('', 204))->where('any', '.*');
    
    // Agents (ISAAR-CPF)
    Route::get('/agents', [LinkedDataApiController::class, 'listAgents']);
    Route::get('/agents/{slug}', [LinkedDataApiController::class, 'showAgent']);
    
    // Records (ISAD)
    Route::get('/records', [LinkedDataApiController::class, 'listRecords']);
    Route::get('/records/{slug}', [LinkedDataApiController::class, 'showRecord']);
    Route::get('/records/{slug}/export', [LinkedDataApiController::class, 'exportRecordSet']);
    
    // Functions (ISDF)
    Route::get('/functions', [LinkedDataApiController::class, 'listFunctions']);
    Route::get('/functions/{id}', [LinkedDataApiController::class, 'showFunction']);
    
    // Repositories (ISDIAH)
    Route::get('/repositories', [LinkedDataApiController::class, 'listRepositories']);
    Route::get('/repositories/{slug}', [LinkedDataApiController::class, 'showRepository']);

    // RiC-native Places
    Route::get('/places', [LinkedDataApiController::class, 'listPlaces']);
    Route::get('/places/{id}', [LinkedDataApiController::class, 'showPlace'])->where('id', '[0-9]+');

    // RiC-native Instantiations (digital/physical manifestations)
    Route::get('/instantiations', [LinkedDataApiController::class, 'listInstantiations']);
    Route::get('/instantiations/{id}', [LinkedDataApiController::class, 'showInstantiation'])->where('id', '[0-9]+');

    // RiC-native Activities (Production/Accumulation/Activity)
    Route::get('/activities', [LinkedDataApiController::class, 'listActivities']);
    Route::get('/activities/{id}', [LinkedDataApiController::class, 'showActivity'])->where('id', '[0-9]+');

    // RiC-native Rules (mandates, laws, policies)
    Route::get('/rules', [LinkedDataApiController::class, 'listRules']);
    Route::get('/rules/{id}', [LinkedDataApiController::class, 'showRule'])->where('id', '[0-9]+');

    // SPARQL Access profile (openric-spec sparql-access v0.1.0).
    // Both GET and POST per SPARQL 1.1 Protocol; rate-limited at the profile's
    // documented 60/minute/IP. The SparqlController also rejects SPARQL Update
    // operations (INSERT/DELETE/CLEAR/LOAD/DROP/CREATE/COPY/MOVE/ADD) with
    // 403 + application/problem+json — sparql-access is read-only.
    Route::match(['get', 'post'], '/sparql', [SparqlController::class, 'query'])
        ->middleware('throttle:60,1');
    Route::get('/sparql/info', [SparqlController::class, 'info'])
        ->middleware('throttle:60,1');

    Route::get('/graph', [LinkedDataApiController::class, 'graph']);

    // Thumbnails — derivative of /uploads/. Generates + caches on first call.
    // Public (no auth) since the /uploads/ files themselves are public.
    Route::get('/thumbnail/{id}', [LinkedDataApiController::class, 'thumbnail'])
        ->where('id', '[0-9]+');

    // OAI-PMH v2.0 — standard archival harvest protocol.
    // Accepts both GET and POST per the OAI-PMH spec.
    Route::match(['get', 'post'], '/oai', [OaiPmhController::class, 'handle']);

    // Self-service API key request flow. Reads are already public, so this
    // is only useful for acquiring write/delete scope. GET shows an HTML
    // form; POST queues a pending request for admin review.
    Route::get ('/keys/request',        [KeyRequestController::class, 'form'])->name('openric.keys.form');
    Route::post('/keys/request',        [KeyRequestController::class, 'submit']);
    Route::get ('/keys/request/{id}',   [KeyRequestController::class, 'status'])->where('id', '[0-9]+');
    
    // Validation
    Route::post('/validate', [LinkedDataApiController::class, 'validate']);

    // AI-assisted modelling suggestion for the openric.org wizard. Public but
    // tightly throttled; proxies the AHG gateway (inert until OPENRIC_AI_* set),
    // validates the model's output against RiC-CM 1.0.1 before returning, and
    // creates nothing. See WizardSuggestController.
    Route::post('/wizard/suggest', [WizardSuggestController::class, 'suggest'])
        ->middleware('throttle:10,1');

    // ------------------------------------------------------------
    // Anonymous demand-signal tracker (no personal data harvested).
    // ------------------------------------------------------------
    // Public beacon: bumps a daily rollup counter. See UsageController.
    Route::post('/track', [UsageController::class, 'track']);

    // Public "Ask a question" contact form: emails + stores. Honeypot + tight throttle.
    Route::post('/ask', [AskController::class, 'ask'])->middleware('throttle:5,1');

    // Admin-gated aggregate feed for the /stats dashboard (Bearer OPENRIC_STATS_TOKEN).
    Route::get('/stats', [StatsController::class, 'stats']);

    // Vocabulary
    Route::get('/vocabulary', [LinkedDataApiController::class, 'vocabulary']);
    Route::get('/vocabulary/{taxonomy}', [LinkedDataApiController::class, 'vocabularyByTaxonomy']);

    // ------------------------------------------------------------
    // API-1 read gaps (docs/ric-api-read-gaps.md)
    // ------------------------------------------------------------

    // Relations (API-R-1, R-2)
    Route::get('/relations', [LinkedDataApiController::class, 'listRelations']);
    Route::get('/relations/{id}', [LinkedDataApiController::class, 'showRelation'])->where('id', '[0-9]+');
    Route::get('/relations-for/{id}', [LinkedDataApiController::class, 'relationsFor'])->where('id', '[0-9]+');

    // Hierarchy walk (API-R-3)
    Route::get('/hierarchy/{id}', [LinkedDataApiController::class, 'hierarchy'])->where('id', '[0-9]+');

    // Cross-entity autocomplete (API-R-4)
    Route::get('/autocomplete', [LinkedDataApiController::class, 'autocomplete']);

    // Aggregated linked-RiC for a record (API-R-6)
    Route::get('/records/{id}/entities', [LinkedDataApiController::class, 'entitiesForRecord'])->where('id', '[0-9]+');

    // Entity info card (API-R-7)
    Route::get('/entities/{id}/info', [LinkedDataApiController::class, 'entityInfo'])->where('id', '[0-9]+');

    // Audit-log revisions for one entity.
    Route::get('/{type}/{id}/revisions', [LinkedDataApiController::class, 'entityRevisions'])
        ->where('type', 'places|rules|activities|instantiations|agents|records|repositories|functions|relations')
        ->where('id', '[0-9]+');

    // Relation types with domain/range filter (API-R-8)
    Route::get('/relation-types', [LinkedDataApiController::class, 'relationTypes']);

    // Flat places picker (API-R-9)
    Route::get('/places/flat', [LinkedDataApiController::class, 'placesFlat']);

    // ------------------------------------------------------------
    // API-2 write surface — gated by api.auth:write
    // ------------------------------------------------------------
    Route::middleware(['api.auth:write'])->group(function () {
        // Bulk import (CSV or JSON). See AhgRic\Http\Controllers\ImportController
        // for query params; supports ?type=places|agents|records|... and &dry_run=1.
        Route::post('/import', [ImportController::class, 'import']);

        // File / content upload (images, PDFs, audio, any binary)
        // Returns {id, url, mime, size, filename}; the url is publicly reachable
        // without the API key (for embedding in UIs, IIIF manifests, etc.).
        Route::post('/upload', [LinkedDataApiController::class, 'uploadContent']);

        Route::post('/relations', [LinkedDataApiController::class, 'createRelation']);
        Route::match(['patch', 'put'], '/relations/{id}', [LinkedDataApiController::class, 'updateRelation'])->where('id', '[0-9]+');
        Route::delete('/relations/{id}', [LinkedDataApiController::class, 'deleteRelation'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Agents (rico:Agent / rico:Person / rico:CorporateBody / rico:Family)
        Route::post('/agents', [LinkedDataApiController::class, 'createAgent']);
        Route::match(['patch', 'put'], '/agents/{id}', [LinkedDataApiController::class, 'updateAgent'])->where('id', '[0-9]+');
        Route::delete('/agents/{id}', [LinkedDataApiController::class, 'deleteAgent'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Records (rico:Record / rico:RecordSet — information_object)
        Route::post('/records', [LinkedDataApiController::class, 'createRecord']);
        Route::match(['patch', 'put'], '/records/{id}', [LinkedDataApiController::class, 'updateRecord'])->where('id', '[0-9]+');
        Route::delete('/records/{id}', [LinkedDataApiController::class, 'deleteRecord'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Record Parts (rico:RecordPart, RiC-E05) and Record Sets (rico:RecordSet,
        // RiC-E03) — also information_object rows. A Record Part requires a
        // parent_id (the Record it is part of). Reads are served under
        // /records/{slug}; per-part provenance is added via POST /relations.
        Route::post('/record-parts', [LinkedDataApiController::class, 'createRecordPart']);
        Route::match(['patch', 'put'], '/record-parts/{id}', [LinkedDataApiController::class, 'updateRecord'])->where('id', '[0-9]+');
        Route::delete('/record-parts/{id}', [LinkedDataApiController::class, 'deleteRecord'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        Route::post('/record-sets', [LinkedDataApiController::class, 'createRecordSet']);
        Route::match(['patch', 'put'], '/record-sets/{id}', [LinkedDataApiController::class, 'updateRecord'])->where('id', '[0-9]+');
        Route::delete('/record-sets/{id}', [LinkedDataApiController::class, 'deleteRecord'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Repositories (ISDIAH — rico:CorporateBody with repository extension)
        Route::post('/repositories', [LinkedDataApiController::class, 'createRepository']);
        Route::match(['patch', 'put'], '/repositories/{id}', [LinkedDataApiController::class, 'updateRepository'])->where('id', '[0-9]+');
        Route::delete('/repositories/{id}', [LinkedDataApiController::class, 'deleteRepository'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Functions (ISDF — openricx:Function)
        Route::post('/functions', [LinkedDataApiController::class, 'createFunction']);
        Route::match(['patch', 'put'], '/functions/{id}', [LinkedDataApiController::class, 'updateFunction'])->where('id', '[0-9]+');
        Route::delete('/functions/{id}', [LinkedDataApiController::class, 'deleteFunctionEntity'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        // Generic delete-by-id (looks up class_name and dispatches) — useful
        // for UIs that hold only an id, not a type.
        Route::delete('/entities/{id}', [LinkedDataApiController::class, 'deleteEntityById'])->where('id', '[0-9]+')->middleware('api.auth:delete');

        Route::post('/{type}', [LinkedDataApiController::class, 'createEntity'])->where('type', 'places|rules|activities|instantiations');
        Route::match(['patch', 'put'], '/{type}/{id}', [LinkedDataApiController::class, 'updateEntity'])
            ->where('type', 'places|rules|activities|instantiations')->where('id', '[0-9]+');
        Route::delete('/{type}/{id}', [LinkedDataApiController::class, 'deleteEntity'])
            ->where('type', 'places|rules|activities|instantiations')->where('id', '[0-9]+')->middleware('api.auth:delete');
    });
    
    // Health check
    Route::get('/health', function () {
        // The service's own release, as the service description reports it.
        $release = json_decode((string) @file_get_contents(base_path('version.json')), true);
        // The triple store answers a trivial ASK within a short bound, or the service is
        // degraded: on 4 Dec 2026 the store hung while this still said ok.
        $started = microtime(true);
        try {
            $answered = \Illuminate\Support\Facades\Http::connectTimeout(2)->timeout(3)->asForm()
                ->accept('application/sparql-results+json')
                ->post(config('ahg-ric.fuseki_endpoint').'/sparql', ['query' => 'ASK {}'])->successful();
        } catch (\Throwable) {
            $answered = false;
        }
        return response()->json([
            'status' => $answered ? 'ok' : 'degraded',
            'service' => 'RIC-O Linked Data API',
            'version' => $release['version'] ?? 'unknown',
            'store' => ['status' => $answered ? 'ok' : 'unreachable', 'ms' => (int) round((microtime(true) - $started) * 1000)],
            // When each scheduled command last succeeded; stale after 30 hours or if it never has.
            'scheduled' => \AhgRic\Support\ScheduleLedger::report(),
        ]);
    });
    
    // ------------------------------------------------------------------
    // OpenRiC conformance declaration (single source of truth).
    //
    // Both `GET /` (service description) and `GET /conformance/badge`
    // read from this. Editing this list without editing the routes
    // (and vice-versa) is a conformance bug — clients will believe
    // one thing and see another. Keep `profiles[]` in lockstep with
    // the endpoint surface the server actually serves.
    // ------------------------------------------------------------------
    // Tracking openric-spec v0.38.2 (probe coverage expansion to all 8
    // entity-type detail endpoints; no normative spec changes from v0.38.0).
    // The reference server claims 6 normative + 1 Draft profile. Provenance &
    // Event is deliberately NOT listed — the serializer emits the required
    // shape (service v0.8.13+) and v0.9.3 backfilled the safe 13 rows, but
    // 170 of 228 Production activities still lack rico:hasOrHadParticipant
    // (most are pre-1950 archival material where the creator is genuinely
    // unknown). A claim here will land once openric-spec issue
    // "provenance-event-creator-unknown" is resolved.
    // sparql-access (Draft v0.1.0) IS now claimed as of service v0.10.0 —
    // SparqlController exposes /sparql (GET+POST) and /sparql/info per
    // spec/profiles/sparql-access.md, public-read with 60/minute/IP throttle
    // and a 30-second backend timeout. SPARQL Update operations are rejected
    // with 403 + application/problem+json.
    // See docs/drift-log.md and openric-spec audit/ric-o-1.1-audit.md.
    // `spec_version` states the spec revision this server has been VERIFIED
    // against, not the newest one published: v0.64.0, by the read-only probe run of
    // 23 December 2026 recorded in docs/findings/2026-12-23-spec-v0.64.0.md. SpecVersionPinTest
    // ties it to the newest "verified against spec" entry in CHANGELOG.md.
    // The spec moves independently; v0.43.0 added four draft profiles (governance,
    // portability, inferred-provenance, graph-grounding) that this server does
    // not implement and therefore does not claim.
    //
    // Deliberately not auto-bumped. This is a machine-readable conformance
    // assertion about a testable contract - raising the number without
    // re-verifying against the newer spec would be a claim nobody had checked,
    // which is precisely the failure this project exists to avoid. It moves
    // when someone confirms what changed normatively between the two.
    //
    // `latest_spec_version` and `spec_delta` are advisory, so a client can see
    // the gap rather than infer it from silence.
    // latest_spec_version is read from the published spec manifest, cached for
    // an hour (a day was long enough to show a stale figure through several releases); the literal is only the fallback when openric.org is unreachable.
    // spec_version above stays hand-set, for the reason given there.
    $latestSpecVersion = function (): string {
        return \Illuminate\Support\Facades\Cache::remember('openric.latest_spec_version', 3600, function () {
            try {
                $v = \Illuminate\Support\Facades\Http::timeout(3)->get('https://openric.org/version.json')->json('version');
                if (is_string($v) && preg_match('/^\d+\.\d+\.\d+$/', $v)) {
                    return $v;
                }
            } catch (\Throwable $e) {
                // fall through to the last known value
            }
            return '0.64.0';
        });
    };

    $openricConformance = [
        'spec_version'        => '0.64.0',
        'latest_spec_version' => null, // filled per request below
        'spec_delta'          => 'https://openric.org/drift-log.html',
        'profiles' => [
            ['id' => 'core-discovery',         'version' => '0.7.2', 'conformance' => 'full'],
            ['id' => 'authority-context',      'version' => '0.5.1', 'conformance' => 'full'],
            ['id' => 'graph-traversal',        'version' => '0.7.1', 'conformance' => 'full'],
            ['id' => 'digital-object-linkage', 'version' => '0.9.0', 'conformance' => 'full'],
            ['id' => 'round-trip-editing',     'version' => '0.7.0', 'conformance' => 'full'],
            ['id' => 'export-only',            'version' => '0.10.0', 'conformance' => 'full'],
            // Declared since 17 Dec 2026: every activity now has its dates, participants and results (known issue K-10, resolved).
            ['id' => 'provenance-event',       'version' => '0.10.1', 'conformance' => 'full'],
            [
                'id'                     => 'sparql-access',
                'version'                => '0.1.0',
                'conformance'            => 'full',
                'status'                 => 'draft',
                'access'                 => 'public-read',
                'rate_limit'             => '60/minute/IP',
                'max_query_time_seconds' => 30,
                'endpoint'               => '/api/ric/v1/sparql',
            ],
        ],
    ];

    // API Info endpoint — service description. Format per openric-spec
    // core-discovery.md §3.1 (`openric_conformance` required; at least
    // one profile must be declared).
    Route::get('/', function () use ($openricConformance, $latestSpecVersion) {
        $openricConformance['latest_spec_version'] = $latestSpecVersion();
        // The service's own release, from version.json - not the API path version.
        $release = json_decode((string) @file_get_contents(base_path('version.json')), true);
        return response()->json([
            'name' => 'RIC-O Linked Data API',
            'version' => $release['version'] ?? 'unknown',
            'description' => 'Linked Data publication endpoints for RIC-O compliant serialization',
            'docs' => url('/api/ric/v1/docs'),
            'openapi' => url('/api/ric/v1/openapi.json'),
            'openric_conformance' => $openricConformance,
            // How current the public SPARQL graph is; "stale" when no rebuild has checked it for 30 hours.
            'sparql_graph' => \AhgRic\Console\Commands\RebuildGraph::freshness((string) config('ahg-ric.fuseki.dataset')),
        ]);
    });

    // Conformance badge — shields.io-compatible JSON for README embedding.
    //
    // Usage:
    //   /conformance/badge                             → overall spec-version summary
    //   /conformance/badge?profile=core-discovery      → single-profile declaration state
    //
    // Shields.io consumption pattern (README):
    //   ![Core Discovery](https://img.shields.io/endpoint?url=https%3A%2F%2F<host>%2Fapi%2Fric%2Fv1%2Fconformance%2Fbadge%3Fprofile%3Dcore-discovery)
    //
    // Color key:
    //   brightgreen — profile declared with `conformance: full`
    //   yellow      — profile declared with `conformance: partial` (future)
    //   lightgrey   — profile not declared on this server
    //   blue        — default/summary badge
    Route::get('/conformance/badge', function (\Illuminate\Http\Request $r) use ($openricConformance) {
        $requested = $r->query('profile');

        if ($requested === null || $requested === '') {
            $payload = [
                'schemaVersion' => 1,
                'label'         => 'openric',
                'message'       => sprintf(
                    '%s · %d profiles',
                    $openricConformance['spec_version'],
                    count($openricConformance['profiles']),
                ),
                'color'         => 'blue',
            ];
        } else {
            $profile = null;
            foreach ($openricConformance['profiles'] as $p) {
                if (($p['id'] ?? null) === $requested) {
                    $profile = $p;
                    break;
                }
            }

            if ($profile === null) {
                $payload = [
                    'schemaVersion' => 1,
                    'label'         => 'openric ' . $requested,
                    'message'       => 'not declared',
                    'color'         => 'lightgrey',
                ];
            } else {
                $payload = [
                    'schemaVersion' => 1,
                    'label'         => 'openric ' . $profile['id'],
                    'message'       => $profile['version'],
                    'color'         => ($profile['conformance'] === 'full') ? 'brightgreen' : 'yellow',
                ];
            }
        }

        return response()->json($payload, 200, [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control'               => 'public, max-age=300',
        ]);
    });

    // OpenAPI 3.1 document - single source of truth is AhgRic\Support\OpenApiSpec.
    Route::get('/openapi.json', function (\Illuminate\Http\Request $r) {
        $spec = \AhgRic\Support\OpenApiSpec::build(url('/api/ric/v1'));
        return response()->json($spec, 200, [
            'Content-Type' => 'application/json',
            'Access-Control-Allow-Origin' => '*',
        ]);
    });

    // Swagger UI explorer — loads the spec above and lets the developer
    // "Try it out" on any endpoint with their own X-API-Key. Inlined (not
    // Blade) so it works on minimal deployments without a writable view
    // cache. Single source of truth for the HTML lives in AhgRic\Support\SwaggerUiHtml.
    Route::get('/docs', function () {
        $html = \AhgRic\Support\SwaggerUiHtml::render(
            specUrl: url('/api/ric/v1/openapi.json'),
            baseUrl: url('/api/ric/v1')
        );
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    });
});
