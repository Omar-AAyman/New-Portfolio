@extends('emails.layout')

@section('title', 'New visitor')

@section('content')
    <div style="text-align: center; margin-bottom: 30px;">
        <h2 style="font-size: 20px; font-weight: 600; color: #fff; margin-bottom: 5px;">New portfolio visit</h2>
        <span
            style="background: rgba(190, 42, 45, 0.2); color: #BE2A2D; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; border: 1px solid rgba(190, 42, 45, 0.3);">{{ $visit['browser'] ?? 'Unknown' }}
            · {{ $visit['os'] ?? 'Unknown' }} · {{ $visit['device'] ?? 'Unknown' }}</span>
    </div>

    <div class="data-card">
        <div class="data-row">
            <span class="data-label">When ({{ $visit['timezone'] ?? 'Asia/Riyadh' }})</span>
            <span class="data-value">{{ $visit['visited_at'] ?? '' }}</span>
        </div>
        <div class="data-row">
            <span class="data-label">Page</span>
            <span class="data-value"><a href="{{ $visit['url'] ?? '#' }}"
                    style="color: #fff; text-decoration: none;">{{ $visit['url'] ?? '' }}</a></span>
        </div>
        <div class="data-row">
            <span class="data-label">Referrer</span>
            <span class="data-value">{{ $visit['referrer'] ?? 'Direct' }}</span>
        </div>
        <div class="data-row">
            <span class="data-label">IP address</span>
            <span class="data-value">{{ $visit['ip'] ?? 'unknown' }}</span>
        </div>
        <div class="data-row">
            <span class="data-label">Location</span>
            <span class="data-value">{{ $visit['location'] ?? 'Unknown' }}</span>
        </div>
    </div>

    @if (! empty($visit['utm']))
        <p
            style="color: #888; font-size: 13px; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 1px; font-weight: 600;">
            Campaign</p>
        <div class="data-card">
            @foreach ($visit['utm'] as $key => $value)
                <div class="data-row">
                    <span class="data-label">{{ $key }}</span>
                    <span class="data-value">{{ $value }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if (! empty($visit['user_agent']))
        <p
            style="color: #888; font-size: 13px; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 1px; font-weight: 600;">
            User agent</p>
        <div style="background: #222; padding: 20px; border-radius: 8px; color: #ddd; border-left: 3px solid #BE2A2D; word-break: break-all;">
            {{ $visit['user_agent'] }}
        </div>
    @endif
@endsection
