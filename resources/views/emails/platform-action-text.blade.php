{!! $bodyText !!}
@if ($actionUrl !== '')

{!! $actionText !!}: {!! $actionUrl !!}
@endif

--
{!! __('platform_emails.sent_by', ['platform' => $platformName]) !!}
