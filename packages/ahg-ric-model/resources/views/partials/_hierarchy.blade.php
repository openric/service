{{--
  Expandable RiC-CM class hierarchy.

  Progressive enhancement: built on native <details>/<summary>, so keyboard
  navigation, expand/collapse, and screen-reader semantics work with zero
  JS. A few lines of plain script remember each node's open/closed state
  in sessionStorage, so a user's expansions survive page navigation. It is a
  nested list, not an ARIA tree: that role promises arrow-key handling the
  page does not have.

  Call sites pass `$nodes` (the tree shape returned by
  OntologyService::getHierarchy()) and `$version`.
--}}
@php
    $nodes   = $nodes   ?? [];
    $version = $version ?? config('ahg-ric-model.versions.latest');
@endphp

<script>
    /*
     * Remember each node's open or closed state for the session. Plain script:
     * the site's Content-Security-Policy forbids eval, which the Alpine.js
     * build used before needed, so the state was silently never kept.
     * Runs once however many times this partial is included.
     */
    if (!window.ricHierarchyInit) {
        window.ricHierarchyInit = true;
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('details.ric-tree-node[data-node-id]').forEach(function (el) {
                try {
                    var stored = sessionStorage.getItem('ric-tree:' + el.dataset.nodeId);
                    if (stored === 'open') { el.open = true; }
                    if (stored === 'closed') { el.open = false; }
                } catch (e) { /* storage disabled: harmless */ }
                el.addEventListener('toggle', function () {
                    try { sessionStorage.setItem('ric-tree:' + el.dataset.nodeId, el.open ? 'open' : 'closed'); } catch (e) { /* storage disabled */ }
                });
            });
        });
    }
</script>

<style>
    .ric-tree { list-style: none; padding-left: 0; margin: 0; }
    .ric-tree ul { list-style: none; padding-left: 1.1rem; margin: 0; border-left: 1px dashed #dee2e6; }
    .ric-tree-node { margin: 0.1rem 0; }
    .ric-tree-node > summary { cursor: pointer; padding: 0.15rem 0.25rem; border-radius: 0.2rem; list-style: none; }
    .ric-tree-node > summary::-webkit-details-marker { display: none; }
    .ric-tree-node > summary::before {
        content: "▶"; display: inline-block; width: 1em; color: #adb5bd;
        transition: transform 0.12s ease-in-out;
    }
    .ric-tree-node[open] > summary::before { transform: rotate(90deg); }
    .ric-tree-leaf { display: inline-block; width: 1em; color: transparent; }
    .ric-tree-node > summary:hover { background: #f8f9fa; }
    .ric-tree-node > summary:focus-visible { outline: 2px solid #1c7ed6; outline-offset: 1px; }
</style>

<ul class="ric-tree">
    @foreach ($nodes as $node)
        @include('ahg-ric-model::partials._hierarchy-node', ['node' => $node, 'version' => $version])
    @endforeach
</ul>
