@php
    /**
     * 問題單表單。新增與編輯共用。
     *
     * 表單有自己的命名空間（巢狀物件，最近的祖先說了算）：
     * 存檔成功後伺服器回 state.clear{scope:'issueForm'}，清的就是這一份。
     *
     * 不送 id：伺服器記得現在在編輯哪一張。
     */
    $issue = $issue ?? null;
    $editing = $issue !== null;
    $customers = $customers ?? collect();
@endphp
<form class="issue-form"
      @renderObject('issueForm', ['render', 'state:read', 'state:write'])>
    <h2 class="issue-form-title">
        {{ $editing ? __('issue.mode.edit', ['code' => $issue->code]) : __('issue.mode.create') }}
    </h2>

    <label class="issue-field">
        @lang('issue.field.subject')
        <input type="text" name="subject" maxlength="160" required
               data-state-bind="subject"
               value="{{ old('subject', $issue?->subject) }}">
    </label>

    <div class="issue-field-row">
        <label class="issue-field">
            @lang('issue.field.product')
            <select name="product" data-state-bind="product">
                @foreach(\App\Enums\IssueProduct::options() as $value => $label)
                    <option value="{{ $value }}" @selected(old('product', $issue?->product?->value) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="issue-field">
            @lang('issue.field.category')
            <select name="category" data-state-bind="category">
                @foreach(\App\Enums\IssueCategory::options() as $value => $label)
                    <option value="{{ $value }}" @selected(old('category', $issue?->category?->value) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="issue-field">
            @lang('issue.field.customer')
            <select name="customer_id" data-state-bind="customerId">
                <option value="">@lang('issue.no_customer')</option>
                {{-- 只列自己的客戶。下拉本身是一道邊界，伺服器再驗一次 --}}
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected(old('customer_id', $issue?->customer_id) == $customer->id)>
                        {{ $customer->name }}
                    </option>
                @endforeach
            </select>
        </label>
    </div>

    <label class="issue-field">
        @lang('issue.field.description')
        <textarea name="description" rows="6" maxlength="8000" required
                  data-state-bind="description">{{ old('description', $issue?->description) }}</textarea>
    </label>

    {{--
        附件走 FileDrop：位元組上傳到 /file-drop/complete，表單裡只留 file id。
        linker 收到的是純量清單，檔案本身永遠不經過這條路。
    --}}
    <div class="issue-field">
        @lang('issue.field.files')
        @fileDrop('files', fn ($d) => $d
            ->multiple(5)
            ->dropzone('auto')
            ->auto()
            ->maxSize('50MB')
            ->chunk('2MB')
            ->guard('pending'))
    </div>

    {{-- 已經掛上去的附件。新增的走上面的 FileDrop，這裡只是讓人看得到現況 --}}
    @if($editing && $issue->files->isNotEmpty())
        <div class="issue-field">
            <span>@lang('issue.existing_files')</span>
            @include('partials.issue.attachments', ['files' => $issue->files])
        </div>
    @endif

    <div class="issue-form-actions">
        <button type="button" class="form-input-button full"
                data-linker-call="save"
                data-linker-args="form">
            @php
                $editButtonText = "issue.save";
                if($editing) {
                    $editButtonText = 'issue.submit';
                }
            @endphp
            {{ __($editButtonText) }}
        </button>

        @if($editing)
            <button type="button" class="form-input-button full" data-linker-call="reset">
                @lang('issue.cancel')
            </button>
        @endif
    </div>
</form>
