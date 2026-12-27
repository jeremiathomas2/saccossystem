/* SACCOS MIS — shell interactions (vanilla, no dependencies) */
(() => {
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const body = document.body;
    const modifier = (e) => e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0;

    /* ---------- theme ---------- */
    const root = document.documentElement;
    const MQ_DARK = window.matchMedia('(prefers-color-scheme: dark)');

    function storedTheme() {
        try {
            const stored = localStorage.getItem('saccos-theme');
            if (stored === 'light' || stored === 'dark') return stored;
        } catch (e) {}
        return 'system';
    }

    function applyTheme(value, persist) {
        if (persist) {
            try {
                if (value === 'system') localStorage.removeItem('saccos-theme');
                else localStorage.setItem('saccos-theme', value);
            } catch (e) {}
        }

        const dark = value === 'dark' || (value === 'system' && MQ_DARK.matches);
        root.setAttribute('data-t', dark ? 'dark' : 'light');

        $$('[data-theme-set]').forEach((b) => {
            const on = b.dataset.themeSet === value;
            b.classList.toggle('on', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
        });
    }

    /* applied before first paint so the shell never flashes the wrong theme */
    applyTheme(storedTheme(), false);

    /* ---------- shell layout state, kept across navigations ---------- */
    function setFlag(key, value) {
        body.classList.toggle(key, value);
        try {
            localStorage.setItem(key, value ? '1' : '0');
        } catch (e) {}
    }

    ['ex', 'hd'].forEach((key) => {
        try {
            if (localStorage.getItem(key) === '1') body.classList.add(key);
        } catch (e) {}
    });

    /* ---------- toast ---------- */
    let toastTimer;
    window.toast = (msg, type = 'ok') => {
        const el = $('#ts');
        if (!el) return;
        const isError = type === 'err';
        el.lastElementChild.textContent = msg;
        el.classList.toggle('err', isError);
        el.setAttribute('role', isError ? 'alert' : 'status');
        el.setAttribute('aria-live', isError ? 'assertive' : 'polite');
        el.classList.add('on');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => el.classList.remove('on'), 3200);
    };

    /* ---------- top progress bar ---------- */
    let pgTimer;
    function progress(on) {
        const el = $('#pg');
        if (!el) return;
        clearTimeout(pgTimer);
        if (on) {
            el.classList.remove('done');
            el.classList.add('on');
        } else {
            el.classList.add('done');
            el.classList.remove('on');
            pgTimer = setTimeout(() => el.classList.remove('done'), 420);
        }
    }

    /* ---------- drawer / modal ---------- */
    const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    let overlayTrigger = null;

    function openOverlay(el) {
        if (!el) return;
        if (!el.classList.contains('on')) overlayTrigger = document.activeElement;
        el.classList.add('on');
        $('#ov')?.classList.add('on');
        document.body.style.overflow = 'hidden';
        (el.querySelector(FOCUSABLE) || el).focus({ preventScroll: true });
    }
    function closeOverlays() {
        const wasOpen = $$('.dr.on, .mo.on').length > 0;
        $$('.dr.on, .mo.on').forEach((e) => e.classList.remove('on'));
        $('#ov')?.classList.remove('on');
        document.body.style.overflow = '';
        if (wasOpen) {
            if (overlayTrigger && document.contains(overlayTrigger)) overlayTrigger.focus({ preventScroll: true });
            overlayTrigger = null;
        }
    }
    window.openOverlay = openOverlay;
    window.closeOverlays = closeOverlays;
    window.SaccosNavigate = navigate;

    function trapOverlayFocus(e) {
        if (e.key !== 'Tab') return;
        const active = $('.dr.on, .mo.on');
        if (!active) return;
        const items = $$(FOCUSABLE, active).filter((el) => el.offsetParent !== null);
        if (!items.length) {
            e.preventDefault();
            active.focus({ preventScroll: true });
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        if (e.shiftKey && (document.activeElement === first || !active.contains(document.activeElement))) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }

    window.drawer = (html) => {
        const dr = $('#dr');
        if (!dr) return;
        dr.innerHTML = html;
        hydrate(dr, false);
        openOverlay(dr);
    };

    /* ---------- popover menus (header profile + kebabs) ---------- */
    let portal = null;
    function portalEl() {
        if (!portal) {
            portal = document.createElement('div');
            /* A plain, transparent positioning container. It must NOT carry
               `.mnu-pop`, whose `opacity: 0` / `visibility: hidden` would hide
               every menu portalled into it. */
            portal.className = 'mnu-portal';
            document.body.appendChild(portal);
        }
        return portal;
    }

    function closeMenus() {
        const focusedMenu = document.activeElement?.closest('.mnu-pop, .pf-menu, .hd-menu');
        let focusTarget = null;

        $$('.mnu.open').forEach((mnu) => {
            mnu.classList.remove('open');
            const btn = $('[data-menu]', mnu);
            const pop = btn && btn.__pop;
            if (pop) {
                pop.classList.remove('open');
                pop.style.left = '';
                pop.style.top = '';
                if (pop.__home && pop.parentElement !== pop.__home) pop.__home.appendChild(pop);
            }
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });

        const pf = $('#pf');
        if (pf) {
            pf.classList.remove('open');
            $('#pf-btn')?.setAttribute('aria-expanded', 'false');
        }

        $$('.hd-pop.open').forEach((pop) => {
            pop.classList.remove('open');
            $('[aria-haspopup]', pop)?.setAttribute('aria-expanded', 'false');
        });

        if (focusedMenu && document.contains(focusedMenu)) {
            if (focusedMenu.classList.contains('mnu-pop')) {
                focusTarget = $$('[data-menu]').find((b) => b.__pop === focusedMenu) || null;
            } else if (focusedMenu.classList.contains('pf-menu')) {
                focusTarget = $('#pf-btn');
            } else {
                focusTarget = focusedMenu.closest('.hd-pop')?.querySelector('[aria-haspopup]') || null;
            }
            if (focusTarget && document.contains(focusTarget)) focusTarget.focus({ preventScroll: true });
        }
    }

    function toggleMenu(btn) {
        const mnu = btn.closest('.mnu');
        const pop = mnu ? $('.mnu-pop', mnu) : null;
        if (!mnu || !pop) return;

        const wasOpen = mnu.classList.contains('open');
        closeMenus();
        if (wasOpen) return;

        btn.__pop = pop;
        mnu.classList.add('open');
        btn.setAttribute('aria-expanded', 'true');

        if (btn.dataset.fixed === undefined) return;

        // Row menus are positioned against the viewport so table overflow cannot clip them.
        pop.__home = mnu;
        portalEl().replaceChildren(pop);
        pop.classList.add('open');

        requestAnimationFrame(() => {
            const r = btn.getBoundingClientRect();
            const w = pop.offsetWidth || 212;
            const h = pop.offsetHeight || 200;
            const left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8));
            let top = r.bottom + 8;
            if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 8);
            pop.style.left = left + 'px';
            pop.style.top = top + 'px';
        });
    }

    function toggleProfile() {
        const pf = $('#pf');
        if (!pf) return;
        const open = !pf.classList.contains('open');
        closeMenus();
        pf.classList.toggle('open', open);
        $('#pf-btn')?.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    /* header hover dropdowns (notifications + appearance) — same contract as #pf */
    function togglePop(pop) {
        if (!pop) return;
        const open = !pop.classList.contains('open');
        closeMenus();
        pop.classList.toggle('open', open);
        $('[aria-haspopup]', pop)?.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    /* ---------- clipboard ---------- */
    function copy(text) {
        if (!text) return;
        const done = () => window.toast('Copied: ' + text);
        const fallback = () => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
            } catch (e) {}
            ta.remove();
            done();
        };
        if (navigator.clipboard?.writeText) navigator.clipboard.writeText(text).then(done).catch(fallback);
        else fallback();
    }

    /* ---------- record drawer (right side menu) ---------- */
    async function openPanel(url, row) {
        const dr = $('#dr');
        if (!dr || !url) return;

        dr.innerHTML =
            '<div class="dr-load">' +
            '<span class="sk" style="height:16px;width:55%"></span>' +
            '<span class="sk" style="height:12px;width:85%"></span>' +
            '<span class="sk" style="height:12px;width:70%"></span>' +
            '<span class="sk" style="height:12px;width:78%"></span>' +
            '<span class="sk" style="height:12px;width:62%"></span>' +
            '</div>';
        openOverlay(dr);

        try {
            const res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            dr.innerHTML = await res.text();
            hydrate(dr, false);
        } catch (err) {
            closeOverlays();
            const link = row?.querySelector('a[href]');
            if (link) location.href = link.href;
            else window.toast('Unable to load record details.', 'err');
        }
    }

    /* ---------- menu actions ---------- */
    function handleAction(el) {
        const act = el.dataset.act;
        // Row menus (`data-fixed`) are portaled to <body> while open, so the pop
        // no longer has the `.mnu` ancestor: fall back to the home `.mnu` recorded
        // when it was portaled, otherwise the row (and its reference) is lost.
        const pop = el.closest('.mnu-pop');
        const menu = el.closest('.mnu') || pop?.__home || null;
        const row = menu?.closest('tr[data-panel]') || null;

        if (act === 'panel') {
            closeMenus();
            if (row) openPanel(row.dataset.panel, row);
            return;
        }

        if (act === 'copy-ref') {
            const value = el.dataset.ref || row?.dataset.ref || $('#dr h3')?.textContent?.trim() || '';
            closeMenus();
            copy(value);
            return;
        }

        if (act === 'copy-link') {
            closeMenus();
            copy(location.href);
            return;
        }

        if (act === 'print') {
            closeMenus();
            const printingDrawer = !!el.closest('#dr');
            document.body.classList.toggle('print-drawer', printingDrawer);
            const done = () => {
                document.body.classList.remove('print-drawer');
                window.removeEventListener('afterprint', done);
            };
            window.addEventListener('afterprint', done);
            setTimeout(() => {
                window.print();
                // Some browsers do not fire afterprint; clear on the next turn.
                if (document.body.classList.contains('print-drawer')) setTimeout(done, 500);
            }, 80);
            return;
        }

        if (act === 'refresh') {
            closeMenus();
            navigate(location.href, false);
        }
    }

    /* ---------- SPA-style partial navigation ---------- */
    const SPA_PATHS = ['/dashboard', '/m/', '/reports', '/settings', '/profile', '/search'];
    const SPA_SKIP = /\/(export|print|panel)$/;

    function isSpaPath(pathname) {
        if (SPA_SKIP.test(pathname)) return false;

        return SPA_PATHS.some((p) => pathname === p || pathname.startsWith(p));
    }

    let navToken = 0;

    async function navigate(url, push = true) {
        const target = new URL(url, location.origin);
        if (!isSpaPath(target.pathname)) {
            location.href = target.href;
            return;
        }

        const token = ++navToken;
        progress(true);

        try {
            const res = await fetch(target.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);

            const html = await res.text();
            if (token !== navToken) return;

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const fresh = doc.querySelector('#v');
            const current = $('#v');
            if (!fresh || !current) throw new Error('Missing content container');

            closeOverlays();
            closeMenus();

            // the rail and header stay mounted; only the content area and title change.
            current.innerHTML = fresh.innerHTML;
            syncHeader(doc);
            syncNav(doc);

            if (push) history.pushState({ spa: true }, '', target.href);

            hydrate(current, true);
            current.classList.remove('pg-in');
            void current.offsetWidth;
            current.classList.add('pg-in');

            window.scrollTo(0, 0);
            raiseFlash(doc);

            if (target.hash) {
                requestAnimationFrame(() => document.querySelector(target.hash)?.scrollIntoView({ block: 'start' }));
            }
        } catch (err) {
            if (token === navToken) location.href = target.href;
        } finally {
            if (token === navToken) progress(false);
        }
    }

    function syncHeader(doc) {
        const title = doc.querySelector('header .ti h1');
        const sub = doc.querySelector('header .ti .sub');
        const heading = $('header .ti h1');
        const subtitle = $('header .ti .sub');
        if (title && heading) heading.textContent = title.textContent;
        if (sub && subtitle) subtitle.textContent = sub.textContent;
        if (doc.title) document.title = doc.title;

        const query = doc.querySelector('header #q');
        const current = $('header #q');
        if (query && current) current.value = query.value;

        const bell = doc.querySelector('header #bell');
        const active = $('header #bell');
        if (bell && active) active.innerHTML = bell.innerHTML;

        const feed = doc.querySelector('header #nt-menu .box');
        const shown = $('#nt-menu .box');
        if (feed && shown) shown.innerHTML = feed.innerHTML;
    }

    function syncNav(doc) {
        const fresh = doc.querySelectorAll('#rail .nb');
        const current = $$('#rail .nb');
        if (!fresh.length || fresh.length !== current.length) return;

        current.forEach((el, i) => {
            el.classList.toggle('on', fresh[i].classList.contains('on'));
            if (fresh[i].hasAttribute('aria-current')) el.setAttribute('aria-current', 'page');
            else el.removeAttribute('aria-current');
        });

        // the group title carries the highlight while one of its items is current
        $$('#rail .ng').forEach((group) => group.classList.toggle('act', !!$('.nb.on', group)));
    }

    function raiseFlash(doc) {
        const flash = doc.querySelector('#flash');
        if (!flash) return;
        flash.querySelectorAll('[data-flash]').forEach((n) => {
            setTimeout(() => window.toast(n.dataset.flash, n.dataset.flashType || 'ok'), 140);
        });
    }

    /* ---------- delegated clicks ---------- */
    document.addEventListener('click', (e) => {
        // `.gh` is also the ghost-button variant (`.bt.gh`); only the sidebar
        // group header — a `.gh` that is a direct child of `.ng` — toggles a group.
        const groupBtn = e.target.closest('.ng > .gh');
        if (groupBtn) {
            e.preventDefault();
            const group = groupBtn.closest('.ng');
            const open = !group.classList.contains('open');
            group.classList.toggle('open', open);
            groupBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            return;
        }

        const popBtn = e.target.closest('[data-hd-pop]');
        if (popBtn) {
            e.preventDefault();
            togglePop(document.getElementById(popBtn.dataset.hdPop));
            return;
        }

        const themeChoice = e.target.closest('[data-theme-set]');
        if (themeChoice) {
            e.preventDefault();
            applyTheme(themeChoice.dataset.themeSet, true);
            closeMenus();
            return;
        }

        const menuBtn = e.target.closest('[data-menu]');
        if (menuBtn) {
            e.preventDefault();
            toggleMenu(menuBtn);
            return;
        }

        const act = e.target.closest('[data-act]');
        if (act) {
            e.preventDefault();
            handleAction(act);
            return;
        }

        const pfBtn = e.target.closest('#pf-btn');
        if (pfBtn) {
            e.preventDefault();
            toggleProfile();
            return;
        }

        const inMenu = e.target.closest('.mnu-pop, .pf-menu, .hd-menu');
        closeMenus();

        if (modifier(e)) return;

        const row = e.target.closest('tbody tr[data-panel]');
        if (row && !e.target.closest('td.tdact, a[href]')) {
            e.preventDefault();
            openPanel(row.dataset.panel, row);
            return;
        }

        const link = e.target.closest('a[href]');
        if (!link || inMenu !== link.closest('.mnu-pop, .pf-menu, .hd-menu')) return;
        interceptLink(e, link);
    });

    function interceptLink(e, link) {
        if (e.defaultPrevented) return;
        if (link.target === '_blank' || link.hasAttribute('download') || link.dataset.nospa !== undefined) return;

        const url = new URL(link.getAttribute('href'), location.origin);
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) {
            e.preventDefault();
            document.querySelector(url.hash)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        if (!isSpaPath(url.pathname)) return;

        e.preventDefault();
        navigate(url.href);
    }

    /* ---------- GET forms keep the shell mounted too ---------- */
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;
        if (form.dataset.nospa !== undefined) return;

        const url = new URL(form.getAttribute('action') || location.href, location.origin);
        if (url.origin !== location.origin || !isSpaPath(url.pathname)) return;

        e.preventDefault();
        const params = new URLSearchParams(new FormData(form));
        Array.from(params.entries()).forEach(([k, v]) => {
            if (v === '') params.delete(k);
        });
        const qs = params.toString();
        navigate(url.pathname + (qs ? '?' + qs : ''));
    });

    /* ---------- keyboard ---------- */
    function menuContainer() {
        const active = document.activeElement;
        const open = $('.mnu-pop.open, .mnu.open > .mnu-pop, .pf.open .pf-menu, .hd-pop.open .hd-menu, .pf-menu:focus-within, .hd-menu:focus-within');
        if (open && (!active || open.contains(active))) return open;
        if (open && active?.hasAttribute('aria-haspopup') &&
            open.closest('.mnu, .pf, .hd-pop')?.contains(active)) return open;
        if (active) {
            const parent = active.closest('.mnu-pop, .pf-menu, .hd-menu');
            if (parent) return parent;
        }
        return null;
    }

    function moveMenuFocus(menu, where) {
        const items = $$('[role="menuitem"], [role="menuitemradio"]', menu).filter((el) => el.offsetParent !== null);
        if (!items.length) return;
        const current = items.indexOf(document.activeElement);
        let next;
        if (where === 'first') next = 0;
        else if (where === 'last') next = items.length - 1;
        else {
            const step = where === 'next' ? 1 : -1;
            next = current === -1
                ? (step > 0 ? 0 : items.length - 1)
                : (current + step + items.length) % items.length;
        }
        items[next].focus();
    }

    document.addEventListener('keydown', (e) => {
        trapOverlayFocus(e);

        if (e.key === 'Escape') {
            closeMenus();
            closeOverlays();
            return;
        }

        const menu = menuContainer();
        if (!menu) return;

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            moveMenuFocus(menu, e.key === 'ArrowDown' ? 'next' : 'prev');
        } else if (e.key === 'Home' || e.key === 'End') {
            e.preventDefault();
            moveMenuFocus(menu, e.key === 'Home' ? 'first' : 'last');
        }
    });

    /* ---------- element bindings (re-run after every partial swap) ---------- */
    function bindOverlayTriggers(root) {
        $$('[data-drawer]', root).forEach((b) =>
            b.addEventListener('click', (e) => {
                e.preventDefault();
                const t = document.getElementById(b.dataset.drawer);
                if (t) openOverlay(t);
            }),
        );
        $$('[data-modal]', root).forEach((b) =>
            b.addEventListener('click', (e) => {
                e.preventDefault();
                const t = document.getElementById(b.dataset.modal);
                if (t) openOverlay(t);
            }),
        );
        $$('[data-close]', root).forEach((b) => b.addEventListener('click', closeOverlays));
    }

    function bindConfirms(root) {
        $$('form[data-confirm], a[data-confirm], button[data-confirm]', root).forEach((el) => {
            el.addEventListener('click', (e) => {
                if (!window.confirm(el.dataset.confirm)) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            });
        });
    }

    function bindTables(root) {
        $$('[data-table]', root).forEach((wrap) => {
            const table = $('table', wrap);
            if (!table) return;
            const tbody = $('tbody', table);
            const search = wrap.dataset.search ? document.getElementById(wrap.dataset.search) : null;

            if (search) {
                let debounce;
                search.addEventListener('input', () => {
                    clearTimeout(debounce);
                    debounce = setTimeout(() => {
                        const q = search.value.trim().toLowerCase();
                        let visible = 0;
                        $$('tr', tbody).forEach((tr) => {
                            const match = tr.textContent.toLowerCase().includes(q);
                            tr.style.display = match ? '' : 'none';
                            if (match) visible++;
                        });
                        const em = $('[data-empty]', wrap);
                        if (em) em.style.display = visible ? 'none' : '';
                    }, 120);
                });
            }

            $$('th[data-sort]', table).forEach((th) => {
                th.dataset.dir = '';
                th.setAttribute('aria-sort', 'none');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.innerHTML = '<span></span><svg class="cv" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
                btn.firstElementChild.textContent = th.textContent.trim();
                th.replaceChildren(btn);

                const sort = () => {
                    const idx = Array.from(th.parentNode.children).indexOf(th);
                    const dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
                    $$('th[data-sort]', th.parentNode).forEach((x) => {
                        x.dataset.dir = '';
                        x.setAttribute('aria-sort', 'none');
                        x.querySelector('.cv')?.classList.remove('asc');
                    });
                    th.dataset.dir = dir;
                    th.setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
                    btn.querySelector('.cv')?.classList.toggle('asc', dir === 'asc');
                    const rows = $$('tr', tbody);
                    rows.sort((a, b) => {
                        const av = (a.children[idx]?.innerText || '').trim();
                        const bv = (b.children[idx]?.innerText || '').trim();
                        const an = parseFloat(av.replace(/[^0-9.\-]/g, ''));
                        const bn = parseFloat(bv.replace(/[^0-9.\-]/g, ''));
                        let cmp;
                        if (!isNaN(an) && !isNaN(bn)) cmp = an - bn;
                        else cmp = av.localeCompare(bv);
                        return dir === 'asc' ? cmp : -cmp;
                    });
                    rows.forEach((r) => tbody.appendChild(r));
                };
                btn.addEventListener('click', sort);
            });
        });
    }

    function bindPasswordToggles(root) {
        $$('[data-pw]', root).forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.pw);
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });
        });
    }

    function bindUnsaved(root) {
        $$('form[data-guard]', root).forEach((form) => {
            form.addEventListener('input', () => form.classList.add('dirty'));
            form.addEventListener('submit', () => form.classList.remove('dirty'));
        });
    }

    function bindDemoFills(root) {
        $$('[data-fill]', root).forEach((btn) => btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.fillTarget || 'username');
            if (target) {
                target.value = btn.dataset.fill;
                target.focus();
            }
        }));
    }

    function anim(root) {
        $$('.c', root).forEach((c, i) => c.style.setProperty('--i', i));
        $$('tbody tr', root).forEach((r, i) => r.style.setProperty('--i', i));
    }

    function hydrate(root, animate) {
        bindOverlayTriggers(root);
        bindConfirms(root);
        bindTables(root);
        bindPasswordToggles(root);
        bindDemoFills(root);
        bindUnsaved(root);
        if (animate) anim(root);
        window.SaccosCharts?.hydrate(root);
    }

    /* ---------- boot ---------- */
    document.addEventListener('DOMContentLoaded', () => {
        hydrate(document, true);

        $('#ex')?.addEventListener('click', () => setFlag('ex', !body.classList.contains('ex')));
        $('#mn')?.addEventListener('click', () => {
            const hiding = !body.classList.contains('hd');
            setFlag('hd', hiding);
            if (window.matchMedia('(max-width: 820px)').matches) {
                window.toast(hiding ? 'Menu hidden' : 'Menu shown');
            }
        });

        window.addEventListener('beforeunload', (e) => {
            if ($('form[data-guard].dirty')) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        window.addEventListener('popstate', () => navigate(location.href, false));

        /* clicking the backdrop (outside the drawer/modal) dismisses it */
        $('#ov')?.addEventListener('click', closeOverlays);

        const closeOnMove = () => closeMenus();
        window.addEventListener('scroll', closeOnMove, { passive: true });
        window.addEventListener('resize', closeOnMove, { passive: true });

        raiseFlash(document);
    });
})();
