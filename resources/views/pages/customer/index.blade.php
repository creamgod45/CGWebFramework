@extends('layouts.base-ui-layout')
@section('body')
    你好
    <form class="w-full bg-slate-100" method="POST" action="{{ route('customer.create') }}">
        <x-forms.input-text name="name">
            名稱
        </x-forms.input-text>
        <x-forms.input-text name="email">
            電子信箱
        </x-forms.input-text>
        <x-forms.input-text name="phone">
            電話
        </x-forms.input-text>
        <x-forms.input-text name="address">
            地址
        </x-forms.input-text>
        <x-forms.input-text name="city">
            城市
        </x-forms.input-text>
        <x-forms.input-text name="state">
            區鎮
        </x-forms.input-text>
        <x-forms.input-text name="country">
            國家
        </x-forms.input-text>
        <x-forms.input-number name="zip_code" minlength="6" value="000000">
            郵遞區號
        </x-forms.input-number>
        <x-forms.input-file name="avatar" maxlength="2048" accept="image/png,image/jpg,image/jpeg,image/bmp">
            頭像
        </x-forms.input-file>
        <x-forms.submit type="full"></x-forms.submit>
    </form>
@endsection