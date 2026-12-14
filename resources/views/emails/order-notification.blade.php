<!doctype html>
@php($emailLocale = $emailLocale ?? app()->getLocale())
<html lang="{{ str_replace('_', '-', $emailLocale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @media only screen and (max-width: 520px) {
            .cm-wrap { padding: 12px 6px !important; }
            .cm-card { padding: 18px 14px !important; }
            .cm-title { font-size: 21px !important; }
            .cm-label { width: 38% !important; font-size: 13px !important; }
            .cm-value { font-size: 14px !important; }
            .cm-img { width: 56px !important; height: 56px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;color:#202020;font-family:Arial,sans-serif;line-height:1.5;-webkit-text-size-adjust:100%">
<div class="cm-wrap" style="max-width:680px;margin:0 auto;padding:24px 10px;box-sizing:border-box">
    <div class="cm-card" style="background:#fff;border:1px solid #e5e5e5;padding:24px 20px;box-sizing:border-box">
        @include('commero::emails.partials.brand')
        <h1 class="cm-title" style="margin:0 0 12px;font-size:24px;line-height:1.25">{{ $title }}</h1>
        <p style="margin:0 0 24px">{{ $intro }}</p>

        <table role="presentation" width="100%" style="width:100%;table-layout:fixed;border-collapse:collapse;margin:0 0 24px">
            <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.order_number', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;font-weight:700">{{ $order->number }}</td></tr>
            <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.customer_name', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere">{{ $order->customer_name }}</td></tr>
            @if(filled($order->customer_email))
                <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.customer_email', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere">{{ $order->customer_email }}</td></tr>
            @endif
            @if(isset($previousStatusLabel))
                <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.previous_status', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere">{{ $previousStatusLabel }}</td></tr>
            @endif
            <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.status', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;font-weight:700">{{ $statusLabel }}</td></tr>
            @if(filled($order->payment_method_name))
                <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.payment_method', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere">{{ $order->payment_method_name }}</td></tr>
            @endif
            @if(filled($order->shipping_method_name))
                <tr><td class="cm-label" style="width:42%;padding:7px 8px 7px 0;color:#666;vertical-align:top">{{ __('commero::app.order_notifications.shipping_method', [], $emailLocale) }}</td><td class="cm-value" style="padding:7px 0;text-align:right;vertical-align:top;word-break:break-word;overflow-wrap:anywhere">{{ $order->shipping_method_name }}</td></tr>
            @endif
        </table>

        <h2 style="font-size:18px;margin:0 0 10px">{{ __('commero::app.order_notifications.items', [], $emailLocale) }}</h2>
        <table role="presentation" width="100%" style="width:100%;table-layout:fixed;border-collapse:collapse;border-top:1px solid #ddd">
            <colgroup><col><col style="width:44px"><col style="width:92px"></colgroup>
            <thead><tr>
                <th style="padding:10px 4px;text-align:left;border-bottom:1px solid #ddd">{{ __('commero::app.order_notifications.product', [], $emailLocale) }}</th>
                <th style="padding:10px 4px;text-align:right;border-bottom:1px solid #ddd">{{ __('commero::app.order_notifications.quantity_short', [], $emailLocale) }}</th>
                <th style="padding:10px 4px;text-align:right;border-bottom:1px solid #ddd;white-space:nowrap">{{ __('commero::app.order_notifications.total_amount', [], $emailLocale) }}</th>
            </tr></thead>
            <tbody>
            <?php foreach ($order->items as $item): ?>
                <?php
                    $productLocale = $order->locale ?: $emailLocale;
                    $productSlug = $item->product?->localizedSlug($productLocale, $item->product_sku ?: (string) $item->product_id);
                    $productUrl = null;

                    if ($item->product && filled($productSlug)) {
                        $productUrl = \Commero\Support\Locales::isDefault($productLocale)
                            ? route('product.show', ['slug' => $productSlug])
                            : route('localized.product.show', ['locale' => $productLocale, 'slug' => $productSlug]);
                    }
                ?>
                <tr>
                    <td style="padding:10px 4px;border-bottom:1px solid #eee;word-break:break-word;overflow-wrap:anywhere">
                        @if(filled($item->product?->primaryImage?->path))
                            <img class="cm-img" src="{{ url(Storage::disk('public')->url($item->product->primaryImage->path)) }}" alt="{{ $item->product_name }}" width="72" height="72" style="display:block;width:72px;height:72px;object-fit:contain;margin:0 0 8px;border:1px solid #eee">
                        @endif
                        @if(filled($productUrl))
                            <strong><a href="{{ $productUrl }}" target="_blank" rel="noopener noreferrer" style="color:#202020">{{ $item->product_name }}</a></strong>
                        @else
                            <strong>{{ $item->product_name }}</strong>
                        @endif
                        @if(filled($item->variant_name))<br><span style="color:#666;font-size:13px">{{ $item->variant_name }}</span>@endif
                        @if(filled($item->product_sku))<br><span style="color:#888;font-size:12px">SKU: {{ $item->product_sku }}</span>@endif
                    </td>
                    <td style="padding:10px 4px;text-align:right;border-bottom:1px solid #eee">{{ $item->quantity }}</td>
                    <td style="padding:10px 4px;text-align:right;border-bottom:1px solid #eee;white-space:nowrap">{{ number_format((float) $item->unit_price * (int) $item->quantity, 2, '.', "\u{00A0}") }}</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr>
                <td colspan="2" style="padding:14px 4px;text-align:right;font-weight:700">{{ __('commero::app.order_notifications.total_amount', [], $emailLocale) }}</td>
                <td style="padding:14px 4px;text-align:right;font-weight:700;white-space:nowrap">{{ number_format((float) $order->total_amount, 2, '.', "\u{00A0}") }}</td>
            </tr></tfoot>
        </table>

        @if(filled($order->comment))<p style="margin:24px 0 0"><strong>{{ __('commero::app.order_notifications.comment', [], $emailLocale) }}:</strong><br>{{ $order->comment }}</p>@endif
        @if(filled($adminUrl))
            <p style="margin:28px 0 0"><a href="{{ $adminUrl }}" style="display:inline-block;background:#202020;color:#fff;text-decoration:none;padding:11px 16px">{{ __('commero::app.order_notifications.open_order', [], $emailLocale) }}</a></p>
        @endif
    </div>
    @include('commero::emails.partials.footer')
</div>
</body>
</html>
