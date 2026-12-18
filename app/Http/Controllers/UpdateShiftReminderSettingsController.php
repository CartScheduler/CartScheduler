<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EnsuresAllowedSettingsUser;
use App\Http\Requests\UpdateShiftReminderSettingsRequest;
use App\Settings\ShiftReminderSettings;
use Illuminate\Http\RedirectResponse;

/**
 * Saves when Shift Reminders go out, from the Shift Reminder email page.
 */
class UpdateShiftReminderSettingsController extends Controller
{
    use EnsuresAllowedSettingsUser;

    public function __invoke(UpdateShiftReminderSettingsRequest $request, ShiftReminderSettings $settings): RedirectResponse
    {
        $this->ensureAllowedSettingsUser($request);

        // Reload first, so a send that finished while this request was running keeps the last sent day it recorded.
        $settings->refresh();
        $settings->enabled = $request->boolean('enabled');
        $settings->sendAt = $request->validated('send_at');
        $settings->daysBefore = (int) $request->validated('days_before');
        $settings->save();

        session()->flash('flash.banner', $settings->enabled ? 'Shift reminders are on.' : 'Shift reminders are off.');
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }
}
