/* SACCOS MIS — dependency-free interactive chart engine.
   Renders the analytics payload returned by the dashboard into responsive,
   accessible SVG charts with tooltips, legends, drill-down and empty states. */
(() => {
    const SVG_NS = 'http://www.w3.org/2000/svg';

    const LIGHT = ['#001ced', '#12b76a', '#f79009', '#7a5cff', '#0ea5e9', '#f04438', '#8b5cf6', '#0d9488'];
    const DARK = ['#5b6cff', '#12b76a', '#f79009', '#9d8cff', '#38bdf8', '#f04438', '#a78bfa', '#2dd4bf'];

    const isDark = () => document.documentElement.getAttribute('data-t') === 'dark';
    const palette = () => (isDark() ? DARK : LIGHT);
    const color = (i) => palette()[i % palette().length];

    const esc = (value) =>
        String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    let currency = 'TZS';

    const num = (v) => Number(v || 0).toLocaleString('en-US');

    function money(v) {
        const a = Math.abs(Number(v) || 0);
        if (a >= 1e9) return currency + ' ' + (v / 1e9).toFixed(2) + 'B';
        if (a >= 1e6) return currency + ' ' + (v / 1e6).toFixed(1) + 'M';
        if (a >= 1e3) return currency + ' ' + Math.round(v / 1e3) + 'K';
        return currency + ' ' + Number(v || 0).toFixed(0);
    }

    const exact = (v) => currency + ' ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    /** Short axis label for a numeric value. */
    const axis = (v) => {
        const a = Math.abs(v);
        if (a >= 1e9) return (v / 1e9).toFixed(1) + 'B';
        if (a >= 1e6) return (v / 1e6).toFixed(1) + 'M';
        if (a >= 1e3) return Math.round(v / 1e3) + 'K';
        return a >= 100 ? Math.round(v).toString() : Number(v.toFixed(1)).toString();
    };

    /* ------------------------------------------------------------------ */
    /* Tooltip                                                             */
    /* ------------------------------------------------------------------ */

    function showTipAt(wrap, html, x, y) {
        let tip = wrap.querySelector('.an-tip');
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'an-tip';
            wrap.appendChild(tip);
        }
        tip.innerHTML = html;
        tip.classList.add('on');

        const rect = wrap.getBoundingClientRect();
        const w = tip.offsetWidth;
        const h = tip.offsetHeight;

        tip.style.left = Math.max(6, Math.min(x + 14, rect.width - w - 6)) + 'px';
        tip.style.top = Math.max(6, y - h - 12) + 'px';
    }

    function showTip(wrap, html, event) {
        const rect = wrap.getBoundingClientRect();
        showTipAt(wrap, html, event.clientX - rect.left, event.clientY - rect.top);
    }

    function tipFromFocus(wrap, target, html) {
        const wrapRect = wrap.getBoundingClientRect();
        const r = target.getBoundingClientRect();
        showTipAt(wrap, html, r.left - wrapRect.left + r.width / 2, r.top - wrapRect.top);
    }

    function hideTip(wrap) {
        wrap.querySelector('.an-tip')?.classList.remove('on');
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    function svgEl(tag, attrs = {}) {
        const el = document.createElementNS(SVG_NS, tag);
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        return el;
    }

    /** Keep at most `max` x labels readable. */
    function labelStep(count, max) {
        return Math.max(1, Math.ceil(count / max));
    }

    function srTable(labels, series, unit) {
        const head = ['Period', ...series.map((s) => s.name)];
        let html = '<table class="an-sr"><caption>Data table</caption><thead><tr>' +
            head.map((h) => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>';
        labels.forEach((label, i) => {
            html += '<tr><td>' + esc(label) + '</td>' +
                series.map((s) => '<td>' + esc(s.format === 'money' ? exact(s.data[i]) : num(s.data[i])) + '</td>').join('') +
                '</tr>';
        });
        return html + '</tbody></table>';
    }

    function srTableValues(labels, values, unit) {
        let html = '<table class="an-sr"><caption>Data table</caption><thead><tr><th>Segment</th><th>Value</th></tr></thead><tbody>';
        labels.forEach((label, i) => {
            html += '<tr><td>' + esc(label) + '</td><td>' + esc(unit === 'money' ? exact(values[i]) : num(values[i])) + '</td></tr>';
        });
        return html + '</tbody></table>';
    }

    /* ------------------------------------------------------------------ */
    /* Renderers                                                           */
    /* ------------------------------------------------------------------ */

    const W = 760;
    const PAD = { l: 58, r: 20, t: 18, b: 40 };

    function renderCartesian(spec, wrap, hidden) {
        const series = spec.series || [];
        const active = series.map((s, i) => ({ s, i })).filter(({ i }) => !hidden.has(i));
        const labels = spec.labels || [];
        const H = spec.type === 'bar' || spec.type === 'grouped' ? 300 : 280;

        const flat = active.flatMap(({ s }) => s.data.map((v) => Number(v) || 0));
        const max = Math.max(1, ...flat) * 1.15;

        const plotW = W - PAD.l - PAD.r;
        const plotH = H - PAD.t - PAD.b;
        const n = Math.max(labels.length, 1);
        const banded = spec.type === 'bar' || spec.type === 'grouped';
        const step = banded ? plotW / n : plotW / Math.max(n - 1, 1);
        const cx = (i) => (banded ? PAD.l + step * i + step / 2 : PAD.l + step * i);
        const cy = (v) => PAD.t + plotH - (Math.max(0, Number(v) || 0) / max) * plotH;

        let svg = '';
        for (let t = 0; t <= 4; t++) {
            const y = PAD.t + (plotH / 4) * t;
            svg += '<line class="an-grid" x1="' + PAD.l + '" x2="' + (W - PAD.r) + '" y1="' + y + '" y2="' + y + '"></line>';
            svg += '<text class="an-axis" x="' + (PAD.l - 8) + '" y="' + (y + 3.5) + '" text-anchor="end">' + esc(axis((max / 4) * (4 - t))) + '</text>';
        }

        if (spec.type === 'grouped') {
            const groupW = step * 0.68;
            const barW = groupW / Math.max(active.length, 1);
            active.forEach(({ s, i }, si) => {
                s.data.forEach((v, xi) => {
                    const x = cx(xi) - groupW / 2 + si * barW;
                    const y = cy(v);
                    svg += '<rect class="an-bar" rx="4" fill="' + color(i) + '" x="' + x.toFixed(1) + '" y="' + y.toFixed(1) +
                        '" width="' + Math.max(2, barW - 3).toFixed(1) + '" height="' + Math.max(0, PAD.t + plotH - y).toFixed(1) +
                        '" data-tip="' + esc(xi) + '|' + esc(si) + '"></rect>';
                });
            });
        } else if (spec.type === 'bar') {
            const barW = Math.max(3, step * 0.62);
            active.forEach(({ s, i }) => {
                s.data.forEach((v, xi) => {
                    const y = cy(v);
                    svg += '<rect class="an-bar" rx="4" fill="' + color(i) + '" x="' + (cx(xi) - barW / 2).toFixed(1) + '" y="' + y.toFixed(1) +
                        '" width="' + barW.toFixed(1) + '" height="' + Math.max(0, PAD.t + plotH - y).toFixed(1) +
                        '" data-tip="' + esc(xi) + '|0"></rect>';
                });
            });
        } else {
            active.forEach(({ s, i }) => {
                const pts = s.data.map((v, xi) => cx(xi).toFixed(1) + ',' + cy(v).toFixed(1)).join(' ');
                if (spec.type === 'area') {
                    const first = cx(0).toFixed(1);
                    const last = cx(s.data.length - 1).toFixed(1);
                    svg += '<path class="an-area" fill="' + color(i) + '" d="M' + first + ',' + (PAD.t + plotH) +
                        ' L' + pts.replace(/ /g, ' L') + ' L' + last + ',' + (PAD.t + plotH) + ' Z"></path>';
                }
                svg += '<polyline class="an-line ln" fill="none" stroke="' + color(i) + '" stroke-width="2.4" stroke-linejoin="round" ' +
                    'stroke-linecap="round" pathLength="1" points="' + pts + '"></polyline>';
            });
        }

        // hover bands capture the pointer for the whole x index
        const bandW = banded ? step : step;
        labels.forEach((label, xi) => {
            const x = banded ? cx(xi) - step / 2 : cx(xi) - step / 2;
            svg += '<rect class="an-hit" x="' + x.toFixed(1) + '" y="' + PAD.t + '" width="' + bandW.toFixed(1) + '" height="' + plotH +
                '" data-hit="' + xi + '"></rect>';
        });

        const lstep = labelStep(n, banded ? 9 : 8);
        labels.forEach((label, xi) => {
            if (xi % lstep !== 0 && xi !== labels.length - 1) return;
            svg += '<text class="an-axis" x="' + cx(xi).toFixed(1) + '" y="' + (H - PAD.b + 20) + '" text-anchor="middle">' + esc(label) + '</text>';
        });

        const plot = document.createElement('div');
        plot.className = 'an-plot';
        plot.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" preserveAspectRatio="xMidYMid meet" aria-label="' +
            esc(spec.title || 'Chart') + '">' + svg + '</svg>';
        wrap.appendChild(plot);

        // tooltips
        plot.querySelectorAll('[data-hit]').forEach((hit) => {
            hit.addEventListener('mouseenter', (e) => {
                const xi = Number(hit.dataset.hit);
                let html = '<b>' + esc(labels[xi]) + '</b>';
                series.forEach((s, i) => {
                    if (hidden.has(i)) return;
                    const value = s.data[xi] ?? 0;
                    html += '<span><i style="background:' + color(i) + '"></i>' + esc(s.name) + '<b>' +
                        esc(s.format === 'money' ? exact(value) : num(value)) + '</b></span>';
                });
                showTip(plot, html, e);
            });
            hit.addEventListener('mousemove', (e) => showTip(plot, plot.querySelector('.an-tip')?.innerHTML || '', e));
            hit.addEventListener('mouseleave', () => hideTip(plot));
            hit.addEventListener('click', () => drill(spec.drillDimension || 'trend', labels[Number(hit.dataset.hit)]));
        });

        plot.querySelectorAll('rect[data-tip]').forEach((bar) => {
            const [xi, si] = bar.dataset.tip.split('|').map(Number);
            const s = series[active[si] ? active[si].i : 0] || series[0];
            bar.addEventListener('mouseenter', (e) =>
                showTip(plot, '<b>' + esc(labels[xi]) + '</b><span><i style="background:' + bar.getAttribute('fill') + '"></i>' +
                    esc(s.name) + '<b>' + esc(s.format === 'money' ? exact(s.data[xi]) : num(s.data[xi])) + '</b></span>', e));
            bar.addEventListener('mousemove', (e) => showTip(plot, plot.querySelector('.an-tip')?.innerHTML || '', e));
            bar.addEventListener('mouseleave', () => hideTip(plot));
        });

        return { legend: series.map((s, i) => ({ name: s.name, color: color(i) })), sr: srTable(labels, series, spec.format) };
    }

    function renderHBar(spec, wrap, hidden) {
        const labels = spec.labels || [];
        const values = spec.values || [];
        const max = Math.max(1, ...values.map((v) => Number(v) || 0));
        const rowH = 34;
        const gap = 10;
        const H = labels.length * (rowH + gap) + 16;
        const labelW = 176;
        const valueW = 96;
        const barMax = W - labelW - valueW;

        let svg = '';
        labels.forEach((label, i) => {
            const y = 8 + i * (rowH + gap);
            const w = Math.max(3, ((Number(values[i]) || 0) / max) * barMax);
            const text = label.length > 24 ? label.slice(0, 23) + '…' : label;
            svg += '<text class="an-axis an-strong" x="0" y="' + (y + rowH / 2 + 4) + '">' + esc(text) + '</text>';
            svg += '<rect class="an-track" rx="8" x="' + labelW + '" y="' + y + '" width="' + barMax + '" height="' + rowH + '"></rect>';
            svg += '<rect class="an-barx" rx="8" fill="' + color(i) + '" x="' + labelW + '" y="' + y + '" width="' + w.toFixed(1) +
                '" height="' + rowH + '" data-hb="' + i + '" tabindex="0" role="button" aria-label="' +
                esc(label + ': ' + (spec.format === 'money' ? exact(values[i]) : num(values[i]))) + '"></rect>';
            svg += '<text class="an-axis an-value" x="' + (W - 4) + '" y="' + (y + rowH / 2 + 4) + '" text-anchor="end">' +
                esc(spec.format === 'money' ? money(values[i]) : num(values[i])) + '</text>';
        });

        const plot = document.createElement('div');
        plot.className = 'an-plot';
        plot.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + Math.max(H, 120) + '" role="img" preserveAspectRatio="xMidYMid meet" aria-label="' +
            esc(spec.title || 'Chart') + '">' + svg + '</svg>';
        wrap.appendChild(plot);

        plot.querySelectorAll('[data-hb]').forEach((bar) => {
            const i = Number(bar.dataset.hb);
            const html = '<b>' + esc(spec.labels[i]) + '</b><span><i style="background:' + bar.getAttribute('fill') + '"></i>' +
                esc(spec.title || '') + '<b>' + esc(spec.format === 'money' ? exact(values[i]) : num(values[i])) + '</b></span>';
            bar.addEventListener('mouseenter', (e) => showTip(plot, html, e));
            bar.addEventListener('mousemove', (e) => showTip(plot, plot.querySelector('.an-tip')?.innerHTML || '', e));
            bar.addEventListener('mouseleave', () => hideTip(plot));
            bar.addEventListener('focus', () => tipFromFocus(plot, bar, html));
            bar.addEventListener('blur', () => hideTip(plot));
            const activate = () => drill(spec.drillField || spec.drillDimension || 'loan_status', spec.labels[i]);
            bar.addEventListener('click', activate);
            bar.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    activate();
                }
            });
        });

        return { legend: null, sr: srTableValues(labels, values, spec.format) };
    }

    function renderDonut(spec, wrap) {
        const labels = spec.labels || [];
        const values = (spec.values || []).map((v) => Number(v) || 0);
        const total = values.reduce((a, b) => a + b, 0) || 1;
        const size = 240;
        const c = size / 2;
        const r = 96;
        const inner = 60;

        const polar = (angle, radius) => {
            const rad = ((angle - 90) * Math.PI) / 180;
            return [c + radius * Math.cos(rad), c + radius * Math.sin(rad)];
        };

        let svg = '';
        let angle = 0;
        values.forEach((v, i) => {
            const sweep = (v / total) * 360;
            const start = angle;
            const end = angle + sweep;
            angle = end;

            if (sweep <= 0) return;

            const [x1, y1] = polar(start, r);
            const [x2, y2] = polar(end, r);
            const [x3, y3] = polar(end, inner);
            const [x4, y4] = polar(start, inner);
            const large = sweep > 180 ? 1 : 0;

            svg += '<path class="an-seg" fill="' + color(i) + '" d="M' + x1.toFixed(2) + ',' + y1.toFixed(2) +
                ' A' + r + ',' + r + ' 0 ' + large + ' 1 ' + x2.toFixed(2) + ',' + y2.toFixed(2) +
                ' L' + x3.toFixed(2) + ',' + y3.toFixed(2) +
                ' A' + inner + ',' + inner + ' 0 ' + large + ' 0 ' + x4.toFixed(2) + ',' + y4.toFixed(2) +
                ' Z" data-don="' + i + '" tabindex="0" role="button" aria-label="' + esc(labels[i]) + '"></path>';
        });

        svg += '<text class="an-center" x="' + c + '" y="' + (c - 2) + '" text-anchor="middle">' + esc(total) + '</text>';
        svg += '<text class="an-center-lb" x="' + c + '" y="' + (c + 16) + '" text-anchor="middle">total</text>';

        const donut = document.createElement('div');
        donut.className = 'an-donut';
        donut.innerHTML = '<div class="an-donut-plot"><svg viewBox="0 0 ' + size + ' ' + size + '" role="img" aria-label="' +
            esc(spec.title || 'Distribution') + '">' + svg + '</svg><div class="an-tip"></div></div>';

        const legend = document.createElement('div');
        legend.className = 'an-legend an-legend-col';
        legend.innerHTML = labels.map((label, i) =>
            '<button type="button" class="an-key' + (spec.drillField ? ' an-drillable' : '') + '" data-don="' + i + '">' +
            '<i style="background:' + color(i) + '"></i><span class="an-key-lb">' + esc(label) + '</span>' +
            '<b>' + esc(spec.format === 'money' ? money(values[i]) : num(values[i])) +
            ' <em>' + ((values[i] / total) * 100).toFixed(0) + '%</em></b></button>').join('');

        wrap.appendChild(donut);
        wrap.appendChild(legend);

        const plotWrap = donut.querySelector('.an-donut-plot');

        const tipFor = (i) => '<b>' + esc(spec.labels[i]) + '</b><span><i style="background:' + color(i) + '"></i>' +
            esc(spec.format === 'money' ? exact(values[i]) : num(values[i])) + ' · ' + ((values[i] / total) * 100).toFixed(1) + '%</span>';

        donut.querySelectorAll('path[data-don]').forEach((path) => {
            const i = Number(path.dataset.don);
            path.addEventListener('mouseenter', (e) => showTip(plotWrap, tipFor(i), e));
            path.addEventListener('mousemove', (e) => showTip(plotWrap, tipFor(i), e));
            path.addEventListener('mouseleave', () => hideTip(plotWrap));
            path.addEventListener('focus', () => tipFromFocus(plotWrap, path, tipFor(i)));
            path.addEventListener('blur', () => hideTip(plotWrap));
            const activate = () => drill(spec.drillField || 'loan_status', spec.labels[i]);
            path.addEventListener('click', activate);
            path.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    activate();
                }
            });
        });

        legend.querySelectorAll('[data-don]').forEach((btn) => {
            const i = Number(btn.dataset.don);
            btn.addEventListener('mouseenter', (e) => showTip(plotWrap, tipFor(i), { clientX: plotWrap.getBoundingClientRect().right - 20, clientY: plotWrap.getBoundingClientRect().top + 40 }));
            btn.addEventListener('mouseleave', () => hideTip(plotWrap));
            btn.addEventListener('click', () => drill(spec.drillField || 'loan_status', spec.labels[i]));
        });

        return { legend: null, sr: srTableValues(labels, values, spec.format) };
    }

    /* ------------------------------------------------------------------ */
    /* Drill-down                                                          */
    /* ------------------------------------------------------------------ */

    function drill(dimension, value) {
        if (!value) return;
        const root = document.getElementById('an');
        const endpoint = root?.dataset.drill;
        if (!endpoint) return;

        const params = new URLSearchParams(location.search);
        params.set('dim', dimension);
        params.set('value', value);

        const url = endpoint + '?' + params.toString();
        if (window.openPanel) window.openPanel(url);
        else location.href = url;
    }

    /* ------------------------------------------------------------------ */
    /* Sparklines                                                          */
    /* ------------------------------------------------------------------ */

    function renderSpark(el) {
        let data = [];
        try {
            data = JSON.parse(el.dataset.spark || '[]');
        } catch (e) {
            data = [];
        }
        if (!data.length) return;

        const W2 = 92;
        const H2 = 26;
        const max = Math.max(1, ...data.map((v) => Number(v) || 0));
        const step = W2 / Math.max(data.length - 1, 1);
        const pts = data.map((v, i) => (i * step).toFixed(1) + ',' + (H2 - ((Number(v) || 0) / max) * (H2 - 4) - 2).toFixed(1)).join(' ');
        const up = Number(data[data.length - 1]) >= Number(data[0]);
        const stroke = up ? 'var(--ok)' : 'var(--er)';

        el.innerHTML = '<svg viewBox="0 0 ' + W2 + ' ' + H2 + '" role="img" aria-hidden="true" preserveAspectRatio="none">' +
            '<polyline class="an-line" fill="none" stroke="' + stroke + '" stroke-width="2" stroke-linejoin="round" ' +
            'stroke-linecap="round" points="' + pts + '"></polyline></svg>';
    }

    /* ------------------------------------------------------------------ */
    /* Public render                                                       */
    /* ------------------------------------------------------------------ */

    function render(el) {
        const spec = el.__spec || JSON.parse(el.dataset.chart || '{}');
        el.__spec = spec;
        if (!el.__hidden) el.__hidden = new Set();

        wrap_init: {
            el.innerHTML = '';
        }

        const hasValues = (spec.values || []).some((v) => Number(v) > 0);
        const hasSeries = (spec.series || []).some((s) => (s.data || []).some((v) => Number(v) > 0));

        if ((!spec.labels || !spec.labels.length) || (!hasValues && !hasSeries && (spec.values || []).length === 0 && (spec.series || []).length === 0)) {
            el.innerHTML = '<div class="empty"><p>No data available for the selected filters.</p></div>';
            el.dataset.ready = '1';
            return;
        }

        let out;
        switch (spec.type) {
            case 'hbar':
                out = renderHBar(spec, el, el.__hidden);
                break;
            case 'donut':
            case 'pie':
                out = renderDonut(spec, el, el.__hidden);
                break;
            default:
                out = renderCartesian(spec, el, el.__hidden);
        }

        if (out.legend && out.legend.length > 1) {
            const legend = document.createElement('div');
            legend.className = 'an-legend';
            legend.innerHTML = out.legend.map((item, i) =>
                '<button type="button" class="an-key' + (el.__hidden.has(i) ? ' off' : '') + '" data-legend="' + i + '">' +
                '<i style="background:' + item.color + '"></i><span class="an-key-lb">' + esc(item.name) + '</span></button>').join('');
            el.appendChild(legend);

            legend.querySelectorAll('[data-legend]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const i = Number(btn.dataset.legend);
                    if (el.__hidden.has(i)) el.__hidden.delete(i);
                    else {
                        // never hide every series at once
                        if (el.__hidden.size >= (spec.series || []).length - 1) return;
                        el.__hidden.add(i);
                    }
                    render(el);
                });
            });
        }

        if (out.sr) el.insertAdjacentHTML('beforeend', out.sr);
        el.classList.add('an-in');
        el.dataset.ready = '1';
    }

    function hydrate(root) {
        const scope = root || document;
        const an = document.getElementById('an');
        if (an?.dataset.currency) currency = an.dataset.currency;

        scope.querySelectorAll('[data-chart]').forEach((el) => {
            const spec = el.dataset.chart;
            let parsed = {};
            try {
                parsed = JSON.parse(spec || '{}');
            } catch (e) {
                parsed = {};
            }
            if (!parsed || !parsed.type) {
                el.innerHTML = '<div class="empty"><p>Chart definition unavailable.</p></div>';
                return;
            }
            el.__spec = parsed;
            render(el);
        });

        scope.querySelectorAll('[data-spark]').forEach(renderSpark);
        bindToolbar(scope);
    }

    /** Filter toolbar: auto-submit selects, reveal custom range inputs. */
    function bindToolbar(scope) {
        const form = scope.querySelector ? scope.querySelector('#an-form') : null;
        if (!form || form.__anBound) return;
        form.__anBound = true;

        const debounce = (fn, ms) => {
            let timer;
            return (...args) => {
                clearTimeout(timer);
                timer = setTimeout(() => fn(...args), ms);
            };
        };

        form.querySelectorAll('select[name]').forEach((select) => {
            select.addEventListener('change', () => {
                syncRange(form);
                form.requestSubmit();
            });
        });

        const range = form.querySelectorAll('input[type="date"]');
        const submit = debounce(() => form.requestSubmit(), 400);
        range.forEach((input) => input.addEventListener('change', () => {
            if (input.value) {
                const period = form.querySelector('select[name="period"]');
                if (period && period.value !== 'custom') {
                    period.value = 'custom';
                }
                syncRange(form);
                submit();
            }
        }));

        form.querySelector('[data-an-reset]')?.addEventListener('click', (e) => {
            e.preventDefault();
            const target = form.dataset.action || form.getAttribute('action') || location.pathname;
            if (window.SaccosNavigate) {
                window.SaccosNavigate(target);
            } else {
                location.href = target;
            }
        });

        form.querySelectorAll('[data-an-preset]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                const period = form.querySelector('select[name="period"]');
                if (period) period.value = btn.dataset.anPreset;
                form.requestSubmit();
            });
        });

        syncRange(form);
    }

    function syncRange(form) {
        const period = form.querySelector('select[name="period"]');
        const block = form.querySelector('[data-an-range]');
        if (!period || !block) return;
        block.hidden = period.value !== 'custom';
    }

    /* ---------------------------------------------------------------- */
    /* Boot + re-render on theme change                                  */
    /* ---------------------------------------------------------------- */

    window.SaccosCharts = { hydrate, render, currency: () => currency };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => hydrate(document));
    } else {
        hydrate(document);
    }

    new MutationObserver(() => {
        document.querySelectorAll('[data-chart]').forEach((el) => {
            if (el.__spec) render(el);
        });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-t'] });
})();
