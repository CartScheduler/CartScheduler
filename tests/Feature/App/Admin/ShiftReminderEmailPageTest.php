<?php

use App\Models\EmailTemplate;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\ShiftReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->adminRoleUser()->create();
    $settings = app(GeneralSettings::class);
    $settings->allowedSettingsUsers = [$this->admin->getKey()];
    $settings->save();
    $this->template = EmailTemplate::findByKey('shift-reminder');
});

test('the Shift Reminder template is added by the migrations', function () {
    expect($this->template)->not->toBeNull()
        ->and($this->template->is_system)->toBeTrue()
        ->and($this->template->name)->toBe('Shift Reminder');
});

test('the edit page shows the reminder settings, starting switched off at 5pm two days before', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.emails.edit', $this->template))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('reminderSettings', ['enabled' => false, 'send_at' => '17:00', 'days_before' => 2])
            ->where('template.trigger.enabled', false)
            ->where('template.trigger.summary', fn (string $summary) => str_contains($summary, 'Sent every day at 5:00 PM')
                && str_contains($summary, 'about the shifts 2 days later'))
            ->where('template.recipients.summary', 'Volunteers with shifts on the date the reminder covers.'));
});

test('other email pages have no reminder settings', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.emails.edit', EmailTemplate::findByKey('shift-assignments-released')))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('reminderSettings', null));
});

test('the edit page defers a preview of the next reminder send', function () {
    $this->travelTo('2023-02-06 10:00:00');

    $this->actingAs($this->admin)
        ->get(route('admin.emails.edit', $this->template))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('sendPreview')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('sendPreview.period_label', 'Wed 8 Feb 2023')
                ->where('sendPreview.period_start', '8 February 2023')
                ->where('sendPreview.period_end', '8 February 2023')
                ->where('sendPreview.enabled', false)
                ->has('sendPreview.recipients')
                ->has('sendPreview.opted_out')));
});

test('saving the reminder settings keeps the last send a send recorded while the page was open', function () {
    app(ShiftReminderSettings::class)->refresh();
    DB::table('settings')->where('group', 'shift_reminders')->where('name', 'lastSentOn')
        ->update(['payload' => json_encode('2023-02-06')]);
    DB::table('settings')->where('group', 'shift_reminders')->where('name', 'coveredThrough')
        ->update(['payload' => json_encode('2023-02-08')]);

    $this->actingAs($this->admin)
        ->from(route('admin.emails.edit', $this->template))
        ->put(route('admin.emails.shift-reminder-settings.update'), [
            'enabled' => true,
            'send_at' => '18:30',
            'days_before' => 3,
        ])
        ->assertRedirect();

    $settings = app(ShiftReminderSettings::class)->refresh();
    expect($settings->lastSentOn)->toBe('2023-02-06')
        ->and($settings->coveredThrough)->toBe('2023-02-08')
        ->and($settings->daysBefore)->toBe(3);
});

test('an allowed admin can change the reminder settings', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.emails.edit', $this->template))
        ->put(route('admin.emails.shift-reminder-settings.update'), [
            'enabled' => true,
            'send_at' => '18:30',
            'days_before' => 3,
        ])
        ->assertRedirect(route('admin.emails.edit', $this->template))
        ->assertSessionHas('flash.banner', 'Shift reminders are on.');

    $settings = app(ShiftReminderSettings::class);
    $settings->refresh();
    expect($settings->enabled)->toBeTrue()
        ->and($settings->sendAt)->toBe('18:30')
        ->and($settings->daysBefore)->toBe(3);
});

test('the reminder settings are validated', function (array $data, string $field) {
    $this->actingAs($this->admin)
        ->putJson(route('admin.emails.shift-reminder-settings.update'), [
            'enabled' => true,
            'send_at' => '17:00',
            'days_before' => 2,
            ...$data,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no days' => [['days_before' => 0], 'days_before'],
    'too many days' => [['days_before' => 15], 'days_before'],
    'not a time' => [['send_at' => '5pm'], 'send_at'],
    'missing switch' => [['enabled' => null], 'enabled'],
]);

test('an admin not on the settings list cannot change the reminder settings', function () {
    $other = User::factory()->adminRoleUser()->create();

    $this->actingAs($other)
        ->put(route('admin.emails.shift-reminder-settings.update'), [
            'enabled' => true,
            'send_at' => '17:00',
            'days_before' => 2,
        ])
        ->assertNotFound();

    expect(app(ShiftReminderSettings::class)->enabled)->toBeFalse();
});

test('the default template can be saved as it is', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.emails.update', $this->template), [
            'subject' => $this->template->subject,
            'body' => $this->template->body,
        ])
        ->assertRedirect(route('admin.emails.edit', $this->template))
        ->assertSessionHasNoErrors();
});

test('the template preview fills in a sample reminder', function () {
    $response = $this->actingAs($this->admin)
        ->postJson(route('admin.emails.preview'), [
            'key' => 'shift-reminder',
            'subject' => $this->template->subject,
            'body' => $this->template->body,
        ])
        ->assertOk()
        ->json();

    expect($response['subject'])->toEndWith('Shift Reminder: Wednesday, 16 February 2026')
        ->and($response['html'])->toContain('Town Square')
        ->toContain('Mary Jones');
});
