<?php

namespace App\Notifications\Admin;

use App\Models\AccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** For a company that asked for access and was accepted. */
class AccessInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('You can now create your account'))
            ->line(__('You asked for access to :app. Create your account with this same email address.', ['app' => config('app.name')]))
            ->action(__('Create account'), route('register', ['access' => $this->code]))
            ->line(__('The link works for :days days.', ['days' => AccessRequest::VALID_DAYS]));
    }
}
