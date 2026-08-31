@extends('layouts.base-ui-layout')
@section('body')
    <div class="ticket-page"
         @linker('ticket')
         @renderObject('ticketDetail', ['render', 'state:read', 'state:write'])>
        @include('partials.ticket.detail', ['ticket' => $ticket, 'standalone' => true])
    </div>
@endsection
