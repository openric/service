<?php

/**
 * RelationshipService - Service for Heratio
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



namespace AhgRic\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RelationshipService
{
    protected string $fusekiEndpoint;
    protected string $fusekiUsername;
    protected string $fusekiPassword;
    protected string $baseUri;
    protected string $instanceId;

    public function __construct()
    {
        $this->loadConfig();
    }

    protected function loadConfig(): void
    {
        $envEndpoint = config('ahg-ric.fuseki_endpoint');
        $envUser     = config('ahg-ric.fuseki.user');
        $envPass     = config('ahg-ric.fuseki.pass');
        $envBaseUri  = env('RIC_BASE_URI') ?: rtrim(config('app.url', ''), '/');
        $envInstance = env('RIC_INSTANCE_ID', 'openric');

        $setting = [];
        if (empty($envEndpoint) && Schema::hasTable('setting') && Schema::hasTable('setting_i18n')) {
            $setting = DB::table('setting')
                ->join('setting_i18n', 'setting.id', '=', 'setting_i18n.id')
                ->where('setting.scope', 'ric')
                ->where('setting_i18n.culture', 'en')
                ->pluck('setting_i18n.value', 'setting.name')
                ->toArray();
        }

        $endpoint = $envEndpoint ?: ($setting['fuseki_endpoint'] ?? 'http://localhost:3030/openric');
        $this->fusekiEndpoint = rtrim($endpoint, '/') . '/query';
        $this->fusekiUsername = $envUser  ?: ($setting['fuseki_username'] ?? '');
        $this->fusekiPassword = $envPass  ?: ($setting['fuseki_password'] ?? '');
        $this->baseUri        = $envBaseUri ?: ($setting['ric_base_uri'] ?? 'https://ric.theahg.co.za');
        $this->instanceId     = $envInstance ?: ($setting['ric_instance_id'] ?? 'openric');
    }

    /**
     * Get all related entities for a given entity ID.
     * Returns grouped by relationship type.
     */
    public function getRelatedEntities(int $entityId, ?string $relationType = null): array
    {
        // First try MySQL relation table
        $mysqlRelations = $this->getMysqlRelations($entityId, $relationType);

        // Then try Fuseki SPARQL
        $sparqlRelations = $this->getSparqlRelations($entityId, $relationType);

        // Merge, deduplicate by target ID
        return $this->mergeRelations($mysqlRelations, $sparqlRelations);
    }

    /**
     * Get a graph summary for an entity (nodes + edges).
     */
    public function getGraphSummary(int $entityId): array
    {
        $uri = $this->resolveEntityUri($entityId);
        if (!$uri) {
            return ['nodes' => [], 'edges' => [], 'total_nodes' => 0, 'total_edges' => 0];
        }

        return $this->getGraphSummaryByUri($uri, $this->resolveEntityName($entityId));
    }

    /**
     * Get a graph summary for an entity identified by its URI directly.
     *
     * OpenRiC entry point — no int-ID → URI translation required.
     * Widget and explorer consume this.
     *
     * maxNodes caps the returned subgraph (hard ceiling 500 to protect
     * the renderer on hub entities). Any (predicate, direction) bucket
     * whose neighbour count exceeds $collapseThreshold collapses into a
     * single synthetic GroupCollapse node (so a Person with 200 Records
     * renders as Person + 1 group — expand via /ric-api/expand-group).
     *
     * Response:
     *   nodes:    [{id, label, type, …}]
     *   edges:    [{source, target, label}]
     *   truncated:   bool        — any capping applied?
     *   reasons:     string[]    — subset of ['max_nodes','hub_collapsed']
     *   max_nodes:   int         — echoed cap
     *   threshold:   int         — echoed collapse threshold
     */
    public function getGraphSummaryByUri(
        string $uri,
        ?string $centerLabel = null,
        int $maxNodes = 50,
        ?int $collapseThreshold = null
    ): array {
        $maxNodes = max(1, min($maxNodes, 500));
        $collapseThreshold = $collapseThreshold
            ?? (int) config('ahg-ric.hub_collapse.threshold', 25);
        $collapseThreshold = max(1, $collapseThreshold);

        $cacheKey = 'ric-graph:summary:' . md5($uri . '|' . $maxNodes . '|' . $collapseThreshold);
        $ttl = (int) config('ahg-ric.graph_cache_seconds', 900);

        return Cache::remember($cacheKey, $ttl, function () use ($uri, $centerLabel, $maxNodes, $collapseThreshold) {
            // Step 1 — count relations per (predicate, direction) bucket.
            // Cheap single COUNT; we act on the shape before fetching details.
            $buckets = $this->relationBuckets($uri);

            // Step 2 — partition buckets: above threshold → synthetic group
            // node; below → fetch actual neighbours via a second targeted query.
            $smallPredsOut = [];
            $smallPredsIn  = [];
            $groups = [];
            foreach ($buckets as $b) {
                if ($b['count'] > $collapseThreshold) {
                    $groups[] = $b;
                } elseif ($b['direction'] === 'out') {
                    $smallPredsOut[] = $b['predicate'];
                } else {
                    $smallPredsIn[]  = $b['predicate'];
                }
            }

            $reasons = [];
            $nodes = [];
            $edges = [];
            $nodeIndex = [];

            // Centre node
            $nodeIndex[$uri] = true;
            $nodes[] = [
                'id'    => $uri,
                'label' => $centerLabel ?: $this->lookupLabel($uri) ?: $this->extractLabel($uri),
                'type'  => 'center',
            ];

            // Group-collapse nodes (one per hub bucket)
            foreach ($groups as $b) {
                $groupId = 'group:' . md5($uri . '|' . $b['predicate'] . '|' . $b['direction']);
                $nodeIndex[$groupId] = true;
                $nodes[] = [
                    'id'           => $groupId,
                    'label'        => $b['count'] . ' · ' . $this->extractLabel($b['predicate']),
                    'type'         => 'GroupCollapse',
                    'count'        => $b['count'],
                    'center_uri'   => $uri,
                    'predicate'    => $b['predicate'],
                    'predicate_label' => $this->extractLabel($b['predicate']),
                    'direction'    => $b['direction'],
                ];
                $edges[] = [
                    'source' => $b['direction'] === 'out' ? $uri : $groupId,
                    'target' => $b['direction'] === 'out' ? $groupId : $uri,
                    'label'  => $this->extractLabel($b['predicate']) . ' (' . $b['count'] . ')',
                    'group'  => true,
                ];
            }
            if ($groups) {
                $reasons[] = 'hub_collapsed';
            }

            // Small-bucket details (only query if there's anything to fetch)
            if ($smallPredsOut || $smallPredsIn) {
                foreach ($this->fetchDetails($uri, $smallPredsOut, $smallPredsIn) as $row) {
                    if (count($nodes) >= $maxNodes) {
                        $reasons[] = 'max_nodes';
                        break;
                    }
                    $sUri = $row['s']['value'];
                    $oUri = $row['o']['value'];
                    $pred = $row['p']['value'];

                    if (!isset($nodeIndex[$sUri])) {
                        $nodeIndex[$sUri] = true;
                        $nodes[] = [
                            'id'    => $sUri,
                            'label' => $row['sLabel']['value'] ?? $this->extractLabel($sUri),
                            'type'  => isset($row['sType']) ? $this->extractType($row['sType']['value']) : 'Unknown',
                        ];
                    }
                    if (!isset($nodeIndex[$oUri])) {
                        if (count($nodes) >= $maxNodes) {
                            $reasons[] = 'max_nodes';
                            break;
                        }
                        $nodeIndex[$oUri] = true;
                        $nodes[] = [
                            'id'    => $oUri,
                            'label' => $row['oLabel']['value'] ?? $this->extractLabel($oUri),
                            'type'  => isset($row['oType']) ? $this->extractType($row['oType']['value']) : 'Unknown',
                        ];
                    }

                    $edges[] = [
                        'source' => $sUri,
                        'target' => $oUri,
                        'label'  => $this->extractLabel($pred),
                    ];
                }
            }

            $reasons = array_values(array_unique($reasons));

            return [
                'nodes'       => $nodes,
                'edges'       => $edges,
                'total_nodes' => count($nodes),
                'total_edges' => count($edges),
                'truncated'   => !empty($reasons),
                'reasons'     => $reasons,
                'max_nodes'   => $maxNodes,
                'threshold'   => $collapseThreshold,
            ];
        });
    }

    /**
     * Relation-bucket count per (predicate, direction) for a given center URI.
     */
    protected function relationBuckets(string $uri): array
    {
        $query = <<<SPARQL
SELECT ?p (COUNT(?n) AS ?c) ?d WHERE {
  {
    <{$uri}> ?p ?n .
    BIND("out" AS ?d)
    FILTER(isURI(?n) && ?p != <http://www.w3.org/1999/02/22-rdf-syntax-ns#type>)
  }
  UNION
  {
    ?n ?p <{$uri}> .
    BIND("in" AS ?d)
    FILTER(isURI(?n) && ?p != <http://www.w3.org/1999/02/22-rdf-syntax-ns#type>)
  }
}
GROUP BY ?p ?d
ORDER BY DESC(?c)
SPARQL;

        $result = $this->executeSparql($query);
        $buckets = [];
        if ($result && isset($result['results']['bindings'])) {
            foreach ($result['results']['bindings'] as $row) {
                $buckets[] = [
                    'predicate' => $row['p']['value'],
                    'direction' => $row['d']['value'],
                    'count'     => (int) $row['c']['value'],
                ];
            }
        }
        return $buckets;
    }

    /**
     * Fetch actual neighbour rows for predicates below the collapse threshold.
     * Returns SPARQL bindings shape so callers can re-use the existing indexer.
     */
    protected function fetchDetails(string $uri, array $outPreds, array $inPreds): array
    {
        if (!$outPreds && !$inPreds) {
            return [];
        }

        $parts = [];
        if ($outPreds) {
            $values = implode(' ', array_map(fn ($p) => "<{$p}>", $outPreds));
            $parts[] = <<<SPARQL
  {
    VALUES ?p { {$values} }
    <{$uri}> ?p ?o .
    BIND(<{$uri}> AS ?s)
    FILTER(isURI(?o))
    OPTIONAL { ?o rico:title ?oLabel }
    OPTIONAL { ?o a ?oType . FILTER(STRSTARTS(STR(?oType), "https://www.ica.org/standards/RiC/ontology#")) }
  }
SPARQL;
        }
        if ($inPreds) {
            $values = implode(' ', array_map(fn ($p) => "<{$p}>", $inPreds));
            $parts[] = <<<SPARQL
  {
    VALUES ?p { {$values} }
    ?s ?p <{$uri}> .
    BIND(<{$uri}> AS ?o)
    FILTER(isURI(?s))
    OPTIONAL { ?s rico:title ?sLabel }
    OPTIONAL { ?s a ?sType . FILTER(STRSTARTS(STR(?sType), "https://www.ica.org/standards/RiC/ontology#")) }
  }
SPARQL;
        }

        $union = implode(" UNION\n", $parts);
        $query = "PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>\nSELECT ?s ?p ?o ?sLabel ?oLabel ?sType ?oType WHERE {\n{$union}\n}";

        $result = $this->executeSparql($query);
        return $result['results']['bindings'] ?? [];
    }

    /**
     * Look up a human label for a URI (rico:title, skos:prefLabel, rdfs:label,
     * rico:textualValue). Null when the store has none.
     */
    protected function lookupLabel(string $uri): ?string
    {
        $query = <<<SPARQL
PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>
PREFIX skos: <http://www.w3.org/2004/02/skos/core#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SELECT ?l WHERE {
  {
    <{$uri}> rico:title ?l .
  } UNION {
    <{$uri}> skos:prefLabel ?l .
  } UNION {
    <{$uri}> rdfs:label ?l .
  } UNION {
    <{$uri}> rico:textualValue ?l .
  }
} LIMIT 1
SPARQL;
        $result = $this->executeSparql($query);
        $row = $result['results']['bindings'][0] ?? null;
        return $row['l']['value'] ?? null;
    }

    /**
     * Get timeline context for an entity — dates and events.
     */
    public function getTimelineContext(int $entityId): array
    {
        $events = [];

        // Get events from AtoM event table
        $rows = DB::table('event')
            ->join('event_i18n', 'event.id', '=', 'event_i18n.id')
            ->leftJoin('actor_i18n', function ($j) {
                $j->on('event.actor_id', '=', 'actor_i18n.id')
                    ->whereRaw('actor_i18n.culture = (SELECT a.source_culture FROM actor a WHERE a.id = event.actor_id)');
            })
            ->where(function ($q) use ($entityId) {
                $q->where('event.object_id', $entityId)
                  ->orWhere('event.actor_id', $entityId);
            })
            ->where('event_i18n.culture', 'en')
            ->where(function ($q) {
                $q->whereNull('actor_i18n.culture')
                  ->orWhere('actor_i18n.culture', 'en');
            })
            ->select(
                'event.id',
                'event.start_date',
                'event.end_date',
                'event.type_id',
                'event_i18n.date as date_display',
                'event_i18n.name as event_name',
                'event_i18n.description as event_description',
                'actor_i18n.authorized_form_of_name as actor_name'
            )
            ->orderBy('event.start_date')
            ->get();

        foreach ($rows as $row) {
            $events[] = [
                'id' => $row->id,
                'start_date' => $row->start_date,
                'end_date' => $row->end_date,
                'date_display' => $row->date_display,
                'name' => $row->event_name,
                'description' => $row->event_description,
                'actor' => $row->actor_name,
                'type_id' => $row->type_id,
            ];
        }

        return $events;
    }

    /**
     * Explain why two entities are related.
     */
    public function explainRelationship(int $sourceId, int $targetId): array
    {
        $explanations = [];

        // Check MySQL relation table
        $relations = DB::table('relation')
            ->leftJoin('term_i18n', function ($join) {
                $join->on('relation.type_id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', 'en');
            })
            ->where(function ($q) use ($sourceId, $targetId) {
                $q->where(function ($inner) use ($sourceId, $targetId) {
                    $inner->where('relation.subject_id', $sourceId)
                          ->where('relation.object_id', $targetId);
                })->orWhere(function ($inner) use ($sourceId, $targetId) {
                    $inner->where('relation.subject_id', $targetId)
                          ->where('relation.object_id', $sourceId);
                });
            })
            ->select('relation.*', 'term_i18n.name as relation_type_name')
            ->get();

        foreach ($relations as $rel) {
            $explanations[] = [
                'source' => 'relation_table',
                'type' => $rel->relation_type_name ?? 'Related',
                'direction' => $rel->subject_id == $sourceId ? 'forward' : 'reverse',
            ];
        }

        // Check event table (shared creator/subject)
        $sharedEvents = DB::table('event as e1')
            ->join('event as e2', 'e1.actor_id', '=', 'e2.actor_id')
            ->where('e1.object_id', $sourceId)
            ->where('e2.object_id', $targetId)
            ->where('e1.id', '!=', DB::raw('e2.id'))
            ->count();

        if ($sharedEvents > 0) {
            $explanations[] = [
                'source' => 'shared_creator',
                'type' => 'Shared creator/agent',
                'count' => $sharedEvents,
            ];
        }

        return $explanations;
    }

    // ── Internal helpers ──

    protected function getMysqlRelations(int $entityId, ?string $relationType = null): array
    {
        $query = DB::table('relation')
            ->leftJoin('term_i18n', function ($join) {
                $join->on('relation.type_id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', 'en');
            })
            ->where(function ($q) use ($entityId) {
                $q->where('relation.subject_id', $entityId)
                  ->orWhere('relation.object_id', $entityId);
            })
            ->select('relation.*', 'term_i18n.name as relation_type_name');

        if ($relationType) {
            $query->where('term_i18n.name', $relationType);
        }

        $results = [];
        foreach ($query->limit(50)->get() as $row) {
            $targetId = $row->subject_id == $entityId ? $row->object_id : $row->subject_id;
            $results[] = [
                'source' => 'mysql',
                'target_id' => $targetId,
                'type' => $row->relation_type_name ?? 'Related',
                'direction' => $row->subject_id == $entityId ? 'outgoing' : 'incoming',
            ];
        }

        return $results;
    }

    protected function getSparqlRelations(int $entityId, ?string $relationType = null): array
    {
        $uri = $this->resolveEntityUri($entityId);
        if (!$uri) {
            return [];
        }

        $typeFilter = '';
        if ($relationType) {
            $typeFilter = "FILTER(CONTAINS(STR(?p), \"{$relationType}\"))";
        }

        $query = <<<SPARQL
PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>
SELECT ?target ?label ?type ?predicate ?direction WHERE {
  {
    <{$uri}> ?predicate ?target .
    BIND("outgoing" AS ?direction)
    FILTER(isURI(?target) && ?predicate != <http://www.w3.org/1999/02/22-rdf-syntax-ns#type>)
    {$typeFilter}
    OPTIONAL { ?target rico:title ?label }
    OPTIONAL { ?target a ?type . FILTER(STRSTARTS(STR(?type), "https://www.ica.org/standards/RiC/ontology#")) }
  }
  UNION
  {
    ?target ?predicate <{$uri}> .
    BIND("incoming" AS ?direction)
    FILTER(isURI(?target) && ?predicate != <http://www.w3.org/1999/02/22-rdf-syntax-ns#type>)
    {$typeFilter}
    OPTIONAL { ?target rico:title ?label }
    OPTIONAL { ?target a ?type . FILTER(STRSTARTS(STR(?type), "https://www.ica.org/standards/RiC/ontology#")) }
  }
} LIMIT 50
SPARQL;

        $result = $this->executeSparql($query);
        $relations = [];

        if ($result && isset($result['results']['bindings'])) {
            foreach ($result['results']['bindings'] as $row) {
                $relations[] = [
                    'source' => 'sparql',
                    'target_uri' => $row['target']['value'],
                    'label' => $row['label']['value'] ?? $this->extractLabel($row['target']['value']),
                    'type' => isset($row['type']) ? $this->extractType($row['type']['value']) : 'Unknown',
                    'predicate' => $this->extractLabel($row['predicate']['value']),
                    'direction' => $row['direction']['value'],
                ];
            }
        }

        return $relations;
    }

    protected function mergeRelations(array $mysql, array $sparql): array
    {
        $grouped = [];

        foreach ($mysql as $rel) {
            $key = $rel['type'] ?? 'Related';
            $grouped[$key][] = $rel;
        }

        foreach ($sparql as $rel) {
            $key = $rel['predicate'] ?? $rel['type'] ?? 'Related';
            $grouped[$key][] = $rel;
        }

        return $grouped;
    }

    /**
     * Expand the neighbourhood of a node already in the graph — used by the
     * explorer to lazy-load more nodes on click. Same shape as getGraphSummaryByUri.
     */
    public function expandNode(string $uri, int $maxNodes = 25): array
    {
        return $this->getGraphSummaryByUri($uri, null, $maxNodes);
    }

    /**
     * Paginated expansion of a single (center, predicate, direction) bucket.
     * Called when a user clicks a GroupCollapse node in the graph.
     *
     * @return array{
     *   center_uri: string,
     *   predicate: string,
     *   direction: string,
     *   page: int,
     *   per_page: int,
     *   total: int,
     *   has_more: bool,
     *   nodes: array<int, array{id:string,label:string,type:string}>,
     *   edges: array<int, array{source:string,target:string,label:string}>
     * }
     */
    public function expandGroup(
        string $centerUri,
        string $predicateUri,
        string $direction,
        int $page = 1,
        int $perPage = 50
    ): array {
        $direction = $direction === 'in' ? 'in' : 'out';
        $page      = max(1, $page);
        $perPage   = max(1, min($perPage, 200));

        $cacheKey = 'ric-graph:group:' . md5(implode('|', [$centerUri, $predicateUri, $direction, $page, $perPage]));
        $ttl = (int) config('ahg-ric.graph_cache_seconds', 900);

        return Cache::remember($cacheKey, $ttl, function () use ($centerUri, $predicateUri, $direction, $page, $perPage) {
            // Total count for pagination.
            $countQ = $direction === 'out'
                ? "SELECT (COUNT(?n) AS ?c) WHERE { <{$centerUri}> <{$predicateUri}> ?n FILTER(isURI(?n)) }"
                : "SELECT (COUNT(?n) AS ?c) WHERE { ?n <{$predicateUri}> <{$centerUri}> FILTER(isURI(?n)) }";
            $countRes = $this->executeSparql($countQ);
            $total = (int) ($countRes['results']['bindings'][0]['c']['value'] ?? 0);

            $offset = ($page - 1) * $perPage;
            $pageQ = $direction === 'out'
                ? "PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>
SELECT ?n ?nLabel ?nType WHERE {
  <{$centerUri}> <{$predicateUri}> ?n
  FILTER(isURI(?n))
  OPTIONAL { ?n rico:title ?nLabel }
  OPTIONAL { ?n a ?nType . FILTER(STRSTARTS(STR(?nType), \"https://www.ica.org/standards/RiC/ontology#\")) }
} ORDER BY ?n LIMIT {$perPage} OFFSET {$offset}"
                : "PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>
SELECT ?n ?nLabel ?nType WHERE {
  ?n <{$predicateUri}> <{$centerUri}>
  FILTER(isURI(?n))
  OPTIONAL { ?n rico:title ?nLabel }
  OPTIONAL { ?n a ?nType . FILTER(STRSTARTS(STR(?nType), \"https://www.ica.org/standards/RiC/ontology#\")) }
} ORDER BY ?n LIMIT {$perPage} OFFSET {$offset}";

            $result = $this->executeSparql($pageQ);
            $nodes = [];
            $edges = [];
            if ($result && isset($result['results']['bindings'])) {
                foreach ($result['results']['bindings'] as $row) {
                    $nUri = $row['n']['value'];
                    $nodes[] = [
                        'id'    => $nUri,
                        'label' => $row['nLabel']['value'] ?? $this->extractLabel($nUri),
                        'type'  => isset($row['nType']) ? $this->extractType($row['nType']['value']) : 'Unknown',
                    ];
                    $edges[] = $direction === 'out'
                        ? ['source' => $centerUri, 'target' => $nUri, 'label' => $this->extractLabel($predicateUri)]
                        : ['source' => $nUri, 'target' => $centerUri, 'label' => $this->extractLabel($predicateUri)];
                }
            }

            return [
                'center_uri' => $centerUri,
                'predicate'  => $predicateUri,
                'direction'  => $direction,
                'page'       => $page,
                'per_page'   => $perPage,
                'total'      => $total,
                'has_more'   => ($page * $perPage) < $total,
                'nodes'      => $nodes,
                'edges'      => $edges,
            ];
        });
    }

    /**
     * Label-search across all URI-typed entities in the user-holdings dataset.
     *
     * Matches rico:title, skos:prefLabel, or rico:textualValue (Agent/Place
     * name entities). Returns [{uri, label, type}], type stripped to local name.
     */
    public function searchByLabel(string $query, int $limit = 15): array
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        // SPARQL needs the filter term escaped for inclusion in a string literal.
        $esc = str_replace(['\\', '"'], ['\\\\', '\"'], mb_strtolower($q));
        $limit = max(1, min($limit, 50));

        $sparql = <<<SPARQL
PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>
PREFIX skos: <http://www.w3.org/2004/02/skos/core#>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SELECT DISTINCT ?uri ?label ?type WHERE {
  ?uri a ?type .
  FILTER(STRSTARTS(STR(?type), "https://www.ica.org/standards/RiC/ontology#")
     || STRSTARTS(STR(?type), "http://www.w3.org/2004/02/skos/core#"))
  {
    ?uri rico:title ?label .
  } UNION {
    ?uri skos:prefLabel ?label .
  } UNION {
    ?uri rico:textualValue ?label .
  } UNION {
    ?uri rdfs:label ?label .
  }
  FILTER(CONTAINS(LCASE(STR(?label)), "{$esc}"))
} LIMIT {$limit}
SPARQL;

        $result = $this->executeSparql($sparql);
        $out = [];
        if ($result && isset($result['results']['bindings'])) {
            foreach ($result['results']['bindings'] as $row) {
                $out[] = [
                    'uri'   => $row['uri']['value'],
                    'label' => $row['label']['value'],
                    'type'  => $this->extractType($row['type']['value']),
                ];
            }
        }
        return $out;
    }

    protected function resolveEntityUri(int $entityId): ?string
    {
        // Check ric_sync_status for a stored RiC URI (column is ric_uri,
        // not fuseki_uri — the earlier name was wrong).
        if (Schema::hasTable('ric_sync_status')) {
            $row = DB::table('ric_sync_status')
                ->where('entity_id', $entityId)
                ->first();
            if ($row && !empty($row->ric_uri)) {
                return $row->ric_uri;
            }
        }

        // Build URI from convention — legacy Heratio form. OpenRiC callers
        // should use getGraphSummaryByUri() with the actual URI instead.
        return $this->baseUri . '/' . $this->instanceId . '/entity/' . $entityId;
    }

    protected function resolveEntityName(int $entityId): string
    {
        // Try IO title
        $title = DB::table('information_object_i18n')
            ->where('id', $entityId)
            ->where('culture', 'en')
            ->value('title');
        if ($title) return $title;

        // Try actor name
        $name = DB::table('actor_i18n')
            ->where('id', $entityId)
            ->where('culture', 'en')
            ->value('authorized_form_of_name');
        if ($name) return $name;

        // Try term name
        $name = DB::table('term_i18n')
            ->where('id', $entityId)
            ->where('culture', 'en')
            ->value('name');
        if ($name) return $name;

        return "Entity #{$entityId}";
    }

    protected function executeSparql(string $query): ?array
    {
        $ch = curl_init();
        $opts = [
            CURLOPT_URL            => $this->fusekiEndpoint,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $query,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/sparql-query',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 3,
        ];
        if ($this->fusekiPassword) {
            $opts[CURLOPT_USERPWD] = "{$this->fusekiUsername}:{$this->fusekiPassword}";
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return null;
        }

        return json_decode($response, true);
    }

    protected function extractLabel(string $uri): string
    {
        $parts = explode('/', $uri);
        $last = end($parts);
        if (str_contains($last, '#')) {
            $last = substr($last, strrpos($last, '#') + 1);
        }
        // camelCase to words
        return preg_replace('/([a-z])([A-Z])/', '$1 $2', $last);
    }

    protected function extractType(string $uri): string
    {
        $label = $this->extractLabel($uri);
        return str_replace('https://www.ica.org/standards/RiC/ontology#', '', $label);
    }
}
