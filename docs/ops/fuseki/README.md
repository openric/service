# Fuseki for OpenRiC (reference service and Workspace)

Both SPARQL stores run in one Apache Jena Fuseki container on this host, `fuseki`, with its data in `/var/lib/fuseki` (datasets `openric`, `openric-model`, `openric-workspace-live` and others, each configured in `/var/lib/fuseki/configuration/`).

Since 7 December 2026 it runs Fuseki 5.6.0. Fuseki 5.1.0 (the last `stain/jena-fuseki` image) left one read lock behind for every read, so a dataset stopped answering after about 65,535 reads ("Maximum lock count exceeded"); the Workspace's nightly sync reached that in about a week.

The image is built here from the `stain/jena-docker` jena-fuseki Dockerfile, with the Fuseki version and Apache's SHA-512 changed:

    docker build -t ahg/jena-fuseki:5.6.0 docs/ops/fuseki

and run as the owner of the data (the image's own fuseki user has a different id):

    docker run -d --name fuseki --user 100:101 --restart unless-stopped --memory 16g \
      --env-file <file with JVM_ARGS=-Xmx8G and ADMIN_PASSWORD> \
      -p 127.0.0.1:3030:3030 -p 192.168.122.1:3030:3030 \
      -v /var/lib/fuseki:/fuseki ahg/jena-fuseki:5.6.0

`/var/lib/fuseki/shiro.ini` is the live sign-in file (the one here is only the template for a new installation). Fuseki 5.6.0 needs the `sessionStorageEnabled = false` line, as here, or every request that signs in fails with "No SessionManager".

The 5.1.0 container is kept, stopped, as `fuseki-5.1.0`. To go back: stop and rename `fuseki`, rename `fuseki-5.1.0` to `fuseki`, set its restart policy to `unless-stopped` and start it.
