import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { gzipSync } from 'node:zlib';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { Crc32, DomFrameParser, DomStreamSession, decodePacketHtml } from '../../resources/js/domTransport/stream.js';
import { computeVirtualWindow } from '../../resources/js/domTransport/virtual-list.js';

const projectRoot = fileURLToPath(new URL('../..', import.meta.url));

test('parses PHP length-prefixed MessagePack binary across fragmented chunks', () => {
    const encoded = execFileSync('php', ['-r', `
        require 'vendor/autoload.php';
        $encoder = new \\App\\Support\\DomTransport\\Stream\\DomTransportStreamEncoder(['stream' => ['version' => 1, 'max_frame_bytes' => 73728]]);
        $packet = ['id' => 'packet-1', 'container_id' => 'pos-products', 'first_item' => 0, 'item_count' => 1, 'source_bytes' => 4, 'payload_bytes' => 4, 'encoding' => 'identity', 'content_type' => 'text/html', 'payload' => 'test'];
        echo base64_encode($encoder->meta('request-1', 1, 1, 'v1').$encoder->packet($packet, 0, 1));
    `], { cwd: projectRoot, encoding: 'utf8' });
    const bytes = new Uint8Array(Buffer.from(encoded, 'base64'));
    const parser = new DomFrameParser();
    const frames = [
        ...parser.push(bytes.subarray(0, 3)),
        ...parser.push(bytes.subarray(3, 11)),
        ...parser.push(bytes.subarray(11)),
    ];
    parser.finish();

    assert.equal(frames.length, 2);
    assert.equal(frames[0][2], 'request-1');
    assert.ok(frames[1][9] instanceof Uint8Array);
    assert.equal(new TextDecoder().decode(frames[1][9]), 'test');
});

test('validates sequence total checksum and terminal frame', () => {
    const payload = new TextEncoder().encode('product');
    const crc = new Crc32();
    crc.update(payload);
    const session = new DomStreamSession();

    assert.equal(session.accept([0, 1, 'request-1', 1, 1, 'v1']).type, 'meta');
    assert.equal(session.accept([1, 0, 1, 'pos-products', 0, 1, 'identity', 7, 7, payload]).type, 'packet');
    assert.equal(session.accept([2, 1, crc.digest(), 1.25]).type, 'end');
    assert.doesNotThrow(() => session.finish());
});

test('rejects unsafe frame sizes, missing packets, and out-of-order packets', () => {
    const oversized = new Uint8Array([0, 1, 0, 0]);
    assert.throws(() => new DomFrameParser({ maxFrameBytes: 64 }).push(oversized), /unsafe/);

    const missing = new DomStreamSession();
    missing.accept([0, 1, 'request-1', 2, 1, 'v1']);
    assert.throws(() => missing.accept([2, 0, '00000000', 1]), /missing packets/);

    const outOfOrder = new DomStreamSession();
    outOfOrder.accept([0, 1, 'request-2', 1, 1, 'v1']);
    assert.throws(
        () => outOfOrder.accept([1, 1, 1, 'pos-products', 0, 1, 'identity', 1, 1, new Uint8Array([1])]),
        /out of order/,
    );

    const tooMany = new DomStreamSession({ maxPackets: 2 });
    assert.throws(() => tooMany.accept([0, 1, 'request-3', 10, 3, 'v1']), /packet count exceeds/);

    const decompressionBomb = new DomStreamSession({ maxDecodedBytes: 64 });
    decompressionBomb.accept([0, 1, 'request-4', 1, 1, 'v1']);
    assert.throws(
        () => decompressionBomb.accept([1, 0, 1, 'pos-products', 0, 1, 'gzip', 65, 1, new Uint8Array([1])]),
        /Decoded DOM packet exceeds/,
    );

    const discontinuous = new DomStreamSession();
    discontinuous.accept([0, 1, 'request-5', 2, 1, 'v1']);
    assert.throws(
        () => discontinuous.accept([1, 0, 1, 'pos-products', 1, 1, 'identity', 1, 1, new Uint8Array([1])]),
        /item range is discontinuous/,
    );
});

test('decompresses one gzip HTML packet and verifies decoded length', async () => {
    const html = '<article data-pos-product>咖啡</article>';
    const payload = new Uint8Array(gzipSync(Buffer.from(html)));

    const decoded = await decodePacketHtml({ encoding: 'gzip', payload, sourceBytes: Buffer.byteLength(html) });

    assert.equal(decoded, html);
});

test('keeps virtual window within live item cap and preserves scroll height', () => {
    const window = computeVirtualWindow({
        totalItems: 240,
        scrollTop: 12_480,
        viewportHeight: 624,
        rowHeight: 104,
        maxLiveItems: 100,
        overscanViewports: 2,
    });

    assert.ok(window.end - window.start <= 100);
    assert.ok(window.start > 0);
    assert.equal(window.topSpacer + ((window.end - window.start) * 104) + window.bottomSpacer, 240 * 104);
});
