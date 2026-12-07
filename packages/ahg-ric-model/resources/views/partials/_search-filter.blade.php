{{--
  Client-side filter for a server-rendered list.

  Usage (wrap the table in a data-ric-filter element):

      <div data-ric-filter>
        @include('ahg-ric-model::partials._search-filter', ['placeholder' => 'Filter entities'])
        <table>
          <tbody>
            <tr data-search="{{ strtolower($row['id'].' '.$row['name'].' '.$row['def']) }}"> ... </tr>

  Progressively enhanced: without JavaScript every row shows and the input
  does nothing. Plain script, no framework: the site's Content-Security-Policy
  forbids eval, which the Alpine.js build used before needed, so the filter
  had silently stopped working.
--}}
@php
    $placeholder = $placeholder ?? 'Filter…';
    $totalLabel  = $totalLabel  ?? 'items';
@endphp

<div class="mb-3" role="search">
    <div class="input-group input-group-sm">
        <span class="input-group-text" aria-hidden="true">Filter</span>
        <input type="search" data-ric-filter-input class="form-control" placeholder="{{ $placeholder }}"
               aria-label="{{ $placeholder }}" autocomplete="off">
    </div>
    <p class="small text-muted mt-1 mb-0" data-ric-filter-count aria-live="polite" data-label="{{ $totalLabel }}"></p>
</div>
<div class="alert alert-light border small" data-ric-filter-empty role="status" hidden>
    No {{ $totalLabel }} match this filter.
</div>

<script>
(function () {
    var box = document.currentScript.closest('[data-ric-filter]');
    if (!box) { return; }
    var input = box.querySelector('[data-ric-filter-input]');
    var count = box.querySelector('[data-ric-filter-count]');
    var empty = box.querySelector('[data-ric-filter-empty]');
    function rows() { return Array.prototype.slice.call(box.querySelectorAll('tbody > tr[data-search]')); }
    function apply() {
        var needle = input.value.trim().toLowerCase(), all = rows(), shown = 0;
        all.forEach(function (row) {
            var show = needle === '' || (row.getAttribute('data-search') || '').indexOf(needle) !== -1;
            row.hidden = !show;
            if (show) { shown++; }
        });
        var label = count.getAttribute('data-label');
        count.textContent = needle === '' ? label + ': ' + all.length : shown + ' of ' + all.length + ' ' + label + ' shown';
        empty.hidden = !(needle !== '' && shown === 0);
    }
    input.addEventListener('input', apply);
    document.addEventListener('DOMContentLoaded', apply);
    apply();
})();
</script>
