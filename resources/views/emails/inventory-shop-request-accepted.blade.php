@component('mail::message', ['url' => $shopUrl, 'page_title' => $pageTitle])
    <h1 style="margin: 5rem 0 1rem 0; font-size: 2rem;">{{ $subject }}</h1>

    <p style="font-weight: 300; margin-bottom: 1em;">{{ $greeting }}</p>
    <p style="font-weight: 300; margin-bottom: 1em;">
        {{ __('we have accepted your request. The following articles are reserved for you for the period :period.', ['period' => $period]) }}
    </p>

    <ul style="font-weight: 300; margin: 0 0 1.5em 1.2em; padding: 0;">
        @foreach($items as $item)
            <li>{{ $item['quantity'] }} × {{ $item['name'] }}</li>
        @endforeach
    </ul>

    @if($total)
        <p style="font-weight: 600; margin-bottom: 1em;">{{ __('Rental price: :total', ['total' => $total]) }}</p>
    @endif

    @if($note)
        <p style="font-weight: 300; margin-bottom: 1.5em; white-space: pre-line;">{{ $note }}</p>
    @endif
    @if($statusUrl ?? null)
        <p style="font-weight: 300; margin-top: 1.5em;">
            {{ __('You can see the status of your request at any time:') }}
            <a href="{{ $statusUrl }}">{{ $statusUrl }}</a>
        </p>
    @endif
@endcomponent
