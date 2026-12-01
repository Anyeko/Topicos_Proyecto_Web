{{-- Estilos del seguimiento de comentarios de los vecinos. --}}
<style>
    .cm-summary { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
    .cm-chip { padding: .35rem .85rem; font-size: .82rem; color: var(--rsu-muted); background: #fff; border: 1px solid var(--rsu-line); border-radius: 999px; }
    .cm-chip b { color: var(--rsu-ink); font-size: .95rem; }
    .cm-chip.is-pending b { color: #b45309; }
    .cm-chip.is-reviewing b { color: #0372ae; }
    .cm-chip.is-attended b { color: #15803d; }

    .cm-zone { margin-bottom: 1rem; background: #fff; border: 1px solid var(--rsu-line); border-radius: 16px; overflow: hidden; }
    .cm-zone > summary { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .85rem 1.1rem; cursor: pointer; list-style: none; background: #f8fafc; }
    .cm-zone > summary::-webkit-details-marker { display: none; }
    .cm-zone-name { font-size: 1rem; font-weight: 800; color: var(--rsu-ink); }
    .cm-zone-name i { color: var(--rsu-brand-700); margin-right: .35rem; }
    .cm-zone-badges { display: flex; gap: .4rem; flex-wrap: wrap; }
    .cm-badge { display: inline-block; padding: .2rem .7rem; font-size: .74rem; font-weight: 800; color: #475569; background: #e2e8f0; border-radius: 999px; white-space: nowrap; }
    .cm-badge.is-pending { color: #92400e; background: #fef3c7; }
    .cm-badge.is-reviewing { color: #075985; background: #e0f2fe; }
    .cm-badge.is-attended { color: #166534; background: #dcfce7; }

    .cm-list { display: grid; gap: .85rem; padding: 1rem; }
    .cm-card { padding: 1rem 1.1rem; background: #fff; border: 1px solid var(--rsu-line); border-left: 5px solid #cbd5e1; border-radius: 14px; }
    .cm-card.is-pending { border-left-color: #f59e0b; }
    .cm-card.is-reviewing { border-left-color: #0372ae; }
    .cm-card.is-attended { border-left-color: #22a05a; }
    .cm-card header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: .6rem; }
    .cm-who { display: flex; align-items: center; gap: .7rem; }
    .cm-avatar { display: grid; place-items: center; width: 38px; height: 38px; font-size: .8rem; font-weight: 800; color: var(--rsu-brand-700); background: var(--rsu-brand-50); border-radius: 50%; }
    .cm-who b { display: block; color: var(--rsu-ink); }
    .cm-who small, .cm-when small { display: block; color: var(--rsu-muted); font-size: .74rem; }
    .cm-when { text-align: right; white-space: nowrap; }
    .cm-when b { display: block; font-size: .85rem; color: var(--rsu-ink); }
    .cm-body { margin: 0 0 .7rem; white-space: normal; word-break: break-word; color: var(--rsu-text); }
    .cm-images { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .8rem; }
    .cm-thumb { width: 110px; height: 78px; object-fit: cover; border: 1px solid var(--rsu-line); border-radius: 10px; }

    .cm-location { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem .85rem; margin-bottom: .8rem; padding: .6rem .8rem; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 12px; }
    .cm-loc-icon { display: grid; place-items: center; width: 34px; height: 34px; color: #fff; background: #0372ae; border-radius: 50%; }
    .cm-loc-text { flex: 1 1 200px; min-width: 0; }
    .cm-loc-text b { display: block; font-size: .85rem; color: var(--rsu-ink); }
    .cm-loc-text small { display: block; font-size: .76rem; color: var(--rsu-muted); }
    .cm-loc-zone { padding: .15rem .65rem; font-size: .72rem; font-weight: 800; border-radius: 999px; white-space: nowrap; }
    .cm-loc-zone.is-inside { color: #166534; background: #dcfce7; }
    .cm-loc-zone.is-outside { color: #92400e; background: #fef3c7; }
    #cmMap { height: min(60vh, 460px); border-radius: 12px; border: 1px solid var(--rsu-line); }
    .cm-map-legend { display: flex; flex-wrap: wrap; gap: .4rem 1.1rem; font-size: .76rem; color: var(--rsu-muted); }
    .cm-pin { display: grid; place-items: center; width: 34px; height: 34px; color: #fff; font-size: 1rem; background: #e11d48; border: 3px solid #fff; border-radius: 50% 50% 50% 0; box-shadow: 0 2px 8px rgba(15, 23, 42, .35); transform: rotate(-45deg); }
    .cm-pin i { transform: rotate(45deg); }

    .cm-context { margin-bottom: .8rem; padding: .7rem .9rem; background: #f8fafc; border: 1px solid var(--rsu-line); border-radius: 12px; }
    .cm-ctx-title { margin-bottom: .45rem; font-size: .72rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--rsu-brand-700); }
    .cm-ctx-title i { margin-right: .3rem; }
    .cm-context dl { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem .9rem; margin: 0; }
    .cm-context dl .wide { grid-column: span 2; }
    .cm-context dt { font-size: .68rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--rsu-muted); }
    .cm-context dd { margin: 0; font-size: .85rem; font-weight: 600; color: var(--rsu-ink); }
    .cm-none { margin: 0; font-size: .85rem; color: var(--rsu-muted); }
    .cm-tour { display: inline-block; padding: .1rem .55rem; font-size: .72rem; font-weight: 800; color: #475569; background: #e2e8f0; border-radius: 999px; }
    .cm-tour.is-running { color: #fff; background: #0372ae; }
    .cm-tour.is-paused { color: #fff; background: #d97706; }
    .cm-tour.is-finished { color: #fff; background: #64748b; }

    .cm-card footer { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
    .cm-status-box { display: flex; align-items: center; gap: .6rem; margin: 0; }
    .cm-status-box span { font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--rsu-muted); }
    .cm-status-box select { min-width: 150px; }
    .cm-reviewer { color: var(--rsu-muted); font-size: .76rem; }
    .cm-more { margin: 0; text-align: center; font-size: .8rem; color: var(--rsu-muted); }
    .cm-empty { text-align: center; padding: 2.5rem 1rem; color: var(--rsu-muted); }
    .cm-empty i { font-size: 2rem; color: var(--rsu-soft); }
    @media (max-width: 767.98px) { .cm-context dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } .cm-context dl .wide { grid-column: span 2; } }
</style>
