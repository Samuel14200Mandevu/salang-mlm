/**
 * Compatibilité CSS pour les anciens navigateurs (Chrome < 111, Safari < 16.2).
 * Chargé uniquement quand color-mix(), :has() ou dvh manquent :
 * réécrit les feuilles de style de la page avec des équivalents compris partout.
 */

const hasSupport = (a, b) => {
    try {
        return b === undefined ? CSS.supports(a) : CSS.supports(a, b);
    } catch (e) {
        return false;
    }
};

function closeParen(s, open) {
    let depth = 0;
    let quote = null;
    for (let i = open; i < s.length; i++) {
        const c = s[i];
        if (c === '\\') { i++; continue; }
        if (quote) { if (c === quote) quote = null; continue; }
        if (c === '"' || c === "'") quote = c;
        else if (c === '(') depth++;
        else if (c === ')' && --depth === 0) return i;
    }
    return -1;
}

function splitTop(s, sep) {
    const out = [];
    let depth = 0;
    let quote = null;
    let start = 0;
    for (let i = 0; i < s.length; i++) {
        const c = s[i];
        if (c === '\\') { i++; continue; }
        if (quote) { if (c === quote) quote = null; continue; }
        if (c === '"' || c === "'") quote = c;
        else if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (c === sep && depth === 0) { out.push(s.slice(start, i)); start = i + 1; }
    }
    out.push(s.slice(start));
    return out;
}

/** Remplace chaque appel `name(...)` de premier niveau. */
function replaceCalls(s, name, fn) {
    if (s.indexOf(name) === -1) return s;
    let out = '';
    let i = 0;
    for (;;) {
        const at = s.indexOf(name + '(', i);
        if (at === -1) return out + s.slice(i);
        const open = at + name.length;
        const end = closeParen(s, open);
        if (end === -1) return out + s.slice(i);
        out += s.slice(i, at) + fn(s.slice(open + 1, end), s.slice(at, end + 1));
        i = end + 1;
    }
}

/** Parcourt les blocs CSS : [{ prelude, body } | { raw }]. */
function parseBlocks(css) {
    const blocks = [];
    let i = 0;
    let start = 0;
    let quote = null;
    let paren = 0;
    while (i < css.length) {
        const c = css[i];
        if (c === '\\') { i += 2; continue; }
        if (quote) { if (c === quote) quote = null; i++; continue; }
        if (c === '"' || c === "'") quote = c;
        else if (c === '(') paren++;
        else if (c === ')') paren--;
        else if (c === ';' && paren <= 0) {
            blocks.push({ raw: css.slice(start, i + 1) });
            start = i + 1;
        } else if (c === '{') {
            const prelude = css.slice(start, i);
            let depth = 1;
            let j = i + 1;
            let q = null;
            for (; j < css.length; j++) {
                const d = css[j];
                if (d === '\\') { j++; continue; }
                if (q) { if (d === q) q = null; continue; }
                if (d === '"' || d === "'") q = d;
                else if (d === '{') depth++;
                else if (d === '}' && --depth === 0) break;
            }
            blocks.push({ prelude, body: css.slice(i + 1, j) });
            i = j;
            start = j + 1;
        }
        i++;
    }
    if (start < css.length) blocks.push({ raw: css.slice(start) });
    return blocks;
}

const stripComments = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '');

/* ---------- Couleurs ---------- */

let ctx = null;
const colorCache = new Map();

function parseColor(str) {
    str = str.trim().toLowerCase();
    if (str === 'transparent') return [0, 0, 0, 0];
    if (colorCache.has(str)) return colorCache.get(str);
    if (!ctx) ctx = document.createElement('canvas').getContext('2d');
    ctx.fillStyle = '#010203';
    ctx.fillStyle = str;
    const a = ctx.fillStyle;
    ctx.fillStyle = '#030201';
    ctx.fillStyle = str;
    let res = null;
    if (a === ctx.fillStyle) {
        if (a[0] === '#') {
            const n = parseInt(a.slice(1), 16);
            res = [(n >> 16) & 255, (n >> 8) & 255, n & 255, 1];
        } else {
            const m = a.match(/[\d.]+/g);
            if (m) res = [+m[0], +m[1], +m[2], m[3] === undefined ? 1 : +m[3]];
        }
    }
    colorCache.set(str, res);
    return res;
}

function formatColor([r, g, b, a]) {
    const rgb = [r, g, b].map(Math.round).join(',');
    return a >= 0.999 ? `rgb(${rgb})` : `rgba(${rgb},${+a.toFixed(3)})`;
}

function mix(c1, p1, c2, p2) {
    const total = p1 + p2;
    if (total <= 0) return null;
    const w1 = p1 / total;
    const w2 = p2 / total;
    const alpha = c1[3] * w1 + c2[3] * w2;
    if (alpha === 0) return [0, 0, 0, 0];
    const ch = (k) => (c1[k] * c1[3] * w1 + c2[k] * c2[3] * w2) / alpha;
    return [ch(0), ch(1), ch(2), alpha * Math.min(total, 1)];
}

function splitStop(stop) {
    stop = stop.trim();
    let m = stop.match(/^([\s\S]*?)\s*([\d.]+)%$/);
    if (m && m[1]) return [m[1].trim(), parseFloat(m[2]) / 100];
    m = stop.match(/^([\d.]+)%\s*([\s\S]+)$/);
    if (m) return [m[2].trim(), parseFloat(m[1]) / 100];
    return [stop, null];
}

/* ---------- :has() ---------- */

const hasRules = new Map();

function splitSubject(sel) {
    let depth = 0;
    let cut = 0;
    for (let i = 0; i < sel.length; i++) {
        const c = sel[i];
        if (c === '\\') { i++; continue; }
        if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (depth === 0 && /[\s>+~]/.test(c)) cut = i + 1;
    }
    return sel.slice(cut);
}

function registerHas(subject, inner) {
    const key = subject + '|' + inner;
    if (!hasRules.has(key)) {
        hasRules.set(key, {
            attr: 'data-lh-' + hasRules.size,
            subject: subject || '*',
            inner: splitTop(inner, ',').map((s) => ':scope ' + s.trim()).join(','),
        });
    }
    return '[' + hasRules.get(key).attr + ']';
}

function cleanSubject(s) {
    return s.replace(/:not\($/, '').replace(/\[data-lh-\d+\]/g, '').replace(/:not\(\)/g, '').trim();
}

function rewriteHas(selector) {
    return splitTop(selector, ',').map((sel) => {
        let guard = 0;
        while (sel.indexOf(':has(') !== -1 && guard++ < 10) {
            const at = sel.indexOf(':has(');
            const end = closeParen(sel, at + 4);
            if (end === -1) break;
            // Sujet : on remonte jusqu'au début de la sous-liste (:is(...)) éventuelle.
            let from = 0;
            const stack = [];
            for (let i = 0; i < at; i++) {
                if (sel[i] === '\\') { i++; continue; }
                if (sel[i] === '(') stack.push(i);
                else if (sel[i] === ')') stack.pop();
            }
            for (let k = stack.length - 1; k >= 0; k--) {
                if (!/:not$/.test(sel.slice(0, stack[k]))) {
                    const parts = splitTop(sel.slice(stack[k] + 1, at), ',');
                    from = at - parts[parts.length - 1].length;
                    break;
                }
            }
            const subject = cleanSubject(splitSubject(sel.slice(from, at).trim()));
            sel = sel.slice(0, at) + registerHas(subject, sel.slice(at + 5, end)) + sel.slice(end + 1);
        }
        return sel;
    }).join(',');
}

function applyHas() {
    hasRules.forEach((rule) => {
        if (rule.dead) return;
        let els;
        try {
            els = document.querySelectorAll(rule.subject);
        } catch (e) {
            rule.dead = true;
            return;
        }
        for (let i = 0; i < els.length; i++) {
            const el = els[i];
            let on;
            try {
                on = el.querySelector(rule.inner) !== null;
            } catch (e) {
                rule.dead = true;
                return;
            }
            if (on !== el.hasAttribute(rule.attr)) {
                if (on) el.setAttribute(rule.attr, '');
                else el.removeAttribute(rule.attr);
            }
        }
    });
}

/* ---------- Réécriture ---------- */

export function start() {
    const needMix = !hasSupport('color', 'color-mix(in srgb, red, blue)');
    const needHas = !hasSupport('selector(:has(a))');
    const needDvh = !hasSupport('height', '1dvh');

    const sheets = [];
    const knownVars = {};
    let styleCache = new Map();
    let elCache = new Map();
    let varCache = new Map();

    const styleOf = (el) => {
        if (!styleCache.has(el)) styleCache.set(el, getComputedStyle(el));
        return styleCache.get(el);
    };

    function elementFor(selector) {
        if (elCache.has(selector)) return elCache.get(selector);
        let el = null;
        const list = splitTop(selector, ',');
        for (let i = 0; i < list.length && !el; i++) {
            const clean = list[i]
                .replace(/::?(before|after|placeholder|selection|marker|-webkit-[\w-]+|-moz-[\w-]+)(\([^)]*\))?/g, '')
                .replace(/:(hover|focus-visible|focus-within|focus|active|visited|disabled)\b/g, '')
                .trim();
            try { el = document.querySelector(clean || '*'); } catch (e) { el = null; }
        }
        elCache.set(selector, el);
        return el;
    }

    function collectVars(css) {
        const re = /(--[\w-]+)\s*:\s*([^;}]+)/g;
        let m;
        while ((m = re.exec(css))) {
            if (!(m[1] in knownVars)) knownVars[m[1]] = m[2].replace(/!important/, '').trim();
        }
    }

    function lookup(name, el) {
        let perEl = varCache.get(el);
        if (!perEl) { perEl = {}; varCache.set(el, perEl); }
        if (name in perEl) return perEl[name];
        let v = styleOf(el).getPropertyValue(name).trim();
        if (!v) v = styleOf(document.body).getPropertyValue(name).trim();
        if (!v) {
            const holder = document.querySelector(`[style*="${name}:"]`);
            if (holder) v = holder.style.getPropertyValue(name).trim();
        }
        perEl[name] = v;
        return v;
    }

    function resolve(value, el, depth) {
        if (depth > 8) return value;
        value = replaceCalls(value, 'var', (inner, whole) => {
            const comma = inner.indexOf(',');
            const name = (comma === -1 ? inner : inner.slice(0, comma)).trim();
            const v = lookup(name, el)
                || (comma === -1 ? '' : inner.slice(comma + 1).trim())
                || knownVars[name]
                || '';
            return v ? resolve(v, el, depth + 1) : whole;
        });
        return resolveMix(value, el, depth + 1);
    }

    function colorOf(str, el, depth) {
        const v = resolve(str, el, depth).trim();
        if (v.toLowerCase() === 'currentcolor') return parseColor(styleOf(el).color);
        return parseColor(v);
    }

    function resolveMix(value, el, depth) {
        return replaceCalls(value, 'color-mix', (inner, whole) => {
            const args = splitTop(inner, ',');
            if (args.length !== 3 || /^[\d.]+$/.test(args[2].trim())) return whole;
            let [a, p1] = splitStop(args[1]);
            let [b, p2] = splitStop(args[2]);
            if (p1 === null && p2 === null) { p1 = 0.5; p2 = 0.5; }
            else if (p1 === null) p1 = 1 - p2;
            else if (p2 === null) p2 = 1 - p1;
            const c1 = colorOf(a, el, depth);
            const c2 = colorOf(b, el, depth);
            if (c1 && c2) {
                const res = mix(c1, p1, c2, p2);
                return res ? formatColor(res) : whole;
            }
            if (c1 || c2) {
                const c = c1 || c2;
                const p = c1 ? p1 : p2;
                return formatColor([c[0], c[1], c[2], c[3] * Math.min(p, 1)]);
            }
            return whole;
        });
    }

    function transformBody(body, selector) {
        let out = body;
        if (needDvh) out = out.replace(/(\d|\.)[dsl]v([hw])\b/g, '$1v$2');
        if (needMix && out.indexOf('color-mix(') !== -1) {
            const el = (selector && elementFor(selector)) || document.body;
            out = resolveMix(out, el, 0);
        }
        return out;
    }

    function transform(css) {
        return parseBlocks(css).map((b) => {
            if (b.raw !== undefined) return b.raw;
            const prelude = b.prelude.trim();
            if (prelude[0] === '@') {
                if (/^@(media|supports|layer|container|document)/.test(prelude)) {
                    return prelude + '{' + transform(b.body) + '}';
                }
                return prelude + '{' + transformBody(b.body, null) + '}';
            }
            const sel = needHas && prelude.indexOf(':has(') !== -1 ? rewriteHas(prelude) : prelude;
            return sel + '{' + transformBody(b.body, sel) + '}';
        }).join('');
    }

    const relevant = (css) =>
        (needMix && css.indexOf('color-mix(') !== -1)
        || (needHas && css.indexOf(':has(') !== -1)
        || (needDvh && /[dsl]v[hw]/.test(css));

    function render() {
        styleCache = new Map();
        elCache = new Map();
        varCache = new Map();
        sheets.forEach((s) => {
            const next = transform(s.css);
            if (s.node.textContent !== next) s.node.textContent = next;
        });
        if (needHas) applyHas();
    }

    const seen = new WeakSet();

    function scanStyles() {
        let added = false;
        document.querySelectorAll('style').forEach((node) => {
            if (seen.has(node)) return;
            seen.add(node);
            const css = stripComments(node.textContent);
            collectVars(css);
            if (relevant(css)) {
                sheets.push({ node, css });
                added = true;
            }
        });
        return added;
    }

    function loadLinks() {
        const links = Array.prototype.slice.call(document.querySelectorAll('link[rel="stylesheet"]'));
        return Promise.all(links.map((link) => {
            const url = new URL(link.href, location.href);
            if (url.origin !== location.origin || url.pathname.indexOf('/build/') === -1) return null;
            return fetch(url.href, { credentials: 'same-origin' })
                .then((r) => (r.ok ? r.text() : ''))
                .then((text) => {
                    if (!text) return;
                    const css = stripComments(text);
                    collectVars(css);
                    const node = document.createElement('style');
                    node.setAttribute('data-legacy-css', '');
                    seen.add(node);
                    sheets.unshift({ node, css });
                    node.textContent = transform(css);
                    link.parentNode.insertBefore(node, link.nextSibling);
                    link.disabled = true;
                    if (link.sheet) link.sheet.disabled = true;
                })
                .catch(() => null);
        }));
    }

    scanStyles();
    loadLinks().then(() => {
        render();
        // Second passage : les variables définies sous :has() sont maintenant lisibles.
        if (needHas && needMix) render();

        let timer = null;
        const schedule = () => {
            if (timer) return;
            timer = setTimeout(() => {
                timer = null;
                if (scanStyles()) render();
                else if (needHas) applyHas();
            }, 120);
        };

        let dark = document.documentElement.classList.contains('dark');
        new MutationObserver((records) => {
            const nowDark = document.documentElement.classList.contains('dark');
            if (nowDark !== dark) {
                dark = nowDark;
                if (needMix) setTimeout(render, 0);
            }
            for (let i = 0; i < records.length; i++) {
                const r = records[i];
                if (r.type === 'attributes' && r.attributeName.indexOf('data-lh-') === 0) continue;
                if (r.target.nodeName === 'STYLE') continue;
                schedule();
                return;
            }
        }).observe(document.documentElement, {
            subtree: true,
            childList: true,
            attributes: needHas,
            attributeFilter: needHas ? ['class', 'hidden', 'open', 'checked'] : undefined,
        });
        if (!needHas) {
            new MutationObserver(() => {
                const nowDark = document.documentElement.classList.contains('dark');
                if (nowDark !== dark) {
                    dark = nowDark;
                    setTimeout(render, 0);
                }
            }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        }
        if (needHas) document.addEventListener('change', schedule, true);
    });
}
