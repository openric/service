#!/bin/bash
# Copyright (C) 2026 Johan Pieterse, Plain Sailing Information Systems. Part of the OpenRiC reference service
# (github.com/openric/service), licensed under the GNU Affero General Public License v3 or later.
# Fuseki 5.6.0 -> 6.3.0 for the OpenRiC stores (plan: OpenRiC docs/plans/2026-12-07-fuseki-6.md). Run as a member of the docker group; it was run on 8 December 2026.
# 1. a new run area /var/lib/fuseki6 with the live configuration and no data; 2. export every dataset from 5.6.0 while it runs;
# 3. load them into 6.3.0 on a private port (RDF-star subjects in openric-model rewritten as RDF 1.2 reifiers), rebuild the ric
# text index, compare counts; 4. only if all match: stop 5.6.0 (kept as fuseki-5.6.0, its folder untouched), start 6.3.0 on the
# live ports. Any failure before step 4 leaves live as it was.
set -euo pipefail
S=${WORK:?set WORK to a folder for the export}
N=/var/lib/fuseki6
D=$S/switch-dump
SETS="openric openric-model openric-workspace-live openric_staging ric"
count='query=SELECT (COUNT(*) AS ?n) WHERE { { ?s ?p ?o } UNION { GRAPH ?g { ?s ?p ?o } } }'
n() { curl -sf --max-time 300 -H 'Accept: text/csv' --data-urlencode "$count" "$1/$2/query" | tail -1 | tr -d '\r'; }

echo "1. run area $N"
docker run --rm -v /var/lib:/host alpine:3 sh -c "test ! -e /host/fuseki6 && mkdir -p /host/fuseki6/databases /host/fuseki6/lucene-ric /host/fuseki6/logs /host/fuseki6/backups \
  && cp -a /host/fuseki/config.ttl /host/fuseki/shiro.ini /host/fuseki/templates /host/fuseki/system_files /host/fuseki6/ \
  && mkdir /host/fuseki6/configuration && cp -a /host/fuseki/configuration/*.ttl /host/fuseki6/configuration/ \
  && chown -R 100:101 /host/fuseki6 && chmod 700 /host/fuseki6"

echo "2. export from 5.6.0"
rm -rf "$D" && mkdir -p "$D"
for d in $SETS; do
  curl -sf --max-time 900 -H 'Accept: application/n-quads' -o "$D/$d.nq" "http://127.0.0.1:3030/$d"
  echo "  $d: $(wc -l < "$D/$d.nq") quads, live count $(n http://127.0.0.1:3030 $d)"
done
python3 "$(dirname "$0")/rdf12-reifiers.py" "$D/openric-model.nq" "$D/openric-model.load.nq"

echo "3. load into 6.3.0 on 127.0.0.1:3132"
docker rm -f fuseki6-load >/dev/null 2>&1 || true
docker run -d --name fuseki6-load --user 100:101 -p 127.0.0.1:3132:3030 -e JVM_ARGS=-Xmx8G -v $N:/fuseki ahg/jena-fuseki:6.3.0 --port=3030 >/dev/null
for i in $(seq 1 60); do curl -sf -o /dev/null --max-time 2 http://127.0.0.1:3132/\$/ping && break; sleep 2; done
PW=$(docker exec fuseki sed -nE 's/^admin *= *([^,]+).*/\1/p' /fuseki/shiro.ini | tr -d ' ')
for d in $SETS; do
  f="$D/$d.nq"; [ "$d" = openric-model ] && f="$D/openric-model.load.nq"
  curl -sf --max-time 1800 -u "admin:$PW" -X POST -H 'Content-Type: application/n-quads' --data-binary @"$f" "http://127.0.0.1:3132/$d/data" >/dev/null
done
docker stop fuseki6-load >/dev/null
docker run --rm --user 100:101 -v $N:/fuseki --entrypoint java ahg/jena-fuseki:6.3.0 -Xmx4g -cp /jena-fuseki/fuseki-server.jar \
  org.apache.jena.query.text.cmd.textindexer --desc=/fuseki/configuration/ric.ttl 2>&1 | grep indexed
docker start fuseki6-load >/dev/null
for i in $(seq 1 60); do curl -sf -o /dev/null --max-time 2 http://127.0.0.1:3132/\$/ping && break; sleep 2; done
ok=1
for d in $SETS; do
  want=$(wc -l < "$D/$d.nq"); [ "$d" = openric-model ] && want=$(wc -l < "$D/openric-model.load.nq")
  got=$(n http://127.0.0.1:3132 $d); echo "  $d: loaded $got, expected $want"; [ "$got" = "$want" ] || ok=0
done
[ $ok = 1 ] || { echo "counts differ: live left as it was"; docker rm -f fuseki6-load >/dev/null; exit 1; }
docker rm -f fuseki6-load >/dev/null

echo "4. switch"
docker stop fuseki >/dev/null && docker rename fuseki fuseki-5.6.0 && docker update --restart=no fuseki-5.6.0 >/dev/null
docker inspect fuseki-5.6.0 -f '{{range .Config.Env}}{{println .}}{{end}}' | grep -E '^JVM_ARGS=' > "$S/fuseki6.env"
docker run -d --name fuseki --user 100:101 --restart unless-stopped --memory 16g --env-file "$S/fuseki6.env" \
  -p 127.0.0.1:3030:3030 -p 192.168.122.1:3030:3030 -v $N:/fuseki ahg/jena-fuseki:6.3.0 --port=3030 >/dev/null
rm -f "$S/fuseki6.env"
for i in $(seq 1 60); do curl -sf -o /dev/null --max-time 2 http://127.0.0.1:3030/\$/ping && break; sleep 2; done
for d in $SETS; do echo "  $d: $(n http://127.0.0.1:3030 $d)"; done
echo "  workspace endpoint: $(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: text/csv' --data-urlencode 'query=SELECT * WHERE {?s ?p ?o} LIMIT 1' https://workspace.openric.org/api/ric/v1/sparql)"
echo "  anonymous write: $(curl -s -o /dev/null -w '%{http_code}' -X PUT -H 'Content-Type: application/n-triples' --data-binary '' 'http://127.0.0.1:3030/openric/data?graph=urn:x')"
echo "Back: docker stop fuseki && docker rm fuseki && docker rename fuseki-5.6.0 fuseki && docker update --restart=unless-stopped fuseki && docker start fuseki"
