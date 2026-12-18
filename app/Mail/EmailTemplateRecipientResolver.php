<?php

namespace App\Mail;

use App\Data\EmailTemplateRecipientData;

class EmailTemplateRecipientResolver
{
    public function for(string $templateKey): ?EmailTemplateRecipientData
    {
        return match ($templateKey) {
            'shift-assignments-released' => $this->shiftAssignmentsReleased(),
            'shift-reminder' => $this->shiftReminder(),
            'user-account-created' => $this->userAccountCreated(),
            default => null,
        };
    }

    private function shiftAssignmentsReleased(): EmailTemplateRecipientData
    {
        return new EmailTemplateRecipientData(
            summary: 'Volunteers with shifts in the next Release Period.',
        );
    }

    private function shiftReminder(): EmailTemplateRecipientData
    {
        return new EmailTemplateRecipientData(
            summary: 'Volunteers with shifts on the date the reminder covers.',
        );
    }

    private function userAccountCreated(): EmailTemplateRecipientData
    {
        return new EmailTemplateRecipientData(
            summary: 'The user whose account was created, or whose welcome email is being resent.',
        );
    }
}
