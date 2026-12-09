<?php

namespace App\Http\Controllers;

use App\Actions\PreviewShiftAssignmentsReleased;
use App\Actions\PreviewShiftReminders;
use App\Data\EmailTemplateData;
use App\Data\EmailTemplateListData;
use App\Data\ShiftReminderSettingsData;
use App\Http\Controllers\Concerns\EnsuresAllowedSettingsUser;
use App\Http\Requests\UpdateEmailTemplateRequest;
use App\Mail\EmailPlaceholderRegistry;
use App\Models\EmailTemplate;
use App\Settings\ShiftReminderSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class EmailTemplatesController extends Controller
{
    use EnsuresAllowedSettingsUser;

    public function __construct(private readonly EmailPlaceholderRegistry $registry) {}

    public function index(Request $request): Response
    {
        $this->ensureAllowedSettingsUser($request);

        return Inertia::render('Admin/Emails/List', [
            'templates' => EmailTemplateListData::collect(
                EmailTemplate::query()
                    ->where('is_system', true)
                    ->orderBy('name')
                    ->get()
                    ->map(static fn (EmailTemplate $template) => EmailTemplateListData::fromModel($template)),
            ),
        ]);
    }

    public function edit(Request $request, EmailTemplate $emailTemplate): Response
    {
        $this->ensureAllowedSettingsUser($request);
        abort_unless($emailTemplate->is_system, 404);

        return Inertia::render('Admin/Emails/Edit', [
            'template' => EmailTemplateData::fromModel($emailTemplate, $this->registry),
            'sendPreview' => match ($emailTemplate->key) {
                'shift-assignments-released' => Inertia::defer(fn () => app(PreviewShiftAssignmentsReleased::class)->execute()),
                'shift-reminder' => Inertia::defer(fn () => app(PreviewShiftReminders::class)->execute()),
                default => null,
            },
            'reminderSettings' => $emailTemplate->key === 'shift-reminder'
                ? ShiftReminderSettingsData::fromSettings(app(ShiftReminderSettings::class))
                : null,
        ]);
    }

    public function update(UpdateEmailTemplateRequest $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $this->ensureAllowedSettingsUser($request);
        abort_unless($emailTemplate->is_system, 404);

        $emailTemplate->update($request->validated());

        session()->flash('flash.banner', "Email template {$emailTemplate->name} successfully updated.");
        session()->flash('flash.bannerStyle', 'success');

        return Redirect::route('admin.emails.edit', $emailTemplate);
    }
}
