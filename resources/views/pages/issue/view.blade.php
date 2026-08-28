@extends('layouts.base-ui-layout')
@section('body')
    <div class="issue-page"
         @linker('issue')
         @renderObject('issueDetail', ['render', 'state:read', 'state:write'])>
        @include('partials.issue.detail', ['issue' => $issue])
    </div>
@endsection
