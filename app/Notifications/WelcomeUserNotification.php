<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\User;

class WelcomeUserNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct()
    {
        //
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
    // public function toMail(object $notifiable): MailMessage
    // {
    //     return (new MailMessage)
    //         ->subject('Welcome to, ' . config('app.name'))
    //         ->greeting('Hello ' . $notifiable->name . '!')
    //         ->line('Thank you for creating an account with us. We are excited to have you on board!')
    //         ->line('Browse our products, view project portfolios, and get to know more about us.')
    //         ->action('Explore Offers', url('/'))
    //         ->line('If you have any questions, feel free to reply to this email.');
    // }


    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)

            ->subject('Welcome to EasySaveGH')

            ->greeting(
                'Hello ' . $notifiable->name . '!'
            )

            ->line(
                'Welcome to EasySaveGH. '
                . 'We are pleased to have you join '
                . 'our savings community.'
            )

            ->line(
                'EasySaveGH helps you build consistent '
                . 'savings habits through structured '
                . 'and flexible savings challenges.'
            )

            ->line(
                'Complete your account setup and identity '
                . 'verification to get started.'
            )

            ->action(
                'Access My Account',
                route('dashboard')
            )

            ->line(
                'You can manage optional savings reminders '
                . 'and promotional communications from '
                . 'your account settings.'
            )

            ->line(
                'For your security, EasySaveGH will never '
                . 'ask for your password, Mobile Money PIN '
                . 'or authentication codes.'
            )

            ->salutation('The EasySaveGH Team');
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
