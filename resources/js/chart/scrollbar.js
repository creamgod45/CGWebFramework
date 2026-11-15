/**
 * 範圍滑桿（雙把手）：HTML 元件，由綁定層控制，不依賴任何圖表庫的 canvas 互動。
 * 所以任何驅動只要實作 range()／applyRange() 就有滑桿，而且不會被 canvas 命中測試影響。
 *
 * 純函式 dragRange() 不碰 DOM，可直接用 node --test。
 */

export const MIN_SPAN = 0.005;

/**
 * 拖曳後的新範圍。
 * mode: 'move'（整段平移）｜'start'（左把手）｜'end'（右把手）；delta 是 0..1 的比例差。
 */
export function dragRange(mode, base, delta) {
    const span = base.end - base.start;
    let { start, end } = base;

    if (mode === 'move') {
        start = Math.min(Math.max(0, base.start + delta), 1 - span);
        end = start + span;
    } else if (mode === 'start') {
        start = Math.min(Math.max(0, base.start + delta), base.end - MIN_SPAN);
    } else {
        end = Math.max(Math.min(1, base.end + delta), base.start + MIN_SPAN);
    }

    return { start, end };
}

/** 綁定滑桿；回傳 { sync(range), dispose() }。onChange 在使用者操作時以 rAF 節流呼叫。 */
export function bindScrollbar(root, { getRange, onChange }) {
    const track = root;
    const thumb = root.querySelector('[data-chart-scroll-thumb]');

    if (!thumb) return { sync() {}, dispose() {} };

    let drag = null;
    let frame = 0;
    let pending = null;

    const sync = (range) => {
        const value = range || { start: 0, end: 1 };

        thumb.style.left = (value.start * 100) + '%';
        thumb.style.width = ((value.end - value.start) * 100) + '%';
        thumb.setAttribute('aria-valuemin', '0');
        thumb.setAttribute('aria-valuemax', '100');
        thumb.setAttribute('aria-valuenow', String(Math.round(value.start * 100)));
        track.dataset.full = value.end - value.start >= 0.999 ? 'true' : 'false';
    };

    const push = (range) => {
        sync(range);
        pending = range;

        if (frame) return;

        frame = requestAnimationFrame(() => {
            frame = 0;
            onChange(pending);
        });
    };

    const down = (event) => {
        const grip = event.target.closest('[data-chart-scroll-grip]');

        drag = {
            mode: grip ? grip.dataset.chartScrollGrip : 'move',
            x: event.clientX,
            base: getRange() || { start: 0, end: 1 },
            width: track.getBoundingClientRect().width || 1,
        };

        thumb.setPointerCapture?.(event.pointerId);
        event.preventDefault();
    };

    const move = (event) => {
        if (!drag) return;

        push(dragRange(drag.mode, drag.base, (event.clientX - drag.x) / drag.width));
    };

    const up = (event) => {
        drag = null;
        thumb.releasePointerCapture?.(event.pointerId);
    };

    const key = (event) => {
        const step = event.shiftKey ? 0.2 : 0.05;
        const direction = { ArrowLeft: -step, ArrowRight: step }[event.key];

        if (direction === undefined) return;

        event.preventDefault();
        push(dragRange('move', getRange() || { start: 0, end: 1 }, direction));
    };

    thumb.addEventListener('pointerdown', down);
    thumb.addEventListener('pointermove', move);
    thumb.addEventListener('pointerup', up);
    thumb.addEventListener('pointercancel', up);
    thumb.addEventListener('keydown', key);

    // 點軌道空白處：把把手中心移到該點
    track.addEventListener('pointerdown', (event) => {
        if (event.target !== track) return;

        const rect = track.getBoundingClientRect();
        const base = getRange() || { start: 0, end: 1 };
        const center = (event.clientX - rect.left) / (rect.width || 1);

        push(dragRange('move', base, center - (base.start + base.end) / 2));
    });

    sync(getRange());

    return {
        sync,
        dispose() {
            cancelAnimationFrame(frame);
        },
    };
}
