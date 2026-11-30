# 情境食譜

## 展開列撐過重新整理列表

```blade
<section id="orders" @renderObject('orders', ['render', 'state:read', 'state:write'])>
    @foreach ($orders as $o)
        <button type="button" data-state-toggle="open{{ $o->id }}">#{{ $o->id }}</button>
        <div data-state-show="open{{ $o->id }}">…明細…</div>
    @endforeach

    <button type="button" @renderBlade(OrderController::class, 'components', [], '#orders')>重新整理</button>
</section>
```

列表被整段換掉，展開的那幾列依然展開。

## 表單：驗證失敗重渲染也不丟字

```blade
<form @renderObject('customerForm', ['render', 'state:read', 'state:write'])>
    <input name="name"  data-state-bind="name"  value="{{ $customer->name }}">
    <input name="email" data-state-bind="email" value="{{ $customer->email }}">
</form>
```

存檔成功那條路要清掉，否則舊輸入會蓋掉伺服器回傳的新值：

```php
return $this->ok()
    ->call('ui.toast', ['level' => 'success', 'message' => '已儲存'])
    ->then('state.clear', ['scope' => 'customerForm'])
    ->then('render.fragment', ['target' => '#customer-form', 'name' => CustomerController::class, 'fresh' => true]);
```

## 相依欄位

```blade
<select name="method" data-state-bind="method">
    <option value="pickup">自取</option>
    <option value="delivery">宅配</option>
</select>

<div data-state-is="method=delivery">…地址欄…</div>
```

只是比較就用 `data-state-is`。需要真正的衍生計算（例如依金額決定），寫 CGEvent 算完再 `set`，或讓 Linker 回值。

## 跨物件共用一個值

```blade
<span data-state-text="@cartCount">0</span>
```

`@` 前綴走全域 key，權限仍以所在物件為準。少用，而且命名要讓人一眼看出是共用的。

## 同一頁放兩份計算機

```blade
<section @renderObject('calcA', [...])>@include('partials.calculator')</section>
<section @renderObject('calcB', [...])>@include('partials.calculator')</section>
```

活的例子：`/calculator-demo`。

## Code review 檢查表

- [ ] 每個用到 `data-state-*` / renderBlade 的區塊都有 `@renderObject`
- [ ] 允許清單只給用得到的動作
- [ ] 送伺服器的 `params` 是明挑的，不是整包狀態
- [ ] 伺服器端對每個 param 都自己驗過
- [ ] 存檔成功路徑有清狀態
- [ ] 手寫的 `subscribe()` 有收 `off()`
- [ ] 沒有把密碼、檔案、金額放進狀態
