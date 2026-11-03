/* =========================================================
   ONLY COMP — JavaScript del sitio (sin dependencias)
   ========================================================= */
(function () {
    'use strict';

    document.documentElement.classList.remove('no-js');

    // ---------- WhatsApp ----------
    // El número no figura en el HTML: se decodifica acá para dificultar el scraping.
    // Para cambiarlo, ejecutá btoa('549XXXXXXXXXX') en la consola y reemplazá WA_B64.
    var WA_B64 = 'KzU0OTExNzYzMzQ0NzM=';
    var WA_DEFAULT_MSG = '¡Hola Only Comp! Los contacto desde onlycomp.com.ar';

    function waUrl(msg) {
        var num = atob(WA_B64).replace(/\D/g, '');
        return 'https://wa.me/' + num + '?text=' + encodeURIComponent(msg || WA_DEFAULT_MSG);
    }

    // Cualquier elemento con [data-wa] se convierte en link a WhatsApp.
    // Si tiene data-wa="Texto", ese texto se usa como mensaje precargado.
    function initWhatsApp() {
        document.querySelectorAll('[data-wa]').forEach(function (el) {
            el.href = waUrl(el.getAttribute('data-wa'));
            el.target = '_blank';
            el.rel = 'noopener';
        });
    }

    // ---------- Top bar (se recuerda si el usuario la cerró) ----------
    function initTopbar() {
        var bar = document.getElementById('topbar');
        var close = document.getElementById('topbarClose');
        if (!bar || !close) return;
        try { if (localStorage.getItem('oc_topbar_closed') === '1') bar.hidden = true; } catch (e) {}
        close.addEventListener('click', function () {
            bar.hidden = true;
            try { localStorage.setItem('oc_topbar_closed', '1'); } catch (e) {}
        });
    }

    // ---------- Header: sólido al scrollear + menú móvil + scroll spy ----------
    function initHeader() {
        var header = document.getElementById('header');
        var nav = document.getElementById('nav');
        var toggle = document.getElementById('navToggle');
        if (!header) return;

        function onScroll() { header.classList.toggle('is-solid', window.scrollY > 40); }
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        function setOpen(open) {
            nav.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            // Se cambia la clase del ícono en lugar de reemplazarlo: si el nodo tocado
            // desaparece, el cierre "al tocar afuera" lo toma como un toque externo.
            toggle.querySelector('i').className = open ? 'ri-close-line' : 'ri-menu-line';
        }
        if (toggle && nav) {
            toggle.addEventListener('click', function () { setOpen(!nav.classList.contains('is-open')); });
            nav.addEventListener('click', function (e) { if (e.target.closest('a')) setOpen(false); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
            // Tocar fuera del menú lo cierra
            document.addEventListener('click', function (e) {
                if (nav.classList.contains('is-open') && !header.contains(e.target)) setOpen(false);
            });
        }

        if (!('IntersectionObserver' in window) || !nav) return;
        var links = nav.querySelectorAll('a[href^="#"]');
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                links.forEach(function (a) {
                    a.classList.toggle('is-active', a.getAttribute('href') === '#' + entry.target.id);
                });
            });
        }, { rootMargin: '-45% 0px -50% 0px' });
        links.forEach(function (a) {
            var section = document.querySelector(a.getAttribute('href'));
            if (section) spy.observe(section);
        });
        // El hero no tiene link: al volver arriba no queda ningún item marcado
        var hero = document.getElementById('inicio');
        if (hero) spy.observe(hero);
    }

    // ---------- Video del hero ----------
    // Pesa ~15 MB: sólo se carga en pantallas grandes, sin "reducir movimiento" y sin
    // ahorro de datos. En los demás casos queda la imagen fija del primer cuadro.
    // Se pausa fuera de pantalla y con la pestaña oculta, y el botón permite detenerlo
    // (WCAG 2.2.2: todo movimiento automático de más de 5 s tiene que poder pausarse).
    function initHeroVideo() {
        var video = document.getElementById('heroVideo');
        var toggle = document.getElementById('heroVideoToggle');
        if (!video || !toggle) return;
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var wide = window.matchMedia('(min-width: 981px)').matches;
        var saveData = navigator.connection && navigator.connection.saveData;
        if (reduce || !wide || saveData) return;

        var userPaused = false, inView = true;

        function sync() {
            if (userPaused || !inView || document.hidden) video.pause();
            else video.play().catch(function () {});
        }
        function setPaused(paused) {
            userPaused = paused;
            toggle.setAttribute('aria-label', paused ? 'Reproducir el video de fondo' : 'Pausar el video de fondo');
            toggle.querySelector('i').className = paused ? 'ri-play-line' : 'ri-pause-line';
            sync();
        }

        video.addEventListener('playing', function () { video.classList.add('is-ready'); }, { once: true });
        video.src = video.getAttribute('data-src');
        toggle.hidden = false;
        toggle.addEventListener('click', function () { setPaused(!userPaused); });
        document.addEventListener('visibilitychange', sync);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                inView = entries[0].isIntersecting;
                sync();
            }).observe(video);
        }
        sync();
    }

    // ---------- Tarjetas en pantallas táctiles ----------
    // Sin hover, la foto de la tarjeta se acerca mientras se la toca. Se usa una clase porque
    // :active no se aplica de forma confiable al tocar elementos que no son links ni botones.
    // Si el toque se convierte en scroll, el navegador emite pointercancel y se desmarca.
    function initTouchCards() {
        if (!window.matchMedia('(hover: none)').matches) return;
        document.querySelectorAll('.product').forEach(function (card) {
            card.addEventListener('pointerdown', function () { card.classList.add('is-pressed'); });
            ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (type) {
                card.addEventListener(type, function () { card.classList.remove('is-pressed'); });
            });
        });
    }

    // ---------- Formulario de contacto ----------
    // Backend: token.php entrega el CSRF y enviar.php valida y envía el mail.
    function initForm() {
        var form = document.getElementById('contactForm');
        if (!form) return;
        var msg = document.getElementById('formMsg');
        var btn = document.getElementById('submitBtn');
        var tokenInput = form.querySelector('[name="form_token"]');
        var startedAt = Date.now();
        var hideTimer;

        function loadToken() {
            fetch('token.php', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.token) tokenInput.value = d.token; })
                .catch(function () {});
            startedAt = Date.now();
        }

        function show(text, ok) {
            clearTimeout(hideTimer);
            msg.textContent = text;
            msg.className = 'form-msg ' + (ok ? 'ok' : 'err');
            msg.hidden = false;
            hideTimer = setTimeout(function () { msg.hidden = true; }, 9000);
        }

        function fail(field, text) {
            field.setAttribute('aria-invalid', 'true');
            field.focus();
            show(text, false);
        }

        form.addEventListener('input', function (e) { e.target.removeAttribute('aria-invalid'); });

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            var nombre = form.nombre, email = form.email, mensaje = form.mensaje;
            if (nombre.value.trim().length < 2) return fail(nombre, 'Ingresá tu nombre (mínimo 2 caracteres).');
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) return fail(email, 'Ingresá un email válido.');
            if (mensaje.value.trim().length < 10) return fail(mensaje, 'Contanos un poco más (mínimo 10 caracteres).');
            if (Date.now() - startedAt < 3000) return show('Tomate unos segundos más para completar el formulario.', false);

            var label = btn.innerHTML;
            btn.disabled = true;
            btn.textContent = 'Enviando…';

            fetch('enviar.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.success) {
                        show('¡Gracias! Recibimos tu consulta y te respondemos a la brevedad.', true);
                        form.reset();
                        loadToken();
                    } else {
                        show((d.message || 'No pudimos enviar el mensaje.').replace(/^[❌✅]\s*/, ''), false);
                    }
                })
                .catch(function () {
                    show('Error de conexión. Probá de nuevo o escribinos por WhatsApp.', false);
                })
                .finally(function () {
                    btn.disabled = false;
                    btn.innerHTML = label;
                });
        });

        loadToken();
    }

    // ---------- Entradas al hacer scroll ----------
    // Marca los bloques con .rv y les agrega .in cuando entran en pantalla (una sola vez).
    // Lo que entra en el mismo momento se escalona con --i. Si no hay IntersectionObserver,
    // no se oculta nada. "Reducir movimiento" lo resuelve el CSS (queda un fundido).
    // Títulos, listas y bloques de cada sección. Los campos del formulario de contacto
    // quedan siempre visibles: al saltar ahí desde el menú no debe hacer esperar.
    var REVEAL = [
        '.section-head', '.product-grid > .product', '.custom-cta',
        '.service-list > li', '.steps > li',
        '.about-media', '.about-text > h2', '.about-text > p', '.about-list > li',
        '.contact-form > h2', '.contact-lead', '.contact-side'
    ].join(',');

    function initReveal() {
        if (!('IntersectionObserver' in window)) return;
        var items = document.querySelectorAll(REVEAL);
        if (!items.length) return;

        var obs = new IntersectionObserver(function (entries) {
            var n = 0;
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                entry.target.style.setProperty('--i', Math.min(n++, 3));
                entry.target.classList.add('in');
                obs.unobserve(entry.target);
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

        document.documentElement.classList.add('motion');
        items.forEach(function (el) {
            el.classList.add('rv');
            obs.observe(el);
        });
    }

    function init() {
        initWhatsApp();
        initTopbar();
        initHeader();
        initHeroVideo();
        initReveal();
        initTouchCards();
        initForm();
        var year = document.getElementById('year');
        if (year) year.textContent = new Date().getFullYear();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
