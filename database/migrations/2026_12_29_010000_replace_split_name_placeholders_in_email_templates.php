<?php

use App\Models\EmailTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * The first and last name placeholders are gone, because the app only stores a full name. Saved emails that use them
 * get the full name instead: a placeholder that no longer exists would be sent as a blank.
 */
return new class extends Migration
{
    public function up(): void
    {
        EmailTemplate::query()->get()->each(function (EmailTemplate $template): void {
            $template->update([
                'subject' => $this->useFullName($template->subject),
                'body' => $this->useFullName($template->body),
            ]);
        });
    }

    public function down(): void
    {
        // Nothing to undo: the full name placeholder also works in earlier versions.
    }

    private function useFullName(string $content): string
    {
        $firstName = '\{\{\s*user\.first_name\s*\}\}';
        $lastName = '\{\{\s*user\.last_name\s*\}\}';
        $gap = '(?:[ \t]|&nbsp;|\xC2\xA0)*';

        // Side by side, in either order, they become one full name.
        $content = preg_replace(
            "/$firstName$gap$lastName|$lastName$gap,?$gap$firstName/",
            '{{ user.name }}',
            $content,
        ) ?? $content;

        // Any that are left, including in conditions such as {{#if user.last_name}}.
        return preg_replace('/(\{\{[^{}]*)\buser\.(?:first|last)_name\b/', '$1user.name', $content) ?? $content;
    }
};
