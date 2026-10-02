{{-- Selector de color del formulario: tonos sugeridos, selector nativo y código hexadecimal sincronizados con la ficha de vista previa. --}}
<script>
    $(function () {
        const hexPattern = /^#?([0-9a-f]{6})$/i;

        function paint(hex) {
            const n = parseInt(hex.slice(1), 16);
            $('#colorDot').css('background', hex);
            $('#colorHex').text(hex);
            $('#colorRgb').text('rgb(' + (n >> 16) + ', ' + ((n >> 8) & 255) + ', ' + (n & 255) + ')');
            $('#colorPicker').val(hex.toLowerCase());
            $('#colorPresets .swatch-btn').each(function () {
                $(this).toggleClass('is-selected', $(this).data('color').toUpperCase() === hex);
            });
        }

        function normalize(value) {
            const match = hexPattern.exec((value || '').trim());
            return match ? '#' + match[1].toUpperCase() : null;
        }

        // Tono sugerido.
        $(document).on('click', '#colorPresets .swatch-btn', function () {
            const hex = String($(this).data('color')).toUpperCase();
            $('#colorCode').val(hex);
            paint(hex);
        });

        // Código escrito a mano.
        $(document).on('input', '#colorCode', function () {
            const hex = normalize($(this).val());
            if (hex) {
                paint(hex);
            }
        });

        // Selector nativo.
        $(document).on('input', '#colorPicker', function () {
            const hex = $(this).val().toUpperCase();
            $('#colorCode').val(hex);
            paint(hex);
        });

        // Eventos nativos de Bootstrap 5: la ficha se pinta con el color del formulario recién abierto.
        document.getElementById('formDrawer').addEventListener('shown.bs.offcanvas', function () {
            const hex = normalize($('#colorCode').val());
            if (hex) {
                paint(hex);
            }
        });
    });
</script>
