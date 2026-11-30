@php
    /**
     * 客戶表單。新增與編輯共用同一份 markup。
     *
     * 兩個入口：
     *   1. @include('partials.customer.form')                     —— 首次載入（無 JS 也可用）
     *   2. CustomerController::renderCallSafely()                 —— render-blade 換頁
     *
     * $customer 為 null 就是新增模式。
     */
    $customer = $customer ?? null;
    $editing = $customer !== null;
    $avatar = $customer?->avatarUrl();

    $action = $editing
        ? route('customer.update', $customer)
        : route('customer.create');
@endphp
{{--
    表單自己一個命名空間（巢狀物件，最近的祖先說了算）。
    存檔成功後伺服器會回 state.clear{scope:'customerForm'}，
    清的就是這一份 —— 名字要跟這裡一致。
--}}
<form id="customer-form"
      class="customer-form"
      method="POST"
      enctype="multipart/form-data"
      action="{{ $action }}"
      @renderObject('customerForm', ['render', 'state:read', 'state:write'])
      data-customer-id="{{ $editing ? $customer->id : '' }}">
    @csrf
    @include('partials.form-errors')

    <p class="customer-form-mode">
        {{ $editing ? __('customer.mode.edit', ['name' => $customer->name]) : __('customer.mode.create') }}
    </p>

    <x-forms.input-text name="name" :value="old('name', $customer?->name)">
        @lang('view.components.name')
    </x-forms.input-text>
    <x-forms.input-text name="email" :value="old('email', $customer?->email)">
        @lang('view.components.email')
    </x-forms.input-text>
    <x-forms.input-text name="phone" :value="old('phone', $customer?->phone)">
        @lang('view.components.phone')
    </x-forms.input-text>
    <x-forms.input-text name="address" :value="old('address', $customer?->address)">
        @lang('view.components.address')
    </x-forms.input-text>
    <x-forms.input-text name="city" :value="old('city', $customer?->city)">
        @lang('view.components.city')
    </x-forms.input-text>
    <x-forms.input-text name="state" :value="old('state', $customer?->state)">
        @lang('view.components.state')
    </x-forms.input-text>
    <x-forms.input-text name="country" :value="old('country', $customer?->country)">
        @lang('view.components.country')
    </x-forms.input-text>
    <x-forms.input-text name="zip_code" maxlength="16" :value="old('zip_code', $customer?->zip_code)">
        @lang('view.components.zip_code')
    </x-forms.input-text>

    {{--
        FileDrop：分塊上傳、可中斷、可重試、前端切縮圖。完成後會在容器內
        產生 <input type="hidden" name="avatar_file">，送出表單時由
        CustomerController::syncAvatar() 認領成 customers/ 底下的檔案。

        現有頭像以 chip 形式載入，移除走 chip 上的按鈕 ——
        removedField('remove_avatar') 會產生同名的 hidden input，
        後端邏輯與原本的 checkbox 完全一樣。
    --}}
    <div class="form-input-grid">
        <label>@lang('view.components.avatar')</label>
        <div>
            @fileDrop('avatar_file', fn ($d) => $d
                ->single()
                ->accept('image/jpeg', 'image/png', 'image/webp', 'image/bmp')
                ->maxSize('10MB')
                ->chunk('1MB')
                ->manual()
                ->dropzone(false)
                ->layout(\App\Enums\FileDropLayout::TAG)
                ->thumbnail(160, 160, 'cover')
                ->preview(image: true, video: false, audio: false)
                // 現有頭像。id 給 null —— 它存在 customer.avatar，
                // 沒有 file 資料列可刪，移除時只做本地移除
                ->existing($avatar ? [[
                    'id' => null,
                    'name' => basename($customer->avatar),
                    'size' => 0,
                    'mime' => 'image/*',
                    'url' => $avatar,
                ]] : [])
                ->removedField('remove_avatar')
                ->guard('strict'))
        </div>
    </div>

    {{-- 無 JS 的退路：FileDrop 不會啟動，原生上傳與移除 checkbox 仍然可用 --}}
    <noscript>
        <x-forms.input-file name="avatar" accept="image/png,image/jpeg,image/webp,image/bmp">
            @lang('view.components.avatar')
        </x-forms.input-file>

        @if($avatar)
            <x-forms.input-checkbox name="remove_avatar">
                @lang('view.components.avatar_remove')
            </x-forms.input-checkbox>
        @endif
    </noscript>

    {{--
        送出走 linker：type="submit" 留著是為了 noscript —— 沒有 JS 時瀏覽器
        照原本的 action POST 出去，有 JS 時 linker 會 preventDefault 接手。
        兩條路徑的驗證規則、頭像處理都指向同一份業務規則。

        表單不用送 id：伺服器記得現在在編輯誰。
    --}}
    <div class="form-input-grid">
        <button type="submit"
                class="form-input-button full"
                data-linker-call="save"
                data-linker-args="form">
            {{ $editing ? __('customer.save') : __('view.customer.submit') }}
        </button>

        @if($editing)
            <button type="button"
                    class="form-input-button full"
                    data-linker-call="reset">
                @lang('customer.cancel')
            </button>
        @endif
    </div>
</form>
