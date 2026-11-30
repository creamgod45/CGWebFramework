import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { decode } from '@msgpack/msgpack';
import { buildChunkedFragment, buildChunkedFragmentAsync, buildDictionaryFragment, buildFlatFragment, createChunkSession, validateFlat } from '../../resources/js/domTransport/codec.js';

class FakeNode {
    constructor(type, value = '') {
        this.type = type;
        this.value = value;
        this.childNodes = [];
        this.attributes = {};
        this.dataset = {};
        this.style = {};
        this.parentNode = null;
    }

    append(node) {
        const nodes = node.type === 'fragment' ? [...node.childNodes] : [node];
        for (const child of nodes) {
            child.parentNode = this;
            this.childNodes.push(child);
        }
        if (node.type === 'fragment') node.childNodes = [];
    }

    setAttribute(name, value) {
        this.attributes[name] = value;
    }

    replaceWith(node) {
        const index = this.parentNode.childNodes.indexOf(this);
        const replacements = node.type === 'fragment' ? [...node.childNodes] : [node];
        for (const replacement of replacements) replacement.parentNode = this.parentNode;
        this.parentNode.childNodes.splice(index, 1, ...replacements);
        if (node.type === 'fragment') node.childNodes = [];
    }
}

const document = {
    createDocumentFragment: () => new FakeNode('fragment'),
    createElement: tag => new FakeNode('element', tag),
    createElementNS: (namespace, tag) => {
        const node = new FakeNode('element', tag);
        node.namespace = namespace;
        return node;
    },
    createTextNode: text => new FakeNode('text', text),
    createComment: text => new FakeNode('comment', text),
};

const projectRoot = fileURLToPath(new URL('../..', import.meta.url));

test('PHP MessagePack payload decodes in JavaScript', () => {
    const encoded = execFileSync('php', [
        '-r',
        'require "vendor/autoload.php"; echo base64_encode(\\MessagePack\\MessagePack::pack(["version" => 1, "flat" => [1, 0, 0]]));',
    ], { cwd: projectRoot, encoding: 'utf8' });
    const payload = decode(Buffer.from(encoded, 'base64'));

    assert.deepEqual(payload, { version: 1, flat: [1, 0, 0] });
});

test('flat decoder builds dictionary and fallback nodes without recursion', () => {
    const flat = [1, 1, 0, 0, 0, 2, 0, 'box', 'data-custom', 'yes', 2, 1, 'hello', 0, 'custom-element', 0, 0];
    const { fragment, pointers } = buildFlatFragment(flat, document);

    assert.equal(fragment.childNodes[0].value, 'div');
    assert.deepEqual(fragment.childNodes[0].attributes, { class: 'box', 'data-custom': 'yes' });
    assert.equal(fragment.childNodes[0].childNodes[0].value, 'hello');
    assert.equal(fragment.childNodes[0].childNodes[1].value, 'custom-element');
    assert.equal(pointers.size, 0);
});

test('dictionary envelope rejects version drift before corrupting DOM', () => {
    assert.throws(
        () => buildDictionaryFragment({ version: 1, dictionary: 'stale', flat: [1, 0, 0] }, document),
        /dictionary mismatch/,
    );
});

test('chunk pointers are replaced and nested svg nodes keep svg namespace', async () => {
    const payload = {
        version: 1,
        dictionary: 'dom-transport-v1-20260903',
        entry: [1, 1, 0, 3, 'c1'],
        chunks: {
            c1: [1, 1, 0, 0, 'svg', 1, 'viewBox', '0 0 10 10', 1, 3, 'c2'],
            c2: [1, 1, 1, 0, 'linearGradient', 0, 0],
        },
    };
    const fragment = buildChunkedFragment(payload, document);

    assert.equal(fragment.childNodes[0].value, 'svg');
    assert.equal(fragment.childNodes[0].childNodes[0].value, 'linearGradient');
    assert.equal(fragment.childNodes[0].namespace, 'http://www.w3.org/2000/svg');
    assert.equal(fragment.childNodes[0].childNodes[0].namespace, 'http://www.w3.org/2000/svg');

    const session = createChunkSession(payload, document);
    assert.equal(session.remainingChunks, 1);
    assert.equal(session.hydrateNext(), true);
    assert.equal(session.remainingChunks, 1);
    assert.equal(session.hydrateNext(), true);
    assert.equal(session.remainingChunks, 0);
    assert.equal(session.hydrateNext(), false);

    let yields = 0;
    const asyncFragment = await buildChunkedFragmentAsync(payload, document, {
        yieldEvery: 1,
        yieldControl: async () => { yields++; },
    });
    assert.equal(asyncFragment.childNodes[0].value, 'svg');
    assert.equal(yields, 1);
});

test('flat validation rejects missing values and unapproved pointers', () => {
    assert.equal(validateFlat([1, 1, 0, 1]), false);
    assert.equal(validateFlat([1, 1, 0, 3, 'c1']), false);
    assert.equal(validateFlat([1, 1, 0, 3, 'c1'], { allowPointers: true }), true);
});
