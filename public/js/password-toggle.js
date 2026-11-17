/*
 * Ver / ocultar la contraseña en todos los campos de contraseña del sistema (ingreso, registro, asistencia, perfil y formularios del
 * panel). No depende de ninguna librería ni de ningún icono externo: los íconos van dentro de este archivo.
 *
 * Cada campo recibe un botón con un ojo a su derecha. El botón NO envuelve al campo (así no cambia el diseño de ninguna pantalla): se
 * inserta a su lado y se coloca encima con posición absoluta, siguiendo el tamaño del campo.
 *
 * Los campos que aparecen después de cargar la página (ventanas de Livewire, formularios del panel que se piden por AJAX) también se
 * detectan. Y como Livewire, al volver a pintar un componente, le quita al campo lo que se le añadió (la marca, la clase y hasta el botón
 * vecino), todo se vuelve a aplicar solo: la función `ensure` es idempotente.
 */
(function () {
    'use strict';

    var EYE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    var EYE_OFF = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.9 10.9 0 0 1 12 19C5.6 19 2 12 2 12a19.8 19.8 0 0 1 5.06-5.94"/><path d="M9.9 4.24A10.4 10.4 0 0 1 12 4c6.4 0 10 8 10 8a19.9 19.9 0 0 1-3.17 4.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="2" y1="2" x2="22" y2="22"/></svg>';

    var SIZE = 32;      // alto y ancho del botón (px)
    var GAP = 6;        // separación con el borde derecho del campo (px)

    var known = [];     // los campos ya mejorados (el elemento sigue siendo el mismo aunque Livewire le cambie los atributos)
    var scheduled = false;

    function addStyle() {
        if (document.getElementById('pw-toggle-style')) { return; }
        var style = document.createElement('style');
        style.id = 'pw-toggle-style';
        style.textContent =
            '.pw-has-toggle{padding-right:' + (SIZE + GAP + 6) + 'px !important}' +
            '.pw-has-toggle::-ms-reveal,.pw-has-toggle::-ms-clear{display:none}' +
            // Sin «z-index»: un valor alto dibujaría el botón por encima de las barras fijas (el pie de los cajones) cuando el campo se
            // desplaza por debajo de ellas. Al ir después del campo en el HTML ya se dibuja encima de él.
            '.pw-toggle{position:absolute;display:inline-flex;align-items:center;justify-content:center;width:' + SIZE + 'px;height:' + SIZE + 'px;' +
            'padding:0;margin:0;border:0;border-radius:8px;background:transparent;color:#64748b;cursor:pointer;line-height:1}' +
            '.pw-toggle:hover{color:#0372ae;background:rgba(3,114,174,.08)}' +
            '.pw-toggle:focus-visible{outline:2px solid #0372ae;outline-offset:1px}' +
            '.pw-toggle[hidden]{display:none}';
        document.head.appendChild(style);
    }

    function isShown(input) {
        return input.type !== 'password';
    }

    /** El ícono y los textos del botón según cómo está el campo ahora (visible u oculto). */
    function render(input) {
        var button = input._pwButton;
        var shown = isShown(input);
        var label = shown ? 'Ocultar contraseña' : 'Mostrar contraseña';

        if (button.getAttribute('aria-label') !== label) {
            button.innerHTML = shown ? EYE_OFF : EYE;
            button.setAttribute('aria-pressed', shown ? 'true' : 'false');
            button.setAttribute('aria-label', label);
            button.title = label;
        }
    }

    function place(input) {
        var button = input._pwButton;

        // Un campo oculto (display:none, ventana cerrada) no tiene tamaño: el botón tampoco se muestra.
        if (input.offsetParent === null || input.offsetWidth === 0) {
            button.hidden = true;
            return;
        }

        button.hidden = false;
        button.style.left = (input.offsetLeft + input.offsetWidth - SIZE - GAP) + 'px';
        button.style.top = (input.offsetTop + (input.offsetHeight - SIZE) / 2) + 'px';
    }

    function build(input) {
        var button = document.createElement('button');
        button.type = 'button';           // nunca envía el formulario
        button.className = 'pw-toggle';
        input._pwButton = button;
        render(input);

        button.addEventListener('click', function (event) {
            event.preventDefault();
            input.type = isShown(input) ? 'password' : 'text';
            render(input);
            input.focus();
            try { input.setSelectionRange(input.value.length, input.value.length); } catch (e) { /* algunos tipos no lo permiten */ }
        });

        if (typeof ResizeObserver !== 'undefined') {
            var observer = new ResizeObserver(function () { place(input); });
            observer.observe(input);
            if (input.parentElement) { observer.observe(input.parentElement); }
        }

        // Al reiniciar el formulario la contraseña vuelve a verse oculta.
        if (input.form) {
            input.form.addEventListener('reset', function () { input.type = 'password'; render(input); });
        }

        known.push(input);
    }

    /** Deja el campo con todo lo necesario; se puede llamar las veces que haga falta. */
    function ensure(input) {
        if (!input._pwButton) { build(input); }

        if (input.dataset.pwToggle !== '1') { input.dataset.pwToggle = '1'; }
        if (!input.classList.contains('pw-has-toggle')) { input.classList.add('pw-has-toggle'); }

        var parent = input.parentElement;
        if (!parent) { return; }

        if (!input._pwButton.isConnected) {
            // El botón se coloca respecto al contenedor del campo: si no tiene posición propia, se la damos.
            if (window.getComputedStyle(parent).position === 'static') { parent.style.position = 'relative'; }
            input.insertAdjacentElement('afterend', input._pwButton);
        }

        render(input);
        place(input);
    }

    function rescan() {
        scheduled = false;
        known = known.filter(function (input) { return input.isConnected || input._pwButton.isConnected; });

        document.querySelectorAll('input[type="password"]').forEach(ensure);
        known.forEach(ensure);
    }

    function schedule() {
        if (scheduled) { return; }
        scheduled = true;
        (window.requestAnimationFrame || window.setTimeout)(rescan);
    }

    function hasPasswordField(nodes) {
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            if (node.nodeType !== 1) { continue; }
            if (node.matches('input[type="password"]') || node.querySelector('input[type="password"]')) { return true; }
        }
        return false;
    }

    function lostAButton(nodes) {
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            if (node.nodeType === 1 && (node.classList.contains('pw-toggle') || node.querySelector('.pw-toggle'))) { return true; }
        }
        return false;
    }

    function start() {
        addStyle();
        rescan();

        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var m = mutations[i];

                    if (m.type === 'childList' ? (hasPasswordField(m.addedNodes) || lostAButton(m.removedNodes)) : m.target.tagName === 'INPUT') {
                        schedule();
                        return;
                    }
                }
            }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['type', 'class', 'data-pw-toggle'] });
        }

        window.addEventListener('resize', schedule);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
