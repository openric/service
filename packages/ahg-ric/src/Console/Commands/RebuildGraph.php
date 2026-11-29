<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Rebuild the public SPARQL graph from the API's own serializer, so the graph
 * says what the API says, under the identifiers the API gives in @id.
 * Design: docs/plans/2026-10-19-sparql-graph-resync-design.md.
 *
 *   php artisan openric:rebuild-graph --dry-run              build and check, change nothing
 *   php artisan openric:rebuild-graph --dataset=openric_staging
 *   php artisan openric:rebuild-graph                        the configured dataset
 *
 * Steps: walk every entity the API's list endpoints return (so the same
 * filters apply), serialise each with the API's show method, and build one
 * JSON-LD document. If its checksum matches the last build, stop: nothing
 * changed. Otherwise load it into a staging named graph, check it, back up
 * the current default graph, and replace the default graph with the staging
 * graph in one SPARQL Update. A failed check leaves the old graph in place
 * and the staging graph for inspection.
 *
 * Withdrawals (29 Nov 2026): a graph under half the last one's size is refused
 * as a likely collapse, unless every entity the last build held and this one
 * does not now answers 404 (withdrawn or deleted). Then the shrink is the
 * withdrawal and the graph is replaced; if the API lists nothing and all of
 * them answer 404, the graph is cleared. Before this, a large withdrawal stayed
 * queryable in SPARQL with no end. --force accepts any size, as an operator's
 * decision. Each entity found withdrawn goes into the tombstone register
 * (Support\Tombstones), so the API answers 410 for it instead of 404.
 */

namespace AhgRic\Console\Commands;

use AhgRic\Http\Controllers\LinkedDataApiController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RebuildGraph extends Command
{
    protected $signature = 'openric:rebuild-graph
        {--dry-run : Build and check the graph and write it to a file; change nothing in Fuseki}
        {--dataset= : Fuseki dataset to rebuild (default: ahg-ric.fuseki.dataset)}
        {--out= : Also write the JSON-LD document to this file}
        {--force : Replace the graph even if it has not changed since the last build, and whatever its size}';

    protected $description = 'Rebuild the public SPARQL graph from the API serializer';

    private const STAGING = 'urn:openric:staging';

    /** API type => [list method, show method, key from the @id's last segment: slug or id]. */
    private const TYPES = [
        'records'        => ['listRecords', 'showRecord', 'slug'],
        'agents'         => ['listAgents', 'showAgent', 'slug'],
        'repositories'   => ['listRepositories', 'showRepository', 'slug'],
        'functions'      => ['listFunctions', 'showFunction', 'id'],
        'places'         => ['listPlaces', 'showPlace', 'id'],
        'rules'          => ['listRules', 'showRule', 'id'],
        'activities'     => ['listActivities', 'showActivity', 'id'],
        'instantiations' => ['listInstantiations', 'showInstantiation', 'id'],
    ];

    private string $fuseki;
    private string $dataset;
    private array $auth;
    private string $stateDir;

    public function handle(): int
    {
        $cfg = config('ahg-ric.fuseki');
        $this->fuseki = rtrim((string) $cfg['url'], '/');
        $this->dataset = (string) ($this->option('dataset') ?: $cfg['dataset']);
        $this->auth = [(string) $cfg['user'], (string) $cfg['pass']];
        $this->stateDir = storage_path('app/openric-graph/' . $this->dataset);
        if (!is_dir($this->stateDir)) {
            mkdir($this->stateDir, 0775, true);
        }
        $started = microtime(true);

        [$context, $docs, $counts, $skipped, $ids] = $this->collect();
        $this->line('Entities: ' . json_encode($counts) . ($skipped ? ", skipped (no 200): $skipped" : ''));
        $last = $this->lastBuild();
        $gone = $this->withdrawn($last, $ids);
        if ($gone['still answering']) {
            $this->warn(count($gone['still answering']) . ' entities of the last build are no longer listed but still answer, e.g. ' . implode(', ', array_slice($gone['still answering'], 0, 3)));
        }
        if (!$docs) {
            if ($last && $gone['withdrawn'] && !$gone['still answering'] && !$this->option('dry-run')) {
                return $this->clearWithdrawn($gone['withdrawn'], $ids, $counts, $started);
            }
            return $this->failWith('the API returned no entities');
        }

        usort($docs, fn ($a, $b) => strcmp((string) ($a['@id'] ?? ''), (string) ($b['@id'] ?? '')));
        $document = ['@context' => $context, '@graph' => $docs];
        $json = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $checksum = hash('sha256', $json);

        $badIds = $this->foreignIdentifiers($docs);
        if ($badIds) {
            $this->warn(count($badIds) . ' identifiers outside the API scheme, e.g. ' . implode(', ', array_slice($badIds, 0, 3)));
        }

        $out = $this->option('out') ?: ($this->option('dry-run') ? $this->stateDir . '/dry-run-' . date('Ymd-His') . '.jsonld' : null);
        if ($out) {
            file_put_contents($out, $json);
            $this->line("JSON-LD written to $out (" . number_format(strlen($json)) . ' bytes)');
        }

        if ($this->option('dry-run')) {
            $this->line("Checksum $checksum" . ($last ? ($last['checksum'] === $checksum ? ' (same as the last build)' : ' (differs from the last build)') : ' (no previous build)'));
            $this->info('Dry run: Fuseki not touched.');
            return $badIds ? self::FAILURE : self::SUCCESS;
        }
        if ($badIds) {
            return $this->failWith('identifiers outside the API scheme');
        }
        if ($last && $last['checksum'] === $checksum && !$this->option('force')) {
            if (!isset($last['ids'])) {
                $this->writeLast($last + ['ids' => $ids]);
            }
            $this->logOutcome('no change', $last['triples'], $checksum, $started);
            return self::SUCCESS;
        }

        // Load into the staging graph and check it there.
        $put = Http::withBasicAuth(...$this->auth)->timeout(300)
            ->withBody($json, 'application/ld+json')
            ->put($this->fuseki . '/' . $this->dataset . '/data?graph=' . urlencode(self::STAGING));
        if (!$put->successful()) {
            return $this->failWith('loading the staging graph failed: HTTP ' . $put->status() . ' ' . substr($put->body(), 0, 300));
        }
        $triples = $this->count('GRAPH <' . self::STAGING . '> { ?s ?p ?o }');
        $problems = $this->check($triples, $last, $gone);
        if ($problems) {
            return $this->failWith(implode('; ', $problems) . ' - the old graph is unchanged and the staging graph <' . self::STAGING . '> is kept for inspection');
        }

        // Back up the current default graph, then swap.
        $backup = $this->stateDir . '/backup-' . date('Ymd-His') . '.nt';
        $dump = Http::withBasicAuth(...$this->auth)->timeout(300)->withHeaders(['Accept' => 'application/n-triples'])
            ->get($this->fuseki . '/' . $this->dataset . '/data?default');
        if (!$dump->successful()) {
            return $this->failWith('backing up the default graph failed: HTTP ' . $dump->status());
        }
        file_put_contents($backup, $dump->body());
        $this->pruneBackups(7);

        $swap = $this->update('MOVE <' . self::STAGING . '> TO DEFAULT');
        if (!$swap->successful()) {
            return $this->failWith('the swap failed: HTTP ' . $swap->status() . ' ' . substr($swap->body(), 0, 300) . "; backup at $backup");
        }
        $now = $this->count('?s ?p ?o');
        if ($now !== $triples) {
            return $this->failWith("the default graph holds $now triples after the swap, expected $triples; backup at $backup");
        }

        $this->writeLast(['checksum' => $checksum, 'triples' => $triples, 'built_at' => date('c'), 'counts' => $counts, 'ids' => $ids]);
        \AhgRic\Support\Tombstones::record($this->dataset, $gone['withdrawn'], $ids);
        $this->logOutcome('replaced' . ($gone['withdrawn'] ? ', ' . count($gone['withdrawn']) . ' withdrawn or deleted' : ''), $triples, $checksum, $started, $backup);
        return self::SUCCESS;
    }

    private function writeLast(array $build): void
    {
        file_put_contents($this->stateDir . '/last.json', json_encode($build, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Entities the last build held and this one does not, split by what the API answers for them now: 404 means
     * withdrawn or deleted; anything else means the lists left out an entity that is still there. A last build
     * recorded before 29 Nov 2026 holds no ids, so nothing is explained and the size check applies as before.
     *
     * @return array{withdrawn: string[], still answering: string[]} "type/key" each
     */
    private function withdrawn(?array $last, array $ids): array
    {
        $out = ['withdrawn' => [], 'still answering' => []];
        $api = app(LinkedDataApiController::class);
        foreach ($last['ids'] ?? [] as $type => $keys) {
            if (!isset(self::TYPES[$type])) {
                continue;
            }
            [, $show, $key] = self::TYPES[$type];
            foreach (array_diff($keys, $ids[$type] ?? []) as $k) {
                $status = $api->$show($key === 'id' ? (int) $k : (string) $k)->getStatusCode();
                $out[$status === 404 ? 'withdrawn' : 'still answering'][] = "$type/$k";
            }
        }
        return $out;
    }

    /** Every entity of the last build is withdrawn or deleted: back up the graph and clear it. */
    private function clearWithdrawn(array $withdrawn, array $ids, array $counts, float $started): int
    {
        $backup = $this->stateDir . '/backup-' . date('Ymd-His') . '.nt';
        $dump = Http::withBasicAuth(...$this->auth)->timeout(300)->withHeaders(['Accept' => 'application/n-triples'])
            ->get($this->fuseki . '/' . $this->dataset . '/data?default');
        if (!$dump->successful()) {
            return $this->failWith('backing up the default graph failed: HTTP ' . $dump->status());
        }
        file_put_contents($backup, $dump->body());
        $this->pruneBackups(7);
        $clear = $this->update('CLEAR DEFAULT');
        if (!$clear->successful()) {
            return $this->failWith('clearing the graph failed: HTTP ' . $clear->status() . "; backup at $backup");
        }
        $checksum = hash('sha256', '');
        $this->writeLast(['checksum' => $checksum, 'triples' => 0, 'built_at' => date('c'), 'counts' => $counts, 'ids' => $ids]);
        \AhgRic\Support\Tombstones::record($this->dataset, $withdrawn, $ids);
        $this->logOutcome('cleared, ' . count($withdrawn) . ' withdrawn or deleted', 0, $checksum, $started, $backup);
        return self::SUCCESS;
    }

    /** Walk every list endpoint and serialise each entity with the API's own show method. */
    private function collect(): array
    {
        $api = app(LinkedDataApiController::class);
        $context = null;
        $docs = [];
        $counts = [];
        $skipped = 0;
        $ids = [];
        foreach (self::TYPES as $type => [$list, $show, $key]) {
            $counts[$type] = 0;
            $ids[$type] = [];
            for ($page = 1; ; $page++) {
                $request = Request::create('/api/ric/v1/' . $type, 'GET', ['page' => $page, 'limit' => 200]);
                app()->instance('request', $request);
                $body = $api->$list($request)->getData(true);
                $items = $body['openric:items'] ?? [];
                foreach ($items as $item) {
                    $segment = basename(parse_url((string) ($item['@id'] ?? ''), PHP_URL_PATH) ?: '');
                    if ($segment === '') {
                        $skipped++;
                        continue;
                    }
                    $response = $api->$show($key === 'id' ? (int) $segment : $segment);
                    if ($response->getStatusCode() !== 200) {
                        $skipped++;
                        continue;
                    }
                    // The list already leaves hidden entities out; this drops
                    // nested references to them, as HideUnpublished does for the API.
                    $doc = \AhgRic\Support\Visibility::scrub($response->getData(true));
                    if ($doc === null) {
                        $skipped++;
                        continue;
                    }
                    $context ??= $doc['@context'] ?? null;
                    unset($doc['@context']);
                    $docs[] = $doc;
                    $counts[$type]++;
                    $ids[$type][] = $segment;
                }
                if (count($items) < 200) {
                    break;
                }
            }
        }
        return [$context, $docs, $counts, $skipped, $ids];
    }

    /** Every IRI-valued @id must use the API's scheme, not the old /entity/ or /default/ ones. */
    private function foreignIdentifiers(array $docs): array
    {
        $bad = [];
        array_walk_recursive($docs, function ($v, $k) use (&$bad) {
            if ($k === '@id' && is_string($v) && preg_match('#^https?://ric\.theahg\.co\.za/(entity|default)/#', $v)) {
                $bad[$v] = true;
            }
        });
        return array_keys($bad);
    }

    private function check(int $triples, ?array $last, array $gone): array
    {
        $problems = [];
        if ($triples === 0) {
            $problems[] = 'the staging graph is empty';
        }
        // A shrink is accepted when every entity that dropped out answers 404 (withdrawn or deleted).
        $explained = $gone['withdrawn'] && !$gone['still answering'];
        $tooSmall = $triples < ($last['triples'] ?? 0) * 0.5 && !$explained;
        $tooLarge = $last && $last['triples'] > 0 && $triples > $last['triples'] * 2;
        if (($tooSmall || $tooLarge) && !$this->option('force')) {
            $problems[] = "the staging graph has $triples triples against {$last['triples']} in the last build, outside the expected band"
                . ($tooSmall && $gone['still answering'] ? ' (' . count($gone['still answering']) . ' entities dropped out but still answer)' : '');
        }
        $vocabularies = [
            ['rico', 'https://www.ica.org/standards/RiC/ontology#', $this->ricoTerms(), 'RiC-O 1.1'],
            ['openricx', 'https://openric.org/ns/ext/v1#', $this->openricxTerms(), 'the published OpenRiC extension ontology'],
        ];
        foreach ($vocabularies as [$prefix, $ns, $known, $source]) {
            if (!$known) {
                continue;
            }
            $used = $this->select('SELECT DISTINCT ?t WHERE { GRAPH <' . self::STAGING . '> { { ?s ?t ?o } UNION { ?s a ?t } } FILTER(STRSTARTS(STR(?t), "' . $ns . '")) }');
            $unknown = array_values(array_diff(array_map(fn ($t) => substr($t, strlen($ns)), $used), $known));
            if ($unknown) {
                $problems[] = "terms in the $prefix: namespace that $source does not define: $prefix:" . implode(", $prefix:", array_slice($unknown, 0, 10));
            }
        }
        return $problems;
    }

    /** Local names of every term RiC-O 1.1 defines, from the copy the service ships. */
    private function ricoTerms(): array
    {
        $file = base_path('vendor/ahg/ric-model/resources/data/ric-o/RiC-O_1-1.rdf');
        if (!is_readable($file)) {
            $this->warn('RiC-O 1.1 file not found; skipping the term check');
            return [];
        }
        preg_match_all('#rdf:about="https://www\.ica\.org/standards/RiC/ontology\#([A-Za-z0-9_]+)"#', file_get_contents($file), $m);
        return array_values(array_unique($m[1]));
    }

    /** Local names of every term the published extension ontology defines. */
    private function openricxTerms(): array
    {
        try {
            $ttl = Http::timeout(30)->get('https://openric.org/ns/ext/v1.ttl')->throw()->body();
        } catch (\Throwable $e) {
            $this->warn('Extension ontology not reachable; skipping the openricx: term check');
            return [];
        }
        preg_match_all('/^openricx:([A-Za-z0-9_]+)\s+a\s/m', $ttl, $m);
        return array_values(array_unique($m[1]));
    }

    private function count(string $pattern): int
    {
        $rows = $this->select("SELECT (COUNT(*) AS ?n) WHERE { $pattern }");
        return (int) ($rows[0] ?? 0);
    }

    /** Run a SELECT with one variable and return its values. */
    private function select(string $query): array
    {
        $res = Http::withBasicAuth(...$this->auth)->timeout(120)->asForm()
            ->withHeaders(['Accept' => 'application/sparql-results+json'])
            ->post($this->fuseki . '/' . $this->dataset . '/sparql', ['query' => $query]);
        if (!$res->successful()) {
            throw new \RuntimeException('SPARQL query failed: HTTP ' . $res->status());
        }
        $var = $res->json('head.vars.0');
        return array_map(fn ($b) => $b[$var]['value'] ?? null, $res->json('results.bindings') ?? []);
    }

    private function update(string $update)
    {
        return Http::withBasicAuth(...$this->auth)->timeout(300)->asForm()
            ->post($this->fuseki . '/' . $this->dataset . '/update', ['update' => $update]);
    }

    private function lastBuild(): ?array
    {
        $file = $this->stateDir . '/last.json';
        return is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
    }

    private function pruneBackups(int $keep): void
    {
        $files = glob($this->stateDir . '/backup-*.nt') ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    /** A graph last checked longer ago than this is stale: the rebuild runs daily at 03:00 SAST. */
    public const STALE_AFTER_HOURS = 30;

    /**
     * How current the public graph is, for the service description (27 Nov 2026): when it was last built, when a run
     * last checked it (a "no change" run counts), and whether that check is too old. From 28 September to 27 November
     * 2026 the scheduler never ran and nothing showed it; this is the signal that would have.
     *
     * @return array{dataset: string, built_at: ?string, checked_at: ?string, triples: ?int, stale: bool}
     */
    public static function freshness(string $dataset): array
    {
        $dir = storage_path('app/openric-graph/' . $dataset);
        $read = fn (string $f) => is_file("$dir/$f") ? (json_decode((string) file_get_contents("$dir/$f"), true) ?: []) : [];
        [$last, $checked] = [$read('last.json'), $read('checked.json')];
        $at = $checked['checked_at'] ?? $last['built_at'] ?? null;

        return ['dataset' => $dataset, 'built_at' => $last['built_at'] ?? null, 'checked_at' => $at, 'triples' => $last['triples'] ?? null,
            'stale' => $at === null || strtotime($at) < time() - self::STALE_AFTER_HOURS * 3600];
    }

    private function logOutcome(string $outcome, int $triples, string $checksum, float $started, ?string $backup = null): void
    {
        file_put_contents($this->stateDir . '/checked.json', json_encode(['checked_at' => date('c'), 'outcome' => $outcome, 'triples' => $triples], JSON_PRETTY_PRINT));
        $line = sprintf('openric:rebuild-graph %s: %s, %d triples, sha256 %s, %.1fs%s',
            $this->dataset, $outcome, $triples, substr($checksum, 0, 12), microtime(true) - $started, $backup ? ", backup $backup" : '');
        Log::info($line);
        $this->info($line);
    }

    private function failWith(string $why): int
    {
        $line = "openric:rebuild-graph {$this->dataset}: FAILED - $why";
        Log::error($line);
        $this->error($line);
        $this->notify($why);
        return self::FAILURE;
    }

    /** Best effort: a bell notification in the Workbench, when its inbox is writable. */
    private function notify(string $why): void
    {
        $inbox = getenv('WORKBENCH_NOTIFICATIONS_INBOX') ?: '/var/spool/workbench/notifications';
        if (is_dir($inbox) && is_writable($inbox)) {
            @file_put_contents($inbox . '/openric-rebuild-graph-' . date('Ymd-His') . '.json', json_encode([
                'username' => 'johan', 'title' => 'OpenRiC graph rebuild failed',
                'message' => "Dataset {$this->dataset}: $why", 'eventType' => 'alert',
            ]));
        }
    }
}
