{{--
    Vuelve a pedir los datos del listado (window.crudTable) cada $seconds segundos (10 por defecto): lo que llega desde la calle, como una
    incidencia reportada con la app, aparece solo sin recargar la página. Se pausa si la pestaña está oculta o hay un formulario abierto, y
    conserva la página, el orden y los filtros. El aviso «Procesando» no se muestra en estas actualizaciones de fondo.
--}}
<style>
    .is-silent .dt-processing, .is-silent .dataTables_processing { display: none !important; }
</style>
<script>
    $(function () {
        const every = {{ (int) ($seconds ?? 10) }} * 1000;

        setInterval(function () {
            if (document.hidden || !window.crudTable || document.querySelector('#formDrawer.show')) {
                return;
            }

            const $wrapper = $(window.crudTable.table().container());
            $wrapper.addClass('is-silent');
            window.crudTable.one('draw.dt', function () { $wrapper.removeClass('is-silent'); });
            window.crudTable.ajax.reload(null, false);
        }, every);
    });
</script>
