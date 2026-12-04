@extends('emails.layouts.sacred-mail')

@section('content')
    <div class="greeting">Har Har Gange, {{ $order->customer_name }}! 🙏</div>

    <p style="font-size: 14px; color: #475569;">
        We are writing to share a live update on your sacred order <strong>#{{ $order->order_number }}</strong>.
    </p>

    <div class="card" style="border-left: 4px solid {{ $accentColor }}; background: {{ $badgeBg }};">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: {{ $badgeText }}; font-weight: 700;">
            Current Order Status
        </div>
        <div style="font-size: 18px; font-weight: 800; color: #0F172A; margin-top: 4px;">
            {{ $headline }}
        </div>
        <p style="font-size: 13px; color: #334155; margin: 8px 0 0;">
            {{ $statusMessage }}
        </p>

        @if($previousStatusLabel)
            <div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid rgba(15, 23, 42, 0.08); font-size: 12px; color: #475569;">
                Transition: <strong>{{ $previousStatusLabel }}</strong> → <strong style="color: {{ $badgeText }};">{{ $newStatusLabel }}</strong>
            </div>
        @endif
    </div>

    <!-- Order Details -->
    <div class="card">
        <table style="width: 100%; font-size: 13px;">
            <tr>
                <td style="color: #64748B; padding-bottom: 6px;">Order Number:</td>
                <td style="text-align: right; font-weight: 700; color: #0F172A; font-family: monospace;">{{ $order->order_number }}</td>
            </tr>
            <tr>
                <td style="color: #64748B; padding-bottom: 6px;">Order Total:</td>
                <td style="text-align: right; font-weight: 700; color: #0F172A; font-family: monospace;">₹{{ number_format((float) $order->total_amount, 2) }}</td>
            </tr>
            @if($order->batch)
                <tr>
                    <td style="color: #64748B; padding-bottom: 6px;">Consecrated Batch:</td>
                    <td style="text-align: right; font-weight: 700; color: #B45309;">
                        {{ $order->batch->batch_number }} ({{ $order->batch->sourcing_ghat }})
                    </td>
                </tr>
            @endif
            @if($order->awb_number || $order->tracking_number)
                <tr>
                    <td style="color: #64748B; padding-bottom: 6px;">Courier Partner:</td>
                    <td style="text-align: right; font-weight: 600;">{{ $order->courier_name ?? 'NimbusPost Express' }}</td>
                </tr>
                <tr>
                    <td style="color: #64748B;">Tracking AWB:</td>
                    <td style="text-align: right; font-weight: 700; color: #0284C7; font-family: monospace;">{{ $order->awb_number ?: $order->tracking_number }}</td>
                </tr>
            @endif
        </table>
    </div>

    <div style="text-align: center; margin: 28px 0;">
        @if($order->tracking_url)
            <a href="{{ $order->tracking_url }}" class="btn" style="background-color: #0369A1;">
                Track Live Shipment ↗
            </a>
            <br>
        @endif
        <a href="{{ route('orders.show', $order->order_number) }}" class="btn">
            View Complete Order Details
        </a>
        @if($order->batch)
            <br>
            <a href="{{ $order->verification_url }}" class="btn-outline">
                Verify Batch Purity &amp; Certificate ↗
            </a>
        @endif
    </div>
@endsection
