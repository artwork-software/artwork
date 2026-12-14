@component('mail::message', ['url' => $shopUrl, 'page_title' => $pageTitle])
    <h1 style="margin: 5rem 0 1rem 0; font-size: 2rem;">{{ $subject }}</h1>

    <p style="font-weight: 300; margin-bottom: 1em;">
        {{ $greeting }}
    </p>
    <p style="font-weight: 300; margin-bottom: 1em;">
        {{ __('we have received your request for the period :period. It does not reserve anything yet. We will check it and get back to you.', ['period' => $period]) }}
    </p>

    <p style="font-weight: 600; margin-bottom: 0.25em;">{{ __('Requested articles') }}</p>
    <ul style="font-weight: 300; margin: 0 0 1.5em 1.2em; padding: 0;">
        @foreach($items as $item)
            <li>{{ $item['quantity'] }} × {{ $item['name'] }}</li>
        @endforeach
    </ul>

    @if($note)
        <p style="font-weight: 300; margin-bottom: 1.5em; white-space: pre-line;">{{ $note }}</p>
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
