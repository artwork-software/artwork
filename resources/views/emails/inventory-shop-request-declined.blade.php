@component('mail::message', ['url' => $shopUrl, 'page_title' => $pageTitle])
    <h1 style="margin: 5rem 0 1rem 0; font-size: 2rem;">{{ $subject }}</h1>

    <p style="font-weight: 300; margin-bottom: 1em;">
        {{ $greeting }}
    </p>
    <p style="font-weight: 300; margin-bottom: 1em;">
        {{ __('unfortunately we cannot accept your request for the period :period.', ['period' => $period]) }}
    </p>

    @if($reason)
        <p style="font-weight: 300; margin-bottom: 1em; white-space: pre-line;">{{ $reason }}</p>
    @endif

    @component('mail::button', ['url' => $shopUrl])
        {{ __('Open the shop') }}
    @endcomponent
    @if($statusUrl ?? null)
        <p style="font-weight: 300; margin-top: 1.5em;">
            {{ __('You can see the status of your request at any time:') }}
            <a href="{{ $statusUrl }}">{{ $statusUrl }}</a>
        </p>
    @endif
@endcomponent
