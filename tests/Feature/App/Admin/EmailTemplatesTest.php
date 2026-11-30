<?php

use App\Mail\EmailTemplateRenderer;
use App\Mail\ShiftAssignmentsReleased;
use App\Mail\UserAccountCreated;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Settings\GeneralSettings;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('allowed admin can view email templates index', function () {
    $this->withoutVite();

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);

    $this->actingAs($admin)
        ->get('/admin/emails')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Emails/List')
            ->has('templates', 2)
            ->has('templates.0', fn (AssertableInertia $template) => $template
                ->has('id')
                ->has('key')
                ->has('name')
                ->has('subject')
                ->has('description')
                ->has('is_system')
                ->has('updated_at')
                ->has('trigger')
                ->has('recipients')));
});

test('non allowed admin cannot access email routes', function () {
    $admin = User::factory()->adminRoleUser()->create();
    $other = User::factory()->adminRoleUser()->create();

    $generalSettings = $this->app->make(GeneralSettings::class);
    $generalSettings->allowedSettingsUsers = [$other->getKey()];
    $generalSettings->save();

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::query()->firstOrFail();

    $this->actingAs($admin)->get('/admin/emails')->assertNotFound();
    $this->actingAs($admin)->get("/admin/emails/{$template->id}/edit")->assertNotFound();
    $this->actingAs($admin)->put("/admin/emails/{$template->id}", [
        'subject' => '{{ app.name }} Test',
        'body' => 'Hello {{ user.name }}',
    ])->assertNotFound();
});

test('email templates cannot be created or deleted', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    expect(Route::has('admin.emails.create'))->toBeFalse();
    $this->actingAs($admin)->get('/admin/emails/create')->assertMethodNotAllowed();
    $this->actingAs($admin)->post('/admin/emails', [
        'name' => 'Custom Welcome',
        'subject' => '{{ app.name }} Welcome',
        'body' => 'Hello {{ user.name }}',
    ])->assertMethodNotAllowed();
    $this->actingAs($admin)->delete("/admin/emails/{$template->id}")->assertMethodNotAllowed();

    $this->assertDatabaseHas('email_templates', ['id' => $template->id]);
    $this->assertDatabaseMissing('email_templates', ['key' => 'custom-welcome']);
});

test('edit page includes template placeholders', function () {
    $this->withoutVite();

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->get("/admin/emails/{$template->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Emails/Edit')
            ->where('template.key', 'shift-assignments-released')
            ->has('template.placeholders')
            ->has('template.placeholders.0.category')
            ->where('template.placeholders', function ($placeholders) {
                $siteName = collect($placeholders)->firstWhere('key', 'app.site_name');
                $periodLabel = collect($placeholders)->firstWhere('key', 'period.label');

                return ($siteName['value'] ?? null) === app(GeneralSettings::class)->siteName
                    && ($periodLabel['key'] ?? null) === 'period.label';
            })
            ->has('template.trigger')
            ->has('template.recipients'));
});

test('shift assignments edit page explains when the email is sent', function () {
    $this->withoutVite();

    Config::set('app.timezone', 'UTC');
    Config::set('cart-scheduler.shift_assignment_notifications_enabled', false);
    Config::set('cart-scheduler.shift_reservation_duration', 1);
    Config::set('cart-scheduler.shift_reservation_duration_period', 'WEEK');
    Config::set('cart-scheduler.do_release_shifts_daily', false);
    Config::set('cart-scheduler.release_weekly_shifts_on_day', 'MON');
    Config::set('cart-scheduler.release_new_shifts_at_time', '12:00');

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->get("/admin/emails/{$template->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Emails/Edit')
            ->has('template.trigger', fn (AssertableInertia $trigger) => $trigger
                ->where('type', 'system')
                ->where('enabled', false)
                ->where('summary', fn (string $summary) => str_contains($summary, 'Sent every Monday at 12:00 PM (UTC).')))
            ->has('template.recipients', fn (AssertableInertia $recipients) => $recipients
                ->where('summary', fn (string $summary) => str_contains($summary, 'Release Period'))));
});

test('shift assignments edit page defers a preview of the next send', function () {
    $this->withoutVite();

    Config::set('cart-scheduler.shift_assignment_notifications_enabled', true);
    Config::set('cart-scheduler.shift_reservation_duration', 1);
    Config::set('cart-scheduler.shift_reservation_duration_period', 'WEEK');
    Config::set('cart-scheduler.do_release_shifts_daily', false);
    Config::set('cart-scheduler.release_weekly_shifts_on_day', 'MON');
    Config::set('cart-scheduler.release_new_shifts_at_time', '12:30');
    $this->travelTo('2023-02-01 10:00:00');

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->get("/admin/emails/{$template->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('releasePreview')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('releasePreview.period_label', 'Mon 13 Feb 2023 – Sun 19 Feb 2023')
                ->where('releasePreview.enabled', true)
                ->has('releasePreview.recipients')
                ->has('releasePreview.disabled_volunteers')));
});

test('shift assignments preview still loads when the email is disabled', function () {
    $this->withoutVite();

    Config::set('cart-scheduler.shift_assignment_notifications_enabled', false);

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->get("/admin/emails/{$template->id}/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('releasePreview.enabled', false)));
});

test('other email templates have no release preview', function () {
    $this->withoutVite();

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('user-account-created');

    $response = $this->actingAs($admin)
        ->get("/admin/emails/{$template->id}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('releasePreview', null));

    expect(collect($response->viewData('page')['deferredProps'] ?? [])->flatten()->all())->not->toContain('releasePreview');
});

test('allowed admin can update system email template', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $originalName = $template->name;
    $originalDescription = $template->description;

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'name' => 'Hacked Name',
            'subject' => 'Updated Subject for {{ user.name }}',
            'body' => "Dear {{ user.name }},\n\n{{ shifts }}",
            'description' => 'Should not be saved on app emails.',
        ])
        ->assertRedirect(route('admin.emails.edit', $template));

    $template->refresh();
    expect($template->subject)->toBe('Updated Subject for {{ user.name }}');
    expect($template->body)->toContain('{{ shifts }}');
    expect($template->name)->toBe($originalName);
    expect($template->description)->toBe($originalDescription);
});

test('unknown placeholder fails validation', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => 'Hello {{ unknown.placeholder }}',
        ])
        ->assertSessionHasErrors('body');
});

test('an overly long body fails validation instead of erroring', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('user-account-created');

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => str_repeat('a', 60001),
        ])
        ->assertSessionHasErrors('body');

    $this->actingAs($admin)
        ->postJson('/admin/emails/preview', [
            'key' => $template->key,
            'subject' => $template->subject,
            'body' => str_repeat('a', 60001),
        ])
        ->assertJsonValidationErrors('body');
});

test('a body at the length limit can be saved', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('user-account-created');
    $body = str_repeat('é', 60000);

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => $body,
        ])
        ->assertSessionHasNoErrors();

    expect($template->fresh()->body)->toBe($body);
});

test('shift loop body can be saved', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $body = <<<'BODY'
{{#each shifts}}
**Date:** {{ shift.date }}
**Location:** {{ shift.location }}{{#if shift.location_map_url}} ([Map]({{ shift.location_map_url }})){{/if}}
{{#each shift.other_volunteers}}
- {{ volunteer.name }}
{{#empty}}
- None
{{/each}}
{{/each}}
BODY;

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => $body,
        ])
        ->assertRedirect(route('admin.emails.edit', $template));

    $this->assertSame($body, $template->refresh()->body);
});

test('shift variable outside loop fails validation', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => 'Date: {{ shift.date }}',
        ])
        ->assertSessionHasErrors('body');
});

test('placeholder from another template fails validation', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('user-account-created');

    $this->actingAs($admin)
        ->put("/admin/emails/{$template->id}", [
            'subject' => $template->subject,
            'body' => 'Period {{ period.label }}',
        ])
        ->assertSessionHasErrors('body');
});

test('renderer replaces placeholders and components', function () {
    $user = User::factory()->userRoleUser()->create(['name' => 'Jane Volunteer']);
    $shifts = collect([
        [
            'date' => 'Monday, 14 February 2023',
            'start_time' => '9:00 AM',
            'end_time' => '11:00 AM',
            'location' => 'Town Square',
            'other_volunteers' => [
                ['name' => 'John Smith', 'mobile_phone' => '0400 000 000'],
            ],
        ],
    ]);

    $renderer = app(EmailTemplateRenderer::class);
    $rendered = $renderer->renderForMailable('shift-assignments-released', [
        'user' => $user,
        'shifts' => $shifts,
    ]);

    $this->assertStringContainsString('Jane Volunteer', $rendered['subject'].$rendered['body']);
    expect($rendered['body'])->toContain('Town Square');
    expect($rendered['body'])->toContain('John Smith');
    expect($rendered['view'])->toBe('emails.dynamic-template');
});

test('shift assignments email uses database template', function () {
    Mail::fake();

    $this->seed(EmailTemplateSeeder::class);

    $template = EmailTemplate::findByKey('shift-assignments-released');
    $template->update([
        'subject' => 'Custom Assignments for {{ user.name }}',
        'body' => "Hello {{ user.name }}\n\n{{ shifts }}",
    ]);

    $user = User::factory()->userRoleUser()->create(['name' => 'Assigned User']);
    $shifts = collect([
        [
            'date' => 'Monday, 14 February 2023',
            'start_time' => '9:00 AM',
            'end_time' => '11:00 AM',
            'location' => 'Park Location',
            'other_volunteers' => [],
        ],
    ]);

    Mail::to($user->email)->send(new ShiftAssignmentsReleased($user, $shifts));

    Mail::assertSent(ShiftAssignmentsReleased::class, function (ShiftAssignmentsReleased $mail) use ($user) {
        $built = $mail->build();

        return $mail->hasTo($user->email)
            && $built->subject === 'Custom Assignments for Assigned User';
    });
});

test('a name containing html is shown as text in the welcome email', function () {
    $this->seed(EmailTemplateSeeder::class);

    $user = User::factory()->userRoleUser()->create([
        'name' => '<a href="https://evil.test">Confirm here</a> <img src="https://evil.test/p.png">',
    ]);

    $html = (new UserAccountCreated($user))->render();

    expect($html)
        ->not->toContain('<a href="https://evil.test"')
        ->not->toContain('<img src="https://evil.test/p.png"')
        ->toContain('&lt;a href=');
});

test('allowed admin can preview email template', function () {
    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $response = $this->actingAs($admin)
        ->postJson('/admin/emails/preview', [
            'key' => $template->key,
            'subject' => $template->subject,
            'body' => $template->body,
        ])
        ->assertOk()
        ->assertJsonStructure(['subject', 'html'])
        ->json();

    $this->assertSame(
        app(GeneralSettings::class)->siteName.' Shift Assignments: 1 February 2026 – 28 February 2026',
        $response['subject'],
    );
    expect($response['html'])->toContain('Jane Volunteer');
    expect($response['html'])->toContain('Town Square');
    expect($response['html'])->toContain('Meet at the north entrance near the cart.');
    expect($response['html'])->toContain('https://www.google.com/maps?q=-37.8136,144.9631');
    expect($response['html'])->toMatch('/Date:.*?<br/is');
    expect($response['html'])->toMatch('/Location:.*?<br/is');
    expect($response['html'])->toMatch('/Start Time:.*?<br/is');
    expect($response['html'])->toMatch('/Finish Time:.*?<br/is');
});

test('non allowed admin cannot preview email template', function () {
    $admin = User::factory()->adminRoleUser()->create();
    $other = User::factory()->adminRoleUser()->create();

    $generalSettings = $this->app->make(GeneralSettings::class);
    $generalSettings->allowedSettingsUsers = [$other->getKey()];
    $generalSettings->save();

    $this->actingAs($admin)
        ->postJson('/admin/emails/preview', [
            'key' => 'shift-assignments-released',
            'subject' => 'Test',
            'body' => 'Hello {{ user.name }}',
        ])
        ->assertNotFound();
});

function allowEmailTemplateSettingsUser(User $admin): void
{
    $generalSettings = app(GeneralSettings::class);
    $generalSettings->allowedSettingsUsers = [$admin->getKey()];
    $generalSettings->save();
}

test('the release preview loads in its own request, not behind the assignment issue count', function () {
    $this->withoutVite();
    GeneralSettings::fake(['enableUserAvailability' => true]);

    $admin = User::factory()->adminRoleUser()->create();
    allowEmailTemplateSettingsUser($admin);

    $this->seed(EmailTemplateSeeder::class);
    $template = EmailTemplate::findByKey('shift-assignments-released');

    $response = $this->actingAs($admin)->get("/admin/emails/{$template->id}/edit")->assertOk();

    expect($response->viewData('page')['deferredProps'])->toEqualCanonicalizing([
        'default' => ['releasePreview'],
        'assignment-issues' => ['assignmentIssueCount'],
    ]);
});
