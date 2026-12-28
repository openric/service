#!/usr/bin/env bash
#
# Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
# Email: johan@plainsailingisystems.co.za
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# bin/check-freshness must pass a current service and fail, naming the cause,
# on a stale command, a command that never succeeded, an empty schedule (the
# v0.18.13 fault), a stale graph, a version other than the released one, an
# unreachable service, a database route that fails and a built asset that is refused.
set -euo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
work=$(mktemp -d); pid=
trap '[[ -n $pid ]] && kill $pid 2>/dev/null; rm -rf "$work"' EXIT
port=$(python3 -I -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')
python3 -I - "$port" "$work" <<'PY' &
import http.server, sys, pathlib
port, work = int(sys.argv[1]), pathlib.Path(sys.argv[2])
class H(http.server.BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_GET(self):
        # The route and the asset answer with the status written in agents.code and asset.code (200 when absent).
        code = lambda name: int((work / name).read_text()) if (work / name).exists() else 200
        if '/agents' in self.path:
            self.send_response(code('agents.code')); self.end_headers(); self.wfile.write(b'{}'); return
        if self.path == '/build/manifest.json':
            self.send_response(200); self.end_headers(); self.wfile.write(b'{"resources/css/app.css":{"file":"assets/app.css"}}'); return
        if self.path.startswith('/build/'):
            self.send_response(code('asset.code')); self.end_headers(); self.wfile.write(b'x'); return
        f = work / ('health.json' if self.path.endswith('/health') else 'desc.json')
        self.send_response(200); self.send_header('Content-Type', 'application/json'); self.end_headers()
        self.wfile.write(f.read_bytes())
http.server.ThreadingHTTPServer(('127.0.0.1', port), H).serve_forever()
PY
pid=$!
sleep 1
B="http://127.0.0.1:$port/api/ric/v1"
ok='{"stale":false,"last_success":"2026-11-28T01:00:26+00:00"}'

case_() {  # case_ <want-exit> <expect-text> <health> <desc>
  printf '%s' "$3" >"$work/health.json"; printf '%s' "$4" >"$work/desc.json"
  local rc=0 out; out=$(BASE="$B" "$root/bin/check-freshness" 2>&1) || rc=$?
  [[ $rc -eq $1 ]] && grep -q "$2" <<<"$out" || { echo "FAIL (want exit $1 and '$2'):"; echo "$out"; exit 1; }
  echo "ok: exit $rc, $2"
}
fresh_desc='{"sparql_graph":{"stale":false,"built_at":"x","checked_at":"x"}}'
case_ 0 'current' "{\"status\":\"ok\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" "$fresh_desc"
case_ 1 'openric:daily-digest is stale (last success: never)' "{\"status\":\"ok\",\"scheduled\":{\"openric:rebuild-graph\":$ok,\"openric:daily-digest\":{\"stale\":true,\"last_success\":null}}}" "$fresh_desc"
case_ 1 'lists no scheduled commands' '{"status":"ok","scheduled":[]}' "$fresh_desc"
case_ 1 'SPARQL graph is stale' "{\"status\":\"ok\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" '{"sparql_graph":{"stale":true,"built_at":"2026-10-26","checked_at":"2026-10-26"}}'
case_ 1 'status is degraded' "{\"status\":\"degraded\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" "$fresh_desc"
printf '%s' "{\"status\":\"ok\",\"version\":\"0.19.4\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" >"$work/health.json"
for want in '0 at version 0.19.4' '1 runs version 0.19.4, not the released 0.19.5'; do
  rc=0; out=$(EXPECT_VERSION=$([[ $want == 0* ]] && echo 0.19.4 || echo 0.19.5) BASE="$B" "$root/bin/check-freshness" 2>&1) || rc=$?
  [[ $rc -eq ${want%% *} ]] && grep -q "${want#* }" <<<"$out" || { echo "FAIL (want exit ${want%% *} and '${want#* }'):"; echo "$out"; exit 1; }
  echo "ok: exit $rc, ${want#* }"
done
echo 500 >"$work/agents.code"
case_ 1 'GET /agents?limit=1 answered 500' "{\"status\":\"ok\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" "$fresh_desc"
rm "$work/agents.code"; echo 403 >"$work/asset.code"
case_ 1 'GET /build/assets/app.css answered 403' "{\"status\":\"ok\",\"scheduled\":{\"openric:rebuild-graph\":$ok}}" "$fresh_desc"
rm "$work/asset.code"
kill $pid; wait $pid 2>/dev/null || true; pid=
rc=0; out=$(BASE="$B" "$root/bin/check-freshness" 2>&1) || rc=$?
[[ $rc -eq 1 ]] && grep -q 'did not answer' <<<"$out" || { echo "FAIL: unreachable service"; echo "$out"; exit 1; }
echo "ok: exit 1, an unreachable service"
