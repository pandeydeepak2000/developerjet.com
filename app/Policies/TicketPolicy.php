<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Auth\Access\Response;

/** Customers: own tickets only. Staff: via department membership + tickets.view (never through the customer routes' ownership shortcut). */
class TicketPolicy
{
    public function view(User $user, Ticket $ticket): Response
    {
        return $ticket->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function staffView(User $user, Ticket $ticket): bool
    {
        return TicketService::staffCanAccess($user, $ticket);
    }
}
