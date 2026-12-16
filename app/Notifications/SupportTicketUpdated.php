<?php

namespace App\Notifications;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class SupportTicketUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public int $ticketId;

    public string $ticketNumber;

    public string $ticketStatus;

    public function __construct(SupportTicket $ticket)
    {
        $this->ticketId = $ticket->id;

        $this->ticketNumber = $ticket->ticket_number;

        $this->ticketStatus = $ticket->status->value;

        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $resolved = $this->ticketStatus
            === SupportTicketStatus::Resolved->value;

        return [
            'type' => 'support',

            'title' => $resolved
                ? 'Support Ticket Resolved'
                : 'New Support Response',

            'message' => $resolved
                ? 'A resolution has been provided for your support ticket.'
                : 'Our support team has responded to your request.',

            'ticket_number' => $this->ticketNumber,

            'status' => $this->ticketStatus,

            'url' => route(
                'customer.support.show',
                $this->ticketId
            ),
        ];
    }
}
