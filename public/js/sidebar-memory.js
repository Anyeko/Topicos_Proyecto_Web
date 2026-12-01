/*
 * Menú lateral: varios sectores abiertos a la vez y memoria entre páginas.
 *
 * AdminLTE deja abierto solo el sector de la página actual cada vez que se carga una página. Aquí se guarda (en este navegador) qué
 * sectores dejó abiertos la persona y se vuelven a abrir al cambiar de página, de modo que el menú no «se cierra solo». Si el
 * navegador no deja guardar (modo privado, almacenamiento bloqueado), el menú funciona igual, solo que sin memoria.
 */
(function () {
    'use strict';

    var KEY = 'rsu.sidebar.open';
    var menu = document.querySelector('.sidebar-menu');

    if (!menu) {
        return;
    }

    // Los sectores son los ítems de primer nivel que tienen un submenú.
    function sectors() {
        return Array.prototype.filter.call(menu.children, function (item) {
            return item.classList.contains('nav-item') && item.querySelector(':scope > .nav-treeview');
        });
    }

    function nameOf(item) {
        var label = item.querySelector(':scope > .nav-link p');

        return label && label.firstChild ? label.firstChild.textContent.trim() : '';
    }

    function read() {
        try {
            var saved = JSON.parse(window.localStorage.getItem(KEY));

            return Array.isArray(saved) ? saved : [];
        } catch (error) {
            return [];
        }
    }

    function save() {
        try {
            var open = sectors().filter(function (item) { return item.classList.contains('menu-open'); }).map(nameOf);

            window.localStorage.setItem(KEY, JSON.stringify(open));
        } catch (error) {
            // Sin almacenamiento no hay memoria; el menú sigue funcionando.
        }
    }

    // Se vuelven a abrir los sectores que la persona dejó abiertos (el de la página actual ya viene abierto del servidor).
    var remembered = read();

    sectors().forEach(function (item) {
        if (remembered.indexOf(nameOf(item)) !== -1) {
            item.classList.add('menu-open');
        }
    });

    // Al abrir o cerrar un sector se guarda cómo quedó el menú (después de la animación de AdminLTE).
    menu.addEventListener('click', function (event) {
        if (event.target.closest('.sidebar-menu > .nav-item > .nav-link')) {
            window.setTimeout(save, 450);
        }
    });

    // Lo que ya está abierto al cargar (por ejemplo, el sector de esta página) también queda recordado.
    save();
})();
