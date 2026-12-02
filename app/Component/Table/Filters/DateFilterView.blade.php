{{-- 日期／日期時間篩選：每一列是一段時間（週期選單、起、迄）；multiple() 時多一列空白列供新增下一段。 --}}
@php
    $hasError = $errors !== [];
    $hintId = $inputId.'-hint';
    $describedBy = trim(($rangeHint !== null ? $hintId : '').' '.($hasError ? $errorId : '')) ?: null;
@endphp
<fieldset {!! $component->attributesHtml(['class' => ['cg-field', 'cg-table-filter', 'cg-table-date-filter', 'has-error' => $hasError]]) !!}
          data-component="table-filter" data-filter="{{ $name }}">
    <legend class="cg-field__label">{{ $label }}</legend>

    @foreach($rows as $row)
        <div class="cg-table-date-filter__row">
            @if($periodOptions !== [])
                <label class="cg-visually-hidden" for="{{ $row['idPrefix'] }}-period">{{ $label }}：時間週期</label>
                <select class="cg-field__control cg-select cg-table-date-filter__period" id="{{ $row['idPrefix'] }}-period" name="{{ $row['periodName'] }}">
                    <option value="" @selected($row['period'] === '')>{{ $customLabel }}</option>
                    @foreach($periodOptions as $period => $periodLabel)
                        @php $outOfRange = in_array((string) $period, $disabledPeriods, true); @endphp
                        {{-- 已經選上的（例如網址帶來的）不停用，否則送出時值會消失，錯誤訊息也對不上 --}}
                        <option value="{{ $period }}" @selected($row['period'] === (string) $period) @disabled($outOfRange && $row['period'] !== (string) $period)>{{ $periodLabel }}@if($outOfRange){{ $outOfRangeLabel }}@endif</option>
                    @endforeach
                </select>
            @endif

            @if($row['showTo'])
                <label class="cg-table-date-filter__bound" for="{{ $row['idPrefix'] }}-from"><span class="cg-visually-hidden">{{ $label }}：</span>{{ $fromLabel }}</label>
            @else
                <label class="cg-visually-hidden" for="{{ $row['idPrefix'] }}-from">{{ $label }}</label>
            @endif
            <input type="{{ $inputType }}" class="cg-field__control cg-date-input" id="{{ $row['idPrefix'] }}-from"
                   name="{{ $row['fromName'] }}" value="{{ $row['from'] }}"
                   @if($min !== null) min="{{ $min }}" @endif @if($max !== null) max="{{ $max }}" @endif
                   @if($step !== null) step="{{ $step }}" @endif
                   @if($hasError) aria-invalid="true" @endif @if($describedBy !== null) aria-describedby="{{ $describedBy }}" @endif>

            @if($row['showTo'])
                <label class="cg-table-date-filter__bound" for="{{ $row['idPrefix'] }}-to"><span class="cg-visually-hidden">{{ $label }}：</span>{{ $toLabel }}</label>
                <input type="{{ $inputType }}" class="cg-field__control cg-date-input" id="{{ $row['idPrefix'] }}-to"
                       name="{{ $row['toName'] }}" value="{{ $row['to'] }}"
                       @if($min !== null) min="{{ $min }}" @endif @if($max !== null) max="{{ $max }}" @endif
                       @if($step !== null) step="{{ $step }}" @endif
                       @if($hasError) aria-invalid="true" @endif @if($describedBy !== null) aria-describedby="{{ $describedBy }}" @endif>
            @endif
        </div>
    @endforeach

    @if($rangeHint !== null)
        <p id="{{ $hintId }}" class="cg-field__help">{{ $rangeHint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ implode(' ', $errors) }}</p>
    @endif
</fieldset>
