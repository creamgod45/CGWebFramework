// 歡迎頁的動態效果。頁面上沒有 [data-landing] 時什麼都不做，所以可以放心留在 app.js 裡；
// 刪掉歡迎頁時把這支和 app.js 的 import 一起移除即可。

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function ready(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn, { once: true });
    } else {
        fn();
    }
}

/* 背景節點網路 ------------------------------------------------------------ */

function startNetwork(canvas) {
    const ctx = canvas.getContext('2d');
    const pointer = { x: -9999, y: -9999 };
    let nodes = [];
    let width = 0;
    let height = 0;
    let frame = 0;

    const LINK = 150;

    function resize() {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        width = canvas.clientWidth;
        height = canvas.clientHeight;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        // 密度跟著面積走，手機上不會太擠也不會太耗電
        const count = Math.round(Math.min(110, Math.max(36, (width * height) / 16000)));
        nodes = Array.from({ length: count }, () => ({
            x: Math.random() * width,
            y: Math.random() * height,
            vx: (Math.random() - 0.5) * 0.35,
            vy: (Math.random() - 0.5) * 0.35,
            r: Math.random() * 1.6 + 0.6,
            hue: Math.random() < 0.7 ? '34, 211, 238' : '167, 139, 250',
        }));
    }

    function draw() {
        ctx.clearRect(0, 0, width, height);

        for (const n of nodes) {
            n.x += n.vx;
            n.y += n.vy;
            if (n.x < -20) n.x = width + 20;
            if (n.x > width + 20) n.x = -20;
            if (n.y < -20) n.y = height + 20;
            if (n.y > height + 20) n.y = -20;

            // 滑鼠附近的節點被輕輕吸過去
            const dx = pointer.x - n.x;
            const dy = pointer.y - n.y;
            const dist = Math.hypot(dx, dy);
            if (dist < 180) {
                n.x += dx * 0.004;
                n.y += dy * 0.004;
            }
        }

        for (let i = 0; i < nodes.length; i++) {
            const a = nodes[i];

            for (let j = i + 1; j < nodes.length; j++) {
                const b = nodes[j];
                const d = Math.hypot(a.x - b.x, a.y - b.y);
                if (d < LINK) {
                    ctx.strokeStyle = `rgba(${a.hue}, ${(1 - d / LINK) * 0.22})`;
                    ctx.lineWidth = 1;
                    ctx.beginPath();
                    ctx.moveTo(a.x, a.y);
                    ctx.lineTo(b.x, b.y);
                    ctx.stroke();
                }
            }

            const pd = Math.hypot(a.x - pointer.x, a.y - pointer.y);
            if (pd < 200) {
                ctx.strokeStyle = `rgba(165, 243, 252, ${(1 - pd / 200) * 0.5})`;
                ctx.beginPath();
                ctx.moveTo(a.x, a.y);
                ctx.lineTo(pointer.x, pointer.y);
                ctx.stroke();
            }

            ctx.fillStyle = `rgba(${a.hue}, 0.9)`;
            ctx.beginPath();
            ctx.arc(a.x, a.y, a.r, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    function loop() {
        draw();
        frame = requestAnimationFrame(loop);
    }

    function start() {
        cancelAnimationFrame(frame);
        if (reduceMotion.matches) {
            draw(); // 只畫一張靜態圖
        } else {
            loop();
        }
    }

    resize();
    start();

    window.addEventListener('resize', () => { resize(); start(); });
    window.addEventListener('pointermove', (e) => { pointer.x = e.clientX; pointer.y = e.clientY; }, { passive: true });
    document.addEventListener('pointerleave', () => { pointer.x = pointer.y = -9999; });
    document.addEventListener('visibilitychange', () => (document.hidden ? cancelAnimationFrame(frame) : start()));
    reduceMotion.addEventListener('change', start);
}

/* 捲動進場、數字跳動、終端機打字 ----------------------------------------- */

function countUp(el) {
    const target = Number(el.dataset.count);
    if (reduceMotion.matches || target === 0) {
        el.textContent = String(target);
        return;
    }

    const started = performance.now();
    const duration = 1400;

    const tick = (now) => {
        const t = Math.min(1, (now - started) / duration);
        el.textContent = String(Math.round(target * (1 - Math.pow(1 - t, 3))));
        if (t < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}

function typeTerminal(el) {
    let lines;
    try {
        lines = JSON.parse(el.dataset.typing);
    } catch {
        return;
    }

    el.textContent = '';
    const caret = document.createElement('span');
    caret.className = 'lp-caret';

    if (reduceMotion.matches) {
        for (const [text, kind] of lines) {
            const row = document.createElement('div');
            row.className = `is-${kind}`;
            row.textContent = text;
            el.append(row);
        }
        el.append(caret);
        return;
    }

    let line = 0;

    const nextLine = () => {
        if (line >= lines.length) {
            el.append(caret);
            return;
        }

        const [text, kind] = lines[line++];
        const row = document.createElement('div');
        row.className = `is-${kind}`;
        el.append(row);
        row.append(caret);

        // 指令逐字打出；輸出結果一次出現，像真的終端機
        if (kind !== 'cmd') {
            row.prepend(text);
            setTimeout(nextLine, 380);
            return;
        }

        let i = 0;
        const typeChar = () => {
            caret.before(text[i++]);
            if (i < text.length) {
                setTimeout(typeChar, 28 + Math.random() * 45);
            } else {
                setTimeout(nextLine, 520);
            }
        };
        setTimeout(typeChar, 260);
    };

    nextLine();
}

function observeReveals(root) {
    const io = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            const el = entry.target;
            el.classList.add('is-in');
            el.querySelectorAll('[data-count]').forEach(countUp);
            if (el.matches('[data-typing]')) typeTerminal(el);
            el.querySelectorAll('[data-typing]').forEach(typeTerminal);
            io.unobserve(el);
        }
    }, { threshold: 0.18, rootMargin: '0px 0px -40px 0px' });

    // 首屏（data-reveal="load"）由 CSS 動畫負責，這裡只處理裡面的數字
    root.querySelectorAll('[data-reveal]').forEach((el) => io.observe(el));
}

/* 卡片聚光：把滑鼠位置寫進 CSS 變數 ------------------------------------- */

function spotlight(container) {
    container.addEventListener('pointermove', (e) => {
        for (const card of container.children) {
            const rect = card.getBoundingClientRect();
            card.style.setProperty('--mx', `${e.clientX - rect.left}px`);
            card.style.setProperty('--my', `${e.clientY - rect.top}px`);
        }
    });
}

ready(() => {
    const root = document.querySelector('[data-landing]');
    if (!root) return;

    const canvas = root.querySelector('[data-landing-net]');
    if (canvas) startNetwork(canvas);

    observeReveals(root);
    root.querySelectorAll('[data-spotlight]').forEach(spotlight);
});
