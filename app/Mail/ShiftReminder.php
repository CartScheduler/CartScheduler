<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class ShiftReminder extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, array{date: string, start_time: string, end_time: string, location: string, location_description?: string|null, location_map_url?: string|null, other_volunteers: list<array{name: string, mobile_phone: ?string}>}>  $shifts
     * @param  array{date: string}  $reminder
     */
    public function __construct(public User $user, public Collection $shifts, public array $reminder) {}

    /**
     * A Notification email, so it ends with a link to the setting that turns these emails off.
     */
    public function build(): static
    {
        $this->with('notificationEmailsUrl', route('profile.show'));

        $rendered = app(EmailTemplateRenderer::class)->renderForMailable('shift-reminder', [
            'user' => $this->user,
            'shifts' => $this->shifts,
            'reminder' => $this->reminder,
        ]);

        if ($rendered['view'] === 'emails.dynamic-template') {
            return $this->subject($rendered['subject'])
                ->markdown($rendered['view'], ['body' => $rendered['body']]);
        }

        $this->subject = $rendered['subject'];

        return $this->markdown($rendered['view']);
    }
}
