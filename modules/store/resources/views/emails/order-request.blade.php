@php
    $isEn = (bool) ($data['is_english'] ?? false);
    $order = $data['order'];
    $items = $data['items'];
    $t = static fn (string $ar, string $en): string => $isEn ? $en : $ar;
@endphp
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'ar' }}" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $data['subject'] }}</title>
</head>
<body style="margin:0;padding:20px;background:#f5f5f5;font-family:Arial,Tahoma,sans-serif;color:#222;line-height:1.6">
    <div style="max-width:720px;margin:0 auto;background:#fff;border:1px solid #e5e5e5;border-radius:10px;overflow:hidden">
        <div style="background:#8f0f1a;color:#fff;padding:18px 22px">
            <h1 style="margin:0;font-size:20px">{{ $t('طلب تسعير رسمي', 'Official Price Quote Request') }}</h1>
            <p style="margin:6px 0 0;font-size:14px">{{ $t('طلب جديد من المتجر', 'New request from the store') }}</p>
        </div>
        <div style="padding:20px 22px">
            <table style="width:100%;border-collapse:collapse;margin-bottom:18px">
                <tr><td style="padding:6px 0;width:160px;color:#666">{{ $t('رقم الطلب', 'Order number') }}</td><td style="padding:6px 0"><strong>{{ $order['number'] }}</strong></td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('تاريخ الطلب', 'Order date') }}</td><td style="padding:6px 0">{{ $order['placed_at'] }}</td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('اسم العميل', 'Customer name') }}</td><td style="padding:6px 0">{{ $order['customer_name'] }}</td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('البريد الإلكتروني', 'Customer email') }}</td><td style="padding:6px 0"><a href="mailto:{{ $order['customer_email'] }}">{{ $order['customer_email'] }}</a></td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('رقم الهاتف', 'Phone number') }}</td><td style="padding:6px 0"><a href="tel:{{ $order['customer_phone'] }}">{{ $order['customer_phone'] }}</a></td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('الدولة', 'Country') }}</td><td style="padding:6px 0">{{ $order['country'] }}</td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('المحافظة', 'Governorate') }}</td><td style="padding:6px 0">{{ $order['governorate'] }}</td></tr>
                <tr><td style="padding:6px 0;color:#666">{{ $t('المدينة', 'City') }}</td><td style="padding:6px 0">{{ $order['city'] }}</td></tr>
                @if($order['area'] !== '')<tr><td style="padding:6px 0;color:#666">{{ $t('المنطقة', 'Area') }}</td><td style="padding:6px 0">{{ $order['area'] }}</td></tr>@endif
                <tr><td style="padding:6px 0;color:#666">{{ $t('العنوان', 'Address') }}</td><td style="padding:6px 0">{{ $order['address_line_1'] }}@if($order['address_line_2'] !== '')، {{ $order['address_line_2'] }}@endif</td></tr>
                @if($order['postal_code'] !== '')<tr><td style="padding:6px 0;color:#666">{{ $t('الرمز البريدي', 'Postal code') }}</td><td style="padding:6px 0">{{ $order['postal_code'] }}</td></tr>@endif
                @if($order['customer_notes'] !== '')<tr><td style="padding:6px 0;color:#666">{{ $t('ملاحظات العميل', 'Customer notes') }}</td><td style="padding:6px 0">{{ $order['customer_notes'] }}</td></tr>@endif
            </table>

            <h2 style="margin:0 0 10px;font-size:17px;color:#8f0f1a">{{ $t('المنتجات المطلوب تسعيرها', 'Requested products') }}</h2>
            <table style="width:100%;border-collapse:collapse;border:1px solid #e5e5e5">
                <thead>
                    <tr style="background:#f5f5f5">
                        <th style="padding:8px;border:1px solid #e5e5e5;text-align:{{ $isEn ? 'left' : 'right' }}">{{ $t('الصورة', 'Image') }}</th>
                        <th style="padding:8px;border:1px solid #e5e5e5;text-align:{{ $isEn ? 'left' : 'right' }}">{{ $t('المنتج', 'Product') }}</th>
                        <th style="padding:8px;border:1px solid #e5e5e5">{{ $t('الكمية', 'Qty') }}</th>
                        <th style="padding:8px;border:1px solid #e5e5e5;text-align:{{ $isEn ? 'left' : 'right' }}">{{ $t('السعر', 'Price') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $item)
                        <tr>
                            <td style="padding:8px;border:1px solid #e5e5e5;width:84px">
                                @if($item['image'])
                                    <img src="{{ $item['image'] }}" alt="{{ $item['name'] }}" style="display:block;width:68px;height:68px;object-fit:contain;border:1px solid #eee;background:#fff">
                                @endif
                            </td>
                            <td style="padding:8px;border:1px solid #e5e5e5">
                                @if($item['product_url'])
                                    <a href="{{ $item['product_url'] }}" style="color:#8f0f1a;font-weight:bold;text-decoration:none">{{ $item['name'] }}</a>
                                @else
                                    <strong>{{ $item['name'] }}</strong>
                                @endif
                                @if($item['variant'])<div style="color:#666;font-size:12px">{{ $item['variant'] }}</div>@endif
                                @if($item['sku'])<div style="color:#666;font-size:12px">SKU: {{ $item['sku'] }}</div>@endif
                            </td>
                            <td style="padding:8px;border:1px solid #e5e5e5;text-align:center">{{ $item['quantity'] }}</td>
                            <td style="padding:8px;border:1px solid #e5e5e5">{{ $item['line_total'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p style="margin:14px 0 0;color:#666;font-size:13px">
                {{ $t('هذا الطلب مرسل كطلب تسعير رسمي، وسيتم التواصل مع العميل لتأكيد الأسعار والتفاصيل.', 'This order was submitted as an official price quote request. The customer will be contacted to confirm pricing and details.') }}
            </p>
        </div>
    </div>
</body>
</html>
