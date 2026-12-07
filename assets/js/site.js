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
        var target = function (a) { return a.getAttribute('href'); };
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                links.forEach(function (a) {
                    a.classList.toggle('is-active', target(a) === '#' + entry.target.id);
                });
            });
        }, { rootMargin: '-45% 0px -50% 0px' });
        links.forEach(function (a) {
            var section = document.querySelector(target(a));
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
    var touchOnly = window.matchMedia('(hover: none)').matches;

    function bindPress(card) {
        card.addEventListener('pointerdown', function () { card.classList.add('is-pressed'); });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (type) {
            card.addEventListener(type, function () { card.classList.remove('is-pressed'); });
        });
    }

    function initTouchCards() {
        if (!touchOnly) return;
        document.querySelectorAll('.product').forEach(bindPress);
    }

    // ---------- Equipos de la tienda en el inicio ----------
    // Pide a la tienda hasta 4 productos publicados (primero los destacados) y reemplaza las
    // tarjetas fijas del HTML. Si la tienda no responde o no tiene productos, quedan las fijas.
    // Todo se arma con textContent: un título cargado en el panel nunca se interpreta como HTML.
    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    function storeCard(p) {
        var card = el('article', 'product store-card' + (p.out ? ' is-out' : ''));

        var media = el('div', 'product-media');
        if (p.out) media.appendChild(el('span', 'tag', 'Sin stock'));
        else if (p.discount) media.appendChild(el('span', 'tag tag-sale', '-' + p.discount + '%'));
        if (p.image) {
            var img = el('img');
            img.src = p.image; img.alt = ''; img.width = 600; img.height = 600; img.loading = 'lazy';
            media.appendChild(img);
        } else {
            media.appendChild(el('span', 'noimg', 'Sin foto'));
        }

        var body = el('div', 'product-body');
        body.appendChild(el('p', 'product-brand', p.condition + (p.category ? ', ' + p.category.toLowerCase() : '')));
        var h3 = el('h3');
        var link = el('a', 'card-link', p.title);
        link.href = p.url;
        h3.appendChild(link);
        body.appendChild(h3);

        if (p.specs && p.specs.length) {
            var dl = el('dl', 'spec');
            p.specs.forEach(function (row) {
                var div = el('div');
                div.appendChild(el('dt', null, row[0]));
                div.appendChild(el('dd', null, row[1]));
                dl.appendChild(div);
            });
            body.appendChild(dl);
        }

        var price = el('p', 'price');
        price.appendChild(el('span', 'price-now', p.price));
        if (p.old_price) {
            price.appendChild(document.createTextNode(' '));
            var was = el('s', 'price-was');
            was.appendChild(el('span', 'sr-only', 'Antes '));
            was.appendChild(document.createTextNode(p.old_price));
            price.appendChild(was);
        }
        body.appendChild(price);
        body.appendChild(el('p', 'stock-note' + (p.out ? ' is-out' : ''), p.stock));
        var cta = el('span', 'btn btn-primary btn-block card-cta', p.out ? 'Ver producto' : 'Ver y comprar');
        cta.setAttribute('aria-hidden', 'true');
        body.appendChild(cta);

        card.appendChild(media);
        card.appendChild(body);
        if (touchOnly) bindPress(card);
        return card;
    }

    function initHomeProducts() {
        var grid = document.getElementById('homeProducts');
        if (!grid || !window.fetch) return;
        fetch('/tienda/destacados.php', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.products || !d.products.length) return;
                var frag = document.createDocumentFragment();
                d.products.forEach(function (p) { frag.appendChild(storeCard(p)); });
                grid.replaceChildren(frag);
            })
            .catch(function () {});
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

    // ---------- Botón de arrepentimiento: se abre en una ventana ----------
    // Sin JavaScript (o sin <dialog>), el link lleva a la página /tienda/arrepentimiento.php.
    function initWithdrawModal() {
        var URL_ = '/tienda/arrepentimiento.php';
        if (!window.fetch || typeof HTMLDialogElement !== 'function' || location.pathname === URL_) return;
        var dialog = null, body = null;

        function build() {
            dialog = document.createElement('dialog');
            dialog.className = 'arr-modal';
            dialog.setAttribute('aria-labelledby', 'arrTitle');
            dialog.innerHTML = '<div class="arr-head"><h2 id="arrTitle">Botón de arrepentimiento</h2>'
                + '<button type="button" class="arr-close" aria-label="Cerrar"><i class="ri-close-line" aria-hidden="true"></i></button></div>'
                + '<div class="arr-body"></div>';
            body = dialog.querySelector('.arr-body');
            dialog.querySelector('.arr-close').addEventListener('click', function () { dialog.close(); });
            // Clic en el fondo oscuro: cerrar
            dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
            document.body.appendChild(dialog);
        }

        function loadForm() {
            body.innerHTML = '<p class="arr-loading">Cargando…</p>';
            return fetch(URL_ + '?modal=1', { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
                .then(function (html) {
                    body.innerHTML = html;
                    var form = body.querySelector('form');
                    form.addEventListener('submit', submit);
                    var first = form.querySelector('input:not([tabindex="-1"]), select');
                    if (first) first.focus();
                });
        }

        function showErrors(form, list) {
            var box = form.querySelector('[data-arr-errors]');
            var ul = box.querySelector('ul');
            ul.textContent = '';
            list.forEach(function (msg) { var li = document.createElement('li'); li.textContent = msg; ul.appendChild(li); });
            box.hidden = false;
            box.scrollIntoView({ block: 'nearest' });
        }

        function submit(e) {
            e.preventDefault();
            var form = e.currentTarget;
            var btn = form.querySelector('button[type="submit"]');
            var label = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Enviando…';
            fetch(URL_, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.ok) { showErrors(form, res.errors || []); return; }
                    done(res);
                })
                .catch(function () { showErrors(form, ['No pudimos enviar la solicitud. Probá de nuevo o escribinos por WhatsApp.']); })
                .then(function () { btn.disabled = false; btn.textContent = label; });
        }

        function done(res) {
            body.innerHTML = '<div class="arr-done"><span class="arr-ok" aria-hidden="true"><i class="ri-check-line"></i></span>'
                + '<h3 tabindex="-1">Recibimos tu solicitud</h3>'
                + '<p>Tu código de seguimiento es <strong></strong>. Guardalo por cualquier consulta. Te contactamos dentro de las 24 horas hábiles.</p>'
                + '<div class="arr-actions"><a class="btn btn-wa" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Escribinos por WhatsApp</a>'
                + '<button type="button" class="btn btn-outline">Cerrar</button></div></div>';
            body.querySelector('strong').textContent = res.code;
            body.querySelector('.btn-wa').href = res.wa;
            body.querySelector('.btn-outline').addEventListener('click', function () { dialog.close(); });
            body.querySelector('h3').focus();
            sent = true;
        }

        var sent = false;
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href="' + URL_ + '"]');
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            if (!dialog) build();
            dialog.showModal();
            // Recargar el formulario si no está, o si ya se envió una solicitud
            if (sent || !body.querySelector('form')) {
                sent = false;
                loadForm().catch(function () { location.href = URL_; });
            }
        });
    }

    // ---------- Fiestas: decoración automática del 1/12 al 6/1 ----------
    // Para probarla fuera de fecha: agregar ?fiestas a la dirección.
    function initFiestas() {
        var d = new Date();
        var on = d.getMonth() === 11 || (d.getMonth() === 0 && d.getDate() <= 6) || /[?&]fiestas\b/.test(location.search);
        if (!on) return;
        document.documentElement.classList.add('fiestas');
        var header = document.getElementById('header');
        if (header && !header.querySelector('.garland')) {
            var g = document.createElement('div');
            g.className = 'garland';
            g.setAttribute('aria-hidden', 'true');
            header.appendChild(g);
        }
        // Bolas colgando a los costados: [lado, distancia al borde, largo del hilo, color]
        if (header && !header.querySelector('.baubles')) {
            var b = document.createElement('div');
            b.className = 'baubles';
            b.setAttribute('aria-hidden', 'true');
            [['left', 34, 34, 'b1'], ['left', 88, 86, 'b2'], ['left', 142, 52, 'b3'],
             ['right', 34, 60, 'b3'], ['right', 88, 28, 'b1'], ['right', 142, 96, 'b2']].forEach(function (o) {
                var ball = document.createElement('i');
                ball.className = o[3];
                ball.style[o[0]] = o[1] + 'px';
                ball.style.setProperty('--len', o[2] + 'px');
                b.appendChild(ball);
            });
            header.appendChild(b);
        }
        if (!document.querySelector('.xmas-gifts')) {
            var gifts = document.createElement('div');
            gifts.className = 'xmas-gifts';
            gifts.setAttribute('aria-hidden', 'true');
            document.body.appendChild(gifts);
        }
        if (!document.querySelector('.xmas-tree')) {
            var t = document.createElement('div');
            t.className = 'xmas-tree';
            t.setAttribute('aria-hidden', 'true');
            t.innerHTML = '<svg viewBox="0 0 64 92" xmlns="http://www.w3.org/2000/svg">'
                + '<ellipse cx="32" cy="88" rx="22" ry="3" fill="rgba(15,27,45,.18)"/>'
                + '<rect x="27" y="74" width="10" height="13" rx="2" fill="#7a4b2a"/>'
                + '<path d="M32 44 L60 78 H4 Z" fill="#1f6b3d"/>'
                + '<path d="M32 28 L54 60 H10 Z" fill="#2b8049"/>'
                + '<path d="M32 12 L47 40 H17 Z" fill="#36955a"/>'
                + '<path d="M14 60 Q32 70 52 58" fill="none" stroke="#f2c14e" stroke-width="1.6"/>'
                + '<path d="M20 40 Q32 48 45 38" fill="none" stroke="#f2c14e" stroke-width="1.4"/>'
                + '<circle class="orn" cx="24" cy="36" r="2.6" fill="#e2453c"/>'
                + '<circle class="orn" cx="38" cy="31" r="2.4" fill="#4fa8e0"/>'
                + '<circle class="orn" cx="20" cy="54" r="2.8" fill="#f2c14e"/>'
                + '<circle class="orn" cx="41" cy="52" r="2.8" fill="#e2453c"/>'
                + '<circle class="orn" cx="31" cy="60" r="2.6" fill="#4fa8e0"/>'
                + '<circle class="orn" cx="14" cy="73" r="3" fill="#e2453c"/>'
                + '<circle class="orn" cx="28" cy="71" r="2.8" fill="#f2c14e"/>'
                + '<circle class="orn" cx="47" cy="70" r="3" fill="#4fa8e0"/>'
                + '<path class="star" d="M32 1.5 L34.6 8 L41.5 8.3 L36.1 12.6 L38 19.3 L32 15.4 L26 19.3 L27.9 12.6 L22.5 8.3 L29.4 8 Z" fill="#f2c14e"/>'
                + '</svg>';
            document.body.appendChild(t);
        }
        // Destellos cayendo en la sección principal (posiciones fijas: sin cálculos por cuadro)
        var stage = document.querySelector('.hero-stage');
        if (stage && !stage.querySelector('.hero-snow')) {
            var snow = document.createElement('div');
            snow.className = 'hero-snow';
            snow.setAttribute('aria-hidden', 'true');
            var html = '';
            for (var k = 0; k < 22; k++) {
                var left = (k * 47) % 100, size = 3 + (k % 4), dur = 10 + (k * 7) % 9, delay = -((k * 13) % 17);
                var drift = ((k % 5) - 2) * 18;
                html += '<i class="' + (k % 6 === 0 ? 'gold' : '') + '" style="left:' + left + '%;--s:' + size + 'px;--d:' + dur
                    + 's;--delay:' + delay + 's;--x:' + drift + 'px"></i>';
            }
            snow.innerHTML = html;
            stage.appendChild(snow);
        }
        // Saludo en el pie
        var bottom = document.querySelector('.footer-bottom');
        if (bottom && !document.querySelector('.fiestas-footer')) {
            var greet = document.createElement('p');
            greet.className = 'fiestas-footer';
            greet.textContent = '🎄 ¡Felices fiestas! Gracias por acompañarnos este año.';
            bottom.parentNode.insertBefore(greet, bottom);
        }
        var msg = document.querySelector('#topbar span');
        if (msg && !msg.querySelector('.fiestas-msg')) {
            var s = document.createElement('b');
            s.className = 'fiestas-msg';
            s.textContent = '¡Felices fiestas! ';
            msg.insertBefore(s, msg.firstChild);
        }
    }

    function init() {
        initFiestas();
        initWithdrawModal();
        initWhatsApp();
        initTopbar();
        initHeader();
        initHeroVideo();
        initReveal();
        initTouchCards();
        initHomeProducts();
        initForm();
        var year = document.getElementById('year');
        if (year) year.textContent = new Date().getFullYear();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
