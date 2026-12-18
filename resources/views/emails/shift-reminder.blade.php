{{--@formatter:off--}}
@component('mail::message')

Dear {{ \App\Mail\MarkdownText::escape($user->name) }},

This is a reminder of your cart shift{{ $shifts->count() > 1 ? 's' : '' }} on {{ $reminder['date'] }}:

@include('emails.components.shifts', ['shifts' => $shifts])

Please reach out to all members of your shift the day before to confirm meeting time and location. If you can no longer attend, please contact the other volunteers on your shift before removing your name.

@isset($notificationEmailsUrl)
@slot('subcopy')
Don't want emails about your shifts? [Change your email settings]({{ $notificationEmailsUrl }}) on your profile.
@endslot
@endisset

@endcomponent
