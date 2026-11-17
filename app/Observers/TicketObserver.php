<?php

namespace App\Observers;

use App\Models\Ticket;

class TicketObserver
{
    public function creating(Ticket $ticket): void
    {
        $ticket->code = $ticket->nextCode();
    }
}
