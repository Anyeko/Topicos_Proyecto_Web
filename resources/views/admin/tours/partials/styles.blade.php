{{-- Estilos de los recorridos (lista, detalle, en vivo) y las incidencias. --}}
<style>
    .tr-badge { display: inline-block; padding: .2rem .7rem; font-size: .74rem; font-weight: 800; color: #fff; background: #64748b; border-radius: 999px; white-space: nowrap; }
    .tr-badge.tr-running { background: #0372ae; }
    .tr-badge.tr-paused { background: #d97706; }
    .tr-badge.tr-finished { background: #64748b; }
    .tr-badge.tr-incident { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    table.dataTable td .tr-badge + small { display: block; margin-top: .1rem; color: var(--rsu-soft); font-size: .72rem; }
    .tr-incs { display: inline-flex; align-items: center; gap: .3rem; font-weight: 800; color: #c2410c; }
    .tr-note { display: inline-block; max-width: 280px; white-space: normal; }
    .inc-thumb { width: 64px; height: 44px; object-fit: cover; border-radius: 8px; border: 1px solid var(--rsu-line); }

    /* Detalle del recorrido: mapa a la izquierda, datos a la derecha. */
    .tr-layout { display: grid; grid-template-columns: minmax(0, 1fr) 390px; gap: 1rem; align-items: start; }
    @media (max-width: 1199.98px) { .tr-layout { grid-template-columns: minmax(0, 1fr); } }
    .tr-map-card .card-body { padding: 0; position: relative; }
    .tr-map { height: 72vh; min-height: 480px; border-radius: 14px; z-index: 0; }
    .tr-legend { display: flex; flex-wrap: wrap; gap: .4rem 1rem; padding: .7rem 1rem; font-size: .8rem; color: var(--rsu-muted); border-top: 1px solid var(--rsu-line); }
    .tr-legend i { display: inline-block; width: 22px; height: 0; border-top: 4px solid; border-radius: 3px; margin-right: .35rem; vertical-align: middle; }
    .tr-legend .lg-route { border-color: #0372ae; }
    .tr-legend .lg-out { border-color: #e11d48; }
    .tr-legend .lg-zone { border-color: #16a34a; }
    .tr-side .card { margin-bottom: 1rem; }
    /* AdminLTE le pone «float: left» a .card-title: sin quitarlo, el contenido de la tarjeta se acomoda a su lado en vez de ir debajo. */
    .tr-side .card-title { float: none; display: block; margin: 0 0 .7rem; font-size: .8rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--rsu-muted); }
    .tr-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; }
    .tr-stat { background: #f4f8fd; border-radius: 12px; padding: .6rem .8rem; }
    .tr-stat b { display: block; font-size: 1.05rem; color: var(--rsu-ink); }
    .tr-stat small { color: var(--rsu-muted); }
    .tr-stat.is-warn b { color: #c2410c; }
    .tr-list { list-style: none; margin: 0; padding: 0; }
    .tr-list li { display: flex; gap: .6rem; padding: .5rem 0; border-top: 1px solid var(--rsu-line); font-size: .86rem; }
    .tr-list li:first-child { border-top: 0; padding-top: 0; }
    .tr-list .tr-ico { flex: none; width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; background: var(--rsu-brand-50); color: var(--rsu-brand-700); font-size: .85rem; }
    .tr-list .tr-ico.is-inc { background: #fff7ed; color: #c2410c; }
    .tr-list .tr-ico.is-rate { background: #fffbeb; color: #d97706; }
    /* Calificación de los vecinos: el promedio con sus estrellas y, en la lista de recorridos, el promedio con la cantidad. */
    .tr-rating-head { display: flex; align-items: baseline; gap: .55rem; margin-bottom: .6rem; }
    .tr-rating-head b { font-size: 1.6rem; line-height: 1; color: var(--rsu-ink); }
    .tr-rating-head small { color: var(--rsu-muted); }
    .tr-stars { color: #f59e0b; font-size: .95rem; letter-spacing: .1rem; }
    .tr-rate { color: #b45309; font-weight: 700; white-space: nowrap; }
    .tr-rate i { color: #f59e0b; }
    .tr-rate small { color: var(--rsu-muted); font-weight: 600; }
    .tr-list small { display: block; color: var(--rsu-muted); }
    .tr-list a { color: var(--rsu-brand-700); font-weight: 700; }
    .tr-list li.is-target { background: #fffbeb; border-radius: 10px; padding-left: .5rem; }
    .tr-list .inc-thumb { margin-top: .35rem; }
    .tr-empty { color: var(--rsu-muted); font-size: .86rem; margin: 0; }
    .tr-note-box { font-size: .88rem; color: var(--rsu-text); margin: 0; white-space: pre-line; }

    /* Marcadores del mapa */
    .tr-pin { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; color: #fff; font-size: 1rem; border: 3px solid #fff; box-shadow: 0 2px 8px rgba(15, 23, 42, .4); }
    .tr-pin.pin-inc { background: #ea580c; }
    .tr-pin.pin-start { background: #16a34a; width: 26px; height: 26px; font-size: .8rem; }
    .tr-pin.pin-end { background: #e11d48; width: 26px; height: 26px; font-size: .8rem; }
    .tr-pin.pin-truck { background: #0372ae; }
    .tr-pin.pin-truck.is-paused { background: #d97706; }
    .tr-pin.pin-truck.is-lost { background: #64748b; }
    .tr-pin.pin-truck.is-outside { box-shadow: 0 0 0 4px rgba(225, 29, 72, .55), 0 2px 8px rgba(15, 23, 42, .4); }
    .tr-popup img { display: block; max-width: 220px; border-radius: 8px; margin-top: .4rem; }
    .tr-popup small { color: #64748b; }

    /* Recorridos en vivo */
    .lv-layout { display: grid; grid-template-columns: 360px minmax(0, 1fr); gap: 1rem; align-items: start; }
    @media (max-width: 991.98px) { .lv-layout { grid-template-columns: minmax(0, 1fr); } }
    .lv-list { display: flex; flex-direction: column; gap: .7rem; max-height: 76vh; overflow: auto; }
    .lv-card { border: 1px solid var(--rsu-line); border-radius: 14px; padding: .8rem .9rem; background: #fff; cursor: pointer; }
    .lv-card:hover, .lv-card.is-active { border-color: var(--rsu-brand-600); box-shadow: 0 0 0 3px rgba(3, 114, 174, .12); }
    .lv-card h3 { margin: 0; font-size: 1rem; font-weight: 800; display: flex; justify-content: space-between; gap: .5rem; align-items: center; }
    .lv-card p { margin: .15rem 0 0; font-size: .82rem; color: var(--rsu-muted); }
    .lv-alert { display: inline-flex; align-items: center; gap: .35rem; margin-top: .45rem; padding: .2rem .6rem; border-radius: 8px; font-size: .76rem; font-weight: 800; }
    .lv-alert.is-out { background: #ffe4e6; color: #be123c; }
    .lv-alert.is-lost { background: #e2e8f0; color: #475569; }
    .lv-alert.is-pause { background: #fef3c7; color: #b45309; }
    .lv-alert.is-ok { background: #e6f6ec; color: #15803d; }
    .lv-empty { text-align: center; padding: 2.2rem 1rem; color: var(--rsu-muted); }
    .lv-empty i { font-size: 2rem; color: var(--rsu-soft); display: block; margin-bottom: .4rem; }
    .lv-updated { font-size: .82rem; color: var(--rsu-muted); align-self: center; }
</style>
