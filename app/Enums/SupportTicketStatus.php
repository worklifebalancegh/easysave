<?php

namespace App\Enums;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case AwaitingCustomer = 'awaiting_customer';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In Progress',
            self::AwaitingCustomer => 'Awaiting Customer',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
        };
    }

    public function canReply(): bool
    {
        return $this !== self::Closed;
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {

            self::Open => [
                self::InProgress,
                self::AwaitingCustomer,
                self::Resolved,
            ],

            self::InProgress => [
                self::AwaitingCustomer,
                self::Resolved,
            ],

            self::AwaitingCustomer => [
                self::InProgress,
                self::Resolved,
            ],

            self::Resolved => [
                self::InProgress,
                self::Closed,
            ],

            self::Closed => [],

        }, true);
    }
}
