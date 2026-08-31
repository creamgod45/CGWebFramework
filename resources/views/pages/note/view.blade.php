@extends('layouts.base-ui-layout')
@section('body')
    <div class="note-page" @renderObject('noteDetail', ['render', 'state:read', 'state:write'])>
        @include('partials.note.detail', ['note' => $note])
    </div>
@endsection
