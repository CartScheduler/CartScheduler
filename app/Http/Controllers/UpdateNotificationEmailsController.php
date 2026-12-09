<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateNotificationEmailsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Turns the signed-in volunteer's Notification emails on or off. System emails are always sent.
 */
class UpdateNotificationEmailsController extends Controller
{
    public function __invoke(UpdateNotificationEmailsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update(['receives_notification_emails' => $request->boolean('receives_notification_emails')]);

        return back();
    }
}
