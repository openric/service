<?php

/**
 * RIC-O Configuration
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

return [

    /*
    |--------------------------------------------------------------------------
    | Fuseki Triplestore Endpoint (composed)
    |--------------------------------------------------------------------------
    |
    | Combined base URL + user-data dataset path. SPARQL query/update services
    | read this when they need a single URL. Derived from FUSEKI_URL +
    | FUSEKI_DATASET_DATA so the two sources cannot drift.
    |
    */
    'fuseki_endpoint' => rtrim(env('FUSEKI_URL', 'http://localhost:3030'), '/')
        . '/' . trim(env('FUSEKI_DATASET_DATA', 'openric'), '/'),

    /*
    |--------------------------------------------------------------------------
    | RIC-O Instance ID
    |--------------------------------------------------------------------------
    |
    | A unique identifier for this RIC-O instance.
    |
    */
    'instance_id' => env('RICO_INSTANCE_ID', 'default'),

    // The base of the entity IRIs the service writes (AhgRic\Support\Iri), apart from the address it answers on:
    // https://w3id.org/openric since the move to ric.openric.org. Empty: the service's own address.
    'iri_base' => env('RIC_BASE_URI', ''),

    /*
    |--------------------------------------------------------------------------
    | Base URI
    |--------------------------------------------------------------------------
    |
    | The base URI for generating entity URIs.
    |
    */
    'base_uri' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | SHACL Shapes Path
    |--------------------------------------------------------------------------
    |
    | Path to the SHACL shapes file for validation.
    |
    */
    'shacl_shapes_path' => __DIR__ . '/../tools/ric_shacl_shapes.ttl',

    /*
    |--------------------------------------------------------------------------
    | SPARQL Cache Minutes
    |--------------------------------------------------------------------------
    |
    | Number of minutes to cache SPARQL query results.
    |
    */
    'sparql_cache_minutes' => env('SPARQL_CACHE_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Graph Cache TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | User-holdings graph summary + expand responses are cached via Laravel
    | Cache keyed on (uri, maxNodes, collapseThreshold). Default 15 minutes.
    |
    */
    'graph_cache_seconds' => env('RIC_GRAPH_CACHE_SECONDS', 900),

    /*
    |--------------------------------------------------------------------------
    | Hub-collapse threshold
    |--------------------------------------------------------------------------
    |
    | When a (predicate, direction) relation bucket has more than this many
    | neighbours, the graph summary collapses the whole bucket into one
    | GroupCollapse synthetic node — the client reveals individual nodes by
    | calling /ric-api/expand-group. Overridable per-request via
    | ?collapse_threshold=N.
    |
    */
    'hub_collapse' => [
        'threshold' => (int) env('RIC_HUB_COLLAPSE_THRESHOLD', 25),
    ],

    /*
    |--------------------------------------------------------------------------
    | API Rate Limiting
    |--------------------------------------------------------------------------
    |
    | API rate limit (requests per minute).
    |
    */
    'api_rate_limit' => env('RIC_API_RATE_LIMIT', 60),

    /*
    |--------------------------------------------------------------------------
    | Supported Standards
    |--------------------------------------------------------------------------
    |
    | List of ICA standards to include in serialization.
    |
    */
    'standards' => [
        'isaar' => true,   // ISAAR-CPF for Agents
        'isdf' => true,    // ISDF for Functions
        'isad' => true,    // ISAD for Records
        'isdiah' => true,  // ISDIAH for Repositories
        'iscap' => true,   // ISCAP for Security
    ],

    /*
    |--------------------------------------------------------------------------
    | Namespace Prefixes
    |--------------------------------------------------------------------------
    |
    | RDF namespace prefixes for serialization.
    |
    */
    'namespaces' => [
        'rico' => 'https://www.ica.org/standards/RiC/ontology#',
        'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
        'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
        'xsd' => 'http://www.w3.org/2001/XMLSchema#',
        'skos' => 'http://www.w3.org/2004/02/skos/core#',
        'owl' => 'http://www.w3.org/2002/07/owl#',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fuseki Triplestore (split form for sync runner)
    |--------------------------------------------------------------------------
    |
    | The sync shell runner and controller preflight need the base URL and
    | dataset separately. `fuseki_endpoint` above is the combined URL kept
    | for backward compatibility with the SPARQL services.
    |
    */
    'fuseki' => [
        'url'           => env('FUSEKI_URL', 'http://localhost:3030'),
        'dataset'       => env('FUSEKI_DATASET_DATA', 'openric'),
        'dataset_model' => env('FUSEKI_DATASET_MODEL', 'openric-model'),
        'user'          => env('FUSEKI_USER'),
        'pass'          => env('FUSEKI_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Source Database for RiC Extraction
    |--------------------------------------------------------------------------
    |
    | RiC-O triples are generated from a source relational database. For a
    | Heratio-only install, this is the primary Heratio DB. For hybrid
    | installs (legacy AtoM + Heratio), it may point at the legacy DB.
    | Falls back to the main DB connection when not explicitly set.
    |
    */
    'source_db' => [
        'host'     => env('RIC_SOURCE_DB_HOST'),
        'user'     => env('RIC_SOURCE_DB_USER'),
        'password' => env('RIC_SOURCE_DB_PASSWORD'),
        'name'     => env('RIC_SOURCE_DB_NAME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync Script Path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the RiC sync shell runner. When null, the controller
    | falls back to packages/ahg-ric/bin/ric_sync.sh relative to the app.
    |
    */
    'sync_script' => env('RIC_SYNC_SCRIPT'),

    /*
    |--------------------------------------------------------------------------
    | WhatsApp notification (Ask form)
    |--------------------------------------------------------------------------
    |
    | OpenRiC never holds a WhatsApp credential. It writes a JSON payload into
    | the estate spool and ahg-whatsapp-watcher, running as root with the Meta
    | token, sends it. Off unless OPENRIC_WHATSAPP=true and a recipient is set.
    |
    | The template must be an APPROVED Meta template using POSITIONAL ({{1}})
    | variables - the watcher sends parameters without a parameter_name, so a
    | named-variable template passes approval and then fails every send.
    |
    | Note the watcher treats an unknown template name as MARKETING for up to
    | 15 minutes after approval (it fails closed), so the first send after a
    | new template goes live may be refused for a reason unrelated to config.
    |
    */
    /*
    |--------------------------------------------------------------------------
    | Workbench notification bell
    |--------------------------------------------------------------------------
    |
    | Drop a JSON file into the inbox and the workbench watcher surfaces it in
    | the user's bell within 15 seconds. No credential, no approval, no consent
    | register - the preferred channel for anything not needed on a phone.
    |
    | WORKBENCH_NOTIFICATIONS_INBOX overrides the path, per the estate-wide
    | convention.
    |
    */
    'workbench' => [
        'inbox'       => env('WORKBENCH_NOTIFICATIONS_INBOX', '/var/spool/workbench/notifications'),
        'notify_user' => env('OPENRIC_NOTIFY_USER', 'johan'),
    ],

    /*
    | Page views counted by the /track beacon come from these sites only. A browser
    | always sends Origin on the beacon's cross-site POST; a script that does not is
    | not a reader of openric.org. Comma-separated full origins.
    */
    'track_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'OPENRIC_TRACK_ORIGINS', 'https://openric.org,https://www.openric.org'
    ))))),

    'whatsapp' => [
        'enabled'  => env('OPENRIC_WHATSAPP', false),
        'to'       => env('OPENRIC_WHATSAPP_TO'),
        'spool'    => env('WHATSAPP_SPOOL', '/var/spool/ahg-whatsapp'),
        'template' => env('OPENRIC_WHATSAPP_TEMPLATE', 'openric_ask_received'),
        'language' => env('OPENRIC_WHATSAPP_LANGUAGE', 'en'),
    ],

];
