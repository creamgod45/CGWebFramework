import assert from 'node:assert/strict';
import test from 'node:test';

import { applySeeds, extraAllowed, fillAttribute, fillTextNode, fillJson, fillText, lookup, repeat, rowsOf, safeUrl, translate } from '../../resources/js/linker/refDom.js';

/* 最小的假 DOM：只做 refDom.js 用得到的部分 ------------------------------ */

class FakeText {
    constructor(value) {
        this.nodeType = 3;
        this.nodeValue = value;
        this.parentNode = null;
    }

    cloneNode() {
        return new FakeText(this.nodeValue);
    }

    remove() {
        this.parentNode?._detach(this);
    }
}

class FakeElement {
    constructor(tag, attrs = {}, children = []) {
        this.nodeType = 1;
        this.tagName = tag.toUpperCase();
        this._attrs = new Map(Object.entries(attrs));
        this.childNodes = [];
        this.parentNode = null;
        this.textContentValue = null;
        children.forEach((child) => this.append(typeof child === 'string' ? new FakeText(child) : child));

        const self = this;
        this.classList = {
            remove(name) {
                const list = (self.getAttribute('class') || '').split(/\s+/).filter((c) => c && c !== name);
                self.setAttribute('class', list.join(' '));
            },
        };
    }

    get attributes() {
        return Array.from(this._attrs, ([name, value]) => ({ name, value }));
    }

    getAttribute(name) {
        return this._attrs.has(name) ? this._attrs.get(name) : null;
    }

    setAttribute(name, value) {
        this._attrs.set(name, String(value));
    }

    hasAttribute(name) {
        return this._attrs.has(name);
    }

    removeAttribute(name) {
        this._attrs.delete(name);
    }

    get hidden() {
        return this._attrs.has('hidden');
    }

    set hidden(on) {
        on ? this._attrs.set('hidden', '') : this._attrs.delete('hidden');
    }

    set textContent(value) {
        this.childNodes = [new FakeText(String(value))];
    }

    get textContent() {
        return this.childNodes.map((c) => (c.nodeType === 3 ? c.nodeValue : c.textContent)).join('');
    }

    cloneNode() {
        const copy = new FakeElement(this.tagName, Object.fromEntries(this._attrs));
        this.childNodes.forEach((child) => copy.append(child.cloneNode(true)));

        return copy;
    }

    append(...nodes) {
        nodes.forEach((node) => {
            node.parentNode?._detach(node);
            node.parentNode = this;
            this.childNodes.push(node);
        });
    }

    after(...nodes) {
        const parent = this.parentNode;
        let index = parent.childNodes.indexOf(this) + 1;

        nodes.forEach((node) => {
            node.parentNode = parent;
            parent.childNodes.splice(index++, 0, node);
        });
    }

    remove() {
        this.parentNode?._detach(this);
    }

    _detach(node) {
        this.childNodes = this.childNodes.filter((c) => c !== node);
        node.parentNode = null;
    }

    _descendants() {
        return this.childNodes.flatMap((c) => (c.nodeType === 1 ? [c, ...c._descendants()] : []));
    }

    querySelectorAll(selector) {
        const direct = selector.startsWith(':scope > ');
        const match = selector.replace(':scope > ', '').match(/^\[([\w-]+)(?:="(.*)")?\]$/);
        const pool = direct ? this.childNodes.filter((c) => c.nodeType === 1) : this._descendants();

        return pool.filter((el) => el.hasAttribute(match[1]) && (match[2] === undefined || el.getAttribute(match[1]) === match[2]));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }
}

const el = (tag, attrs, ...children) => new FakeElement(tag, attrs, children);

function budgetHost() {
    const ref = el('tr', { class: 'hidden row', 'data-linker-ref-dom': 'budget' },
        el('td', {}, '%year%-%mouth%'),
        el('td', {},
            el('button', { 'data-linker-call': 'delete', 'data-linker-args': '{"id": %id% }' }, '刪除'),
        ),
    );
    const empty = el('tr', { 'data-linker-ref-empty': 'budget' }, el('td', {}, '沒有資料'));
    const stale = el('tr', {}, el('td', {}, '舊的列'));
    const tbody = el('tbody', {}, ref, empty, stale);
    const total = el('span', { 'data-linker-ref-meta': 'budget:total' }, '0');
    const host = el('div', { 'data-linker': 'budget' }, el('table', {}, tbody), total);

    return { host, tbody, ref, empty, total };
}

/* 純函式 ------------------------------------------------------------------ */

test('lookup walks own properties only', () => {
    assert.equal(lookup({ a: { b: 2 } }, 'a.b'), 2);
    assert.equal(lookup({}, 'constructor'), undefined);
    assert.equal(lookup({ a: 1 }, '__proto__'), undefined);
});

test('text placeholders become plain text, objects are not stringified', () => {
    assert.equal(fillText('%a% / %b% / %c%', { a: '<img src=x onerror=alert(1)>', b: null, c: { x: 1 } }),
        '<img src=x onerror=alert(1)> /  / ');
});

test('JSON attributes encode values so data cannot add keys', () => {
    assert.equal(fillJson('{"id": %id% }', { id: 5 }), '{"id": 5 }');

    const injected = fillJson('{"id": %id% }', { id: '1, "admin": true' });
    assert.deepEqual(JSON.parse(injected), { id: '1, "admin": true' });

    const quoted = fillJson('{"name": "%name%"}', { name: 'a"b\\' });
    assert.deepEqual(JSON.parse(quoted), { name: 'a"b\\' });

    // 填進去的資料長得像佔位符也不會被再換一次
    assert.deepEqual(JSON.parse(fillJson('{"a": %a%, "b": %b%}', { a: '%b%', b: 2 })), { a: '%b%', b: 2 });
});

test('dangerous attributes with placeholders are dropped', () => {
    assert.equal(fillAttribute('onclick', 'go(%id%)', { id: 1 }), null);
    assert.equal(fillAttribute('style', 'width:%w%', { w: 1 }), null);
    assert.equal(fillAttribute('srcdoc', '%html%', { html: 'x' }), null);
    // 沒有佔位符的靜態屬性是模板作者寫的，原樣保留
    assert.equal(fillAttribute('onclick', 'go()', {}), 'go()');
});

test('URL attributes block script protocols and encode embedded values', () => {
    assert.equal(fillAttribute('href', '%url%', { url: 'javascript:alert(1)' }, 'A'), null);
    assert.equal(fillAttribute('href', '%url%', { url: ' JaVa\tScRiPt:alert(1)' }, 'A'), null);
    assert.equal(fillAttribute('src', '%url%', { url: 'data:text/html,<script>' }, 'IMG'), null);
    assert.equal(fillAttribute('href', '%url%', { url: 'https://example.com/a' }, 'A'), 'https://example.com/a');
    assert.equal(fillAttribute('href', '/budget/%id%/edit', { id: '../x?y=1' }, 'A'), '/budget/..%2Fx%3Fy%3D1/edit');
    assert.equal(safeUrl('/relative'), true);
});

test('allowlist: attributes not listed are removed when they carry a placeholder', () => {
    const row = { id: 1, v: 'x' };

    for (const name of ['id', 'name', 'data-foo', 'data-linker-call', 'data-linker-bind', 'data-render-target',
        'formaction', 'action', 'xlink:href', 'srcset', 'onmouseover', 'style', 'srcdoc', 'target', 'type']) {
        assert.equal(fillAttribute(name, '%v%', row, 'BUTTON'), null, name);
    }

    // 網址屬性只在指定的標籤上有效
    assert.equal(fillAttribute('href', '/x/%id%', row, 'LINK'), null);
    assert.equal(fillAttribute('href', '/x/%id%', row, 'BASE'), null);
    assert.equal(fillAttribute('src', '/x/%id%', row, 'SCRIPT'), null);
    assert.equal(fillAttribute('src', '/x/%id%', row, 'IFRAME'), null);
});

test('allowlist: number and class values are validated', () => {
    assert.equal(fillAttribute('colspan', '%n%', { n: 3 }), '3');
    assert.equal(fillAttribute('colspan', '%n%', { n: '3 onclick=x' }), null);
    assert.equal(fillAttribute('class', 'badge badge-%s%', { s: 'ok' }), 'badge badge-ok');
    assert.equal(fillAttribute('class', 'badge-%s%', { s: 'ok" onclick="x' }), null);
    assert.equal(fillAttribute('class', '%s%', { s: 'md:w-1/2 [&>*]:x' }), null);
    assert.equal(fillAttribute('class', '%s%', { s: 'md:w-1/2 bg-[red]' }), 'md:w-1/2 bg-[red]');
});

test('data-linker-ref-allow opens data-*/aria-* only, never framework directives', () => {
    const warn = console.warn;
    console.warn = () => {};

    try {
        const ref = { getAttribute: () => 'data-status aria-busy data-linker-call data-render-target onclick style id' };
        const extra = extraAllowed(ref);

        assert.deepEqual([...extra].sort(), ['aria-busy', 'data-status']);
        assert.equal(fillAttribute('data-status', '%s%', { s: 'paid' }, 'TR', extra), 'paid');
        assert.equal(fillAttribute('data-linker-call', '%s%', { s: 'delete' }, 'BUTTON', extra), null);
    } finally {
        console.warn = warn;
    }
});

test('allowlist: text placeholders only in listed elements', () => {
    const warn = console.warn;
    console.warn = () => {};

    try {
        assert.equal(fillTextNode('%v%', { v: 'a' }, 'TD'), 'a');
        assert.equal(fillTextNode('x %v% y', { v: 'body{}' }, 'STYLE'), 'x  y');
        assert.equal(fillTextNode('%v%', { v: 'alert(1)' }, 'SCRIPT'), '');
        assert.equal(fillTextNode('%v%', { v: 'a' }, 'TEXTAREA'), '');
        assert.equal(fillTextNode('%v%', { v: 'a' }, 'text'), '');
    } finally {
        console.warn = warn;
    }
});

test('rowsOf accepts arrays and paginator payloads', () => {
    assert.deepEqual(rowsOf([{ a: 1 }]), [{ a: 1 }]);
    assert.deepEqual(rowsOf({ data: [{ a: 1 }], total: 1 }), [{ a: 1 }]);
    assert.deepEqual(rowsOf('nope'), []);
});

test('%lang:key% reads window.trans and fills :field from the row', () => {
    globalThis.trans = { budget: { index: '預算', row: ':year 年 :mouth 月', danger: '<b>:name</b>' } };

    try {
        assert.equal(fillText('%lang:budget.index%', {}), '預算');
        assert.equal(fillText('%lang:budget.row%', { year: '2026', mouth: '02' }), '2026 年 02 月');
        // 查不到回 key 本身
        assert.equal(fillText('%lang:budget.missing%', {}), 'budget.missing');
        // 不能透過翻譯路徑走到原型
        assert.equal(fillText('%lang:budget.constructor%', {}), 'budget.constructor');
        // 翻譯一樣只是文字；屬性上同樣過 JSON / 網址檢查
        assert.equal(fillText('%lang:budget.danger%', { name: '<img onerror=x>' }), '<b><img onerror=x></b>');
        assert.deepEqual(JSON.parse(fillJson('{"title": "%lang:budget.index%", "t": %lang:budget.index%}', {})), { title: '預算', t: '預算' });
        assert.equal(fillAttribute('title', '%lang:budget.row%', { year: 1, mouth: 2 }), '1 年 2 月');
        assert.equal(translate('budget.row', { year: 1, yearly: 'x' }), '1 年 :mouth 月');
    } finally {
        delete globalThis.trans;
    }
});

/* DOM ------------------------------------------------------------------- */

test('repeat clones the ref for each row, replacing stale rows', () => {
    const { host, tbody, ref, empty, total } = budgetHost();
    const clones = repeat({
        ref: 'budget',
        items: { data: [{ id: 1, year: '2026', mouth: '02' }, { id: 2, year: '2026', mouth: '03' }], total: 2 },
    }, host);

    assert.equal(clones.length, 2);
    assert.equal(tbody.childNodes.length, 4, 'ref + empty + 2 clones; the stale row is gone');
    assert.equal(tbody.childNodes[0], ref);
    assert.equal(ref.getAttribute('data-linker-ref-dom'), 'budget', 'ref itself untouched');

    const [first] = clones;
    assert.equal(first.hasAttribute('data-linker-ref-dom'), false);
    assert.equal(first.getAttribute('data-linker-ref-clone'), 'budget');
    assert.equal(first.getAttribute('class'), 'row');
    assert.equal(first.textContent.startsWith('2026-02'), true);
    assert.deepEqual(JSON.parse(first.querySelector('[data-linker-call]').getAttribute('data-linker-args')), { id: 1 });

    assert.equal(empty.hidden, true);
    assert.equal(total.textContent, '2');
});

test('repeat keeps HTML in data as text', () => {
    const { host } = budgetHost();
    const [clone] = repeat({ ref: 'budget', items: [{ id: 1, year: '<script>alert(1)</script>', mouth: '"><img onerror=x>' }] }, host);
    const cell = clone.childNodes[0];

    assert.equal(cell.childNodes.length, 1);
    assert.equal(cell.childNodes[0].nodeType, 3, 'still a single text node, nothing was parsed');
    assert.equal(cell.textContent, '<script>alert(1)</script>-"><img onerror=x>');
});

test('repeat with no rows shows the empty hook; append keeps earlier clones', () => {
    const { host, tbody, empty } = budgetHost();

    repeat({ ref: 'budget', items: [] }, host);
    assert.equal(empty.hidden, false);
    assert.equal(tbody.childNodes.length, 2);

    repeat({ ref: 'budget', items: [{ id: 1 }] }, host);
    repeat({ ref: 'budget', items: [{ id: 2 }], mode: 'append' }, host);
    assert.equal(tbody.querySelectorAll(':scope > [data-linker-ref-clone]').length, 2);
    assert.equal(empty.hidden, true);
});

test('repeat without a matching ref does nothing', () => {
    const { host, tbody } = budgetHost();
    const warn = console.warn;
    console.warn = () => {};

    try {
        assert.deepEqual(repeat({ ref: 'missing', items: [{ id: 1 }] }, host), []);
    } finally {
        console.warn = warn;
    }

    assert.equal(tbody.childNodes.length, 3);
});

test('applySeeds fills the ref from an embedded JSON seed, once', () => {
    const { host, tbody, total } = budgetHost();
    const seed = el('script', { type: 'application/json', 'data-linker-ref-seed': 'budget' },
        JSON.stringify({ data: [{ id: 9, year: '2026', mouth: '05' }], total: 1 }));
    host.append(seed);

    const clones = applySeeds(host);

    assert.equal(clones.length, 1);
    assert.equal(total.textContent, '1');
    assert.equal(seed.hasAttribute('data-linker-ref-seeded'), true);

    // 片段重新掃描時不重複貼
    assert.deepEqual(applySeeds(host), []);
    assert.equal(tbody.querySelectorAll(':scope > [data-linker-ref-clone]').length, 1);
});

test('applySeeds ignores non-JSON blocks and broken JSON', () => {
    const { host, tbody } = budgetHost();
    host.append(el('div', { 'data-linker-ref-seed': 'budget' }, '[{"id":1}]'));
    host.append(el('script', { 'data-linker-ref-seed': 'budget' }, '[{"id":1}]'));
    host.append(el('script', { type: 'application/json', 'data-linker-ref-seed': 'budget' }, '{nope'));

    const warn = console.warn;
    console.warn = () => {};

    try {
        assert.deepEqual(applySeeds(host), []);
    } finally {
        console.warn = warn;
    }

    assert.equal(tbody.childNodes.length, 3);
});
