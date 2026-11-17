import manifest from './driver.json' with { type: 'json' };

/** amCharts 5 驅動。本體約 1MB，所以只在圖表進入視窗時才動態載入。 */
export default {
    ...manifest,
    load: () => import('./engine.js'),
};
