@extends('frontend.layouts.app')

@section('title', 'Checkout - OpenSesame BD')
@section('meta_description', 'Complete your order at OpenSesame BD. Secure checkout with cash on delivery across Bangladesh.')
@section('og_title', 'Checkout - OpenSesame BD')
@section('og_description', 'Complete your order at OpenSesame BD. Secure checkout with cash on delivery across Bangladesh.')
@section('robots', 'noindex, nofollow')

@section('content')

<!-- Breadcrumb -->
<div class="shop-breadcrumb">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('shop.home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('shop.cart') }}">Cart</a></li>
                <li class="breadcrumb-item active">Checkout</li>
            </ol>
        </nav>
    </div>
</div>

<section class="checkout-section">
    <div class="container">
        <h1 class="visually-hidden">Checkout</h1>
        @php
            $cart = session('cart', []);
            $cartCount = count($cart);

            // Charges are admin-configurable, so resolve them instead of hardcoding.
            $deliveryCosts = \App\Models\Order::deliveryCostList();
            $dcInside      = $deliveryCosts[\App\Models\Order::DELIVERY_INSIDE_DHAKA] ?? 0;
            $dcOutside     = $deliveryCosts[\App\Models\Order::DELIVERY_OUTSIDE_DHAKA] ?? 0;

            // location param (set by cart page) takes priority
            if (request()->has('location') && (int) request('location') === 2) {
                $deliveryInitLocation = 2;
            } elseif (request()->has('delivery') && (float) request('delivery') === (float) $dcOutside) {
                $deliveryInitLocation = 2;
            } else {
                $deliveryInitLocation = 1;
            }

            $delivery = $deliveryInitLocation === 2 ? $dcOutside : $dcInside;
            $subtotal = collect($cart)->sum(fn($i) => ($i['sale_price'] ?? $i['price']) * $i['quantity']);
            $total = $subtotal + $delivery;
        @endphp

        @if(count($cart) === 0)
            <div class="text-center py-5">
                <h2 class="h5 text-muted">Your cart is empty.</h2>
                <a href="{{ route('shop.products') }}" class="btn-buy-now d-inline-block mt-3">Browse Products</a>
            </div>
        @else
        <form action="{{ route('shop.order.place') }}" method="POST" id="checkoutForm">
            @csrf
            <input type="hidden" name="add_payment_event_id" value="{{ $addPaymentEventId ?? '' }}">
            <input type="hidden" name="delivery_charge" value="{{ $delivery }}" id="hiddenDelivery">
            <input type="hidden" name="product_price" value="{{ $subtotal }}">
            <input type="hidden" name="order_total" value="{{ $total }}" id="hiddenTotal">
            <input type="hidden" name="delivery_location" value="{{ $deliveryInitLocation }}" id="hiddenDeliveryLocation">

            <div class="row g-4">
                <!-- Left: Customer Info + Delivery -->
                <div class="col-lg-7">
                    <!-- Customer Info -->
                    <div class="checkout-card">
                        <h2 class="checkout-card-title"><i class="fas fa-user"></i>Your Information</h2>

                        @auth
                        @php
                            $savedAddresses = auth()->user()->addresses()->get();
                        @endphp
                        @if($savedAddresses->isNotEmpty())
                        <div class="mb-3 p-3 rounded" style="background:rgba(0,125,80,.05); border:1.5px solid rgba(0,125,80,.2);">
                            <label class="form-label" style="font-size:13px; font-weight:600; color:var(--primary);">
                                <i class="fas fa-address-book me-1"></i> Use Saved Address
                            </label>
                            <select id="savedAddressSelect" class="form-select" style="font-size:13px;"
                                    onchange="fillFromSavedAddress(this)">
                                <option value="">— Select a saved address —</option>
                                @foreach($savedAddresses as $sa)
                                <option value="{{ $sa->id }}"
                                        data-name="{{ $sa->recipient_name }}"
                                        data-phone="{{ $sa->phone }}"
                                        data-address="{{ $sa->address }}"
                                        {{ $sa->is_default ? 'selected' : '' }}>
                                    {{ $sa->label }}: {{ $sa->recipient_name }}, {{ Str::limit($sa->address, 40) }}
                                    {{ $sa->is_default ? '(Default)' : '' }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        @endauth

                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="customer_name" id="co_name" class="form-control" placeholder="Enter your full name"
                                       value="{{ old('customer_name', $defaultAddress?->recipient_name ?? $authUser?->name) }}" required>
                                @error('customer_name') <div class="text-danger" style="font-size:12px;">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Mobile Number <span class="text-danger">*</span></label>
                                <input type="tel" name="customer_phone" id="co_phone" class="form-control" placeholder="01XXXXXXXXX"
                                       value="{{ old('customer_phone', $defaultAddress?->phone ?? $authUser?->phone) }}"
                                       pattern="[0-9]{11}" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" required>
                                @error('customer_phone') <div class="text-danger" style="font-size:12px;">{{ $message }}</div> @enderror
                                <small style="font-size:11px; color:var(--text-muted);">Please use English numbers only (e.g. 01712345678)</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email (Optional)</label>
                                <input type="email" name="customer_email" class="form-control" placeholder="your@email.com"
                                       value="{{ old('customer_email', $authUser?->email) }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Full Address <span class="text-danger">*</span></label>
                                <textarea name="customer_address" id="co_address" class="form-control" rows="3"
                                          placeholder="House no, road, area, district..." required>{{ old('customer_address', $defaultAddress?->address) }}</textarea>
                                @error('customer_address') <div class="text-danger" style="font-size:12px;">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label">Special Instructions (Optional)</label>
                                <textarea name="note" class="form-control" rows="2" placeholder="Any special instructions for your order...">{{ old('note') }}</textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Delivery Method -->
                    <div class="checkout-card">
                        <h2 class="checkout-card-title"><i class="fas fa-truck"></i>Delivery Method</h2>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="delivery-option-card w-100 {{ $deliveryInitLocation == 1 ? 'active' : '' }}" id="co-inside">
                                    <input type="radio" name="_delivery_select" value="{{ $dcInside }}" {{ $deliveryInitLocation == 1 ? 'checked' : '' }} onchange="setDelivery({{ $dcInside }}, 1)">
                                    <div>
                                        <i class="fas fa-location-dot delivery-option-icon"></i>
                                        <div style="font-weight:700; font-size:12.5px;">Inside Dhaka</div>
                                        <div style="font-size:11px; color:var(--text-muted);">1–2 days</div>
                                        <div style="font-size:13px; font-weight:700; color:var(--primary-dark);">৳{{ number_format($dcInside, 0) }}</div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-6">
                                <label class="delivery-option-card w-100 {{ $deliveryInitLocation == 2 ? 'active' : '' }}" id="co-outside">
                                    <input type="radio" name="_delivery_select" value="{{ $dcOutside }}" {{ $deliveryInitLocation == 2 ? 'checked' : '' }} onchange="setDelivery({{ $dcOutside }}, 2)">
                                    <div>
                                        <i class="fas fa-truck-fast delivery-option-icon"></i>
                                        <div style="font-weight:700; font-size:12.5px;">Outside Dhaka</div>
                                        <div style="font-size:11px; color:var(--text-muted);">2–5 days</div>
                                        <div style="font-size:13px; font-weight:700; color:var(--primary-dark);">৳{{ number_format($dcOutside, 0) }}</div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Method -->
                    <div class="checkout-card">
                        <h2 class="checkout-card-title"><i class="fas fa-credit-card"></i>Payment Method</h2>
                        <div class="payment-method-list">
                            <label class="payment-method-card active">
                                <input type="radio" name="payment_method" value="cod" checked>
                                <div class="payment-method-icon"><i class="fas fa-money-bill-wave"></i></div>
                                <div class="payment-method-text">
                                    <div class="payment-method-title">Cash on Delivery</div>
                                    <div class="payment-method-sub">Pay in cash when your order arrives</div>
                                </div>
                                <i class="fas fa-check-circle payment-method-check"></i>
                            </label>
                            @if($sslEnabled ?? false)
                            <label class="payment-method-card">
                                <input type="radio" name="payment_method" value="sslcommerz">
                                <div class="payment-method-icon"><i class="fas fa-credit-card"></i></div>
                                <div class="payment-method-text">
                                    <div class="payment-method-title">SSLCommerz</div>
                                    <div class="payment-method-sub">Card, bKash, Nagad, bank &amp; more</div>
                                </div>
                                <i class="fas fa-check-circle payment-method-check"></i>
                            </label>
                            @endif
                            @if($nagadEnabled ?? false)
                            <label class="payment-method-card">
                                <input type="radio" name="payment_method" value="nagad">
                                <div class="payment-method-logo"><img src="{{ asset('images/nagad.svg') }}" alt="Nagad" loading="eager" decoding="async"></div>
                                <div class="payment-method-text">
                                    <div class="payment-method-title">Nagad</div>
                                    <div class="payment-method-sub">Pay securely with your Nagad account</div>
                                </div>
                                <i class="fas fa-check-circle payment-method-check"></i>
                            </label>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Right: Order Summary -->
                <div class="col-lg-5">
                    <div class="cart-summary-card" style="position:sticky; top:90px;">
                        <h2 class="cart-summary-title">Order Summary</h2>

                        <div class="order-summary-items">
                            @foreach($cart as $productId => $item)
                            @php $itemPrice = $item['sale_price'] ?? $item['price']; @endphp
                            <div class="order-item-row">
                                @if($item['image'])
                                    <img src="{{ $item['image'] }}" alt="{{ $item['image_alt'] ?? $item['name'] }}" class="order-item-img" loading="lazy" decoding="async">
                                @else
                                    <div class="order-item-img d-flex align-items-center justify-content-center" style="background:#f5f5f5;">
                                        <i class="fas fa-image text-muted"></i>
                                    </div>
                                @endif
                                <div class="order-item-name">
                                    {{ Str::limit($item['name'], 35) }}
                                    @if(!empty($item['variation_label']))
                                        <div style="font-size:11px; color:var(--text-muted);">{{ $item['variation_label'] }}</div>
                                    @endif
                                    <div style="font-size:12px; color:var(--text-muted);">× {{ $item['quantity'] }}</div>
                                </div>
                                <div class="order-item-price">৳{{ number_format($itemPrice * $item['quantity'], 0) }}</div>
                            </div>
                            @endforeach
                        </div>

                        <hr class="cart-summary-divider">
                        <div class="cart-summary-row">
                            <span>Products Total:</span>
                            <span class="fw-bold">৳{{ number_format($subtotal, 0) }}</span>
                        </div>
                        <div class="cart-summary-row">
                            <span>Delivery Charge:</span>
                            <span id="coSummaryDelivery">৳{{ number_format($delivery, 0) }}</span>
                        </div>

                        {{-- Coupon --}}
                        <input type="hidden" name="coupon_code" id="couponCodeHidden" value="">
                        <div class="mt-3">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Coupon Code</label>
                            <div class="d-flex gap-2">
                                <input type="text" id="couponInput" class="form-control form-control-sm text-uppercase"
                                       placeholder="Enter code" autocomplete="off">
                                <button type="button" class="btn btn-sm btn-outline-primary text-nowrap"
                                        id="couponApplyBtn" onclick="applyCoupon()">Apply</button>
                            </div>
                            <div id="couponMessage" class="mt-1" style="font-size:12px;"></div>
                        </div>

                        <div class="cart-summary-row d-none" id="coDiscountRow">
                            <span>Discount <span id="couponAppliedCode" class="text-muted"></span>:</span>
                            <span class="text-success" id="coSummaryDiscount">৳0</span>
                        </div>
                        <hr class="cart-summary-divider">
                        <div class="cart-summary-row">
                            <span class="fw-bold fs-6">Grand Total:</span>
                            <span class="cart-summary-total" id="coSummaryTotal">৳{{ number_format($total, 0) }}</span>
                        </div>

                        <button type="submit" class="btn-place-order mt-3">
                            <i class="fas fa-check-circle me-2"></i>Confirm Order
                        </button>
                        <p class="text-center text-muted mt-2" style="font-size:12px;">
                            <i class="fas fa-lock me-1"></i>Your information is fully secure
                        </p>
                    </div>
                </div>
            </div>
        </form>
        @endif
    </div>
</section>
@endsection

@section('extra_js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var cards = document.querySelectorAll('.payment-method-card');
    var submitBtn = document.querySelector('.btn-place-order');

    function syncPaymentCards() {
        cards.forEach(function (card) {
            var radio = card.querySelector('input[name="payment_method"]');
            card.classList.toggle('active', !!(radio && radio.checked));
        });

        var selected = document.querySelector('input[name="payment_method"]:checked');

        if (submitBtn) {
            submitBtn.innerHTML = selected && selected.value !== 'cod'
                ? '<i class="fas fa-lock me-2"></i>Pay Now'
                : '<i class="fas fa-check-circle me-2"></i>Confirm Order';
        }
    }

    cards.forEach(function (card) {
        var radio = card.querySelector('input[name="payment_method"]');
        if (radio) {
            radio.addEventListener('change', syncPaymentCards);
        }
    });

    syncPaymentCards();

    var form = document.getElementById('checkoutForm');
    if (form) {
        form.addEventListener('submit', function () {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.7';
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Please wait...';
            }
        });
    }
});
</script>
<script>
var baseSubtotal   = {{ $subtotal ?? 0 }};
var couponDiscount = 0;
var couponCode     = '';

function computeTotal(delivery) {
    return Math.max(0, baseSubtotal + delivery - couponDiscount);
}

function currentDelivery() {
    var el = document.getElementById('hiddenDelivery');
    return el ? (parseFloat(el.value) || 0) : 0;
}

function refreshSummary() {
    var total = computeTotal(currentDelivery());
    var st = document.getElementById('coSummaryTotal');
    var ht = document.getElementById('hiddenTotal');
    if (st) st.textContent = '৳' + total.toLocaleString();
    if (ht) ht.value = total;
}

function applyCoupon() {
    var input  = document.getElementById('couponInput');
    var msg    = document.getElementById('couponMessage');
    var hidden = document.getElementById('couponCodeHidden');
    var row    = document.getElementById('coDiscountRow');
    var code   = input ? input.value.trim() : '';

    if (!code) {
        couponDiscount = 0;
        couponCode     = '';
        if (hidden) hidden.value = '';
        if (row) row.classList.add('d-none');
        if (msg) { msg.textContent = 'Please enter a coupon code.'; msg.className = 'mt-1 text-danger'; }
        refreshSummary();
        return;
    }

    var phoneEl = document.getElementById('co_phone');
    var locEl   = document.getElementById('hiddenDeliveryLocation');

    var body = new URLSearchParams({
        code:              code,
        subtotal:          String(baseSubtotal),
        delivery_location: String(locEl ? locEl.value : 1),
        phone:             phoneEl ? phoneEl.value : ''
    });

    fetch('{{ route('shop.coupon.validate') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: body.toString()
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.ok) {
            couponDiscount = parseFloat(data.discount) || 0;
            couponCode     = data.code || code;

            if (hidden) hidden.value = couponCode;
            if (row) row.classList.remove('d-none');

            var dEl = document.getElementById('coSummaryDiscount');
            var cEl = document.getElementById('couponAppliedCode');
            if (dEl) dEl.textContent = '৳' + couponDiscount.toLocaleString();
            if (cEl) cEl.textContent = '(' + couponCode + ')';
            if (msg) { msg.textContent = data.message; msg.className = 'mt-1 text-success'; }
        } else {
            couponDiscount = 0;
            couponCode     = '';
            if (hidden) hidden.value = '';
            if (row) row.classList.add('d-none');
            if (msg) { msg.textContent = data.message || 'Invalid coupon code.'; msg.className = 'mt-1 text-danger'; }
        }
        refreshSummary();
    })
    .catch(function () {
        couponDiscount = 0;
        couponCode     = '';
        if (hidden) hidden.value = '';
        if (row) row.classList.add('d-none');
        if (msg) { msg.textContent = 'Could not validate the coupon. Please try again.'; msg.className = 'mt-1 text-danger'; }
        refreshSummary();
    });
}

function fillFromSavedAddress(sel) {
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    var n = document.getElementById('co_name');
    var p = document.getElementById('co_phone');
    var a = document.getElementById('co_address');
    if (n) n.value = opt.dataset.name    || '';
    if (p) p.value = opt.dataset.phone   || '';
    if (a) a.value = opt.dataset.address || '';
}

// Keep select in sync after PHP pre-fill (cosmetic)
document.addEventListener('DOMContentLoaded', function () {
    var sel = document.getElementById('savedAddressSelect');
    if (sel) sel.dispatchEvent(new Event('change'));
});

function setDelivery(charge, locationVal) {
    var hd  = document.getElementById('hiddenDelivery');
    var ht  = document.getElementById('hiddenTotal');
    var hlo = document.getElementById('hiddenDeliveryLocation');
    var sd  = document.getElementById('coSummaryDelivery');
    var st  = document.getElementById('coSummaryTotal');

    if (hd)  hd.value  = charge;
    if (ht)  ht.value  = computeTotal(charge);
    if (hlo) hlo.value = locationVal;

    // Delivery label in summary
    if (sd) sd.textContent = '৳' + charge;
    if (st) st.textContent = '৳' + computeTotal(charge).toLocaleString();

    ['co-inside','co-outside'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.classList.remove('active');
    });

    var idMap = {1:'co-inside', 2:'co-outside'};
    var activeEl = document.getElementById(idMap[locationVal]);
    if (activeEl) activeEl.classList.add('active');
}

@php
    $fbCoCart  = session('cart', []);
    $fbCoIds   = array_values(array_map(fn($i) => (string) ($i['variation_id'] ?? $i['product_id'] ?? 0), $fbCoCart));
    $fbCoValue = round((float) collect($fbCoCart)->sum(fn($i) => ($i['sale_price'] ?? $i['price']) * $i['quantity']), 2);
    $fbCoItems = (int)   array_sum(array_column($fbCoCart, 'quantity'));
    $gaCoItems = array_values(array_map(function ($item) {
        return [
            'item_id'      => (string) ($item['product_id'] ?? 0),
            'item_name'    => $item['name'] ?? '',
            'item_variant' => $item['variation_label'] ?? '',
            'price'        => (float) ($item['sale_price'] ?? $item['price'] ?? 0),
            'quantity'     => (int) ($item['quantity'] ?? 1),
        ];
    }, $fbCoCart));
@endphp
// ── Meta Pixel + GA4: InitiateCheckout ───────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    if (typeof ocTrack === 'function') {
        ocTrack('InitiateCheckout', {
            content_ids: {!! json_encode($fbCoIds) !!},
            content_type: 'product',
            num_items: {{ $fbCoItems }},
            value: {{ $fbCoValue }},
            currency: 'BDT'
        }, '{{ $icEventId ?? '' }}', {
            items: {!! json_encode($gaCoItems) !!}
        });
    }

    if (typeof ocTrackGA4 === 'function') {
        var deliverySelect = document.querySelector('[name="delivery_location"]');
        var shippingTier = deliverySelect && deliverySelect.options[deliverySelect.selectedIndex]
            ? deliverySelect.options[deliverySelect.selectedIndex].text
            : 'Standard';

        ocTrackGA4('add_shipping_info', {
            currency: 'BDT',
            value: {{ $fbCoValue }},
            shipping_tier: shippingTier,
            items: {!! json_encode($gaCoItems) !!}
        });
    }

    // AddPaymentInfo when user confirms the order
    var coForm = document.getElementById('checkoutForm');
    if (coForm) {
        coForm.addEventListener('submit', function () {
            if (typeof ocTrack === 'function') {
                ocTrack('AddPaymentInfo', {
                    content_ids: {!! json_encode($fbCoIds) !!},
                    content_type: 'product',
                    num_items: {{ $fbCoItems }},
                    value: {{ $fbCoValue }},
                    currency: 'BDT'
                }, '{{ $addPaymentEventId ?? '' }}', {
                    items: {!! json_encode($gaCoItems) !!}
                });
            }
        });
    }
});</script>
@endsection
