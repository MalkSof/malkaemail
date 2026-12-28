<?php

namespace App\Notifications\Admin;

use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something needs the attention of the administrators of the server. */
class AdminAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'pending'|'suspended'|'abuse'|'access' $reason */
    public function __construct(public string $reason, public ?Team $team = null)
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
        $company = $this->team->name ?? __('Unknown company');

        return (new MailMessage)
            ->subject(match ($this->reason) {
                'pending' => __(':company is waiting for approval', ['company' => $company]),
                'suspended' => __(':company was suspended automatically', ['company' => $company]),
                'abuse' => __('New abuse report: :company', ['company' => $company]),
                'access' => __('A company asked for access'),
            })
            ->line(match ($this->reason) {
                'pending' => __('Review the company and decide if it can send.'),
                'suspended' => __('Too many of its emails bounced or were marked as spam.'),
                'abuse' => __('Somebody reported an email sent from your server.'),
                'access' => __('Read the request and decide if you invite it.'),
            })
            ->action(__('Open'), match (true) {
                $this->reason === 'access' => route('admin.requests.index'),
                $this->reason === 'abuse' || $this->team === null => route('admin.reports.index'),
                default => route('admin.companies.show', $this->team),
            });
    }
}
