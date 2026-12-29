<?php

use App\Models\EmailTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_29_010000_replace_split_name_placeholders_in_email_templates.php');
    $this->template = EmailTemplate::findByKey('user-account-created');
});

test('saved emails use the full name instead of the first and last name', function (string $saved, string $expected) {
    $this->template->update(['subject' => $saved, 'body' => "Intro\n\n$saved\n\nOutro"]);

    $this->migration->up();

    expect($this->template->refresh())
        ->subject->toBe($expected)
        ->body->toBe("Intro\n\n$expected\n\nOutro");
})->with([
    'first name' => ['Hello {{ user.first_name }},', 'Hello {{ user.name }},'],
    'last name' => ['Dear {{ user.title }} {{ user.last_name }}', 'Dear {{ user.title }} {{ user.name }}'],
    'no spaces in the braces' => ['Hi {{user.first_name}}', 'Hi {{user.name}}'],
    'both together' => ['Hi {{ user.first_name }} {{ user.last_name }}!', 'Hi {{ user.name }}!'],
    'both with a hard space' => ['Hi {{ user.first_name }}&nbsp;{{ user.last_name }}!', 'Hi {{ user.name }}!'],
    'last name first' => ['{{ user.last_name }}, {{ user.first_name }}', '{{ user.name }}'],
    'a condition' => ['{{#if user.first_name}}Hi{{/if}}', '{{#if user.name}}Hi{{/if}}'],
    'text outside a placeholder' => ['Write user.first_name', 'Write user.first_name'],
]);

test('saved emails without those names are left as they are', function () {
    $before = EmailTemplate::query()->get()->toArray();
    $this->travel(1)->days();

    $this->migration->up();

    expect(EmailTemplate::query()->get()->toArray())->toBe($before);
});
