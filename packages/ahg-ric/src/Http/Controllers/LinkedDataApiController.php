<?php

/**
 * LinkedDataApiController - RIC-O Linked Data REST API endpoints
 *
 * Copyright (C) 2026 Johan Pieterse
 * Plain Sailing Information Systems
 *
 * This file is kept in the OpenRiC reference service (github.com/openric/service).
 * It came from Heratio, whose licence and notices it keeps.
 */

namespace AhgRic\Http\Controllers;

use App\Http\Controllers\Controller;
use AhgRic\Services\RicSerializationService;
use AhgRic\Services\ShaclValidationService;
use AhgRic\Services\RicEntityService;
use AhgRic\Support\ProblemDetails;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * REST API Controller for RIC-O Linked Data publication.
 * 
 * Provides Linked Data endpoints for:
 * - Agents (ISAAR)
 * - Functions (ISDF)
 * - Records (ISAD)
 * - Repositories (ISDIAH)
 * - SPARQL queries
 */
class LinkedDataApiController extends Controller
{
    /**
     * @context for the agent, record, function and repository lists. They used
     * the RiC-O ontology URL, which is not a JSON-LD context, so no term in them
     * expanded. "ric" is bound to the openric: namespace because clients read the
     * ric:items / ric:total keys these lists have always used.
     */
    private const LIST_CONTEXT = [
        'rico' => 'https://www.ica.org/standards/RiC/ontology#',
        'openric' => 'https://openric.org/ns/v1#',
        'openricx' => 'https://openric.org/ns/ext/v1#',
        'ric' => 'https://openric.org/ns/v1#',
    ];

    /**
     * Core Discovery §3.3 list envelope (profile 0.4.0): openric:total, page,
     * limit and items, with next/prev links. The ric:* keys are the deprecated
     * aliases these four lists used before; clients that read them keep working.
     */
    private function listEnvelope(Request $request, string $type, array $items, int $total, int $page, int $limit, bool $ricAliases = true): JsonResponse
    {
        $link = fn (int $p) => $request->fullUrlWithQuery(['page' => $p, 'limit' => $limit]);
        $body = [
            '@context' => $ricAliases ? self::LIST_CONTEXT : array_diff_key(self::LIST_CONTEXT, ['ric' => 1]),
            '@type' => $type,
            'openric:total' => $total,
            'openric:page' => $page,
            'openric:limit' => $limit,
            'openric:next' => $page * $limit < $total ? $link($page + 1) : null,
            'openric:prev' => $page > 1 ? $link($page - 1) : null,
            'openric:items' => $items,
        ];
        if ($ricAliases) {
            $body += ['ric:total' => $total, 'ric:page' => $page, 'ric:limit' => $limit, 'ric:items' => $items];
        }
        return response()->json($body);
    }

    /**
     * Core Discovery §2.1: a key is a slug or a numeric id. The slug wins, so a
     * slug that happens to be all digits still resolves to its own entity.
     */
    private function findByKey(string $table, string $key): ?object
    {
        $row = \DB::table($table)
            ->join('slug', "{$table}.id", '=', 'slug.object_id')
            ->where('slug.slug', $key)
            ->select("{$table}.*")
            ->first();
        if (!$row && ctype_digit($key)) {
            $row = \DB::table($table)->where('id', (int) $key)->first();
        }
        return $row;
    }

    private RicSerializationService $serializer;
    private ShaclValidationService $validator;
    private RicEntityService $entities;

    public function __construct()
    {
        $this->serializer = new RicSerializationService();
        $this->validator = new ShaclValidationService();
        $this->entities = new RicEntityService();
    }

    /**
     * GET /api/ric/v1/agents
     * List all agents (persons, corporate bodies, families)
     */
    public function listAgents(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = max(1, min((int) $request->get('limit', 50), 200));
        $type = $request->get('type'); // person, corporate body, family

        // Culture filter — accept ?culture=fr|nl|de|etc.; fall back to app locale.
        $culture = $this->resolveCulture($request);
        $query = \AhgRic\Support\Visibility::hide(\DB::table('actor as a'), 'a.id')
            ->leftJoin('actor_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->leftJoin('term as at', 'a.entity_type_id', '=', 'at.id')
            ->leftJoin('term_i18n as at_i18n', function ($j) use ($culture) {
                $j->on('at.id', '=', 'at_i18n.id')->where('at_i18n.culture', '=', $culture);
            })
            ->leftJoin('slug', 'a.id', '=', 'slug.object_id')
            ->select([
                'a.id',
                'slug.slug',
                'a.entity_type_id',
                'i18n.authorized_form_of_name as name',
                'at_i18n.name as type',
            ])
            ->whereNotNull('slug.slug')
            ->where('slug.slug', '!=', '');

        if ($type) {
            $query->where('at_i18n.name', $type);
        }

        $total = $query->count();
        $agents = $query
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $items = array_map(fn($a) => [
            '@id' => \AhgRic\Support\Iri::to('/actor/' . $a->slug),
            '@type' => 'rico:' . ($a->type ?? 'Agent'),
            'rico:name' => $a->name,
        ], $agents->toArray());

        return $this->listEnvelope($request, 'openricx:AgentList', $items, $total, $page, $limit);
    }

    /**
     * GET /api/ric/v1/agents/{slug}
     * Get single agent as RIC-O JSON-LD
     */
    public function showAgent(string $slug): JsonResponse
    {
        $actor = $this->findByKey('actor', $slug);

        if (!$actor || \AhgRic\Support\Visibility::isHidden($actor->id)) {
            return ProblemDetails::notFound('Agent not found');
        }

        $ric = $this->serializer->serializeAgent($actor->id);
        $ric = $this->serializer->addIscapCompliance($ric, $actor->id, 'actor');

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
            'Vary' => 'Accept',
        ]);
    }

    /**
     * GET /api/ric/v1/records
     * List all records (information objects)
     */
    public function listRecords(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = max(1, min((int) $request->get('limit', 50), 200));
        $level = $request->get('level'); // fonds, series, file, item
        $culture = $this->resolveCulture($request);

        // Filter every _i18n join by culture — without this, one IO row with
        // three translations appears three times (a regression seen in v0.2.x).
        $query = \AhgRic\Support\Visibility::hide(\DB::table('information_object as io'), 'io.id')
            ->leftJoin('information_object_i18n as i18n', function ($j) use ($culture) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->leftJoin('term as level', 'io.level_of_description_id', '=', 'level.id')
            ->leftJoin('term_i18n as level_i18n', function ($j) use ($culture) {
                $j->on('level.id', '=', 'level_i18n.id')->where('level_i18n.culture', '=', $culture);
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->select([
                'io.id',
                'slug.slug',
                'io.identifier',
                'i18n.title',
                'level_i18n.name as level',
            ]);

        if ($level) {
            $query->where('level_i18n.name', $level);
        }

        // Count distinct information_object ids (not the joined-row count).
        $total = (clone $query)->distinct()->count('io.id');
        $records = $query
            ->orderBy('io.id')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $items = array_map(fn($r) => [
            '@id' => \AhgRic\Support\Iri::to('/informationobject/' . $r->slug),
            '@type' => 'rico:' . ($r->level === 'item' ? 'Record' : 'RecordSet'),
            'rico:identifier' => $r->identifier,
            'rico:title' => $r->title,
        ], $records->toArray());

        return $this->listEnvelope($request, 'openricx:RecordList', $items, $total, $page, $limit);
    }

    /**
     * GET /api/ric/v1/records/{slug}
     * Get single record as RIC-O JSON-LD
     */
    public function showRecord(string $slug): JsonResponse
    {
        $io = $this->findByKey('information_object', $slug);

        if (!$io || \AhgRic\Support\Visibility::isHidden($io->id)) {
            return ProblemDetails::notFound('Record not found');
        }

        $ric = $this->serializer->serializeRecord($io->id);
        $ric = $this->serializer->addIscapCompliance($ric, $io->id, 'information_object');

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/records/{slug}/export
     * Export entire record set as JSON-LD graph
     */
    public function exportRecordSet(string $slug, Request $request = null): \Symfony\Component\HttpFoundation\Response
    {
        $request = $request ?: request();
        $io = \DB::table('information_object')
            ->join('slug', 'information_object.id', '=', 'slug.object_id')
            ->where('slug.slug', $slug)
            ->select('information_object.*')
            ->first();

        if (!$io || \AhgRic\Support\Visibility::isHidden($io->id)) {
            return ProblemDetails::notFound('Record not found');
        }

        // pretty=true returns a JSON string; we need the array so Turtle + RDF/XML
        // converters (and default JSON-LD response) can all consume the same shape.
        // Turtle and RDF/XML bypass the JSON scrub in HideUnpublished, so scrub here.
        $graph = \AhgRic\Support\Visibility::scrub($this->serializer->exportRecordSet($io->id)) ?? [];

        // Content negotiation — ?format= takes precedence over Accept.
        $format = strtolower((string) $request->query('format', ''));
        if (!$format) {
            $accept = strtolower((string) $request->header('Accept', ''));
            if (str_contains($accept, 'text/turtle'))       $format = 'ttl';
            elseif (str_contains($accept, 'application/rdf+xml')) $format = 'rdf';
            else                                            $format = 'jsonld';
        }

        switch ($format) {
            case 'ttl':
            case 'turtle':
                $body = \AhgRic\Support\JsonLdConverter::toTurtle($graph);
                return response($body, 200, [
                    'Content-Type' => 'text/turtle; charset=utf-8',
                    'Content-Disposition' => 'attachment; filename="' . $slug . '-ric.ttl"',
                ]);
            case 'rdf':
            case 'rdfxml':
            case 'rdf+xml':
                $body = \AhgRic\Support\JsonLdConverter::toRdfXml($graph);
                return response($body, 200, [
                    'Content-Type' => 'application/rdf+xml; charset=utf-8',
                    'Content-Disposition' => 'attachment; filename="' . $slug . '-ric.rdf"',
                ]);
            default:
                return response()->json($graph, 200, [
                    'Content-Type' => 'application/ld+json',
                    'Content-Disposition' => 'attachment; filename="' . $slug . '-ric.jsonld"',
                ]);
        }
    }

    /**
     * GET /api/ric/v1/functions
     * List all functions
     */
    public function listFunctions(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = max(1, min((int) $request->get('limit', 50), 200));

        $query = \AhgRic\Support\Visibility::hide(\DB::table('function_object as f'), 'f.id')
            ->leftJoin('function_object_i18n as fi', function ($j) {
                $j->on('f.id', '=', 'fi.id')->on('fi.culture', '=', 'f.source_culture');
            })
            ->select(['f.id', 'fi.authorized_form_of_name as name', 'fi.description']);
        $total = (clone $query)->distinct()->count('f.id');
        $functions = $query
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $items = array_map(fn($f) => [
            '@id' => \AhgRic\Support\Iri::to('/function/' . $f->id),
            '@type' => 'openricx:Function',
            'rico:name' => $f->name,
        ], $functions->toArray());

        return $this->listEnvelope($request, 'openricx:FunctionList', $items, $total, $page, $limit);
    }

    /**
     * GET /api/ric/v1/functions/{id}
     * Get single function as RIC-O JSON-LD
     */
    public function showFunction(int $id): JsonResponse
    {
        $ric = \AhgRic\Support\Visibility::isHidden($id) ? ['error' => 'Function not found'] : $this->serializer->serializeFunction($id);

        if (isset($ric['error'])) {
            return ProblemDetails::notFound($ric['error']);
        }

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/repositories
     * List all repositories
     */
    public function listRepositories(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = max(1, min((int) $request->get('limit', 50), 200));

        $query = \AhgRic\Support\Visibility::hide(\DB::table('repository as r'), 'r.id')
            ->leftJoin('actor_i18n as i18n', function ($j) {
                $j->on('r.id', '=', 'i18n.id')
                    ->whereRaw('i18n.culture = (SELECT a.source_culture FROM actor a WHERE a.id = r.id)');
            })
            ->leftJoin('slug', 'r.id', '=', 'slug.object_id')
            ->select(['r.id', 'slug.slug', 'i18n.authorized_form_of_name as name']);
        $total = (clone $query)->distinct()->count('r.id');
        $repos = $query
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $items = array_map(fn($r) => [
            '@id' => \AhgRic\Support\Iri::to('/repository/' . $r->slug),
            '@type' => 'rico:CorporateBody',
            'rico:name' => $r->name,
        ], $repos->toArray());

        return $this->listEnvelope($request, 'openricx:RepositoryList', $items, $total, $page, $limit);
    }

    /**
     * GET /api/ric/v1/repositories/{slug}
     * Get single repository as RIC-O JSON-LD
     */
    public function showRepository(string $slug): JsonResponse
    {
        $repo = $this->findByKey('repository', $slug);

        if (!$repo || \AhgRic\Support\Visibility::isHidden($repo->id)) {
            return ProblemDetails::notFound('Repository not found');
        }

        $ric = $this->serializer->serializeRepository($repo->id);

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/places
     * List RiC-native Places (paginated).
     */
    public function listPlaces(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = min((int) $request->get('limit', 50), 200);
        $type = $request->get('type');
        $culture = app()->getLocale() ?: 'en';

        $query = \AhgRic\Support\Visibility::hide(\DB::table('ric_place as p'), 'p.id')
            ->leftJoin('ric_place_i18n as i18n', function ($j) use ($culture) {
                $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->select(['p.id', 'p.type_id', 'p.latitude', 'p.longitude', 'i18n.name']);

        if ($type) {
            $query->where('p.type_id', $type);
        }

        $total = $query->count();
        $places = $query
            ->orderBy('i18n.name')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $items = array_map(fn($p) => [
            '@id' => \AhgRic\Support\Iri::to('/place/' . $p->id),
            '@type' => 'rico:Place',
            'rico:name' => $p->name,
            'openric:localType' => $p->type_id,
        ], $places->toArray());

        return $this->listEnvelope($request, 'openricx:PlaceList', $items, $total, $page, $limit, false);
    }

    /**
     * GET /api/ric/v1/places/{id}
     * Get single RiC-native Place as RIC-O JSON-LD.
     */
    public function showPlace(int $id): JsonResponse
    {
        $ric = \AhgRic\Support\Visibility::isHidden($id) ? ['error' => 'Place not found'] : $this->serializer->serializePlace($id);

        if (isset($ric['error'])) {
            return ProblemDetails::notFound($ric['error']);
        }

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/rules
     * List RiC-native Rules (mandates, laws, policies) — paginated.
     */
    public function listRules(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = min((int) $request->get('limit', 50), 200);
        $type = $request->get('type');
        $culture = app()->getLocale() ?: 'en';

        $query = \AhgRic\Support\Visibility::hide(\DB::table('ric_rule as r'), 'r.id')
            ->leftJoin('ric_rule_i18n as i18n', function ($j) use ($culture) {
                $j->on('r.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->select([
                'r.id', 'r.type_id', 'r.jurisdiction',
                'r.start_date', 'r.end_date', 'i18n.title',
            ]);

        if ($type) {
            $query->where('r.type_id', $type);
        }

        $total = $query->count();
        $items = $query
            ->orderBy('r.id')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $rows = array_map(fn($r) => [
            '@id' => \AhgRic\Support\Iri::to('/rule/' . $r->id),
            '@type' => 'rico:Rule',
            'rico:title' => $r->title,
            'rico:hasOrHadRuleType' => $r->type_id,
            'openric:jurisdiction' => $r->jurisdiction,
        ], $items->toArray());

        return $this->listEnvelope($request, 'openricx:RuleList', $rows, $total, $page, $limit, false);
    }

    /**
     * GET /api/ric/v1/rules/{id}
     * Get single RiC-native Rule as RIC-O JSON-LD.
     */
    public function showRule(int $id): JsonResponse
    {
        $ric = \AhgRic\Support\Visibility::isHidden($id) ? ['error' => 'Rule not found'] : $this->serializer->serializeRule($id);

        if (isset($ric['error'])) {
            return ProblemDetails::notFound($ric['error']);
        }

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/activities
     * List RiC-native Activities (paginated). Emitted class is selected
     * per mapping spec §6.5 based on type_id.
     */
    public function listActivities(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = min((int) $request->get('limit', 50), 200);
        $type = $request->get('type');
        $culture = app()->getLocale() ?: 'en';

        $query = \AhgRic\Support\Visibility::hide(\DB::table('ric_activity as a'), 'a.id')
            ->leftJoin('ric_activity_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->select(['a.id', 'a.type_id', 'a.start_date', 'a.end_date', 'i18n.name']);

        if ($type) {
            $query->where('a.type_id', $type);
        }

        $total = $query->count();
        $items = $query
            ->orderBy('a.id')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        // RiC-O 1.1 has no Activity subclasses, so every stub is rico:Activity and
        // the kind goes in rico:hasActivityType, as on GET /activities/{id}.
        $rows = array_map(fn($a) => array_filter([
            '@id' => \AhgRic\Support\Iri::to('/activity/' . $a->id),
            '@type' => 'rico:Activity',
            'rico:hasActivityType' => ($iri = $this->serializer->activityTypeIri($a->type_id)) ? ['@id' => $iri] : null,
            'rico:name' => $a->name,
            'openric:localType' => $a->type_id,
        ], fn ($v) => $v !== null), $items->toArray());

        return $this->listEnvelope($request, 'openricx:ActivityList', $rows, $total, $page, $limit, false);
    }

    /**
     * GET /api/ric/v1/activities/{id}
     * Get single RiC-native Activity as RIC-O JSON-LD.
     */
    public function showActivity(int $id): JsonResponse
    {
        $ric = \AhgRic\Support\Visibility::isHidden($id) ? ['error' => 'Activity not found'] : $this->serializer->serializeActivity($id);

        if (isset($ric['error'])) {
            return ProblemDetails::notFound($ric['error']);
        }

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/instantiations
     * List RiC-native Instantiations (paginated).
     */
    public function listInstantiations(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = min((int) $request->get('limit', 50), 200);
        $carrier = $request->get('carrier');
        $mime = $request->get('mime');
        $culture = app()->getLocale() ?: 'en';

        $query = \AhgRic\Support\Visibility::hide(\DB::table('ric_instantiation as ri'), 'ri.id')
            ->leftJoin('ric_instantiation_i18n as i18n', function ($j) use ($culture) {
                $j->on('ri.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->select([
                'ri.id', 'ri.record_id', 'ri.carrier_type', 'ri.mime_type',
                'ri.extent_value', 'ri.extent_unit', 'i18n.title',
            ]);

        if ($carrier) {
            $query->where('ri.carrier_type', $carrier);
        }
        if ($mime) {
            $query->where('ri.mime_type', $mime);
        }

        $total = $query->count();
        $items = $query
            ->orderBy('ri.id')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $rows = array_map(fn($i) => [
            '@id' => \AhgRic\Support\Iri::to('/instantiation/' . $i->id),
            '@type' => 'rico:Instantiation',
            'rico:identifier' => $i->title,
            'openricx:hasMimeType' => $i->mime_type,
            'rico:hasCarrierType' => $i->carrier_type,
        ], $items->toArray());

        return $this->listEnvelope($request, 'openricx:InstantiationList', $rows, $total, $page, $limit, false);
    }

    /**
     * GET /api/ric/v1/instantiations/{id}
     * Get single RiC-native Instantiation as RIC-O JSON-LD.
     */
    public function showInstantiation(int $id): JsonResponse
    {
        $ric = \AhgRic\Support\Visibility::isHidden($id) ? ['error' => 'Instantiation not found'] : $this->serializer->serializeInstantiation($id);

        if (isset($ric['error'])) {
            return ProblemDetails::notFound($ric['error']);
        }

        return response()->json($ric, 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * GET /api/ric/v1/sparql
     * Execute SPARQL query against triplestore
     */
    public function sparql(Request $request): JsonResponse
    {
        $query = $request->get('query');
        
        if (!$query) {
            return ProblemDetails::badRequest('SPARQL query required', [
                'example' => 'SELECT ?s ?p ?o WHERE { ?s ?p ?o } LIMIT 10',
            ]);
        }

        // Sanitize and execute query
        $result = $this->executeSparql($query);

        return response()->json([
            '@context' => [
                'ric' => 'https://www.ica.org/standards/RiC/ontology#',
                'results' => 'http://www.w3.org/2005/sparql-results#',
            ],
            'sparql' => $query,
            'results' => $result,
        ]);
    }

    /**
     * Execute SPARQL query
     */
    private function executeSparql(string $query): array
    {
        $endpoint = config('ahg-ric.fuseki_endpoint', 'http://localhost:3030/openric');
        $url = $endpoint . '/sparql';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'query' => $query,
                'format' => 'json',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT => 30,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return ['error' => 'SPARQL query failed', 'http_code' => $httpCode];
        }

        $data = json_decode($response, true);

        return [
            'bindings' => $data['results']['bindings'] ?? [],
            'head' => $data['head']['vars'] ?? [],
        ];
    }

    /**
     * GET /api/ric/v1/graph
     * Returns an OpenRiC Subgraph rooted at the given entity URI, per
     * the OpenRiC Viewing API spec §4.7. Shape matches graph-primitives.md §3:
     *   { @context, @type: "openric:Subgraph", openric:root, openric:depth,
     *     openric:nodes, openric:edges }
     */
    public function graph(Request $request): JsonResponse
    {
        $uri = $request->get('uri');
        $depth = max(1, min((int) $request->get('depth', 1), 3));

        if (!$uri) {
            return ProblemDetails::badRequest('uri parameter required', [
                'example' => '/api/ric/v1/graph?uri=' . \AhgRic\Support\Iri::to('/informationobject/my-fonds'),
            ]);
        }

        // Parse URI → entity type + key. URL shape: <base>/<type>/<id-or-slug>.
        $path = rtrim((string) parse_url($uri, PHP_URL_PATH), '/');
        $parts = $path ? array_values(array_filter(explode('/', $path), 'strlen')) : [];
        if (count($parts) < 2) {
            return ProblemDetails::badRequest('uri must point to a single entity (shape: /<type>/<id-or-slug>)');
        }
        $lastSegment = $parts[count($parts) - 1];
        $entityType  = $parts[count($parts) - 2];

        $ricController = new \AhgRic\Controllers\RicController();
        $instanceId = \AhgCore\Services\SettingHelper::get('ahg_ric_instance_id', 'heratio');
        $baseUri = \AhgRic\Support\Iri::base();

        // Dispatch by entity type from the URI.
        $graph = null;
        switch ($entityType) {
            case 'informationobject':
            case 'record':
            case 'recordset':
                $recordId = ctype_digit($lastSegment)
                    ? (int) $lastSegment
                    : (int) \DB::table('slug')->where('slug', $lastSegment)->value('object_id');
                if ($recordId) {
                    $graph = $ricController->buildGraphFromDatabase($recordId, $baseUri, $instanceId);
                }
                break;

            case 'actor':
            case 'person':
            case 'corporatebody':
            case 'family':
                $actorId = ctype_digit($lastSegment)
                    ? (int) $lastSegment
                    : (int) \DB::table('slug')->where('slug', $lastSegment)->value('object_id');
                if ($actorId) {
                    $graph = $this->buildAgentGraph($actorId, $baseUri, $instanceId);
                }
                break;

            case 'repository':
                $repoId = ctype_digit($lastSegment)
                    ? (int) $lastSegment
                    : (int) \DB::table('slug')->where('slug', $lastSegment)->value('object_id');
                if ($repoId) {
                    $graph = $this->buildRepositoryGraph($repoId, $baseUri, $instanceId);
                }
                break;

            case 'place':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildPlaceGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;

            case 'activity':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildActivityGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;

            case 'rule':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildRuleGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;

            case 'instantiation':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildInstantiationGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;

            case 'term':
            case 'thing':
            case 'concept':
            case 'subject':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildTermGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;

            case 'date':
            case 'event':
                if (ctype_digit($lastSegment)) {
                    $graph = $this->buildDateGraph((int) $lastSegment, $baseUri, $instanceId);
                }
                break;
        }

        if (!$graph || empty($graph['nodes']) || \AhgRic\Support\Visibility::isHiddenKey($lastSegment)) {
            return ProblemDetails::notFound("no entity found for uri {$uri}", ['uri' => $uri]);
        }

        // Per graph-primitives.md §6 invariant 1: openric:root MUST appear in nodes.
        // buildGraphFromDatabase always places the root node first, so its id is
        // the authoritative root URI for the invariant check.
        $nodes = $graph['nodes'] ?? [];
        $edges = $graph['edges'] ?? [];

        // One identifier per entity (spec v0.51.0): a node is named by the @id
        // the API gives that entity, not the graph builders' internal
        // <base>/<instance>/<type>/<id> form. Nodes with no API record
        // (subject terms, dates) keep their builder id.
        $apiIds = $this->apiIdentifiers($nodes);
        foreach ($nodes as &$node) {
            $node['id'] = $apiIds[$node['id'] ?? ''] ?? ($node['id'] ?? null);
        }
        unset($node);
        foreach ($edges as &$edge) {
            $edge['source'] = $apiIds[$edge['source'] ?? ''] ?? ($edge['source'] ?? null);
            $edge['target'] = $apiIds[$edge['target'] ?? ''] ?? ($edge['target'] ?? null);
        }
        unset($edge);

        $rootUri = $nodes[0]['id'] ?? $uri;

        // Viewing API §8.6: node types are CURIEs, never bare local names. The
        // graph builders use local names, so prefix them here, once.
        foreach ($nodes as &$node) {
            $t = (string) ($node['type'] ?? '');
            if ($t !== '' && !str_contains($t, ':')) {
                $node['type'] = ($t === 'Function' ? 'openricx:' : 'rico:') . $t;
            }
        }
        unset($node);

        return response()->json([
            '@context' => [
                'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'openric' => 'https://openric.org/ns/v1#',
                'openricx' => 'https://openric.org/ns/ext/v1#',
            ],
            '@type' => 'openric:Subgraph',
            'openric:root' => $rootUri,
            'openric:depth' => $depth,
            'openric:nodes' => $nodes,
            'openric:edges' => $edges,
        ], 200, [
            'Content-Type' => 'application/ld+json',
        ]);
    }

    /**
     * Map graph-builder node ids (<scheme://host>/<instance>/<type>/<numeric id>)
     * to the @id the API gives the same entity: /informationobject/{slug},
     * /actor/{slug}, /repository/{slug}, and /{type}/{id} for places,
     * activities, instantiations, rules and functions. A node with no API
     * record, or whose slug cannot be found, is left out of the map.
     */
    private function apiIdentifiers(array $nodes): array
    {
        $records = ['recordset', 'record', 'recordpart', 'informationobject'];
        $agents  = ['person', 'corporatebody', 'family', 'agent', 'actor', 'repository'];
        $byId    = ['place', 'activity', 'instantiation', 'rule', 'function'];
        $parsed = [];
        $slugIds = [];
        // The builders write <base>/<instance>/<type>/<id>. The base may carry a path (https://w3id.org/openric since
        // 17 December 2026), so it is matched as the IRI base itself, not as a bare host: a host-only pattern left
        // every node, the root included, in the builders' form.
        $base = \AhgRic\Support\Iri::base();
        foreach ($nodes as $node) {
            $id = (string) ($node['id'] ?? '');
            if (!preg_match('#^' . preg_quote($base, '#') . '/[^/]+/([a-z]+)/(\d+)$#', $id, $m)) {
                continue;
            }
            [, $seg, $num] = $m;
            $host = $base;
            if (in_array($seg, $records, true) || in_array($seg, $agents, true) || in_array($seg, $byId, true)) {
                $parsed[$id] = [$host, $seg, (int) $num];
                if (!in_array($seg, $byId, true)) {
                    $slugIds[] = (int) $num;
                }
            }
        }
        if (!$parsed) {
            return [];
        }
        $slugs = $slugIds ? \DB::table('slug')->whereIn('object_id', $slugIds)->pluck('slug', 'object_id')->all() : [];
        $repositories = $slugIds ? array_flip(\DB::table('repository')->whereIn('id', $slugIds)->pluck('id')->all()) : [];

        $map = [];
        foreach ($parsed as $id => [$host, $seg, $num]) {
            if (in_array($seg, $byId, true)) {
                $map[$id] = "$host/$seg/$num";
            } elseif (!empty($slugs[$num])) {
                $kind = in_array($seg, $records, true) ? 'informationobject' : (isset($repositories[$num]) ? 'repository' : 'actor');
                $map[$id] = "$host/$kind/" . $slugs[$num];
            }
        }
        return $map;
    }

    /**
     * POST /api/ric/v1/validate
     * Validate RIC-O entity against SHACL shapes
     */
    public function validate(Request $request): JsonResponse
    {
        $entity = $request->input('entity');
        $type = $request->input('type', 'unknown');

        if (!$entity) {
            return ProblemDetails::badRequest('entity parameter is required');
        }

        $result = $this->validator->validateBeforeSave($entity, $type);

        return response()->json([
            'valid' => $result['valid'],
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * GET /api/ric/v1/vocabulary
     * Get RIC-O vocabulary terms
     */
    public function vocabulary(): JsonResponse
    {
        $vocab = [
            '@context' => [
                'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
                'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
                'ric' => 'https://openric.org/ns/v1#', // ric:Vocabulary = openric:Vocabulary; see LIST_CONTEXT
            ],
            '@type' => 'ric:Vocabulary',
            'classes' => [
                ['@id' => 'rico:Agent', 'rdfs:label' => 'Agent'],
                ['@id' => 'rico:Person', 'rdfs:label' => 'Person'],
                ['@id' => 'rico:CorporateBody', 'rdfs:label' => 'Corporate Body'],
                ['@id' => 'rico:Family', 'rdfs:label' => 'Family'],
                ['@id' => 'openricx:Function', 'rdfs:label' => 'Function'],
                ['@id' => 'rico:Record', 'rdfs:label' => 'Record'],
                ['@id' => 'rico:RecordSet', 'rdfs:label' => 'Record Set'],
                ['@id' => 'rico:RecordPart', 'rdfs:label' => 'Record Part'],
                ['@id' => 'rico:Instantiation', 'rdfs:label' => 'Instantiation'],
                ['@id' => 'rico:Place', 'rdfs:label' => 'Place'],
                ['@id' => 'rico:Activity', 'rdfs:label' => 'Activity'],
            ],
            'properties' => [
                ['@id' => 'rico:name', 'rdfs:label' => 'Name'],
                ['@id' => 'rico:identifier', 'rdfs:label' => 'Identifier'],
                ['@id' => 'openricx:hasDateRangeSet', 'rdfs:label' => 'Has Date Range Set'],
                ['@id' => 'rico:hasCreator', 'rdfs:label' => 'Has Creator'],
                ['@id' => 'rico:hasOrHadHolder', 'rdfs:label' => 'Held By'],
                ['@id' => 'rico:hasOrHadInstantiation', 'rdfs:label' => 'Has Instantiation'],
                ['@id' => 'rico:hasOrHadSubject', 'rdfs:label' => 'Has Subject'],
            ],
        ];

        return response()->json($vocab);
    }

    // ========================================================================
    // Subgraph builders for non-record root URIs. Each returns a minimal
    // {nodes: [...], edges: [...]} dict; the root node is always first.
    // ========================================================================

    private function buildAgentGraph(int $actorId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $actor = \DB::table('actor as a')
            ->leftJoin('actor_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('a.id', $actorId)
            ->select('a.id', 'i18n.authorized_form_of_name as name')
            ->first();
        if (!$actor) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/person/' . $actorId;
        $nodes = [['id' => $rootUri, 'label' => $actor->name ?: 'Agent ' . $actorId, 'type' => 'Person']];
        $edges = [];
        $seen = [$rootUri => true];

        // Records linked via event (creator/accumulator).
        $events = \DB::table('event as e')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('e.object_id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
            })
            ->leftJoin('term_i18n as ti', function ($j) use ($culture) {
                $j->on('e.type_id', '=', 'ti.id')->where('ti.culture', '=', $culture);
            })
            ->where('e.actor_id', $actorId)
            ->select('e.object_id', 'ioi.title', 'ti.name as event_type')
            ->limit(25)
            ->get();
        foreach ($events as $ev) {
            if (!$ev->object_id) continue;
            $recUri = $baseUri . '/' . $instanceId . '/recordset/' . $ev->object_id;
            if (!isset($seen[$recUri])) {
                $seen[$recUri] = true;
                $nodes[] = ['id' => $recUri, 'label' => $ev->title ?: 'Record ' . $ev->object_id, 'type' => 'RecordSet'];
            }
            $predicate = match (true) {
                str_contains(strtolower($ev->event_type ?? ''), 'creat'),
                str_contains(strtolower($ev->event_type ?? ''), 'product')
                    => 'rico:hasCreator',
                str_contains(strtolower($ev->event_type ?? ''), 'accumulat')
                    => 'rico:hasAccumulator',
                default => 'rico:isRelatedTo',
            };
            $edges[] = [
                'source' => $rootUri, 'target' => $recUri,
                'predicate' => $predicate, 'label' => $ev->event_type ?: 'related',
            ];
        }

        // Records linked via relation table (with ric_relation_meta predicates where available).
        $rels = \AhgRic\Support\Visibility::hide(\DB::table('relation as r'), 'r.id')
            ->leftJoin('ric_relation_meta as rm', 'r.id', '=', 'rm.relation_id')
            ->leftJoin('information_object_i18n as ioi_o', function ($j) use ($culture) {
                $j->on('r.object_id', '=', 'ioi_o.id')->where('ioi_o.culture', '=', $culture);
            })
            ->leftJoin('object as o_o', 'r.object_id', '=', 'o_o.id')
            ->where('r.subject_id', $actorId)
            ->whereIn('o_o.class_name', ['QubitInformationObject'])
            ->select('r.object_id', 'ioi_o.title', 'rm.rico_predicate')
            ->limit(15)
            ->get();
        foreach ($rels as $rel) {
            $recUri = $baseUri . '/' . $instanceId . '/recordset/' . $rel->object_id;
            if (!isset($seen[$recUri])) {
                $seen[$recUri] = true;
                $nodes[] = ['id' => $recUri, 'label' => $rel->title ?: 'Record ' . $rel->object_id, 'type' => 'RecordSet'];
            }
            $edges[] = [
                'source' => $rootUri, 'target' => $recUri,
                'predicate' => \AhgRic\Support\RicoTerms::canonical($rel->rico_predicate ?: 'openricx:isAssociatedWith'),
                'label' => 'associated with',
            ];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    private function buildRepositoryGraph(int $repoId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $repo = \DB::table('actor as a')
            ->leftJoin('actor_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('a.id', $repoId)
            ->select('a.id', 'i18n.authorized_form_of_name as name')
            ->first();
        if (!$repo) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/corporatebody/' . $repoId;
        $nodes = [['id' => $rootUri, 'label' => $repo->name ?: 'Repository ' . $repoId, 'type' => 'CorporateBody']];
        $edges = [];
        $seen = [$rootUri => true];

        $holdings = \DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
            })
            ->where('io.repository_id', $repoId)
            ->select('io.id', 'ioi.title')
            ->limit(25)
            ->get();
        foreach ($holdings as $h) {
            $recUri = $baseUri . '/' . $instanceId . '/recordset/' . $h->id;
            if (!isset($seen[$recUri])) {
                $seen[$recUri] = true;
                $nodes[] = ['id' => $recUri, 'label' => $h->title ?: 'Record ' . $h->id, 'type' => 'RecordSet'];
            }
            $edges[] = [
                'source' => $rootUri, 'target' => $recUri,
                'predicate' => 'rico:isOrWasHolderOf', 'label' => 'has holding',
            ];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    private function buildPlaceGraph(int $placeId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $place = \DB::table('ric_place as p')
            ->leftJoin('ric_place_i18n as i18n', function ($j) use ($culture) {
                $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('p.id', $placeId)
            ->select('p.id', 'p.parent_id', 'i18n.name')
            ->first();
        if (!$place) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/place/' . $placeId;
        $nodes = [['id' => $rootUri, 'label' => $place->name ?: 'Place ' . $placeId, 'type' => 'Place']];
        $edges = [];
        $seen = [$rootUri => true];

        // Parent place
        if ($place->parent_id) {
            $parent = \DB::table('ric_place as p')
                ->leftJoin('ric_place_i18n as i18n', function ($j) use ($culture) {
                    $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
                })
                ->where('p.id', $place->parent_id)
                ->select('p.id', 'i18n.name')->first();
            if ($parent) {
                $parentUri = $baseUri . '/' . $instanceId . '/place/' . $parent->id;
                $nodes[] = ['id' => $parentUri, 'label' => $parent->name ?: 'Place ' . $parent->id, 'type' => 'Place'];
                $seen[$parentUri] = true;
                $edges[] = ['source' => $rootUri, 'target' => $parentUri, 'predicate' => 'rico:isOrWasPartOf', 'label' => 'part of'];
            }
        }

        // Child places
        $children = \DB::table('ric_place as p')
            ->leftJoin('ric_place_i18n as i18n', function ($j) use ($culture) {
                $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('p.parent_id', $placeId)
            ->select('p.id', 'i18n.name')
            ->limit(15)
            ->get();
        foreach ($children as $c) {
            $cUri = $baseUri . '/' . $instanceId . '/place/' . $c->id;
            if (isset($seen[$cUri])) continue;
            $seen[$cUri] = true;
            $nodes[] = ['id' => $cUri, 'label' => $c->name ?: 'Place ' . $c->id, 'type' => 'Place'];
            $edges[] = ['source' => $cUri, 'target' => $rootUri, 'predicate' => 'rico:isOrWasPartOf', 'label' => 'part of'];
        }

        // Activities at this place
        $activities = \DB::table('ric_activity as a')
            ->leftJoin('ric_activity_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('a.place_id', $placeId)
            ->select('a.id', 'a.type_id', 'i18n.name')
            ->limit(15)
            ->get();
        foreach ($activities as $a) {
            $aUri = $baseUri . '/' . $instanceId . '/activity/' . $a->id;
            if (isset($seen[$aUri])) continue;
            $seen[$aUri] = true;
            $nodes[] = ['id' => $aUri, 'label' => $a->name ?: ucfirst($a->type_id ?? 'Activity'), 'type' => 'Activity'];
            $edges[] = ['source' => $aUri, 'target' => $rootUri, 'predicate' => 'rico:hasOrHadLocation', 'label' => 'at'];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    private function buildActivityGraph(int $activityId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $act = \DB::table('ric_activity as a')
            ->leftJoin('ric_activity_i18n as i18n', function ($j) use ($culture) {
                $j->on('a.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('a.id', $activityId)
            ->select('a.id', 'a.type_id', 'a.place_id', 'i18n.name')->first();
        if (!$act) return ['nodes' => [], 'edges' => []];

        // RiC-O 1.1 has no Production or Accumulation class: the node is a
        // rico:Activity and its kind is a concept from the OpenRiC activity-type
        // vocabulary (Graph Primitives invariant 5).
        $activityType = match (strtolower($act->type_id ?? '')) {
            'production', 'creation', 'contribution' => 'production',
            'accumulation', 'collection' => 'accumulation',
            default => null,
        };
        $rootUri = $baseUri . '/' . $instanceId . '/activity/' . $activityId;
        $root = ['id' => $rootUri, 'label' => $act->name ?: ucfirst($act->type_id ?? 'Activity'), 'type' => 'Activity'];
        if ($activityType) {
            $root['activityType'] = 'https://openric.org/vocab/activity-type/' . $activityType;
        }
        $nodes = [$root];
        $edges = [];
        $seen = [$rootUri => true];

        // Linked Place
        if ($act->place_id) {
            $place = \DB::table('ric_place as p')
                ->leftJoin('ric_place_i18n as i18n', function ($j) use ($culture) {
                    $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
                })
                ->where('p.id', $act->place_id)
                ->select('p.id', 'i18n.name')->first();
            if ($place) {
                $pUri = $baseUri . '/' . $instanceId . '/place/' . $place->id;
                $nodes[] = ['id' => $pUri, 'label' => $place->name ?: 'Place ' . $place->id, 'type' => 'Place'];
                $seen[$pUri] = true;
                $edges[] = ['source' => $rootUri, 'target' => $pUri, 'predicate' => 'rico:hasOrHadLocation', 'label' => 'at'];
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    private function buildRuleGraph(int $ruleId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $rule = \DB::table('ric_rule as r')
            ->leftJoin('ric_rule_i18n as i18n', function ($j) use ($culture) {
                $j->on('r.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->where('r.id', $ruleId)
            ->select('r.id', 'i18n.title')->first();
        if (!$rule) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/rule/' . $ruleId;
        return [
            'nodes' => [['id' => $rootUri, 'label' => $rule->title ?: 'Rule ' . $ruleId, 'type' => 'Rule']],
            'edges' => [],
        ];
    }

    private function buildInstantiationGraph(int $instId, string $baseUri, string $instanceId): array
    {
        $culture = app()->getLocale() ?: 'en';
        $inst = \DB::table('ric_instantiation as ri')
            ->leftJoin('ric_instantiation_i18n as i18n', function ($j) use ($culture) {
                $j->on('ri.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->leftJoin('information_object_i18n as io_i18n', function ($j) use ($culture) {
                $j->on('ri.record_id', '=', 'io_i18n.id')->where('io_i18n.culture', '=', $culture);
            })
            ->where('ri.id', $instId)
            ->select('ri.id', 'ri.record_id', 'ri.mime_type', 'i18n.title', 'io_i18n.title as record_title')
            ->first();
        if (!$inst) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/instantiation/' . $instId;
        $nodes = [[
            'id' => $rootUri,
            'label' => $inst->title ?: ($inst->mime_type ? 'Instantiation (' . $inst->mime_type . ')' : 'Instantiation ' . $instId),
            'type' => 'Instantiation',
        ]];
        $edges = [];
        if ($inst->record_id) {
            $recUri = $baseUri . '/' . $instanceId . '/recordset/' . $inst->record_id;
            $nodes[] = [
                'id' => $recUri,
                'label' => $inst->record_title ?: 'Record ' . $inst->record_id,
                'type' => 'RecordSet',
            ];
            $edges[] = [
                'source' => $recUri, 'target' => $rootUri,
                'predicate' => 'rico:hasOrHadInstantiation', 'label' => 'has instantiation',
            ];
        }
        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * Build a subgraph rooted at a Term (rico:Thing / Concept / Subject).
     *
     * Returns: the term, its parent term (if any), up to 10 sibling terms,
     * and up to 20 records tagged with this term.
     */
    private function buildTermGraph(int $termId, string $baseUri, string $instanceId): array
    {
        $term = DB::table('term')
            ->leftJoin('term_i18n', function ($j) {
                $j->on('term.id', '=', 'term_i18n.id')->where('term_i18n.culture', 'en');
            })
            ->where('term.id', $termId)
            ->select('term.id', 'term.taxonomy_id', 'term.parent_id', 'term_i18n.name')
            ->first();
        if (!$term) return ['nodes' => [], 'edges' => []];

        $rootUri = $baseUri . '/' . $instanceId . '/term/' . $termId;
        $nodes = [[
            'id' => $rootUri,
            'label' => $term->name ?: 'Term ' . $termId,
            'type' => 'Thing',
        ]];
        $edges = [];

        // Parent term.
        if ($term->parent_id) {
            $parent = DB::table('term')
                ->leftJoin('term_i18n', function ($j) {
                    $j->on('term.id', '=', 'term_i18n.id')->where('term_i18n.culture', 'en');
                })
                ->where('term.id', $term->parent_id)
                ->select('term.id', 'term_i18n.name')
                ->first();
            if ($parent) {
                $parentUri = $baseUri . '/' . $instanceId . '/term/' . $parent->id;
                $nodes[] = [
                    'id' => $parentUri,
                    'label' => $parent->name ?: 'Term ' . $parent->id,
                    'type' => 'Thing',
                ];
                $edges[] = [
                    'source' => $rootUri, 'target' => $parentUri,
                    'predicate' => 'skos:broader', 'label' => 'broader',
                ];
            }
        }

        // Records tagged with this term (via object_term_relation).
        $records = DB::table('object_term_relation as otr')
            ->join('information_object as io', 'otr.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as io_i18n', function ($j) {
                $j->on('io.id', '=', 'io_i18n.id')->where('io_i18n.culture', 'en');
            })
            ->where('otr.term_id', $termId)
            ->select('io.id', 'io_i18n.title')
            ->limit(20)
            ->get();

        foreach ($records as $r) {
            $recUri = $baseUri . '/' . $instanceId . '/recordset/' . $r->id;
            $nodes[] = [
                'id' => $recUri,
                'label' => $r->title ?: 'Record ' . $r->id,
                'type' => 'RecordSet',
            ];
            $edges[] = [
                'source' => $recUri, 'target' => $rootUri,
                'predicate' => 'rico:hasOrHadSubject', 'label' => 'has subject',
            ];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * Build a subgraph for a date / event entity. Shape:
     *   date-node  ←(rico:hasBeginningDate/hasEndDate/hasDate)—  parent entity
     * where the parent is the information_object (event.object_id) or the
     * actor (event.actor_id) the date is attached to. Uses the event's
     * type term for the predicate label (Creation, Birth, Death, etc.).
     */
    private function buildDateGraph(int $eventId, string $baseUri, string $instanceId): array
    {
        $event = DB::table('event as e')
            ->leftJoin('term_i18n as ti', function ($j) {
                $j->on('e.type_id', '=', 'ti.id')->where('ti.culture', 'en');
            })
            ->where('e.id', $eventId)
            ->select('e.id', 'e.object_id', 'e.actor_id', 'e.start_date', 'e.end_date',
                    'e.type_id', 'ti.name as type_name')
            ->first();
        if (!$event) return ['nodes' => [], 'edges' => []];

        // Human label for the date node.
        $start = $event->start_date ?: '';
        $end   = $event->end_date ?: '';
        $dateLabel = trim(($start && $end && $start !== $end) ? "{$start} – {$end}" : ($start ?: $end ?: ('Date ' . $event->id)));
        $typeLabel = $event->type_name ?: 'Date';
        $fullLabel = $typeLabel . ($dateLabel ? ": {$dateLabel}" : '');

        $rootUri = $baseUri . '/' . $instanceId . '/date/' . $event->id;
        $nodes = [[
            'id' => $rootUri,
            'label' => $fullLabel,
            'type' => 'Date',
        ]];
        $edges = [];

        // Choose predicate based on the type name (best-effort mapping).
        $typeLc = strtolower((string) $event->type_name);
        $predicate = match (true) {
            str_contains($typeLc, 'birth')         => 'rico:hasBirthDate',
            str_contains($typeLc, 'death')         => 'rico:hasDeathDate',
            str_contains($typeLc, 'creation')      => 'rico:hasCreationDate',
            str_contains($typeLc, 'accumulation')  => 'rico:hasAccumulationDate',
            str_contains($typeLc, 'existence')     => 'openricx:hasDateOfExistence',
            default                                => 'rico:isAssociatedWithDate',
        };
        $edgeLabel = strtolower(preg_replace('/([A-Z])/', ' $1', substr($predicate, strpos($predicate, ':') + 1)));

        // Attach the parent information_object, if any.
        if ($event->object_id) {
            $io = \AhgRic\Support\Visibility::hide(DB::table('information_object as io'), 'io.id')
                ->leftJoin('information_object_i18n as i18n', function ($j) {
                    $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', 'en');
                })
                ->where('io.id', $event->object_id)
                ->select('io.id', 'i18n.title')
                ->first();
            if ($io) {
                $ioUri = $baseUri . '/' . $instanceId . '/recordset/' . $io->id;
                $nodes[] = [
                    'id' => $ioUri,
                    'label' => $io->title ?: 'Record ' . $io->id,
                    'type' => 'RecordSet',
                ];
                $edges[] = [
                    'source' => $ioUri, 'target' => $rootUri,
                    'predicate' => $predicate, 'label' => trim($edgeLabel),
                ];
            }
        }

        // Attach the parent actor, if any.
        if ($event->actor_id) {
            $actor = \AhgRic\Support\Visibility::hide(DB::table('actor as a'), 'a.id')
                ->leftJoin('actor_i18n as ai', function ($j) {
                    $j->on('a.id', '=', 'ai.id')->where('ai.culture', 'en');
                })
                ->where('a.id', $event->actor_id)
                ->select('a.id', 'ai.authorized_form_of_name as name')
                ->first();
            if ($actor) {
                $actorUri = $baseUri . '/' . $instanceId . '/actor/' . $actor->id;
                $nodes[] = [
                    'id' => $actorUri,
                    'label' => $actor->name ?: 'Actor ' . $actor->id,
                    'type' => 'Agent',
                ];
                $edges[] = [
                    'source' => $actorUri, 'target' => $rootUri,
                    'predicate' => $predicate, 'label' => trim($edgeLabel),
                ];
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    // ================================================================
    // API-1 READ GAPS — endpoints added per docs/ric-api-read-gaps.md
    // ================================================================

    /**
     * GET /api/ric/v1/relations?q=&page=&per_page=
     * API-R-1: paginated list of every relation with optional search.
     */
    public function listRelations(Request $request): JsonResponse
    {
        $q = trim((string) $request->get('q', ''));
        $page = max(1, (int) $request->get('page', 1));
        $perPage = min(200, max(1, (int) $request->get('per_page', 50)));

        $query = $this->relationQuery()->orderBy('r.id', 'desc');

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                // Stored names may predate RiC-O 1.1; a search for the 1.1 name finds them too.
                $legacy = array_keys(array_filter(\AhgRic\Support\RicoTerms::LEGACY, fn ($v) => stripos($v, $q) !== false));
                $w->where('m.rico_predicate', 'like', "%{$q}%")
                    ->when($legacy, fn ($x) => $x->orWhereIn('m.rico_predicate', $legacy))
                    ->orWhere('m.evidence', 'like', "%{$q}%")
                    ->orWhere('m.dropdown_code', 'like', "%{$q}%");
            });
        }

        $total = (clone $query)->count();
        $items = $query->forPage($page, $perPage)->get()->map(fn ($r) => \AhgRic\Support\RicoTerms::row($r));

        return response()->json([
            'data' => $items,
            'pagination' => [
                'page' => $page, 'per_page' => $perPage, 'total' => $total,
                'last_page' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    /** One relation row with its RiC metadata; shared by the list and show endpoints. */
    private function relationQuery()
    {
        $q = \AhgRic\Support\Visibility::hide(DB::table('relation as r'), 'r.subject_id');
        return \AhgRic\Support\Visibility::hide($q, 'r.object_id')
            ->join('ric_relation_meta as m', 'r.id', '=', 'm.relation_id')
            ->leftJoin('object as subj_o', 'r.subject_id', '=', 'subj_o.id')
            ->leftJoin('object as obj_o', 'r.object_id', '=', 'obj_o.id')
            ->select([
                'r.id', 'r.subject_id', 'r.object_id', 'r.start_date', 'r.end_date',
                'm.rico_predicate', 'm.inverse_predicate', 'm.dropdown_code',
                'm.certainty', 'm.evidence', 'm.domain_class', 'm.range_class',
                'subj_o.class_name as subject_class', 'obj_o.class_name as object_class',
            ]);
    }

    /**
     * GET /api/ric/v1/relations/{id}
     * round-trip-editing §6.5: a relation can be read back after create or update.
     */
    public function showRelation(int $id): JsonResponse
    {
        $row = $this->relationQuery()->where('r.id', $id)->first();
        return $row ? response()->json(\AhgRic\Support\RicoTerms::row($row)) : ProblemDetails::notFound('Relation not found', ['id' => $id]);
    }

    /**
     * GET /api/ric/v1/relations-for/{id}
     * API-R-2: incoming + outgoing relations for one entity, grouped.
     */
    public function relationsFor(int $id): JsonResponse
    {
        if (\AhgRic\Support\Visibility::isHidden($id) || !DB::table('object')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Resource not found');
        }
        $relations = $this->entities->getRelationsForEntity($id)->reject(
            fn ($r) => \AhgRic\Support\Visibility::isHidden((int) $r->subject_id)
                || \AhgRic\Support\Visibility::isHidden((int) $r->target_id)
        );
        $grouped = $relations->groupBy('direction');
        return response()->json([
            'entity_id' => $id,
            'outgoing' => $grouped->get('outgoing', collect())->values(),
            'incoming' => $grouped->get('incoming', collect())->values(),
            'total' => $relations->count(),
        ]);
    }

    /**
     * GET /api/ric/v1/hierarchy/{id}?include=parent,children,siblings
     * API-R-3: hierarchical walk. Currently supports ric_place parent/children/siblings.
     */
    public function hierarchy(int $id, Request $request): JsonResponse
    {
        $include = array_filter(explode(',', $request->get('include', 'parent,children,siblings')));

        // Find entity class_name to route the query.
        $className = DB::table('object')->where('id', $id)->value('class_name');
        if (!$className || \AhgRic\Support\Visibility::isHidden($id)) {
            return ProblemDetails::notFound('Resource not found');
        }

        $result = ['entity_id' => $id, 'class' => $className];

        if ($className === 'RicPlace') {
            $place = DB::table('ric_place')->where('id', $id)->first();
            if (!$place) return ProblemDetails::notFound('Resource not found');

            if (in_array('parent', $include) && $place->parent_id) {
                $result['parent'] = $this->flatPlace($place->parent_id);
            }
            if (in_array('children', $include)) {
                $result['children'] = DB::table('ric_place as p')
                    ->leftJoin('ric_place_i18n as i18n', function ($j) {
                        $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', 'en');
                    })
                    ->leftJoin('slug as s', 'p.id', '=', 's.object_id')
                    ->where('p.parent_id', $id)
                    ->select('p.id', 'i18n.name', 's.slug', 'p.type_id')
                    ->orderBy('i18n.name')
                    ->get();
            }
            if (in_array('siblings', $include) && $place->parent_id) {
                $result['siblings'] = DB::table('ric_place as p')
                    ->leftJoin('ric_place_i18n as i18n', function ($j) {
                        $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', 'en');
                    })
                    ->leftJoin('slug as s', 'p.id', '=', 's.object_id')
                    ->where('p.parent_id', $place->parent_id)
                    ->where('p.id', '!=', $id)
                    ->select('p.id', 'i18n.name', 's.slug', 'p.type_id')
                    ->orderBy('i18n.name')
                    ->get();
            }
            return response()->json($result);
        }

        // Descriptions: the AtoM tree (information_object.parent_id), visible
        // descriptions only, so a top-level description has no parent (the root
        // is hidden).
        if ($className === 'QubitInformationObject') {
            $parentId = DB::table('information_object')->where('id', $id)->value('parent_id');
            if (in_array('parent', $include)) {
                $result['parent'] = $parentId ? $this->recordNode($this->recordNodes()->where('io.id', $parentId)->first()) : null;
            }
            if (in_array('children', $include)) {
                // ponytail: unpaged; fine at this catalogue's size (hundreds), page it when a series holds thousands.
                $result['children'] = $this->recordNodes()->where('io.parent_id', $id)->get()->map(fn ($r) => $this->recordNode($r));
            }
            if (in_array('siblings', $include) && $parentId) {
                $result['siblings'] = $this->recordNodes()->where('io.parent_id', $parentId)->where('io.id', '!=', $id)->get()->map(fn ($r) => $this->recordNode($r));
            }
            return response()->json($result);
        }

        // For other entities, fall back to relation-based hierarchy using
        // ric_relation_meta dropdown_code IN (has_part, includes, is_superior_of).
        $hierPredicates = ['has_part', 'includes', 'is_superior_of', 'is_part_of', 'is_included_in'];
        if (in_array('children', $include)) {
            $result['children'] = DB::table('relation as r')
                ->join('ric_relation_meta as m', 'r.id', '=', 'm.relation_id')
                ->leftJoin('object as o', 'r.object_id', '=', 'o.id')
                ->where('r.subject_id', $id)
                ->whereIn('m.dropdown_code', ['has_part', 'includes', 'is_superior_of'])
                ->select('r.object_id as id', 'o.class_name as class', 'm.dropdown_code')
                ->get();
        }
        if (in_array('parent', $include)) {
            $result['parent'] = DB::table('relation as r')
                ->join('ric_relation_meta as m', 'r.id', '=', 'm.relation_id')
                ->leftJoin('object as o', 'r.object_id', '=', 'o.id')
                ->where('r.subject_id', $id)
                ->whereIn('m.dropdown_code', ['is_part_of', 'is_included_in'])
                ->select('r.object_id as id', 'o.class_name as class', 'm.dropdown_code')
                ->first();
        }
        return response()->json($result);
    }

    /** Visible descriptions as hierarchy nodes: id, @id, slug, title, level. */
    private function recordNodes()
    {
        return \AhgRic\Support\Visibility::hide(DB::table('information_object as io'), 'io.id')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->on('i18n.culture', '=', 'io.source_culture');
            })
            ->leftJoin('term_i18n as level', function ($j) {
                $j->on('io.level_of_description_id', '=', 'level.id')->where('level.culture', '=', 'en');
            })
            ->leftJoin('slug as s', 'io.id', '=', 's.object_id')
            ->select('io.id', 's.slug', 'i18n.title', 'level.name as level')
            ->orderBy('io.lft');
    }

    private function recordNode(?object $row): ?array
    {
        return $row ? ['@id' => \AhgRic\Support\Iri::to('/informationobject/' . $row->slug)] + (array) $row : null;
    }

    private function flatPlace(int $id): ?array
    {
        $p = DB::table('ric_place as p')
            ->leftJoin('ric_place_i18n as i18n', function ($j) {
                $j->on('p.id', '=', 'i18n.id')->where('i18n.culture', 'en');
            })
            ->leftJoin('slug as s', 'p.id', '=', 's.object_id')
            ->where('p.id', $id)
            ->select('p.id', 'i18n.name', 's.slug', 'p.type_id')
            ->first();
        return $p ? (array) $p : null;
    }

    /**
     * GET /api/ric/v1/autocomplete?q=&types=&limit=
     * API-R-4: cross-entity autocomplete, public equivalent of admin search.
     */
    public function autocomplete(Request $request): JsonResponse
    {
        $q = trim((string) $request->get('q', ''));
        $types = $request->get('types');
        $limit = min(200, max(1, (int) $request->get('limit', 20)));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $results = $this->entities->autocompleteEntities($q, $types, $limit);
        return response()->json($results);
    }

    /**
     * GET /api/ric/v1/vocabulary/{taxonomy}
     * API-R-5: dropdown taxonomy by name.
     */
    public function vocabularyByTaxonomy(string $taxonomy): JsonResponse
    {
        $choices = $this->entities->getDropdownChoices($taxonomy);
        if ($choices->isEmpty()) {
            $exists = DB::table('ahg_dropdown')->where('taxonomy', $taxonomy)->exists();
            if (!$exists) {
                return ProblemDetails::notFound('Taxonomy not found', ['taxonomy' => $taxonomy]);
            }
        }
        return response()->json([
            'taxonomy' => $taxonomy,
            'items' => $choices,
            'count' => $choices->count(),
        ]);
    }

    /**
     * GET /api/ric/v1/records/{id}/entities
     * API-R-6: aggregated linked-RiC data for a record.
     */
    public function entitiesForRecord(int $id, Request $request): JsonResponse
    {
        if (\AhgRic\Support\Visibility::isHidden($id) || !DB::table('information_object')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Record not found');
        }
        $types = array_filter(explode(',', $request->get('types', 'place,rule,activity,instantiation')));

        // Find outgoing relations whose object is one of the requested types.
        $result = [];
        if (in_array('place', $types)) {
            $result['places'] = DB::table('relation as r')
                ->join('object as o', 'r.object_id', '=', 'o.id')
                ->where('r.subject_id', $id)
                ->where('o.class_name', 'RicPlace')
                ->leftJoin('ric_place_i18n as i18n', function ($j) {
                    $j->on('r.object_id', '=', 'i18n.id')->where('i18n.culture', 'en');
                })
                ->leftJoin('slug as s', 'r.object_id', '=', 's.object_id')
                ->select('r.object_id as id', 'i18n.name', 's.slug')
                ->distinct()
                ->get();
        }
        foreach (['rule' => 'RicRule', 'activity' => 'RicActivity', 'instantiation' => 'RicInstantiation'] as $type => $class) {
            if (!in_array($type, $types)) continue;
            $i18nTable = "ric_{$type}_i18n";
            $labelCol = $type === 'rule' ? 'title' : ($type === 'instantiation' ? 'title' : 'name');
            $result["{$type}s"] = DB::table('relation as r')
                ->join('object as o', 'r.object_id', '=', 'o.id')
                ->where('r.subject_id', $id)
                ->where('o.class_name', $class)
                ->leftJoin("{$i18nTable} as i18n", function ($j) {
                    $j->on('r.object_id', '=', 'i18n.id')->where('i18n.culture', 'en');
                })
                ->leftJoin('slug as s', 'r.object_id', '=', 's.object_id')
                ->select('r.object_id as id', "i18n.{$labelCol} as name", 's.slug')
                ->distinct()
                ->get();
        }
        return response()->json($result);
    }

    /**
     * GET /api/ric/v1/entities/{id}/info
     * API-R-7: minimal info card for any entity, for popovers and autocomplete details.
     */
    public function entityInfo(int $id): JsonResponse
    {
        $className = DB::table('object')->where('id', $id)->value('class_name');
        if (!$className || \AhgRic\Support\Visibility::isHidden($id)) {
            return ProblemDetails::notFound('Resource not found');
        }

        $info = ['id' => $id, 'class' => $className];
        $slug = DB::table('slug')->where('object_id', $id)->value('slug');
        if ($slug) $info['slug'] = $slug;

        match ($className) {
            'RicPlace' => $this->enrichPlaceInfo($info, $id),
            'RicRule' => $this->enrichRuleInfo($info, $id),
            'RicActivity' => $this->enrichActivityInfo($info, $id),
            'RicInstantiation' => $this->enrichInstantiationInfo($info, $id),
            default => $this->enrichGenericInfo($info, $id, $className),
        };

        return response()->json($info);
    }

    private function enrichPlaceInfo(array &$info, int $id): void
    {
        $row = DB::table('ric_place')->join('ric_place_i18n', function ($j) {
            $j->on('ric_place.id', '=', 'ric_place_i18n.id')->where('ric_place_i18n.culture', 'en');
        })->where('ric_place.id', $id)->select('ric_place.type_id', 'ric_place_i18n.name', 'ric_place_i18n.description')->first();
        if ($row) { $info['name'] = $row->name; $info['type'] = $row->type_id; $info['description'] = $row->description; }
    }
    private function enrichRuleInfo(array &$info, int $id): void
    {
        $row = DB::table('ric_rule')->join('ric_rule_i18n', function ($j) {
            $j->on('ric_rule.id', '=', 'ric_rule_i18n.id')->where('ric_rule_i18n.culture', 'en');
        })->where('ric_rule.id', $id)->select('ric_rule.type_id', 'ric_rule_i18n.title', 'ric_rule_i18n.description')->first();
        if ($row) { $info['name'] = $row->title; $info['type'] = $row->type_id; $info['description'] = $row->description; }
    }
    private function enrichActivityInfo(array &$info, int $id): void
    {
        $row = DB::table('ric_activity')->join('ric_activity_i18n', function ($j) {
            $j->on('ric_activity.id', '=', 'ric_activity_i18n.id')->where('ric_activity_i18n.culture', 'en');
        })->where('ric_activity.id', $id)->select('ric_activity.type_id', 'ric_activity_i18n.name', 'ric_activity_i18n.description')->first();
        if ($row) { $info['name'] = $row->name; $info['type'] = $row->type_id; $info['description'] = $row->description; }
    }
    private function enrichInstantiationInfo(array &$info, int $id): void
    {
        $row = DB::table('ric_instantiation')->join('ric_instantiation_i18n', function ($j) {
            $j->on('ric_instantiation.id', '=', 'ric_instantiation_i18n.id')->where('ric_instantiation_i18n.culture', 'en');
        })->where('ric_instantiation.id', $id)->select('ric_instantiation.carrier_type', 'ric_instantiation_i18n.title', 'ric_instantiation_i18n.description')->first();
        if ($row) { $info['name'] = $row->title; $info['type'] = $row->carrier_type; $info['description'] = $row->description; }
    }
    private function enrichGenericInfo(array &$info, int $id, string $className): void
    {
        // Best-effort for actor / information_object etc.
        if ($className === 'QubitActor') {
            $row = DB::table('actor_i18n')->where('id', $id)->where('culture', 'en')->value('authorized_form_of_name');
            if ($row) $info['name'] = $row;
        } elseif ($className === 'QubitInformationObject') {
            $row = DB::table('information_object_i18n')->where('id', $id)->where('culture', 'en')->value('title');
            if ($row) $info['name'] = $row;
        }
    }

    /**
     * GET /api/ric/v1/relation-types?domain=&range=
     * API-R-8: filtered relation-type catalog.
     */
    public function relationTypes(Request $request): JsonResponse
    {
        $types = $this->entities->getRelationTypes($request->get('domain'), $request->get('range'));
        return response()->json([
            'items' => $types->values(),
            'count' => $types->count(),
        ]);
    }

    /**
     * GET /api/ric/v1/places/flat?exclude_id=
     * API-R-9: flat name+id list for parent-picker dropdowns.
     */
    public function placesFlat(Request $request): JsonResponse
    {
        $excludeId = $request->get('exclude_id') !== null ? (int) $request->get('exclude_id') : null;
        $items = $this->entities->listPlacesForPicker($excludeId);
        return response()->json(['items' => $items, 'count' => count($items)]);
    }

    /**
     * GET /api/ric/v1/{type}/{id}/revisions
     * Return the audit-log entries for one entity. Public (reads are public);
     * sensitive keys are already redacted at write time.
     */
    public function entityRevisions(string $type, int $id, Request $request): JsonResponse
    {
        $limit = min((int) $request->query('limit', 50), 200);
        // Audit rows store the singular form (place, record, …); accept the
        // plural URL segment (places, records, …) and normalise here.
        $singular = ['places' => 'place', 'rules' => 'rule', 'activities' => 'activity',
                     'instantiations' => 'instantiation', 'agents' => 'agent', 'records' => 'record',
                     'repositories' => 'repository', 'functions' => 'function', 'relations' => 'relation'];
        $entityType = $singular[$type] ?? rtrim($type, 's');
        if (\AhgRic\Support\Visibility::isHidden($id)) {
            return ProblemDetails::notFound('Resource not found');
        }
        $rows = DB::table('openric_audit_log')
            ->where('entity_type', $entityType)
            ->where('entity_id', $id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get([
                'id', 'action', 'entity_type', 'entity_id',
                'api_key_id', 'requester_ip', 'payload_json', 'created_at',
            ]);

        // An id that never existed answers like a hidden one; a deleted entity
        // keeps its audit trail.
        if ($rows->isEmpty() && !DB::table('object')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Resource not found');
        }

        $items = $rows->map(fn($r) => [
            'id'         => (int) $r->id,
            'action'     => $r->action,
            'entity'     => ['type' => $r->entity_type, 'id' => (int) $r->entity_id],
            'actor'      => $r->api_key_id ? "api_key:{$r->api_key_id}" : 'session',
            'ip'         => $r->requester_ip,
            'payload'    => $r->payload_json ? json_decode($r->payload_json, true) : null,
            'created_at' => $r->created_at,
        ]);

        return response()->json([
            '@type' => 'openric:RevisionList',
            'entity' => ['type' => $type, 'id' => $id],
            'total' => $rows->count(),
            'items' => $items,
        ]);
    }

    // ================================================================
    // API-2 WRITE SURFACE — gated by api.auth:write middleware on the route.
    // ================================================================

    /**
     * Resolve the culture for a list query. Accepts ?culture=xx where xx is
     * a 2–5 char locale (en, fr, nl, de-DE, …). Falls back to the app's
     * default locale. Prevents injection via a strict regex.
     */
    private function resolveCulture(Request $request): string
    {
        $raw = (string) $request->get('culture', '');
        if ($raw && preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z]{2,4})?$/', $raw)) {
            return strtolower($raw);
        }
        return app()->getLocale() ?: 'en';
    }

    private function assertEntityTypeAllowed(string $type): void
    {
        if (!in_array($type, ['places', 'rules', 'activities', 'instantiations'])) {
            abort(404, 'Unknown entity type');
        }
    }

    /**
     * Singular entity type for envelopes and the audit log. rtrim($type, 's')
     * gave "activitie", which entityRevisions never matched.
     */
    private function singularType(string $type): string
    {
        return ['places' => 'place', 'rules' => 'rule', 'activities' => 'activity',
                'instantiations' => 'instantiation'][$type] ?? rtrim($type, 's');
    }

    /**
     * POST /api/ric/v1/{type}
     * Create a Place, Rule, Activity, or Instantiation.
     */
    public function createEntity(Request $request, string $type): JsonResponse
    {
        $this->assertEntityTypeAllowed($type);
        $data = $request->all();
        // round-trip-editing §6.9: a body without the type's required field
        // (entity-write.schema.json) is a validation failure.
        $required = ['places' => 'name', 'rules' => 'title', 'activities' => 'name', 'instantiations' => 'title'][$type];
        if (trim((string) ($data[$required] ?? '')) === '') {
            return ProblemDetails::validationFailed("The {$required} field is required.");
        }
        $singular = $this->singularType($type);
        try {
            $id = match ($type) {
                'places' => $this->entities->createPlace($data),
                'rules' => $this->entities->createRule($data),
                'activities' => $this->entities->createActivity($data),
                'instantiations' => $this->entities->createInstantiation($data),
            };
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', $singular, $id, $data);
            return response()->json([
                'id' => $id,
                'slug' => $slug,
                'type' => $singular,
                // These four show routes take the numeric id only, so the href must too.
                'href' => "/api/ric/v1/{$type}/{$id}",
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createEntity failed', ['type' => $type, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * PATCH /api/ric/v1/{type}/{id}
     * Update a Place, Rule, Activity, or Instantiation by ID.
     */
    public function updateEntity(Request $request, string $type, int $id): JsonResponse
    {
        $this->assertEntityTypeAllowed($type);
        $data = $request->all();
        try {
            match ($type) {
                'places' => $this->entities->updatePlace($id, $data),
                'rules' => $this->entities->updateRule($id, $data),
                'activities' => $this->entities->updateActivity($id, $data),
                'instantiations' => $this->entities->updateInstantiation($id, $data),
            };
            \AhgRic\Support\AuditLog::record($request, 'update', $this->singularType($type), $id, $data);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            Log::error('[RiC API] updateEntity failed', ['type' => $type, 'id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * DELETE /api/ric/v1/entities/{id}
     * Generic delete-by-id: looks up class_name via the object table and
     * dispatches to the appropriate deletePlace/deleteRule/... method.
     * Useful for UIs that hold an id but not a type.
     */
    public function deleteEntityById(int $id): JsonResponse
    {
        $className = DB::table('object')->where('id', $id)->value('class_name');
        if (!$className) {
            return ProblemDetails::notFound('Entity not found', ['id' => $id]);
        }
        $typeMap = [
            'RicPlace' => 'places', 'RicRule' => 'rules',
            'RicActivity' => 'activities', 'RicInstantiation' => 'instantiations',
        ];
        $type = $typeMap[$className] ?? null;
        if (!$type) {
            return ProblemDetails::validationFailed("Cannot delete entity of class {$className}", ['class' => $className]);
        }
        return $this->deleteEntity($type, $id);
    }

    /**
     * DELETE /api/ric/v1/{type}/{id}
     */
    public function deleteEntity(string $type, int $id): JsonResponse
    {
        $this->assertEntityTypeAllowed($type);
        try {
            match ($type) {
                'places' => $this->entities->deletePlace($id),
                'rules' => $this->entities->deleteRule($id),
                'activities' => $this->entities->deleteActivity($id),
                'instantiations' => $this->entities->deleteInstantiation($id),
            };
            \AhgRic\Support\AuditLog::record(request(), 'delete', $this->singularType($type), $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            Log::error('[RiC API] deleteEntity failed', ['type' => $type, 'id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/agents
     * Create an agent (rico:Agent). Required: name. Optional: entity_type_id,
     * description_identifier, history, mandates, etc.
     */
    public function createAgent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:1024',
            'entity_type_id' => 'nullable|integer',
            'description_identifier' => 'nullable|string|max:1024',
            'parent_id' => 'nullable|integer',
        ]) + $request->except(['name', 'entity_type_id', 'description_identifier', 'parent_id']);

        try {
            $id = $this->entities->createAgent($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'agent', $id, $data);
            return response()->json([
                'id' => $id,
                'slug' => $slug,
                'type' => 'agent',
                'href' => "/api/ric/v1/agents/" . ($slug ?: $id),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createAgent failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * PATCH /api/ric/v1/agents/{id}
     */
    public function updateAgent(Request $request, int $id): JsonResponse
    {
        $exists = DB::table('actor')->where('id', $id)->exists();
        if (!$exists) {
            return ProblemDetails::notFound('Agent not found', ['id' => $id]);
        }
        try {
            $this->entities->updateAgent($id, $request->all());
            \AhgRic\Support\AuditLog::record($request, 'update', 'agent', $id, $request->all());
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            Log::error('[RiC API] updateAgent failed', ['id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * DELETE /api/ric/v1/agents/{id}
     */
    public function deleteAgent(int $id): JsonResponse
    {
        $exists = DB::table('actor')->where('id', $id)->exists();
        if (!$exists) {
            return ProblemDetails::notFound('Agent not found', ['id' => $id]);
        }
        try {
            $this->entities->deleteAgent($id);
            \AhgRic\Support\AuditLog::record(request(), 'delete', 'agent', $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            Log::error('[RiC API] deleteAgent failed', ['id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/records
     * Create an information_object (rico:Record / rico:RecordSet). Required: title.
     */
    public function createRecord(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:1024',
            'identifier' => 'nullable|string|max:1024',
            'level_of_description_id' => 'nullable|integer',
            'repository_id' => 'nullable|integer',
            'parent_id' => 'nullable|integer',
        ]) + $request->except(['title', 'identifier', 'level_of_description_id', 'repository_id', 'parent_id']);

        try {
            $id = $this->entities->createRecord($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'record', $id, $data);
            return response()->json([
                'id' => $id,
                'slug' => $slug,
                'type' => 'record',
                'href' => "/api/ric/v1/records/" . ($slug ?: $id),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createRecord failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * PATCH /api/ric/v1/records/{id}
     */
    public function updateRecord(Request $request, int $id): JsonResponse
    {
        $exists = DB::table('information_object')->where('id', $id)->exists();
        if (!$exists) {
            return ProblemDetails::notFound('Record not found', ['id' => $id]);
        }
        try {
            $this->entities->updateRecord($id, $request->all());
            \AhgRic\Support\AuditLog::record($request, 'update', 'record', $id, $request->all());
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            Log::error('[RiC API] updateRecord failed', ['id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * DELETE /api/ric/v1/records/{id}
     * Refuses if the record has descendants (see RicEntityService::deleteRecord).
     */
    public function deleteRecord(int $id): JsonResponse
    {
        $exists = DB::table('information_object')->where('id', $id)->exists();
        if (!$exists) {
            return ProblemDetails::notFound('Record not found', ['id' => $id]);
        }
        try {
            $this->entities->deleteRecord($id);
            \AhgRic\Support\AuditLog::record(request(), 'delete', 'record', $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\RuntimeException $e) {
            // e.g. "has descendants"
            return ProblemDetails::fromException($e, 'RiC API', 409);
        } catch (\Throwable $e) {
            Log::error('[RiC API] deleteRecord failed', ['id' => $id, 'error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/record-parts
     * Create a Record Part (rico:RecordPart) — a component of a parent Record
     * (RiC-CM RiC-E05). Required: title, parent_id. The part is linked to its
     * parent Record as a RiC part/whole relation; per-part provenance is added
     * afterwards with POST /relations (e.g. has_creator) against the returned id.
     */
    public function createRecordPart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:1024',
            'parent_id' => 'required|integer',
            'identifier' => 'nullable|string|max:1024',
            'repository_id' => 'nullable|integer',
        ]) + $request->except(['title', 'parent_id', 'identifier', 'repository_id']);

        try {
            $id = $this->entities->createRecordPart($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'record-part', $id, $data);
            return response()->json([
                'id' => $id,
                'slug' => $slug,
                'type' => 'record-part',
                'href' => "/api/ric/v1/records/" . ($slug ?: $id),
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        } catch (\Throwable $e) {
            Log::error('[RiC API] createRecordPart failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/record-sets
     * Create a Record Set (rico:RecordSet) — an aggregation of records
     * (RiC-CM RiC-E03). Required: title. Optional: level (default "collection"),
     * parent_id. Served (like Records) under /api/ric/v1/records/{slug}.
     */
    public function createRecordSet(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:1024',
            'level' => 'nullable|string|max:64',
            'identifier' => 'nullable|string|max:1024',
            'parent_id' => 'nullable|integer',
            'repository_id' => 'nullable|integer',
        ]) + $request->except(['title', 'level', 'identifier', 'parent_id', 'repository_id']);

        try {
            $id = $this->entities->createRecordSet($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'record-set', $id, $data);
            return response()->json([
                'id' => $id,
                'slug' => $slug,
                'type' => 'record-set',
                'href' => "/api/ric/v1/records/" . ($slug ?: $id),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createRecordSet failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/repositories
     * Create a Repository (ISDIAH). Required: name.
     */
    public function createRepository(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:1024'])
            + $request->except(['name']);
        try {
            $id = $this->entities->createRepository($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'repository', $id, $data);
            return response()->json([
                'id' => $id, 'slug' => $slug, 'type' => 'repository',
                'href' => "/api/ric/v1/repositories/" . ($slug ?: $id),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createRepository failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    public function updateRepository(Request $request, int $id): JsonResponse
    {
        if (!DB::table('repository')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Repository not found', ['id' => $id]);
        }
        try {
            $this->entities->updateRepository($id, $request->all());
            \AhgRic\Support\AuditLog::record($request, 'update', 'repository', $id, $request->all());
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    public function deleteRepository(int $id): JsonResponse
    {
        if (!DB::table('repository')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Repository not found', ['id' => $id]);
        }
        try {
            $this->entities->deleteRepository($id);
            \AhgRic\Support\AuditLog::record(request(), 'delete', 'repository', $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\RuntimeException $e) {
            return ProblemDetails::fromException($e, 'RiC API', 409);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/functions
     * Create a Function (ISDF). Required: name.
     */
    public function createFunction(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:1024'])
            + $request->except(['name']);
        try {
            $id = $this->entities->createFunction($data);
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');
            \AhgRic\Support\AuditLog::record($request, 'create', 'function', $id, $data);
            return response()->json([
                'id' => $id, 'slug' => $slug, 'type' => 'function',
                'href' => "/api/ric/v1/functions/{$id}",
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[RiC API] createFunction failed', ['error' => $e->getMessage()]);
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    public function updateFunction(Request $request, int $id): JsonResponse
    {
        if (!DB::table('function_object')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Function not found', ['id' => $id]);
        }
        try {
            $this->entities->updateFunction($id, $request->all());
            \AhgRic\Support\AuditLog::record($request, 'update', 'function', $id, $request->all());
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    public function deleteFunctionEntity(int $id): JsonResponse
    {
        if (!DB::table('function_object')->where('id', $id)->exists()) {
            return ProblemDetails::notFound('Function not found', ['id' => $id]);
        }
        try {
            $this->entities->deleteFunction($id);
            \AhgRic\Support\AuditLog::record(request(), 'delete', 'function', $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * POST /api/ric/v1/relations
     */
    public function createRelation(Request $request): JsonResponse
    {
        $request->validate([
            'subject_id' => 'required|integer',
            'object_id' => 'required|integer',
            'relation_type' => 'required|string',
        ]);
        try {
            $id = $this->entities->createRelation(
                (int) $request->input('subject_id'),
                (int) $request->input('object_id'),
                $request->input('relation_type'),
                $request->only(['start_date', 'end_date', 'certainty', 'evidence'])
            );
            \AhgRic\Support\AuditLog::record($request, 'create', 'relation', $id, $request->all());
            return response()->json([
                'id' => $id, 'type' => 'relation', 'href' => "/api/ric/v1/relations/{$id}",
            ], 201);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * PATCH /api/ric/v1/relations/{id}
     */
    public function updateRelation(Request $request, int $id): JsonResponse
    {
        try {
            $this->entities->updateRelation(
                $id,
                $request->only(['start_date', 'end_date', 'certainty', 'evidence', 'relation_type'])
            );
            \AhgRic\Support\AuditLog::record($request, 'update', 'relation', $id, $request->all());
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /**
     * DELETE /api/ric/v1/relations/{id}
     */
    public function deleteRelation(int $id): JsonResponse
    {
        try {
            $this->entities->deleteRelation($id);
            \AhgRic\Support\AuditLog::record(request(), 'delete', 'relation', $id);
            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Throwable $e) {
            return ProblemDetails::fromException($e, 'RiC API');
        }
    }

    /** Upload types accepted, by type detected from content, with the extension stored. */
    private const UPLOAD_TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/tiff' => 'tif',
        'application/pdf' => 'pdf',
        'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/ogg' => 'ogg', 'audio/flac' => 'flac', 'audio/x-flac' => 'flac',
        'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/ogg' => 'ogv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls',
        'text/plain' => 'txt', 'text/csv' => 'csv',
    ];

    /**
     * POST /api/ric/v1/upload
     * Multipart file upload. Returns {id, url, mime, size, filename}.
     * The url is publicly reachable — nginx serves /uploads/ directly.
     */
    public function uploadContent(Request $request): JsonResponse
    {
        if (!$request->hasFile('file')) {
            return ProblemDetails::badRequest('POST a multipart form with a "file" part.', ['code' => 'no_file']);
        }
        $file = $request->file('file');
        if (!$file->isValid()) {
            return ProblemDetails::validationFailed($file->getErrorMessage(), ['code' => 'invalid_file']);
        }

        // Capture file metadata BEFORE move() — once the temp file moves,
        // SplFileInfo's stat-based methods (getSize / getMimeType) fail.
        // The type is read from the file's content, never from what the client
        // says, and only the allowlisted types are kept (audit SVC-01): files
        // are served from this origin, so HTML, SVG or script must never land.
        $origName = $file->getClientOriginalName();
        $origMime = $file->getMimeType() ?: 'application/octet-stream';
        $origSize = $file->getSize();
        $ext = self::UPLOAD_TYPES[$origMime] ?? null;
        if ($ext === null) {
            return ProblemDetails::unsupportedMediaType(
                "Files of type {$origMime} are not accepted. Accepted: images (JPEG, PNG, GIF, WebP, TIFF), PDF, audio, video and office documents.",
                ['code' => 'type_not_allowed', 'detected_type' => $origMime]
            );
        }

        $maxBytes = (int) env('OPENRIC_UPLOAD_MAX_BYTES', 100 * 1024 * 1024); // 100 MB default
        if ($origSize > $maxBytes) {
            return ProblemDetails::payloadTooLarge("Max upload size is {$maxBytes} bytes.", ['code' => 'too_large', 'max_bytes' => $maxBytes]);
        }

        // Destination: /usr/share/nginx/OpenRiC/storage/app/uploads/YYYY/MM/{uuid}.{ext}
        $uuid = (string) \Illuminate\Support\Str::uuid();
        $relative = sprintf('%s/%s/%s.%s', date('Y'), date('m'), $uuid, $ext);
        $absRoot = storage_path('app/uploads');
        $absPath = $absRoot . '/' . $relative;
        if (!is_dir(dirname($absPath))) {
            mkdir(dirname($absPath), 0775, true);
        }
        $file->move(dirname($absPath), basename($absPath));

        // Build public URL — nginx serves storage/app/uploads/* at /uploads/*.
        $publicBase = rtrim(config('app.url'), '/');
        $url = $publicBase . '/uploads/' . $relative;

        // Record a row in digital_object so the file is discoverable alongside
        // RiC entities. AtoM's schema: digital_object.id is not auto-increment
        // — it's a foreign key into object(id) for class-table inheritance. So
        // we insert an object row first (class_name=QubitDigitalObject), then
        // use its id for the digital_object row.
        $digitalObjectId = null;
        try {
            $digitalObjectId = \Illuminate\Support\Facades\DB::table('object')->insertGetId([
                'class_name'    => 'QubitDigitalObject',
                'created_at'    => now(),
                'updated_at'    => now(),
                'serial_number' => 0,
            ]);
            \Illuminate\Support\Facades\DB::table('digital_object')->insert([
                'id'        => $digitalObjectId,
                'name'      => $origName,
                'path'      => $relative,
                'mime_type' => $origMime,
                'byte_size' => $origSize,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[uploadContent] digital_object insert failed: ' . $e->getMessage());
            $digitalObjectId = null;
        }

        // Generate a default-size thumbnail on upload if the file is an image.
        // Other sizes are generated lazily on first GET /thumbnail request.
        $thumbnailUrl = null;
        if (str_starts_with($origMime, 'image/')) {
            try {
                \AhgRic\Support\Thumbnailer::ensure($absPath);
                $thumbnailUrl = \AhgRic\Support\Thumbnailer::publicUrlFor($absPath);
            } catch (\Throwable $e) {
                Log::warning('[uploadContent] thumbnail generation failed: ' . $e->getMessage());
            }
        }

        return response()->json([
            'id'            => $digitalObjectId ?: $uuid,
            'url'           => $url,
            'thumbnail_url' => $thumbnailUrl,
            'mime'          => $origMime,
            'size'          => $origSize,
            'filename'      => $origName,
            'path'          => $relative,
        ], 201);
    }

    /**
     * GET /api/ric/v1/thumbnail/{id}?w=300&h=300
     * Returns (or generates-then-returns) a thumbnail for a digital_object
     * row. Redirects to the cached file URL on success so nginx serves the
     * subsequent bytes directly.
     */
    public function thumbnail(Request $request, int $id): \Symfony\Component\HttpFoundation\Response
    {
        $row = DB::table('digital_object')->where('id', $id)->first(['path', 'mime_type']);
        if (!$row || \AhgRic\Support\Visibility::isHidden($id)) return ProblemDetails::notFound('Digital object not found', ['code' => 'not_found']);

        $sourceAbs = storage_path('app/uploads/' . $row->path);
        if (!file_exists($sourceAbs)) return ProblemDetails::notFound('Source file missing on disk', ['code' => 'source_missing']);
        if (!str_starts_with((string) $row->mime_type, 'image/')) {
            return ProblemDetails::unsupportedMediaType('Thumbnailable requires an image source.', ['code' => 'not_an_image', 'mime' => $row->mime_type]);
        }

        $w = (int) $request->query('w', \AhgRic\Support\Thumbnailer::DEFAULT_WIDTH);
        $h = (int) $request->query('h', $w);  // default to square

        $thumbPath = \AhgRic\Support\Thumbnailer::ensure($sourceAbs, $w, $h);
        if (!$thumbPath) {
            return ProblemDetails::internalError('Thumbnail generation failed', ['code' => 'thumbnail_failed']);
        }

        return redirect(\AhgRic\Support\Thumbnailer::publicUrlFor($sourceAbs, $w, $h), 302);
    }
}
