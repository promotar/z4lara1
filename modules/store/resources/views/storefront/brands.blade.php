@php
    $isEn = str_starts_with(strtolower(app()->getLocale()), 'en');
    $title = $isEn ? 'Our Partners in Success' : 'شركاؤنا في النجاح';
    $subtitle = $isEn
        ? 'Browse the brands available in our store and explore products by brand.'
        : 'تعرّف على البراندات المتوفرة في متجرنا وتصفّح منتجات كل براند.';
@endphp
<x-frontend-layout>
    <div class="z4sf z4sf-catalog-page z4sf-brands-page" data-z4-store dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
        @include('store::storefront.partials.nav')

        <style>
            .z4sf-brands-page{background:#faf7f5;color:#201719;padding-bottom:72px}
            .z4sf-brands-hero{position:relative;overflow:hidden;margin-bottom:38px;padding:72px 0 64px;background:radial-gradient(720px 360px at 88% 10%,rgba(209,24,48,.38),transparent 64%),linear-gradient(145deg,#1a0c10,#2d1118 55%,#56101c);color:#fff}
            .z4sf-brands-hero::after{content:"";position:absolute;inset-inline-end:-80px;bottom:-120px;width:340px;height:340px;border-radius:50%;border:1px solid rgba(255,255,255,.1)}
            .z4sf-brands-hero__inner{position:relative;z-index:1;max-width:860px}
            .z4sf-brands-crumbs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 18px;font-size:13px;color:rgba(255,255,255,.7)}
            .z4sf-brands-crumbs a{color:#ffd4c7;text-decoration:none}
            .z4sf-brands-kicker{display:inline-flex;align-items:center;gap:8px;margin-bottom:10px;color:#ff97a5;font-size:12px;font-weight:800;letter-spacing:.08em}
            .z4sf-brands-hero h1{margin:0 0 14px;color:#fff;font-size:clamp(2rem,4vw,3.4rem);font-weight:900;line-height:1.32}
            .z4sf-brands-hero p{max-width:72ch;margin:0;color:rgba(255,255,255,.84);font-size:16.5px;line-height:1.95}
            .z4sf-brands-count{display:inline-flex;align-items:center;gap:8px;margin-top:20px;padding:8px 14px;border:1px solid rgba(255,255,255,.18);border-radius:999px;background:rgba(255,255,255,.08);font-size:13px;font-weight:700}
            .z4sf-brands-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:18px}
            .z4sf-brand-card{display:flex;flex-direction:column;min-height:190px;overflow:hidden;border:1px solid #ecdfe1;border-radius:20px;background:#fff;text-decoration:none;box-shadow:0 18px 38px -32px rgba(48,10,20,.35);transition:transform .25s ease,box-shadow .25s ease,border-color .25s ease}
            .z4sf-brand-card:hover{transform:translateY(-5px);border-color:rgba(209,24,48,.35);box-shadow:0 26px 46px -28px rgba(48,10,20,.5)}
            .z4sf-brand-card__logo{display:flex;align-items:center;justify-content:center;height:120px;padding:14px 18px;background:linear-gradient(180deg,#fff,#fdf9f8);border-bottom:1px solid #f4e9e9}
            .z4sf-brand-card__logo img{display:block;max-width:100%;max-height:88px;width:auto;height:auto;object-fit:contain}
            .z4sf-brand-card__fallback{display:flex;align-items:center;justify-content:center;width:74px;height:74px;border-radius:18px;background:#fdecef;color:#c91837;font-size:22px;font-weight:900;letter-spacing:.04em}
            .z4sf-brand-card__body{display:flex;flex:1;flex-direction:column;justify-content:space-between;gap:7px;padding:14px 16px 16px}
            .z4sf-brand-card__body h2{margin:0;color:#24191b;font-size:15.5px;font-weight:800;line-height:1.5;text-align:center;direction:ltr}
            .z4sf-brand-card__body span{display:block;color:#8a6f74;font-size:12px;font-weight:700;text-align:center}
            .z4sf-brands-note{margin:26px 0 0;color:#7c6469;font-size:13.5px;line-height:1.9;text-align:center}
            @media (max-width:640px){.z4sf-brands-page{padding-bottom:42px}.z4sf-brands-hero{padding:50px 0 44px}.z4sf-brands-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.z4sf-brand-card{min-height:168px;border-radius:16px}.z4sf-brand-card__logo{height:104px;padding:12px}.z4sf-brand-card__body{padding:11px 10px 13px}.z4sf-brand-card__body h2{font-size:13.5px}}
        </style>

        <header class="z4sf-brands-hero">
            <div class="z4sf-container z4sf-brands-hero__inner">
                <nav class="z4sf-brands-crumbs" aria-label="{{ $isEn ? 'Breadcrumb' : 'مسار التنقل' }}">
                    <a href="{{ route('front.home') }}">{{ $isEn ? 'Home' : 'الرئيسية' }}</a>
                    <span>/</span>
                    <a href="{{ route('store.index') }}">{{ $isEn ? 'Store' : 'المتجر' }}</a>
                    <span>/</span>
                    <span>{{ $isEn ? 'Brands' : 'البراندات' }}</span>
                </nav>
                <span class="z4sf-brands-kicker">{{ $isEn ? 'Online Store' : 'المتجر الإلكتروني' }}</span>
                <h1>{{ $title }}</h1>
                <p>{{ $subtitle }}</p>
                <div class="z4sf-brands-count">{{ $brands->count() }} {{ $isEn ? 'brands available' : 'براند متوفر' }}</div>
            </div>
        </header>

        <div class="z4sf-container">
            <div class="z4sf-brands-grid">
                @foreach ($brands as $brand)
                    @php
                        $bname = (string) $brand['name'];
                        $initials = mb_strtoupper(mb_substr(str_replace(['&', '+', '-', "'"], ' ', $bname), 0, 1));
                        $words = preg_split('/\s+/', trim(str_replace(['&', '+', '-', "'"], ' ', $bname))) ?: [];
                        $initials = mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
                    @endphp
                    <a class="z4sf-brand-card" href="{{ url('/brand/'.rawurlencode((string) $brand['slug']).'/') }}">
                        <div class="z4sf-brand-card__logo">
                            @if (! empty($brand['logo_url']))
                                <img src="{{ $brand['logo_url'] }}" alt="{{ $bname }}" loading="lazy" decoding="async" width="180" height="90">
                            @else
                                <span class="z4sf-brand-card__fallback" aria-hidden="true">{{ $initials ?: 'B' }}</span>
                            @endif
                        </div>
                        <div class="z4sf-brand-card__body">
                            <h2>{{ $bname }}</h2>
                            <span>{{ (int) $brand['products_count'] }} {{ $isEn ? 'products' : 'منتج' }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
            <p class="z4sf-brands-note">{{ $isEn ? 'Select any brand to view its products and request a quote.' : 'اختر أي براند لاستعراض منتجاته وطلب عرض سعر.' }}</p>
        </div>
    </div>
</x-frontend-layout>
