import CGEvent from './Event.js';
import { swapPage } from '../navigate.js';
import { renderBlade } from '../renderBlade.js';

/**
 * 客戶頁的事件。
 *
 *   customerSave   —— 送出表單（新增或編輯，看 form.action）
 *   customerEdit   —— 向伺服器要「編輯用的表單」並換掉容器內容
 *   customerReset  —— 換回新增用的表單
 *   customerDelete —— 用 callout 二次確認後刪除
 *
 * 表單 markup 一律由伺服器渲染（partials/customer/form.blade.php），
 * 前端不重組欄位，也不把整筆資料攤在 DOM 的 data 屬性裡。
 */

const HOST = '#customer-form-host';

const host = () => document.querySelector(HOST);

/**
 * 向 render-blade 要一份表單換上去。
 * renderBlade 插入後會自己跑 script 並重新綁定 data-cg-event，
 * 所以換上來的送出鈕立即可用。
 */
function swapForm(params) {
    const container = host();

    if (!container) {
        console.warn('customer：找不到 ' + HOST);
        return Promise.resolve(null);
    }

    return renderBlade({
        name: container.dataset.renderName,
        method: 'components',
        target: HOST,
        params: params,
    }).then((root) => {
        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
        container.querySelector('[name="name"]')?.focus();

        return root;
    });
}

/* ------------------------------------------------------------------ */
/* 送出                                                                */
/* ------------------------------------------------------------------ */

function CustomerSaveEvent() {
    CGEvent.call(this, CustomerSaveEvent.eventName);
}

CustomerSaveEvent.eventName = 'customerSave';
CustomerSaveEvent.prototype = Object.create(CGEvent.prototype);
CustomerSaveEvent.prototype.constructor = CustomerSaveEvent;

CustomerSaveEvent.prototype.before = function (element) {
    const form = this.form(element);

    if (!form) {
        console.warn('CustomerSaveEvent：找不到 form');
        return false;
    }

    this.clearErrors(form);

    const data = new FormData(form);
    const value = (key) => (data.get(key) || '').toString().trim();
    const errors = {};

    if (!value('name')) {
        errors.name = window.__('customer.validation.name');
    }
    if (!value('email')) {
        errors.email = window.__('customer.validation.email');
    }

    if (Object.keys(errors).length > 0) {
        this.renderErrors(form, errors);
        return false;
    }

    // FileDrop 還在上傳 / 失敗 / 已取消時擋下來。
    // 這個事件是用 fetch 送的，沒有原生 submit，guard 需要手動觸發
    if (!this.guardSubmit(form)) {
        return false;
    }

    return true;
};

CustomerSaveEvent.prototype.handle = function (element) {
    const form = this.form(element);

    this.lock(element, true);

    // payload() 由 FormData 建立，檔案欄位會一併帶上
    return this.post(form.action, this.payload(form));
};

CustomerSaveEvent.prototype.after = function (element, response) {
    this.lock(element, false);

    if (!response) {
        return null;
    }

    // 伺服器一律導回列表頁，重新整理才看得到新資料與 toast
    if (response.redirected) {
        window.location.assign(response.url);
        return response;
    }

    window.location.reload();

    return response;
};

/* ------------------------------------------------------------------ */
/* 切換到編輯                                                          */
/* ------------------------------------------------------------------ */

function CustomerEditEvent() {
    CGEvent.call(this, CustomerEditEvent.eventName);
}

CustomerEditEvent.eventName = 'customerEdit';
CustomerEditEvent.prototype = Object.create(CGEvent.prototype);
CustomerEditEvent.prototype.constructor = CustomerEditEvent;

CustomerEditEvent.prototype.handle = function (element) {
    const id = element.dataset.paramId;

    if (!id) {
        console.warn('CustomerEditEvent：缺少 data-param-id');
        return null;
    }

    this.lock(element, true);

    return swapForm({ id: id }).finally(() => this.lock(element, false));
};

/* ------------------------------------------------------------------ */
/* 切回新增                                                            */
/* ------------------------------------------------------------------ */

function CustomerResetEvent() {
    CGEvent.call(this, CustomerResetEvent.eventName);
}

CustomerResetEvent.eventName = 'customerReset';
CustomerResetEvent.prototype = Object.create(CGEvent.prototype);
CustomerResetEvent.prototype.constructor = CustomerResetEvent;

CustomerResetEvent.prototype.handle = function (element) {
    this.lock(element, true);

    // 不帶 id 就是新增模式
    return swapForm({}).finally(() => this.lock(element, false));
};

/* ------------------------------------------------------------------ */
/* 檢視：整頁換頁                                                      */
/* ------------------------------------------------------------------ */

function CustomerViewEvent() {
    CGEvent.call(this, CustomerViewEvent.eventName);
}

CustomerViewEvent.eventName = 'customerView';
CustomerViewEvent.prototype = Object.create(CGEvent.prototype);
CustomerViewEvent.prototype.constructor = CustomerViewEvent;

/**
 * 以 render-blade 的 page 模式換掉整個 body，再由 renderBladeAuto
 * 接手渲染裡面的明細容器 —— 兩段是自動串起來的，這裡不用管第二段。
 *
 * 觸發元素是 <a href>，所以中鍵開新分頁與無 JS 的情況仍然走正常導頁。
 */
CustomerViewEvent.prototype.handle = function (element) {
    if (!element.dataset.paramId) {
        console.warn('CustomerViewEvent：缺少 data-param-id');
        return null;
    }

    return swapPage(element, { id: element.dataset.paramId, mode: 'page' });
};

/* ------------------------------------------------------------------ */
/* 回到清單：整頁換頁                                                  */
/* ------------------------------------------------------------------ */

function CustomerIndexEvent() {
    CGEvent.call(this, CustomerIndexEvent.eventName);
}

CustomerIndexEvent.eventName = 'customerIndex';
CustomerIndexEvent.prototype = Object.create(CGEvent.prototype);
CustomerIndexEvent.prototype.constructor = CustomerIndexEvent;

/** 與 customerView 對稱：page 模式換回列表，不帶 id */
CustomerIndexEvent.prototype.handle = function (element) {
    return swapPage(element, { mode: 'list' });
};

/* ------------------------------------------------------------------ */
/* 刪除                                                                */
/* ------------------------------------------------------------------ */

function CustomerDeleteEvent() {
    CGEvent.call(this, CustomerDeleteEvent.eventName);
}

CustomerDeleteEvent.eventName = 'customerDelete';
CustomerDeleteEvent.prototype = Object.create(CGEvent.prototype);
CustomerDeleteEvent.prototype.constructor = CustomerDeleteEvent;

CustomerDeleteEvent.prototype.handle = function (element) {
    const url = element.dataset.url;
    const name = element.dataset.name || '';

    if (!url) {
        console.warn('CustomerDeleteEvent：缺少 data-url');
        return null;
    }

    // notify 的 url 動作會自己組帶 CSRF 的表單送出，這裡不用重寫一次。
    // abort 是破壞性語意，按鈕要按兩次才會真的執行。
    return window.notify.callout(
        window.__('customer.confirm_delete', { name: name }),
        (c) => {
            c.danger()
                .title(window.__('customer.delete'))
                .abort((a) => a.label(window.__('customer.delete')).url(url))
                .cancel();

            // 容器由按鈕自己指定；沒指定就讓 notify 走右下角堆疊。
            // 不同頁面的版面不一樣，事件不該寫死某個 selector
            if (element.dataset.notifyTarget) {
                c.target(element.dataset.notifyTarget);
            }
        }
    );
};

CGEvent.register(CustomerViewEvent);
CGEvent.register(CustomerIndexEvent);
CGEvent.register(CustomerSaveEvent);
CGEvent.register(CustomerEditEvent);
CGEvent.register(CustomerResetEvent);
CGEvent.register(CustomerDeleteEvent);

export { CustomerViewEvent, CustomerIndexEvent, CustomerSaveEvent, CustomerEditEvent, CustomerResetEvent, CustomerDeleteEvent };
