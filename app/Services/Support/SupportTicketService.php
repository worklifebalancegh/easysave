<?php

namespace App\Services\Support;

use App\Enums\SupportTicketStatus;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SupportTicket;
use App\Models\SupportMessage;
use App\Models\SupportAttachment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupportTicketService
{
    public function create(
        User $customer,
        array $data,
        array $files = []
    ): SupportTicket {

        abort_unless($customer->hasRole('customer'), 403);

        return $this->withAttachments(
            function (array &$stored) use (
                $customer,
                $data,
                $files
            ) {

                $challengeId =
                    $data['savings_challenge_id'] ?? null;

                $paymentId = $data['payment_id'] ?? null;

                if ($challengeId) {

                    SavingsChallenge::query()
                        ->where('user_id', $customer->id)
                        ->findOrFail($challengeId);
                }

                if ($paymentId) {

                    $payment = Payment::query()
                        ->where('user_id', $customer->id)
                        ->findOrFail($paymentId);

                    if (
                        $challengeId
                        && (int) $payment->savings_challenge_id
                            !== (int) $challengeId
                    ) {
                        throw ValidationException::withMessages([
                            'payment_id' =>
                                'The selected payment does not '
                                . 'belong to this savings challenge.',
                        ]);
                    }

                    $challengeId =
                        $payment->savings_challenge_id;
                }

                $ticket = new SupportTicket();

                $ticket->forceFill([
                    'ticket_number' =>
                        'ESG-SUP-' . Str::ulid(),

                    'user_id' => $customer->id,

                    'category' => $data['category'],

                    'priority' => config(
                        'support.category_priorities.'
                        . $data['category'],
                        'normal'
                    ),

                    'status' => SupportTicketStatus::Open,

                    'subject' => $data['subject'],

                    'payment_id' => $paymentId,

                    'savings_challenge_id' => $challengeId,

                    'last_message_at' => now(),

                ])->save();

                $this->appendMessage(
                    $ticket,
                    $customer,
                    'customer',
                    $data['message'],
                    $files,
                    $stored
                );

                return $ticket;
            }
        );
    }

    public function reply(
        SupportTicket $ticket,
        User $actor,
        string $message,
        array $files = [],
        bool $staff = false,
        ?SupportTicketStatus $nextStatus = null
    ): SupportTicket {

        return $this->withAttachments(
            function (array &$stored) use (
                $ticket,
                $actor,
                $message,
                $files,
                $staff,
                $nextStatus
            ) {

                $locked = SupportTicket::query()
                    ->lockForUpdate()
                    ->findOrFail($ticket->id);

                if ($staff) {

                    abort_unless(
                        $actor->can('support.tickets.view')
                        && $actor->can('support.tickets.reply'),
                        403
                    );

                } else {

                    abort_unless(
                        $actor->hasRole('customer')
                        && (int) $locked->user_id
                            === (int) $actor->id,
                        404
                    );
                }

                if (!$locked->status->canReply()) {

                    throw ValidationException::withMessages([
                        'message' =>
                            'This ticket has been closed. '
                            . 'Please create a new support request.',
                    ]);
                }

                if ($staff) {

                    if ($nextStatus === SupportTicketStatus::Resolved) {

                        abort_unless(
                            $actor->can('support.tickets.resolve'),
                            403
                        );
                    }

                    if ($nextStatus) {

                        if (
                            !in_array($nextStatus, [
                                SupportTicketStatus::InProgress,
                                SupportTicketStatus::AwaitingCustomer,
                                SupportTicketStatus::Resolved,
                            ], true)
                            || (
                                $nextStatus !== $locked->status
                                && !$locked->status
                                    ->canTransitionTo($nextStatus)
                            )
                        ) {

                            throw ValidationException::withMessages([
                                'status' => 'Invalid ticket status change.',
                            ]);
                        }

                        $locked->status = $nextStatus;

                    } elseif (
                        $locked->status === SupportTicketStatus::Open
                    ) {
                        $locked->status =
                            SupportTicketStatus::InProgress;
                    }

                    $locked->first_response_at ??= now();

                } else {

                    if (in_array($locked->status, [
                        SupportTicketStatus::AwaitingCustomer,
                        SupportTicketStatus::Resolved,
                    ], true)) {

                        $locked->status =
                            SupportTicketStatus::InProgress;
                    }
                }

                if (
                    $locked->status === SupportTicketStatus::Resolved
                ) {
                    $locked->resolved_at ??= now();
                } else {
                    $locked->resolved_at = null;
                }

                $this->appendMessage(
                    $locked,
                    $actor,
                    $staff ? 'staff' : 'customer',
                    $message,
                    $files,
                    $stored
                );

                $locked->last_message_at = now();

                $locked->save();

                return $locked;
            }
        );
    }

    public function close(
        SupportTicket $ticket,
        User $customer
    ): void {

        DB::transaction(function () use ($ticket, $customer) {

            $locked = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            abort_unless(
                $customer->hasRole('customer')
                && (int) $locked->user_id === (int) $customer->id,
                404
            );

            if ($locked->status === SupportTicketStatus::Closed) {
                return;
            }

            if ($locked->status !== SupportTicketStatus::Resolved) {

                throw ValidationException::withMessages([
                    'status' =>
                        'Only resolved tickets can be closed.',
                ]);
            }

            $locked->forceFill([
                'status' => SupportTicketStatus::Closed,
                'closed_at' => now(),
            ])->save();

        }, 3);
    }

    private function appendMessage(
        SupportTicket $ticket,
        User $sender,
        string $senderType,
        string $body,
        array $files,
        array &$stored
    ): SupportMessage {

        $message = new SupportMessage();

        $message->forceFill([
            'support_ticket_id' => $ticket->id,
            'sender_id' => $sender->id,
            'sender_type' => $senderType,
            'message' => $body,
            'created_at' => now(),
        ])->save();

        $disk = config('support.attachments.disk');

        foreach ($files as $file) {

            $mime = $file->getMimeType();

            $extension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                default => throw ValidationException::withMessages([
                    'attachments' => 'Unsupported attachment type.',
                ]),
            };

            $hash = hash_file(
                'sha256',
                $file->getRealPath()
            );

            if ($hash === false) {
                throw new \RuntimeException(
                    'Unable to calculate attachment checksum.'
                );
            }

            $path = $file->storeAs(
                'support/' . $ticket->id,
                Str::uuid() . '.' . $extension,
                $disk
            );

            if (!$path) {
                throw new \RuntimeException(
                    'Unable to store support attachment.'
                );
            }

            $stored[] = [
                'disk' => $disk,
                'path' => $path,
            ];

            $attachment = new SupportAttachment();

            $attachment->forceFill([
                'support_message_id' => $message->id,

                'original_name' => Str::limit(
                    basename($file->getClientOriginalName()),
                    255,
                    ''
                ),

                'storage_disk' => $disk,
                'storage_path' => $path,
                'mime_type' => $mime,
                'file_size' => $file->getSize(),
                'sha256' => $hash,
                'created_at' => now(),

            ])->save();
        }

        return $message;
    }

    private function withAttachments(
        callable $callback
    ): mixed {

        $stored = [];

        try {

            // Do not automatically retry transactions
            // containing filesystem side effects.

            return DB::transaction(
                function () use ($callback, &$stored) {
                    return $callback($stored);
                },
                1
            );

        } catch (Throwable $exception) {

            foreach ($stored as $file) {

                try {
                    Storage::disk($file['disk'])
                        ->delete($file['path']);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }
}
