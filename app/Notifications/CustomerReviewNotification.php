<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerReviewNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
     public function __construct(
         public string $reviewType,
         public string $status,
         public ?string $reason = null
     ) {
         $this->afterCommit();
     }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toDatabase(object $notifiable): array
    {
        $isKyc = $this->reviewType === 'kyc';

        $title = $isKyc
            ? 'Identity Verification Update'
            : 'Account Status Update';

        $message = match (true) {
            $isKyc && $this->status === 'verified' =>
                'Your identity verification has been approved.',

            $isKyc && $this->status === 'rejected' =>
                'Your identity verification requires resubmission.',

            !$isKyc && $this->status === 'approved' =>
                'Your EasySaveGH customer account has been approved.',

            !$isKyc && $this->status === 'rejected' =>
                'Your EasySaveGH account application was not approved.',

            default => 'Your account information has been updated.',
        };

        return [
            'type' => $this->reviewType,
            'title' => $title,
            'message' => $message,
            'status' => $this->status,
            'reason' => $this->reason,
            'url' => $isKyc
                ? route('customer.kyc.show')
                : route('dashboard'),
        ];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
