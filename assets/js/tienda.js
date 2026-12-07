/* =========================================================
   ONLY COMP — JavaScript de la tienda (/tienda/)
   El menú, el encabezado y las entradas al hacer scroll los maneja site.js.
   ========================================================= */
(function () {
    'use strict';

    // ---------- Catálogo: ordenar sin tocar "Buscar" ----------
    document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
        sel.addEventListener('change', function () { sel.form.submit(); });
    });

    // ---------- Galería del producto ----------
    var mainImg = document.getElementById('mainImg');
    var thumbs = Array.prototype.slice.call(document.querySelectorAll('.pdp-thumbs button'));
    if (mainImg && thumbs.length) {
        var show = function (btn) {
            if (btn.hasAttribute('aria-current')) return;
            thumbs.forEach(function (b) { b.removeAttribute('aria-current'); });
            btn.setAttribute('aria-current', 'true');
            mainImg.classList.add('is-loading');
            mainImg.src = btn.getAttribute('data-full');
        };
        var step = function (dir) {
            var i = thumbs.findIndex(function (b) { return b.hasAttribute('aria-current'); });
            var next = thumbs[(i + dir + thumbs.length) % thumbs.length];
            show(next);
            next.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        };
        mainImg.addEventListener('load', function () { mainImg.classList.remove('is-loading'); });
        thumbs.forEach(function (btn) { btn.addEventListener('click', function () { show(btn); }); });

        // Flechas del teclado y deslizar en el celular
        document.addEventListener('keydown', function (e) {
            if (e.target.closest('input, textarea, select')) return;
            if (e.key === 'ArrowRight') step(1);
            if (e.key === 'ArrowLeft') step(-1);
        });
        var x0 = null;
        mainImg.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        mainImg.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) step(dx < 0 ? 1 : -1);
            x0 = null;
        });
    }

    // ---------- Checkout: total según la cantidad ----------
    var coTotal = document.getElementById('coTotal');
    var coQty = document.getElementById('quantity');
    if (coTotal && coQty) {
        coQty.addEventListener('change', function () {
            coTotal.textContent = '$' + (Number(coTotal.getAttribute('data-unit')) * Number(coQty.value)).toLocaleString('es-AR');
        });
    }

    // Evita el doble envío al ir a pagar
    document.querySelectorAll('.checkout .co-form').forEach(function (form) {
        var b = form.querySelector('button[type="submit"]');
        if (!b) return;
        var pay = function () { var r = form.querySelector('input[name="pay"]:checked'); return r ? r.value : ''; };
        // El texto del botón sigue a la forma de pago elegida
        form.querySelectorAll('input[name="pay"]').forEach(function (r) {
            r.addEventListener('change', function () { b.textContent = b.getAttribute('data-label-' + pay()) || b.textContent; });
        });
        var label = b.textContent;
        form.addEventListener('submit', function () {
            label = b.textContent;
            b.disabled = true;
            if (pay() === 'mercadopago') b.textContent = 'Conectando con Mercado Pago…';
        });
        // Al volver con "Atrás" desde Mercado Pago, el navegador restaura la página tal como quedó:
        // sin esto, el botón seguiría desactivado en "Conectando…".
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            b.disabled = false;
            b.textContent = label;
        });
    });

    // ---------- Copiar alias / CBU ----------
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        var text = btn.querySelector('span');
        btn.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(function () {
                btn.classList.add('is-done');
                text.textContent = 'Copiado';
                setTimeout(function () { btn.classList.remove('is-done'); text.textContent = 'Copiar'; }, 2000);
            });
        });
    });
})();
