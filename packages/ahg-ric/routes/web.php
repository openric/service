<?php

use AhgRic\Controllers\RicController;
use AhgRic\Controllers\RicEntityController;
use Illuminate\Support\Facades\Route;

// Public RiC API — web middleware for session support (view-mode toggle needs session).
// HideUnpublished, as on /api/ric/v1, with "inputs": the handlers here do not filter
// unpublished records themselves, so a request naming one is refused and answers are scrubbed.
Route::prefix('ric-api')->middleware(['web', \AhgRic\Http\Middleware\HideUnpublished::class . ':inputs'])->group(function () {
    Route::get('/data', [RicController::class, 'getData'])->name('ric.public-data');
    Route::get('/autocomplete', [RicController::class, 'autocomplete'])->name('ric.public-autocomplete');
    Route::get('/dashboard', [RicController::class, 'ajaxDashboard'])->name('ric.public-dashboard');
    Route::get('/stats', [RicController::class, 'ajaxStats'])->name('ric.public-stats');
    Route::post('/view-mode', [RicController::class, 'setViewMode'])->name('ric.set-view-mode');
    Route::get('/relations/types', [RicEntityController::class, 'getRelationTypes'])->name('ric.public-relation-types');
    Route::get('/relations/{id}', [RicController::class, 'getRelations'])->where('id', '[0-9]+')->name('ric.public-relations');
    Route::get('/graph-summary/{id}', [RicController::class, 'getGraphSummary'])->where('id', '[0-9]+')->name('ric.public-graph-summary');
    Route::get('/graph-summary-by-uri', [RicController::class, 'getGraphSummaryByUri'])->name('ric.public-graph-summary-by-uri');
    Route::get('/expand', [RicController::class, 'expandNode'])->name('ric.public-expand');
    Route::get('/expand-group', [RicController::class, 'expandGroup'])->name('ric.public-expand-group');
    Route::get('/search', [RicController::class, 'searchByLabel'])->name('ric.public-search');
    // Dev-only: standalone demo of _context-sidebar. Gated on APP_DEBUG
    // so it can never leak into production.
    Route::get('/dev/widget', function (\Illuminate\Http\Request $r) {
        abort_unless(config('app.debug'), 404);
        $uri = $r->query('uri', 'https://ric.theahg.co.za/informationobject/egyptian-boat');
        abort_unless(filter_var($uri, FILTER_VALIDATE_URL), 400);
        return view('ahg-ric::_dev-widget', ['resourceUri' => $uri]);
    })->name('ric.dev-widget');
    Route::get('/timeline/{id}', [RicController::class, 'getTimeline'])->where('id', '[0-9]+')->name('ric.public-timeline');
    Route::get('/explain/{sourceId}/{targetId}', [RicController::class, 'explainRelation'])->name('ric.public-explain');
});

// Admin pages: they show drafts and can resync, clear the queue and change orphans, so a caller
// must be signed in (a session) or hold an API key with the "admin" scope. That scope is never
// granted by the self-service key request, which offers read, write and delete only.
Route::middleware(['web', 'api.auth:admin'])->group(function () {
    Route::get('/admin/ric', [RicController::class, 'index'])->name('ric.index');
    Route::get('/admin/ric/sync-status', [RicController::class, 'syncStatus'])->name('ric.sync-status');
    Route::get('/admin/ric/orphans', [RicController::class, 'orphans'])->name('ric.orphans');
    Route::get('/admin/ric/queue', [RicController::class, 'queue'])->name('ric.queue');
    Route::get('/admin/ric/logs', [RicController::class, 'logs'])->name('ric.logs');
    Route::match(['get', 'post'], '/admin/ric/config', [RicController::class, 'config'])->name('ric.config');

    // RIC Explorer
    Route::get('/admin/ric/explorer', [RicController::class, 'explorer'])->name('ric.explorer');
    Route::post('/admin/ric/create-entity', [RicController::class, 'createEntity'])->name('ric.create-entity');
    Route::get('/admin/ric/autocomplete', [RicController::class, 'autocomplete'])->name('ric.autocomplete');
    Route::get('/admin/ric/data', [RicController::class, 'getData'])->name('ric.data');
    Route::get('/admin/ric/timeline-data', [RicController::class, 'getTimelineData'])->name('ric.timeline-data');

    // RIC Semantic Search
    Route::get('/admin/ric/semantic-search', [RicController::class, 'semanticSearch'])->name('ric.semantic-search');

    // RiC-O Community Features: SHACL validation, JSON-LD export, external authority linking
    Route::get('/admin/ric/shacl-validate', [RicController::class, 'shaclValidate'])->name('ric.shacl-validate');
    Route::get('/admin/ric/export/jsonld', [RicController::class, 'exportJsonLd'])->name('ric.export-jsonld');
    Route::get('/admin/ric/lookup-external', [RicController::class, 'lookupExternal'])->name('ric.lookup-external');

    // AJAX endpoints for dashboard
    Route::get('/admin/ric/ajax-dashboard', [RicController::class, 'ajaxDashboard'])->name('ric.ajax-dashboard');
    Route::post('/admin/ric/ajax-sync', [RicController::class, 'ajaxSync'])->name('ric.ajax-sync');
    Route::get('/admin/ric/ajax-sync-readiness', [RicController::class, 'ajaxSyncReadiness'])->name('ric.ajax-sync-readiness');
    Route::post('/admin/ric/ajax-integrity-check', [RicController::class, 'ajaxIntegrityCheck'])->name('ric.ajax-integrity');
    Route::post('/admin/ric/ajax-cleanup-orphans', [RicController::class, 'ajaxCleanupOrphans'])->name('ric.ajax-cleanup');
    Route::get('/admin/ric/ajax-sync-progress', [RicController::class, 'ajaxSyncProgress'])->name('ric.ajax-sync-progress');

    // AJAX endpoints: resync, queue item management, orphan updates, stats
    Route::post('/admin/ric/ajax-resync', [RicController::class, 'ajaxResync'])->name('ric.ajax-resync');
    Route::post('/admin/ric/ajax-clear-queue-item', [RicController::class, 'ajaxClearQueueItem'])->name('ric.ajax-clear-queue-item');
    Route::post('/admin/ric/ajax-update-orphan', [RicController::class, 'ajaxUpdateOrphan'])->name('ric.ajax-update-orphan');
    Route::get('/admin/ric/ajax-stats', [RicController::class, 'ajaxStats'])->name('ric.ajax-stats');

    // Legacy camelCase AJAX aliases (ahgRicExplorerPlugin compatibility)
    Route::get('/admin/ric/ajax/stats', [RicController::class, 'ajaxStats'])->name('ric.ajax-stats-legacy');
    Route::get('/admin/ric/ajax/integrity-check', [RicController::class, 'ajaxIntegrityCheck'])->name('ric.ajax-integrity-legacy');
    Route::post('/admin/ric/ajax/cleanup-orphans', [RicController::class, 'ajaxCleanupOrphans'])->name('ric.ajax-cleanup-legacy');
    Route::post('/admin/ric/ajax/resync', [RicController::class, 'ajaxResync'])->name('ric.ajax-resync-legacy');
    Route::post('/admin/ric/ajax/queue-item', [RicController::class, 'ajaxClearQueueItem'])->name('ric.ajax-queue-item-legacy');
    Route::post('/admin/ric/ajax/update-orphan', [RicController::class, 'ajaxUpdateOrphan'])->name('ric.ajax-update-orphan-legacy');
});

// Legacy camelCase public endpoints (ricExplorer prefix)
// The same handlers as /ric-api, so the same filter.
Route::middleware(\AhgRic\Http\Middleware\HideUnpublished::class . ':inputs')->group(function () {
    Route::get('/ricExplorer/getData', [RicController::class, 'getData'])->name('ric.getData-legacy');
    Route::get('/ricExplorer/autocomplete', [RicController::class, 'autocomplete'])->name('ric.autocomplete-legacy');
});

// ================================================================
// RiC Entity CRUD — Record-level AJAX + Standalone browse
// ================================================================

// NOTE: The admin/ric/entity-api/* AJAX route group was removed 2026-04-18.
// All views/front-end JS now call /api/ric/v1/* directly (Phase 4.1 of the
// Heratio/RiC split). The form-based create/update/destroy routes (below)
// remain because they perform server-side redirects after submit and are
// distinct from the pure-JSON API endpoints.

// Standalone browse/show/edit pages
// Admin pages: they show drafts and can resync, clear the queue and change orphans, so a caller
// must be signed in (a session) or hold an API key with the "admin" scope. That scope is never
// granted by the self-service key request, which offers read, write and delete only.
Route::middleware(['web', 'api.auth:admin'])->group(function () {
    Route::get('/admin/ric/entities/places', [RicEntityController::class, 'browsePlaces'])->name('ric.places.browse');
    Route::get('/admin/ric/entities/rules', [RicEntityController::class, 'browseRules'])->name('ric.rules.browse');
    Route::get('/admin/ric/entities/activities', [RicEntityController::class, 'browseActivities'])->name('ric.activities.browse');
    Route::get('/admin/ric/entities/instantiations', [RicEntityController::class, 'browseInstantiations'])->name('ric.instantiations.browse');

    // Create route must come before show route with wildcard {slug}
    Route::get('/admin/ric/entities/{type}/create', [RicEntityController::class, 'createEntityForm'])->name('ric.entities.create');
    Route::post('/admin/ric/entities/{type}', [RicEntityController::class, 'storeEntityForm'])->name('ric.entities.store-form');

    // Create route above takes precedence; "create" will not match as a slug because route order wins.
    Route::get('/admin/ric/entities/{type}/{slug}', [RicEntityController::class, 'showEntity'])->name('ric.entities.show');
    Route::get('/admin/ric/entities/{type}/{slug}/edit', [RicEntityController::class, 'editEntity'])->name('ric.entities.edit');
    Route::put('/admin/ric/entities/{type}/{slug}', [RicEntityController::class, 'updateEntityForm'])->name('ric.entities.update-form');
    Route::delete('/admin/ric/entities/{type}/{slug}', [RicEntityController::class, 'destroyEntityForm'])->name('ric.entities.destroy-form');

    // Global relations browse (G8)
    Route::get('/admin/ric/relations', [RicEntityController::class, 'browseRelations'])->name('ric.relations.browse');

});

// Capture workflow moved to https://capture.openric.org — the neutral
// browser-only client. Old URL preserved as a 302 for any bookmarks/links.
Route::middleware('web')->get('/ric-capture', function () {
    return redirect('https://capture.openric.org/', 302);
})->name('ric.capture.studio');

// Where a browser goes from an identifier: the record page in the OpenRiC Graph
// Explorer, as the short entity paths in the app's routes/web.php send it (same
// OPENRIC_RECORD_PAGE and default). The admin entity pages and the bare /{slug}
// these routes used to send browsers to answer 404 on the public host.
$openricBrowserPage = function (string $apiType, string $key): string {
    $segment = [
        'records' => 'informationobject', 'agents' => 'actor', 'repositories' => 'repository',
        'functions' => 'function', 'places' => 'place', 'activities' => 'activity',
        'rules' => 'rule', 'instantiations' => 'instantiation',
    ][$apiType];

    return (string) env('OPENRIC_RECORD_PAGE', 'https://viewer.openric.org/?start=') . "/{$segment}/{$key}";
};

// Spec-canonical semantic URIs — openric-spec viewing-api §3.1.
// Pattern: /id/{kind}/{id}  (13 kinds per the spec)
// Content-negotiates Accept and 303-redirects to either the JSON-LD API
// endpoint (machine clients) or a human-readable view (browsers).
// `corporate-body` is dispatched against both the actor and repository tables
// because RiC-O 1.1 Repository is an ISDIAH-shaped CorporateBody but lives in
// a separate table in this implementation.
Route::get('/id/{kind}/{id}', function (string $kind, string $id) use ($openricBrowserPage) {
    // 13 spec kinds → internal API collection
    $kindMap = [
        'record'         => 'records',
        'record-set'     => 'records',
        'record-part'    => 'records',
        'agent'          => 'agents',
        'person'         => 'agents',
        'corporate-body' => 'agents',
        'family'         => 'agents',
        'mechanism'      => 'agents',
        'place'          => 'places',
        'rule'           => 'rules',
        'activity'       => 'activities',
        'instantiation'  => 'instantiations',
        'function'       => 'functions',
    ];
    $apiType = $kindMap[strtolower($kind)] ?? null;
    if (!$apiType) {
        abort(404);
    }

    // An unpublished entity answers as a missing one: no redirect that names its slug. One that was published and
    // has been withdrawn answers 410 with a stub (Support\Tombstones).
    // A deleted entity is not hidden: it is sent on to the API, which answers 410 for it there.
    if (\AhgRic\Support\Visibility::isHiddenKey($id)) {
        if ($date = \AhgRic\Support\Tombstones::withdrawnAt($apiType, $id)) {
            return \AhgRic\Support\Tombstones::gone($apiType, $id, $date);
        }
        abort(404);
    }

    // Slug-keyed collections accept a numeric id and resolve to the slug.
    $slugTypes = ['records', 'agents', 'repositories'];
    if (ctype_digit($id) && in_array($apiType, $slugTypes, true)) {
        $resolvedSlug = \DB::table('slug')->where('object_id', (int) $id)->value('slug');
        if ($resolvedSlug) {
            $id = $resolvedSlug;
        }
    }

    // corporate-body may resolve to a repository (ISDIAH split-off table)
    // rather than the actor table. Check repository first; fall back to agents.
    if (strtolower($kind) === 'corporate-body') {
        $repoExists = \DB::table('repository')
            ->join('slug', 'repository.id', '=', 'slug.object_id')
            ->where('slug.slug', $id)
            ->exists();
        if ($repoExists) {
            $apiType = 'repositories';
        }
    }

    $accept  = (string) request()->header('Accept', '');
    $wantsLd = request()->wantsJson()
        || str_contains($accept, 'ld+json')
        || str_contains($accept, 'application/json')
        || str_contains($accept, 'rdf+xml')
        || str_contains($accept, 'turtle');

    $headers = ['Vary' => 'Accept'];

    if ($wantsLd) {
        $query  = request()->getQueryString();
        $target = '/api/ric/v1/' . $apiType . '/' . $id . ($query ? '?' . $query : '');
        return redirect($target, 303, $headers);
    }

    // Browser default — 303 to the human-readable view.
    return redirect($openricBrowserPage($apiType, $id), 303, $headers);
})->where('kind', 'record|record-set|record-part|agent|person|corporate-body|family|mechanism|place|rule|activity|instantiation|function')
  ->where('id', '[A-Za-z0-9_-]+')
  ->name('openric.semantic-uri');

// Linked-data IRI resolver. OpenRiC emits @id values shaped as
// https://host/{instance}/{type}/{key} (see RicController::buildRecordUri).
// Those IRIs are stable SPARQL subject identifiers but were not HTTP-routable.
// This route content-negotiates Accept and 303-redirects to either the
// JSON-LD API endpoint (machine clients) or the public slug page (browsers).
Route::get('/{instance}/{type}/{key}', function (string $instance, string $type, string $key) use ($openricBrowserPage) {
    $accept  = (string) request()->header('Accept', '');
    $wantsLd = request()->wantsJson()
        || str_contains($accept, 'ld+json')
        || str_contains($accept, 'application/json')
        || str_contains($accept, 'rdf+xml')
        || str_contains($accept, 'turtle');

    $apiMap = [
        'record' => 'records', 'recordset' => 'records', 'informationobject' => 'records',
        'agent' => 'agents', 'actor' => 'agents', 'person' => 'agents',
        'corporatebody' => 'agents', 'family' => 'agents',
        'repository' => 'repositories',
        'function' => 'functions',
        'place' => 'places',
        'activity' => 'activities',
        'rule' => 'rules',
        'instantiation' => 'instantiations',
    ];
    $apiType = $apiMap[strtolower($type)] ?? null;
    if (!$apiType) {
        abort(404);
    }

    // A deleted entity is not hidden: it is sent on to the API, which answers 410 for it there.
    if (\AhgRic\Support\Visibility::isHiddenKey($key)) {
        if ($date = \AhgRic\Support\Tombstones::withdrawnAt($apiType, $key)) {
            return \AhgRic\Support\Tombstones::gone($apiType, $key, $date);
        }
        abort(404);
    }

    $slugTypes = ['records', 'agents', 'repositories'];
    if (ctype_digit($key) && in_array($apiType, $slugTypes, true)) {
        $resolvedSlug = \DB::table('slug')->where('object_id', (int) $key)->value('slug');
        if ($resolvedSlug) {
            $key = $resolvedSlug;
        }
    }

    $headers = ['Vary' => 'Accept'];

    if ($wantsLd) {
        return redirect('/api/ric/v1/' . $apiType . '/' . $key, 303, $headers);
    }

    return redirect($openricBrowserPage($apiType, $key), 303, $headers);
})->where('instance', '[a-z0-9_-]+')
  ->where('type', 'record|recordset|informationobject|agent|actor|person|corporatebody|family|repository|function|place|activity|rule|instantiation')
  ->where('key', '[A-Za-z0-9_-]+')
  ->name('openric.id-resolver');
