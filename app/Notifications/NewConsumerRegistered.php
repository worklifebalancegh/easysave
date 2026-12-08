<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\User;

class NewConsumerRegistered extends Notification
{
    use Queueable;

    public $consumer;

    /**
     * Create a new notification instance.
     */
    public function __construct(User $consumer)
    {
        $this->consumer = $consumer;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New User Account: Consumer Role Assigned')
            ->greeting('Hello Admin,')
            ->line('A new user account has been created and assigned the **Consumer** role.')
            ->line('---')
            /** Explicitly targeting User Account Details **/
            ->line('**User ID:** #' . $this->consumer->id)
            ->line('**Full Name:** ' . $this->consumer->name)
            ->line('**Email Address:** ' . $this->consumer->email)
            ->line('**Contact Number:** ' . $this->consumer->phone)
            ->line('**Registration Date:** ' . $this->consumer->created_at->toDayDateTimeString())
            ->line('---')
            //->action('Manage User in Admin Panel', route('admin.users.show', $this->consumer->id))
            ->action('Manage User in Admin Panel', url('/'))
            ->line('Please monitor this user as they begin their account onboarding.');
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
