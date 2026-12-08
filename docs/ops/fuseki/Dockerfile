# Copyright (C) 2026 Johan Pieterse, Plain Sailing Information Systems. Part of the OpenRiC reference service
# (github.com/openric/service), licensed under the GNU Affero General Public License v3 or later.
# Apache Jena Fuseki 6.3.0 for the OpenRiC stores: the release's own server jar, started as its full server (FusekiServerUICmd, as the release's fuseki-server script does) (SHA-512 checked against Apache's on download),
# on Java 21. Configuration and data in /fuseki, run as the data's owner (docker run --user 100:101).
FROM eclipse-temurin:21-jre-alpine
RUN apk -U upgrade && apk add --no-cache tini curl && rm -rf /var/cache/apk/*
COPY fuseki-server.jar log4j2.properties /jena-fuseki/
ENV FUSEKI_BASE=/fuseki JVM_ARGS=-Xmx2g
WORKDIR /fuseki
EXPOSE 3030
ENTRYPOINT ["/sbin/tini", "--", "sh", "-c", "exec java $JVM_ARGS -Dlog4j.configurationFile=/jena-fuseki/log4j2.properties -cp /jena-fuseki/fuseki-server.jar org.apache.jena.fuseki.main.cmds.FusekiServerUICmd \"$@\"", "fuseki"]
CMD ["--port=3030"]
