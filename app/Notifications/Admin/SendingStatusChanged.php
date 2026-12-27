<?php

namespace App\Notifications\Admin;

use App\Enums\SendingStatus;
use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** For the owners of the company. */
class SendingStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Team $team)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->action(__('Open'), route('dashboard', $this->team));

        return $this->team->sending_status === SendingStatus::Active
            ? $message->subject(__(':company can send campaigns', ['company' => $this->team->name]))
                ->line(__('Your company was approved. You can send your campaigns.'))
            : $message->subject(__('The sending of :company was suspended', ['company' => $this->team->name]))
                ->line((string) $this->team->sendingStatusReason())
                ->line(__('Your contacts and campaigns are safe. Contact the administrator of the server to continue.'));
    }
}
