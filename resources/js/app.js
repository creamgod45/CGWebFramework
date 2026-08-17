import CGEvent from './Events/Event.js';

// 註冊事件：每新增一個事件就 import 一次
import './Events/login.js';
import './Events/register.js';
import './Events/selectLanguage.js';
import './Events/mask.js';

// renderBlade helper：註冊 window.renderBlade() 與 renderBlade 事件
import './renderBlade.js';

// notify helper：註冊 window.notify（toast / callout）
// 必須排在 renderBlade 之後，遠端渲染模式會用到 window.renderBlade
import './notify.js';

window.addEventListener('DOMContentLoaded', () => {
    // 實例化並 init() 所有已註冊事件，之後 window.fireEvent() 直接取用
    CGEvent.boot();

    // 綁定 [data-cg-event]；動態插入的 HTML 由 renderBlade 自己再呼叫一次
    CGEvent.bind(document);
});
