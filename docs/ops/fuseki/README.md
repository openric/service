# Fuseki for OpenRiC (reference service and Workspace)

Both SPARQL stores run in one Apache Jena Fuseki container on this host, `fuseki`, with its data in `/var/lib/fuseki6`: the datasets `openric`, `openric-model`, `openric-workspace-live`, `openric_staging` and `ric`, each configured in `/var/lib/fuseki6/configuration/`, and the `ric` text index in `/var/lib/fuseki6/lucene-ric`.

## Fuseki 6.3.0, since 8 December 2026

The image is built here from the release's own server jar (Apache's SHA-512 checked on download), on Java 21, and started as the full server with its web interface (`FusekiServerUICmd`, as the release's `fuseki-server` script does):

    tar xzf apache-jena-fuseki-6.3.0.tar.gz --strip-components=1 apache-jena-fuseki-6.3.0/fuseki-server.jar apache-jena-fuseki-6.3.0/log4j2.properties
    docker build -t ahg/jena-fuseki:6.3.0 .

Run it as the owner of the data:

    docker run -d --name fuseki --user 100:101 --restart unless-stopped --memory 16g \
      -e JVM_ARGS=-Xmx8G \
      -p 127.0.0.1:3030:3030 \
      -v /var/lib/fuseki6:/fuseki ahg/jena-fuseki:6.3.0 --port=3030

The full server reads the run area exactly as 5.x did: `config.ttl`, every file in `configuration/`, and `shiro.ini` for sign-in. It listens on this host only (127.0.0.1); until 16 December 2026 it was also published on the virtual-machine bridge (192.168.122.1), which no VM used in the week before. Reads are open on `openric`, `openric-model` and `ric`; `openric-workspace-live` needs the admin login for every request, reads included (16 December 2026, a rule above `/**=anon` in `shiro.ini`; the Workspace sends the login on every call). `openric_staging`, unused, was set aside in `/var/lib/fuseki6/retired/` the same day. `/data`, `/update` and the admin pages (`/$/`) need the admin password, as before. `shiro.ini` holds that password and is readable by every account, so `/var/lib/fuseki6` is owned by 100:101 with mode 700.

## How it was moved

[switch-to-6.sh](switch-to-6.sh) did the move on 8 December 2026, with an outage of about a minute:

1. A new run area, `/var/lib/fuseki6`, with the live configuration and no data.
2. Every dataset exported from 5.6.0 as N-Quads while it ran.
3. Loaded into 6.3.0 on a private port, the `ric` text index rebuilt with Jena's `textindexer`, and the counts compared; only if all matched did it go on.
4. 5.6.0 stopped and kept as `fuseki-5.6.0`; 6.3.0 started on the live ports.

| Dataset | Quads | On disk before | After |
|---|---|---|---|
| openric | 34,928 | 304 MB | 5.5 MB |
| openric-model | 20,929 | 8.8 MB | 4.1 MB |
| openric-workspace-live | 145,732 | 7.1 GB | 49 MB |
| openric_staging | 51,380 | 90 MB | 13 MB |
| ric | 129,530 | 1.3 GB, text index 145 MB | 43 MB, text index 384 KB |

: The datasets before and after the reload

TDB2 never gives back the space of data replaced, so a reload into fresh datasets is the way to reclaim it.

Two findings from the move:

- **RDF-star.** Jena 6 follows RDF 1.2, which allows a quoted triple only as an object. `openric-model` held 49 statements, written by PSIS and Heratio for AI provenance, whose subject was a quoted triple. [rdf12-reifiers.py](rdf12-reifiers.py) rewrote them in RDF 1.2 form: one reifier per quoted triple (24 in all), `rdf:reifies` the triple, carrying the same statements. That is how SPARQL 1.2 reads `<< s p o >> :p :o`, so a query written that way still finds them.
- **The text index.** Jena's text index is not cleaned when data is replaced, so the old `ric` index answered mostly from data long gone: of 2,121 hits for "archives", 9 still existed. The rebuilt index matches the data. New writes, by SPARQL Update or the Graph Store Protocol, are indexed as they arrive; a bulk load is not, so run `textindexer` after one (as `switch-to-6.sh` does).

## Going back

The 5.6.0 container and its folder, `/var/lib/fuseki`, are untouched:

    docker stop fuseki && docker rm fuseki && docker rename fuseki-5.6.0 fuseki && docker update --restart=unless-stopped fuseki && docker start fuseki

Writes made after the move would then be missing from 5.6.0; the Workspace's nightly full sync puts its graphs back, and the reference service's `openric:rebuild-graph` rebuilds its own.

## Earlier versions

[5.6.0/](5.6.0/) is the recipe for 5.6.0 (7 to 8 December 2026), built from the `stain/jena-docker` jena-fuseki Dockerfile. It needs `--user 100:101` and the `sessionStorageEnabled = false` line in `shiro.ini`, or every request that signs in fails with "No SessionManager". It replaced 5.1.0, which left one read lock behind for every read, so a dataset stopped answering after about 65,535 reads ("Maximum lock count exceeded").
