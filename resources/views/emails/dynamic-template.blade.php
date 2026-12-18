@component('mail::message')
{!! $body !!}

@isset($notificationEmailsUrl)
@slot('subcopy')
Don't want emails about your shifts? [Change your email settings]({{ $notificationEmailsUrl }}) on your profile.
@endslot
@endisset
@endcomponent
