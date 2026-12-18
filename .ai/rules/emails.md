---
paths:
  - 'resources/views/emails/**'
---

# Emails

## Text in emails is escaped for Markdown as well as HTML
Emails are Markdown mailables, and Blade's `{{ }}` only escapes HTML: CommonMark would still turn a name like `Bob [click](http://evil.test)` into a real link, `![x](…)` into a tracking pixel, `*Bob*` into emphasis. Volunteers can set their own name (`Features::updateProfileInformation()`, `required|string|max:255`), so this was a real injection (raised 2026-09-12, fixed 2026-12-18).

- In a Blade email view, print user-typed text with `{{ \App\Mail\MarkdownText::escape($value) }}`, never bare `{{ $value }}`.
- That includes values inside an HTML block such as the shift list's `<ul>`: CommonMark ends an HTML block at a blank line, so text after it is read as Markdown again. Names are also refused if they contain a line break or other control character (`GetUserValidationUtils::nameRules()`, used by the admin form, imports and the profile form).
- Editable template placeholders already go through `EmailTemplateBlockRenderer::formatValue()`, which uses `MarkdownText` for every value: placeholder values are never markup, HTML or Markdown.
- `MarkdownText` writes Markdown's characters as HTML entities, in the same single `strtr` pass as the HTML ones. Escaping after `e()` breaks its `&#039;`. Entities work in text, link destinations and HTML blocks alike; a backslash escape would show up literally inside `<li>`.

Quotes stay literal because CommonMark decodes the entities and re-escapes only `&`, `<` and `>`. See the escaping tests in `tests/Feature/App/Admin/UsersTest.php` and `tests/Unit/Mail/EmailTemplateRendererTest.php` before changing any of this.
