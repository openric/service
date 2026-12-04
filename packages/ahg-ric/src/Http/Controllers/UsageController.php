<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * UsageController — the public, anonymous demand-signal beacon.
 *
 * POST /api/ric/v1/track  { "event": "page_view", "label": "/help/sparql/" }
 *
 * Stores nothing that identifies a person — it only bumps a daily rollup counter
 * (see UsageRecorder + the migration). Public and throttled; client events the
 * site beacon cannot fake server-side (ai_suggest, api_action) are rejected here
 * so those counts can only come from the real server-side hooks.
 *
 * Human visits, within reason (4 Dec 2026): a beacon is counted only when it comes
 * from an openric.org page (Origin), from a browser that does not call itself a
 * bot or a script, and a page is counted once per visitor in 30 minutes, so a
 * reload is not a second reader. The visitor key is a keyed hash held in the cache
 * for those 30 minutes only; nothing that identifies a person is stored. A refused
 * beacon still gets 202, so a crawler learns nothing from the answer. The page
 * (assets/js/track.js) sends a page view only after it has been in view 5 seconds.
 */

namespace AhgRic\Http\Controllers;

use App\Http\Controllers\Controller;
use AhgRic\Support\UsageRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\JsonResponse;

class UsageController extends Controller
{
    /** Events the browser beacon is allowed to report. */
    private const CLIENT_EVENTS = ['page_view', 'search', 'wizard_started', 'wizard_completed'];

    /** User agents that say they are crawlers, previews, test browsers or scripts. */
    private const NOT_A_READER = '/bot|crawl|spider|slurp|archiver|headless|lighthouse|pagespeed|preview|'
        . 'python|curl|wget|httpclient|okhttp|java\/|go-http|node-fetch|axios|scrapy|phantom|selenium|puppeteer|playwright/i';

    public function track(Request $request): JsonResponse
    {
        $event = (string) $request->input('event', '');
        $label = (string) $request->input('label', '');

        if (!in_array($event, self::CLIENT_EVENTS, true)) {
            return response()->json(['error' => 'bad_event'], 422);
        }
        if (mb_strlen($label) > 300) {
            $label = mb_substr($label, 0, 300);
        }

        if ($this->reader($request) && $this->firstInHalfAnHour($request, $event, $label)) {
            UsageRecorder::bump($event, $label);
        }

        return response()->json(['ok' => true], 202);
    }

    private function reader(Request $request): bool
    {
        $agent = (string) $request->userAgent();
        $origin = rtrim((string) $request->headers->get('Origin', ''), '/');

        return $agent !== ''
            && ! preg_match(self::NOT_A_READER, $agent)
            && in_array($origin, (array) config('ahg-ric.track_origins', []), true);
    }

    /** A page view counts once per visitor and page in 30 minutes; other events always count. */
    private function firstInHalfAnHour(Request $request, string $event, string $label): bool
    {
        if ($event !== 'page_view') {
            return true;
        }
        $visitor = hash_hmac('sha256', $request->ip() . '|' . $request->userAgent() . '|' . $label, (string) config('app.key'));

        return Cache::add('openric-track:' . $visitor, 1, now()->addMinutes(30));
    }
}
