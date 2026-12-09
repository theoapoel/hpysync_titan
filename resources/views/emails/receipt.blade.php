<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $transaction->invoice_no }}</title>
</head>
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $td = 'padding:4px 0;font-size:14px;color:#222;';
@endphp
<body style="margin:0;padding:0;background:#f2f4f7;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="420" cellpadding="0" cellspacing="0" style="max-width:420px;width:100%;background:#ffffff;border-radius:8px;">
    <tr><td style="padding:24px 24px 8px;text-align:center;">
        <div style="font-size:18px;font-weight:bold;">{{ $store['store_name'] }}</div>
        @if($store['store_address'])
            <div style="font-size:12px;color:#666;margin-top:4px;">{{ $store['store_address'] }}</div>
        @endif
        @if($store['store_phone'])
            <div style="font-size:12px;color:#666;">Telp: {{ $store['store_phone'] }}</div>
        @endif
    </td></tr>

    <tr><td style="padding:8px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px dashed #bbb;border-bottom:1px dashed #bbb;">
            <tr><td style="{{ $td }}color:#666;">No. Struk</td><td align="right" style="{{ $td }}font-weight:bold;">{{ $transaction->invoice_no }}</td></tr>
            <tr><td style="{{ $td }}color:#666;">Tanggal</td><td align="right" style="{{ $td }}">{{ local_dt($transaction->created_at) }}</td></tr>
            <tr><td style="{{ $td }}color:#666;">Kasir</td><td align="right" style="{{ $td }}">{{ $transaction->user?->name }}</td></tr>
            @if($transaction->customer)
            <tr><td style="{{ $td }}color:#666;">Customer</td><td align="right" style="{{ $td }}">{{ $transaction->customer->name }}</td></tr>
            @endif
        </table>
    </td></tr>

    <tr><td style="padding:4px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @foreach($transaction->items as $item)
            <tr><td colspan="2" style="padding:6px 0 0;font-size:14px;">{{ $item->product_name }}</td></tr>
            <tr>
                <td style="padding:0 0 6px;font-size:13px;color:#666;">{{ $item->quantity }} x {{ number_format($item->price, 0, ',', '.') }}</td>
                <td align="right" style="padding:0 0 6px;font-size:14px;">{{ $rp($item->subtotal) }}</td>
            </tr>
            @endforeach
        </table>
    </td></tr>

    <tr><td style="padding:4px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px dashed #bbb;">
            <tr><td style="{{ $td }}">Total Qty</td><td align="right" style="{{ $td }}">{{ $transaction->items->sum('quantity') }}</td></tr>
            <tr><td style="{{ $td }}">Subtotal</td><td align="right" style="{{ $td }}">{{ $rp($transaction->subtotal) }}</td></tr>
            @if($transaction->discount_amount > 0)
            <tr><td style="{{ $td }}">Diskon</td><td align="right" style="{{ $td }}">- {{ $rp($transaction->discount_amount) }}</td></tr>
            @endif
            @if($transaction->coupon_code && $transaction->coupon_discount > 0)
            <tr><td style="{{ $td }}">Kupon ({{ $transaction->coupon_code }})</td><td align="right" style="{{ $td }}">- {{ $rp($transaction->coupon_discount) }}</td></tr>
            @endif
            @if($transaction->tax_amount > 0)
            <tr><td style="{{ $td }}">Pajak</td><td align="right" style="{{ $td }}">{{ $rp($transaction->tax_amount) }}</td></tr>
            @endif
            @if($transaction->shipping_charge > 0)
            <tr><td style="{{ $td }}">Ongkir</td><td align="right" style="{{ $td }}">{{ $rp($transaction->shipping_charge) }}</td></tr>
            @endif
            <tr>
                <td style="padding:8px 0;font-size:17px;font-weight:bold;border-top:1px dashed #bbb;">TOTAL</td>
                <td align="right" style="padding:8px 0;font-size:17px;font-weight:bold;border-top:1px dashed #bbb;">{{ $rp($transaction->total) }}</td>
            </tr>
            <tr><td style="{{ $td }}">Bayar ({{ strtoupper($transaction->payment_method) }})</td><td align="right" style="{{ $td }}">{{ $rp($transaction->paid_amount) }}</td></tr>
            @if($transaction->change_amount > 0)
            <tr><td style="{{ $td }}">Kembalian</td><td align="right" style="{{ $td }}">{{ $rp($transaction->change_amount) }}</td></tr>
            @endif
        </table>
    </td></tr>

    <tr><td style="padding:16px 24px 24px;text-align:center;">
        @if($transaction->status !== 'completed')
            <div style="font-size:13px;color:#c5221f;font-weight:bold;margin-bottom:8px;">Transaksi ini sudah dibatalkan.</div>
        @endif
        @if($store['receipt_footer'])
            <div style="font-size:13px;color:#444;">{{ $store['receipt_footer'] }}</div>
        @endif
        <div style="font-size:11px;color:#999;margin-top:10px;">Email ini dikirim otomatis dari kasir {{ $store['store_name'] }}.</div>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
