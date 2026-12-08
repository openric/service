#!/usr/bin/env python3
# Copyright (C) 2026 Johan Pieterse, Plain Sailing Information Systems. Part of the OpenRiC reference service
# (github.com/openric/service), licensed under the GNU Affero General Public License v3 or later.
"""N-Quads with RDF-star quoted triples as subjects (<<( s p o )>> p o g .) to RDF 1.2, which allows a triple term only as an
object: one reifier per quoted triple and graph, rdf:reifies the triple term, carrying the same statements. This is how SPARQL
1.2 reads << s p o >> :p :o. Usage: rdf12-reifiers.py in.nq out.nq"""
import re, sys
TOK = r'<[^>]*>|"(?:[^"\\]|\\.)*"(?:@[A-Za-z-]+|\^\^<[^>]*>)?|_:\S+'
out, reif = [], {}
for line in open(sys.argv[1], encoding='utf-8'):
    m = re.match(r'^<<\((.*?)\)>>\s+(.*)$', line.rstrip('\n'))
    if not m:
        out.append(line.rstrip('\n')); continue
    term, rest = m.group(1).strip(), m.group(2)
    toks = re.findall(TOK, rest)
    graph = toks[2] if len(toks) == 3 else ''
    if (term, graph) not in reif:
        reif[(term, graph)] = f'_:reif{len(reif)}'
        out.append(' '.join(x for x in [reif[(term, graph)], '<http://www.w3.org/1999/02/22-rdf-syntax-ns#reifies>', f'<<( {term} )>>', graph, '.'] if x))
    out.append(f'{reif[(term, graph)]} {rest}')
open(sys.argv[2], 'w', encoding='utf-8').write('\n'.join(out) + '\n')
print(f'  openric-model: {len(reif)} quoted triples as RDF 1.2 reifiers')
