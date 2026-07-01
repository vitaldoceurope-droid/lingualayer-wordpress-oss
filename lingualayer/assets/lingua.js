/**
 * LinguaLayer — Bidirectional AI Translation Layer
 * v1.3.0 — Plan C completo: traduce TODO el contenido user-facing
 *           incluyendo placeholders/title/alt/aria-* + DOM inicial + dinámico.
 *
 * Cambios v1.3.0 (2026-05-06):
 *  - Procesa el DOM INICIAL al cargar (antes solo mutaciones).
 *  - Lista de atributos ampliada (parity con HtmlTranslator server-side).
 *  - Cache sessionStorage por (lang, source) para evitar re-pedidos.
 *  - Reintentos exponenciales si el gateway falla (3 intentos máx).
 *  - Compatible con SPAs (React/Vue/Livewire/HTMX) sin tocar su código.
 *  - Bump versión visible en window.__linguaVersion para diagnóstico.
 */
(function () {
    'use strict';

    window.__linguaVersion = '1.5.1';

    // ─────────────────────────────────────────────────────────────
    // 1. Bootstrap — read config from meta tag
    // ─────────────────────────────────────────────────────────────
    const metaEl = document.querySelector('meta[name="lingua-config"]');
    if (!metaEl) return;

    let config;
    try {
        config = JSON.parse(metaEl.getAttribute('content'));
    } catch {
        return;
    }

    const {
        source_language: sourceLang,
        supported_languages: languages,
        selector_position: position = 'top-right',
        selector_style: style = 'flags',
        auto_detect: autoDetect = true,
        translate_input_url: translateUrl = '/lingua/translate-input',
        translate_dom_url: translateDomUrl = '/lingua/translate-dom',
        excluded_fields: excludedFields = [],
        skip_field_patterns: skipFieldPatterns = [],
    } = config;

    const lowerSkipPatterns = (skipFieldPatterns || []).map(s => String(s).toLowerCase());

    function fieldShouldSkip(name) {
        if (!name) return true;
        if (excludedFields.includes(name)) return true;
        const n = String(name).toLowerCase();
        return lowerSkipPatterns.some(p => n.includes(p));
    }

    // ─────────────────────────────────────────────────────────────
    // 2. Language persistence helpers
    // ─────────────────────────────────────────────────────────────
    function getCurrentLang() {
        return getCookie('lingua_lang') || localStorage.getItem('lingua_lang') || sourceLang;
    }

    function setLang(lang) {
        setCookie('lingua_lang', lang, 365);
        try { localStorage.setItem('lingua_lang', lang); } catch (e) {}
    }

    function getCookie(name) {
        const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    function setCookie(name, value, days) {
        const expires = new Date(Date.now() + days * 864e5).toUTCString();
        document.cookie = `${name}=${encodeURIComponent(value)}; expires=${expires}; path=/; SameSite=Lax`;
    }

    // ─────────────────────────────────────────────────────────────
    // 3. Progress bar (top of page, GitHub-style)
    // ─────────────────────────────────────────────────────────────
    function createProgressBar() {
        const bar = document.createElement('div');
        bar.id = 'lingua-progress';
        bar.style.cssText = `
            position:fixed;top:0;left:0;width:0;height:3px;
            background:linear-gradient(90deg,#4f46e5,#7c3aed);
            z-index:999999;transition:width .3s ease;
            box-shadow:0 0 8px rgba(79,70,229,.6);
        `;
        document.body.prepend(bar);
        return bar;
    }
    function showProgress() {
        const bar = document.getElementById('lingua-progress') || createProgressBar();
        bar.style.width = '70%';
    }
    function completeProgress() {
        const bar = document.getElementById('lingua-progress');
        if (!bar) return;
        bar.style.width = '100%';
        setTimeout(() => { bar.style.opacity = '0'; setTimeout(() => bar.remove(), 300); }, 300);
    }

    // ─────────────────────────────────────────────────────────────
    // 4. Async translation polling (Pilar 1)
    // ─────────────────────────────────────────────────────────────
    function checkTranslating() {
        const translatingMeta = document.querySelector('meta[name="lingua-translating"]');
        if (!translatingMeta) return;
        const pageHash = translatingMeta.getAttribute('content');
        if (!pageHash) return;

        const currentLangInfo = languages[getCurrentLang()];
        const langName = currentLangInfo ? currentLangInfo.name : getCurrentLang();

        const banner = document.createElement('div');
        banner.id = 'lingua-translating-banner';
        banner.style.cssText = `
            position:fixed;bottom:24px;left:50%;transform:translateX(-50%);
            background:#1e1e2e;color:#fff;border-radius:12px;
            padding:12px 20px;display:flex;align-items:center;gap:10px;
            z-index:99999;box-shadow:0 4px 24px rgba(0,0,0,.25);
            font-family:system-ui,sans-serif;font-size:13px;
            animation:lingua-slide-up .3s ease;max-width:90vw;
        `;
        banner.innerHTML = `
            <span style="display:inline-block;width:14px;height:14px;border:2px solid #7c3aed;
                border-top-color:transparent;border-radius:50%;
                animation:lingua-spin .6s linear infinite;flex-shrink:0"></span>
            <span>Translating to <strong>${langName}</strong>…</span>
        `;
        document.body.appendChild(banner);

        let attempts = 0;
        const maxAttempts = 120;
        const interval = setInterval(() => {
            attempts++;
            if (attempts > maxAttempts) { clearInterval(interval); banner.remove(); return; }
            fetch('/lingua/status/' + encodeURIComponent(pageHash), { cache: 'no-store' })
                .then(r => r.json())
                .then(d => {
                    if (d.status === 'ready') { clearInterval(interval); banner.remove(); showProgress(); setTimeout(() => location.reload(), 100); }
                    else if (d.status === 'failed') { clearInterval(interval); banner.style.background = '#7f1d1d'; banner.innerHTML = `<span>⚠</span><span>Translation failed — showing original language</span>`; setTimeout(() => banner.remove(), 4000); }
                })
                .catch(() => {});
        }, 2000);
    }

    // ─────────────────────────────────────────────────────────────
    // 5. Language Selector Widget
    // ─────────────────────────────────────────────────────────────
    function buildSelector() {
        const currentLang = getCurrentLang();
        const wrapper = document.createElement('div');
        wrapper.id = 'lingua-selector';

        const isRTL = document.documentElement.dir === 'rtl'
            || /^(ar|he|fa|ur)\b/i.test(document.documentElement.lang || '');
        const effectivePosition = isRTL
            ? position.replace('right', '__R__').replace('left', 'right').replace('__R__', 'left')
            : position;

        const positionMap = {
            'top-right':    'top:16px;right:16px',
            'top-left':     'top:16px;left:16px',
            'bottom-right': 'bottom:16px;right:16px',
            'bottom-left':  'bottom:16px;left:16px',
        };
        const pos = positionMap[effectivePosition] || positionMap['top-right'];
        const entries = Object.entries(languages);

        const switchTo = (code) => {
            if (code === currentLang) return;
            showProgress();
            setLang(code);
            setTimeout(() => location.reload(), 80);
        };

        // Many languages (or style=dropdown): a searchable dropdown that scales
        // to dozens of languages. A flag row only works for a handful.
        const useDropdown = style === 'dropdown' || entries.length > 8;

        if (useDropdown) {
            wrapper.style.cssText = `position:fixed;${pos};z-index:99998;font-family:system-ui,-apple-system,sans-serif;`;
            const cur = languages[currentLang] || (entries[0] && entries[0][1]) || { flag: '🌐', name: '' };

            const btn = document.createElement('button');
            btn.setAttribute('aria-haspopup', 'listbox');
            btn.style.cssText = `display:flex;align-items:center;gap:7px;background:rgba(255,255,255,.96);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border:1px solid rgba(0,0,0,.12);border-radius:999px;padding:7px 13px;box-shadow:0 2px 12px rgba(0,0,0,.14);cursor:pointer;font:14px system-ui;color:#16161d;`;
            btn.innerHTML = `<span style="font-size:17px;line-height:1">${cur.flag}</span><span style="font-weight:600">${cur.name}</span><span style="opacity:.5;font-size:11px">▾</span>`;

            const panel = document.createElement('div');
            panel.setAttribute('role', 'listbox');
            const vSide = effectivePosition.indexOf('top') === 0 ? 'top:48px' : 'bottom:48px';
            const hSide = effectivePosition.indexOf('right') !== -1 ? 'right:0' : 'left:0';
            panel.style.cssText = `display:none;position:absolute;${vSide};${hSide};width:248px;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:14px;box-shadow:0 18px 50px rgba(0,0,0,.2);overflow:hidden;`;

            const search = document.createElement('input');
            search.type = 'search';
            search.setAttribute('aria-label', 'Search language');
            search.placeholder = '🔎';
            search.style.cssText = `width:100%;border:0;border-bottom:1px solid #eee;padding:11px 14px;font:14px system-ui;outline:none;box-sizing:border-box;color:#16161d;`;

            const list = document.createElement('div');
            list.style.cssText = `max-height:300px;overflow-y:auto;`;

            const renderList = (filter) => {
                list.innerHTML = '';
                entries.forEach(([code, info]) => {
                    if (filter && (info.name + ' ' + code).toLowerCase().indexOf(filter) === -1) return;
                    const active = code === currentLang;
                    const item = document.createElement('button');
                    item.setAttribute('data-lingua-code', code);
                    item.setAttribute('role', 'option');
                    item.style.cssText = `display:flex;align-items:center;gap:9px;width:100%;border:0;background:${active ? '#eef2ff' : 'transparent'};padding:9px 14px;cursor:pointer;font:14px system-ui;text-align:left;color:#16161d;`;
                    item.innerHTML = `<span style="font-size:16px;line-height:1">${info.flag}</span><span${active ? ' style="font-weight:600"' : ''}>${info.name}</span>`;
                    item.addEventListener('mouseenter', () => { item.style.background = '#f4f4f7'; });
                    item.addEventListener('mouseleave', () => { item.style.background = active ? '#eef2ff' : 'transparent'; });
                    item.addEventListener('click', () => { if (active) { panel.style.display = 'none'; } else { switchTo(code); } });
                    list.appendChild(item);
                });
            };
            renderList('');
            search.addEventListener('input', () => renderList(search.value.trim().toLowerCase()));
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const open = panel.style.display === 'block';
                panel.style.display = open ? 'none' : 'block';
                if (!open) { search.value = ''; renderList(''); setTimeout(() => search.focus(), 30); }
            });
            document.addEventListener('click', (e) => { if (!wrapper.contains(e.target)) panel.style.display = 'none'; });

            panel.appendChild(search);
            panel.appendChild(list);
            wrapper.appendChild(btn);
            wrapper.appendChild(panel);
            document.body.appendChild(wrapper);
            return;
        }

        // Few languages: the compact flag row.
        wrapper.style.cssText = `
            position:fixed;${pos};
            z-index:99998;display:flex;align-items:center;gap:6px;
            background:rgba(255,255,255,.95);backdrop-filter:blur(8px);
            border:1px solid rgba(0,0,0,.12);border-radius:999px;
            padding:6px 10px;box-shadow:0 2px 12px rgba(0,0,0,.12);
            font-family:system-ui,sans-serif;font-size:14px;
        `;
        entries.forEach(([code, info]) => {
            const btn = document.createElement('button');
            btn.title = info.name;
            btn.setAttribute('aria-label', info.name);
            btn.setAttribute('data-lingua-code', code);
            btn.setAttribute('data-lingua-active', code === currentLang ? 'true' : 'false');
            btn.style.cssText = `
                background:none;border:none;cursor:pointer;padding:2px 4px;
                border-radius:6px;font-size:18px;line-height:1;
                transition:transform .15s,opacity .15s;
                opacity:${code === currentLang ? '1' : '.45'};
                transform:${code === currentLang ? 'scale(1.2)' : 'scale(1)'};
            `;
            if (style === 'names') { btn.textContent = info.name; btn.style.fontSize = '12px'; }
            else if (style === 'both') { btn.textContent = `${info.flag} ${info.name}`; btn.style.fontSize = '12px'; }
            else { btn.textContent = info.flag; }

            btn.addEventListener('click', () => switchTo(code));
            wrapper.appendChild(btn);
        });
        document.body.appendChild(wrapper);
    }

    // ─────────────────────────────────────────────────────────────
    // 6. Form Input Interceptor (Pilar 3)
    // ─────────────────────────────────────────────────────────────
    function interceptForms() {
        const currentLang = getCurrentLang();
        if (currentLang === sourceLang) return;
        document.addEventListener('submit', async (e) => {
            const form = e.target;
            if (!form || form.dataset.linguaProcessed) return;

            // Bug v1.3.1: NO interceptar forms SPA (sin action server-side).
            // Forms React/Vue/HTMX manejan el submit con onSubmit + fetch + preventDefault
            // y NO tienen `action` HTML attribute. Si interceptamos y luego hacemos
            // form.submit() al final, generamos un POST tradicional a la URL actual,
            // recargando la página y rompiendo el SPA.
            //
            // Reglas para SALTAR interceptado (dejar al cliente manejarlo):
            //   - form sin action explícito (data o vacío).
            //   - form con data-lingua-intercept="false" (opt-out manual).
            //   - form cuya action apunta a la misma página (no tiene sentido interceptar).
            const actionAttr = (form.getAttribute('action') || '').trim();
            if (!actionAttr || form.dataset.linguaIntercept === 'false') {
                return;  // Deja que React/Vue/JS manejen el submit normalmente.
            }

            e.preventDefault();
            const fields = {};
            const inputs = form.querySelectorAll('input[type=text],input[type=search],input:not([type]),textarea');
            inputs.forEach((input) => {
                const name = input.name || input.id;
                if (fieldShouldSkip(name)) return;
                const val = (input.value || '').trim();
                if (val.length >= 2) fields[name] = val;
            });
            if (Object.keys(fields).length === 0) { form.dataset.linguaProcessed = '1'; form.submit(); return; }
            const submitBtn = form.querySelector('[type=submit]');
            let originalBtnContent = null;
            if (submitBtn) {
                originalBtnContent = submitBtn.innerHTML;
                submitBtn.innerHTML = `<span style="display:inline-block;width:16px;height:16px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:lingua-spin .6s linear infinite"></span>`;
                submitBtn.disabled = true;
            }
            try {
                const csrfMeta = document.querySelector('meta[name=csrf-token]');
                const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
                const res = await fetch(translateUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Lingua-Lang': currentLang },
                    body: JSON.stringify({ fields, source_lang: currentLang }),
                });
                if (res.ok) {
                    const data = await res.json();
                    Object.entries(data.fields || {}).forEach(([name, val]) => {
                        const input = form.querySelector(`[name="${name}"]`) || form.querySelector(`#${name}`);
                        if (input) input.value = val;
                    });
                }
            } catch {}
            finally {
                if (submitBtn && originalBtnContent !== null) { submitBtn.innerHTML = originalBtnContent; submitBtn.disabled = false; }
                form.dataset.linguaProcessed = '1';
                form.submit();
            }
        }, { capture: true });
    }

    // ─────────────────────────────────────────────────────────────
    // 7. Auto Language Detection Banner
    // ─────────────────────────────────────────────────────────────
    function autoDetectLanguage() {
        if (!autoDetect) return;
        if (localStorage.getItem('lingua_lang')) return;
        const browserLang = (navigator.language || navigator.userLanguage || '').slice(0, 2).toLowerCase();
        const supported = Object.keys(languages);
        if (!supported.includes(browserLang) || browserLang === sourceLang) return;
        const langInfo = languages[browserLang];
        const banner = document.createElement('div');
        banner.id = 'lingua-detect-banner';
        banner.style.cssText = `
            position:fixed;bottom:24px;left:50%;transform:translateX(-50%);
            background:#1e1e2e;color:#fff;border-radius:12px;
            padding:14px 20px;display:flex;align-items:center;gap:12px;
            z-index:99999;box-shadow:0 4px 24px rgba(0,0,0,.25);
            font-family:system-ui,sans-serif;font-size:14px;
            animation:lingua-slide-up .3s ease;max-width:90vw;
        `;
        banner.innerHTML = `
            <span>${langInfo.flag}</span>
            <span>Continue in <strong>${langInfo.name}</strong>?</span>
            <button id="lingua-yes" style="background:#4f46e5;color:#fff;border:none;border-radius:8px;padding:6px 14px;cursor:pointer;font-size:13px;">Yes</button>
            <button id="lingua-no" style="background:transparent;color:#aaa;border:1px solid #444;border-radius:8px;padding:6px 14px;cursor:pointer;font-size:13px;">No</button>
        `;
        document.body.appendChild(banner);
        document.getElementById('lingua-yes').addEventListener('click', () => { showProgress(); setLang(browserLang); banner.remove(); setTimeout(() => location.reload(), 80); });
        document.getElementById('lingua-no').addEventListener('click', () => { setLang(sourceLang); banner.remove(); });
    }

    // ─────────────────────────────────────────────────────────────
    // 8. Inject CSS keyframes
    // ─────────────────────────────────────────────────────────────
    function injectStyles() {
        const styleEl = document.createElement('style');
        styleEl.textContent = `
            @keyframes lingua-spin { to { transform: rotate(360deg); } }
            @keyframes lingua-slide-up { from { opacity: 0; transform: translateX(-50%) translateY(20px); } to { opacity: 1; transform: translateX(-50%) translateY(0); } }
        `;
        document.head.appendChild(styleEl);
    }

    // ─────────────────────────────────────────────────────────────
    // 9. Universal DOM scanner — texto + atributos + DOM inicial + dinámico
    // ─────────────────────────────────────────────────────────────
    function setupUniversalTranslator() {
        const currentLang = getCurrentLang();
        if (currentLang === sourceLang) return;
        if (!('MutationObserver' in window)) return;

        // Atributos visibles ampliada — parity completa con HtmlTranslator server.
        const VISIBLE_ATTRS = [
            'placeholder', 'title', 'alt',
            'aria-label', 'aria-description', 'aria-placeholder',
            'aria-roledescription', 'aria-valuetext',
            'data-tooltip', 'data-title', 'data-original-title',
            'data-confirm', 'data-placeholder', 'label',
        ];
        // Tags cuyo TEXT nunca se traduce. INPUT/TEXTAREA están aquí porque
        // no tienen text children visibles (su valor es .value, separado).
        const SKIP_TAGS_TEXT = new Set([
            'SCRIPT', 'STYLE', 'TEMPLATE', 'SVG', 'MATH',
            'NOSCRIPT', 'PRE', 'CODE', 'TEXTAREA', 'INPUT',
        ]);
        // Tags cuyos ATRIBUTOS no se procesan (sus atributos no son user-facing).
        // INPUT/TEXTAREA SÍ procesan atributos (placeholder, title, aria-label, etc.).
        const SKIP_TAGS_ATTR = new Set([
            'SCRIPT', 'STYLE', 'TEMPLATE', 'SVG', 'MATH', 'NOSCRIPT',
        ]);

        // Cache sessionStorage por (lang+original) — evita re-pedidos en mismo
        // navegador/sesion. Persiste hasta cerrar pestana.
        const CACHE_KEY = '__lingua_cache_' + currentLang;
        let cache;
        try { cache = JSON.parse(sessionStorage.getItem(CACHE_KEY) || '{}'); } catch (e) { cache = {}; }
        let cacheDirty = false;
        function persistCache() {
            if (!cacheDirty) return;
            try { sessionStorage.setItem(CACHE_KEY, JSON.stringify(cache)); } catch (e) {}
            cacheDirty = false;
        }
        // Throttle persist cada 1s para no saturar.
        setInterval(persistCache, 1000);

        const seen = new WeakSet();
        let pending = [];
        let flushTimer = null;

        function shouldSkipForText(el) {
            if (!el || el.nodeType !== 1) return true;
            if (SKIP_TAGS_TEXT.has(el.tagName)) return true;
            if (el.closest('#lingua-selector, #lingua-translating-banner, #lingua-detect-banner, #lingua-progress')) return true;
            if (el.closest('[translate="no"], .notranslate, .lingua-skip, [data-lingua="skip"]')) return true;
            return false;
        }
        function shouldSkipForAttr(el) {
            if (!el || el.nodeType !== 1) return true;
            if (SKIP_TAGS_ATTR.has(el.tagName)) return true;
            if (el.closest('#lingua-selector, #lingua-translating-banner, #lingua-detect-banner, #lingua-progress')) return true;
            if (el.closest('[translate="no"], .notranslate, .lingua-skip, [data-lingua="skip"]')) return true;
            return false;
        }
        // Compat: shouldSkipElement usado en el observer de mutaciones para textos.
        const shouldSkipElement = shouldSkipForText;

        function shouldSkipAttrValue(val) {
            if (!val) return true;
            const t = val.trim();
            if (t.length < 2) return true;
            // Skip pure numbers, URLs, emails, codes that no necesitan traduccion.
            if (/^[\d\s\.\-\/:]+$/.test(t)) return true;
            if (/^https?:\/\//i.test(t)) return true;
            if (/^[\w.+-]+@[\w-]+\.[a-z]{2,}$/i.test(t)) return true;
            return false;
        }

        function applyCachedTranslation(item) {
            const cached = cache[item.original];
            if (!cached) return false;
            if (item.kind === 'text') {
                item.node.nodeValue = cached;
            } else if (item.kind === 'attr') {
                item.el.setAttribute(item.attr, cached);
                item.el['__lingua_' + item.attr] = cached;
            }
            return true;
        }

        function collectFromSubtree(root) {
            if (!root) return [];
            const items = [];

            // Text nodes (con SKIP_TAGS_TEXT — input/textarea/script/etc. fuera)
            if (root.nodeType === 1 || root.nodeType === 9 || root.nodeType === 11) {
                if (root.nodeType === 1 && shouldSkipForText(root)) {
                    // Aún así puede contener INPUT/TEXTAREA descendientes con
                    // atributos a traducir, así que NO retornamos aquí.
                } else {
                    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
                        acceptNode(n) {
                            if (!n.nodeValue) return NodeFilter.FILTER_REJECT;
                            const t = n.nodeValue.trim();
                            if (t.length < 3) return NodeFilter.FILTER_REJECT;
                            if (shouldSkipForText(n.parentElement)) return NodeFilter.FILTER_REJECT;
                            if (seen.has(n)) return NodeFilter.FILTER_REJECT;
                            return NodeFilter.FILTER_ACCEPT;
                        },
                    });
                    let node;
                    while ((node = walker.nextNode())) {
                        seen.add(node);
                        items.push({ kind: 'text', node, original: node.nodeValue.trim() });
                    }
                }
            }

            // Atributos visibles (con SKIP_TAGS_ATTR — input/textarea SÍ procesan)
            const elIter = root.nodeType === 1
                ? [root, ...root.querySelectorAll('*')]
                : (root.nodeType === 9 || root.nodeType === 11) ? [...root.querySelectorAll('*')] : [];
            elIter.forEach(el => {
                if (shouldSkipForAttr(el)) return;
                VISIBLE_ATTRS.forEach(attr => {
                    if (!el.hasAttribute(attr)) return;
                    const val = (el.getAttribute(attr) || '').trim();
                    if (shouldSkipAttrValue(val)) return;
                    const key = '__lingua_' + attr;
                    if (el[key] === val) return;
                    el[key] = val;
                    items.push({ kind: 'attr', el, attr, original: val });
                });
            });

            return items;
        }

        function enqueue(items) {
            if (!items || items.length === 0) return;
            // Aplicar cache primero — los que estén cacheados se traducen instantáneamente
            // y no van al gateway.
            const remaining = [];
            items.forEach(item => {
                if (!applyCachedTranslation(item)) remaining.push(item);
            });
            if (remaining.length === 0) return;
            pending.push(...remaining);
            if (flushTimer) return;
            flushTimer = setTimeout(flush, 250);
        }

        // Reintento exponencial: 250ms, 750ms, 2250ms.
        function flush(retryAttempt) {
            flushTimer = null;
            if (pending.length === 0) return;
            const batch = pending.splice(0, pending.length);
            const fields = {};
            batch.forEach((item, i) => { fields['n' + i] = item.original; });

            const csrfMeta = document.querySelector('meta[name=csrf-token]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

            fetch(translateDomUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Lingua-Lang': currentLang },
                body: JSON.stringify({ fields, target_lang: currentLang }),
            })
                .then(r => r.ok ? r.json() : Promise.reject('http-' + r.status))
                .then(data => {
                    if (!data || !data.fields) return;
                    batch.forEach((item, i) => {
                        const translated = data.fields['n' + i];
                        if (!translated || translated === item.original) return;
                        // Aplicar al DOM
                        if (item.kind === 'text') {
                            item.node.nodeValue = translated;
                        } else {
                            item.el.setAttribute(item.attr, translated);
                            item.el['__lingua_' + item.attr] = translated;
                        }
                        // Persistir en cache
                        cache[item.original] = translated;
                        cacheDirty = true;
                    });
                })
                .catch(() => {
                    // Reintento con backoff
                    const attempt = (retryAttempt || 0) + 1;
                    if (attempt > 3) return;
                    pending.unshift(...batch);
                    if (!flushTimer) flushTimer = setTimeout(() => flush(attempt), 250 * Math.pow(3, attempt - 1));
                });
        }

        // Observer para mutaciones futuras (SPAs, modales, etc.)
        const observer = new MutationObserver(mutations => {
            const items = [];
            for (const m of mutations) {
                m.addedNodes.forEach(n => {
                    if (n.nodeType === 1) items.push(...collectFromSubtree(n));
                    else if (n.nodeType === 3 && !seen.has(n)) {
                        const t = n.nodeValue && n.nodeValue.trim();
                        if (t && t.length >= 3 && !shouldSkipElement(n.parentElement)) {
                            seen.add(n);
                            items.push({ kind: 'text', node: n, original: t });
                        }
                    }
                });
                // Atributos modificados de elementos existentes (ej. React updates)
                if (m.type === 'attributes' && m.target && m.target.nodeType === 1
                    && VISIBLE_ATTRS.includes(m.attributeName)) {
                    const el = m.target;
                    if (!shouldSkipElement(el)) {
                        const val = (el.getAttribute(m.attributeName) || '').trim();
                        if (!shouldSkipAttrValue(val)) {
                            const key = '__lingua_' + m.attributeName;
                            if (el[key] !== val) {
                                el[key] = val;
                                items.push({ kind: 'attr', el, attr: m.attributeName, original: val });
                            }
                        }
                    }
                }
            }
            enqueue(items);
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: VISIBLE_ATTRS,
        });

        // ⭐ FIX CRÍTICO v1.3.0: procesar el DOM INICIAL al arrancar.
        // Sin esto, los placeholders ya presentes (incluyendo los que React
        // renderizó antes de que MutationObserver estuviera activo) NO se
        // traducían — éste era el bug principal reportado.
        enqueue(collectFromSubtree(document.body));

        // Re-scan cuando cambia el hash de la URL (SPA routing).
        window.addEventListener('hashchange', () => {
            setTimeout(() => enqueue(collectFromSubtree(document.body)), 300);
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 10. Init
    // ─────────────────────────────────────────────────────────────
    function init() {
        injectStyles();
        buildSelector();
        checkTranslating();
        interceptForms();
        setupUniversalTranslator();   // ← v1.3.0: cubre DOM inicial + dinámico + atributos completos
        autoDetectLanguage();
        completeProgress();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
