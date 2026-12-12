@extends('layouts.storefront')

@section('content')
<div class="max-w-4xl mx-auto py-4 space-y-6">

    <!-- Header Navigation & Title -->
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-3xl font-extrabold text-slate-950 tracking-tight">Checkout</h1>
            <p class="text-sm text-slate-500">Delivering in {{ $city->name }} · arrives in ~{{ $city->estimated_delivery_minutes }}–45 min</p>
        </div>
        <a href="{{ route('storefront.home') }}" class="text-xs font-medium text-slate-600 hover:text-slate-950 transition flex items-center gap-1.5 shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            <span>Back to Store</span>
        </a>
    </div>

    <form action="{{ route('storefront.checkout.process') }}" method="POST" id="checkout-form" class="grid grid-cols-1 lg:grid-cols-3 gap-6 sm:gap-8">
        @csrf

        <!-- Left 2 Columns: Delivery Address & Payment Method -->
        <div class="lg:col-span-2 space-y-6">
            
            <!-- Step 1: Delivery Address & Ward -->
            <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-xl bg-slate-900 text-white font-bold text-xs flex items-center justify-center">1</span>
                        <h2 class="font-extrabold text-sm sm:text-base text-slate-950">Delivery Address in {{ $city->name }}</h2>
                    </div>
                </div>

                @if(isset($savedAddresses) && $savedAddresses->isNotEmpty())
                    <!-- Saved Address Picker (Amazon-style: reuse a previous delivery address) -->
                    <div class="space-y-2.5" id="saved-address-picker">
                        <label class="block text-xs font-bold text-slate-700">Choose a saved address</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach($savedAddresses as $saved)
                                <label class="flex items-start gap-2.5 p-3.5 rounded-2xl border cursor-pointer transition has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50 border-slate-200 hover:border-slate-300">
                                    <input
                                        type="radio"
                                        name="saved_address_choice"
                                        value="{{ $saved->id }}"
                                        class="mt-1 accent-slate-900"
                                        onchange="useSavedAddress({{ $saved->id }})"
                                        {{ $loop->first ? 'checked' : '' }}
                                    >
                                    <div class="min-w-0">
                                        <span class="text-xs font-bold text-slate-900 block truncate">{{ $saved->full_name }}</span>
                                        <span class="text-[11px] text-slate-500 block">{{ $saved->phone }}</span>
                                        <span class="text-[11px] text-slate-500 leading-relaxed">{{ $saved->formatted_address }}</span>
                                    </div>
                                </label>
                            @endforeach
                            <label class="flex items-center gap-2.5 p-3.5 rounded-2xl border cursor-pointer transition has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50 border-slate-200 hover:border-slate-300">
                                <input type="radio" name="saved_address_choice" value="new" class="accent-slate-900" onchange="useNewAddress()">
                                <span class="text-xs font-bold text-slate-900">+ Deliver to a new address</span>
                            </label>
                        </div>
                    </div>
                    <input type="hidden" name="address_id" id="address-id-input" value="{{ $savedAddresses->first()->id }}">
                @endif

                <div id="new-address-fields" class="space-y-4 {{ isset($savedAddresses) && $savedAddresses->isNotEmpty() ? 'hidden' : '' }}">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Full Name *</label>
                        <input type="text" name="full_name" value="{{ old('full_name', auth()->user()?->name) }}" required class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs transition" placeholder="e.g. Suman Shrestha">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Mobile Phone *</label>
                        <input type="tel" name="phone" value="{{ old('phone', auth()->user()?->phone) }}" required class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs transition" placeholder="98XXXXXXXX">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label for="delivery-area" class="block font-bold text-slate-700 mb-1.5">Area / Chowk / Ward *</label>
                        @if($zones->isNotEmpty())
                            {{-- Areas are preset by admin; customers must pick one. --}}
                            <select id="delivery-area" name="delivery_zone_id" required class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs bg-white cursor-pointer transition">
                                <option value="" disabled {{ old("delivery_zone_id") ? "" : "selected" }}>Choose your area</option>
                                @foreach($zones as $zone)
                                    <option value="{{ $zone->id }}" {{ old("delivery_zone_id") == $zone->id ? "selected" : "" }}>
                                        {{ $zone->name }} (@unless($weightMode ?? false)Rs {{ number_format($zone->delivery_fee) }} delivery • @endunless~{{ $zone->estimated_minutes }} mins)
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[11px] text-slate-500">Don&rsquo;t see your area? We may not deliver there yet.</p>
                        @else
                            {{-- No admin areas yet: new addresses can't be accepted for this city. --}}
                            <p id="delivery-area" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-[11px] text-amber-800">We haven&rsquo;t listed delivery areas for {{ $city->name }} yet, so we can&rsquo;t take new addresses here right now.</p>
                        @endif
                        @error("delivery_zone_id")<p class="mt-1 text-[11px] text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Street Address / House *</label>
                        <input type="text" name="street" value="{{ old('street') }}" required class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs transition" placeholder="e.g. Putali Line, House 4B">
                    </div>
                </div>

                <div class="text-xs">
                    <label class="block font-bold text-slate-700 mb-1.5">Nearest Landmark (Optional)</label>
                    <input type="text" name="landmark" value="{{ old('landmark') }}" class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs transition" placeholder="e.g. Opposite BPKIHS Main Gate, Near Clock Tower">
                </div>

                <!-- Quick Delivery Instructions Chips (Zepto/Blinkit Pattern) -->
                <div class="space-y-2 text-xs">
                    <label class="block font-bold text-slate-700">Rider Delivery Instructions (Tap to append)</label>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="appendInstruction('Leave at doorstep')" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                            Leave at doorstep
                        </button>
                        <button type="button" onclick="appendInstruction('Do not ring bell')" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                            Do not ring bell
                        </button>
                        <button type="button" onclick="appendInstruction('Call upon gate arrival')" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                            Call upon gate arrival
                        </button>
                        <button type="button" onclick="appendInstruction('Leave with building security')" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[11px] font-semibold transition cursor-pointer">
                            Leave with guard
                        </button>
                    </div>
                    <textarea id="delivery-notes-input" name="delivery_notes" rows="2" class="w-full rounded-xl border border-slate-300 p-3 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 focus:outline-none text-xs transition" placeholder="e.g. Please ring doorbell twice or call upon gate arrival.">{{ old('delivery_notes') }}</textarea>
                </div>
                </div>
            </div>

            <!-- Tip Your Delivery Partner (Blinkit/Zepto Core Feature) -->
            <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                                                <h3 class="font-bold text-sm sm:text-base text-slate-950">Tip your delivery partner</h3>
                    </div>
                    <span class="text-[10px] text-slate-500 font-semibold">100% tip goes to rider</span>
                </div>
                <p class="text-xs text-slate-500">Thank your rider for bringing groceries in 30 minutes in all weather conditions.</p>
                
                <div class="flex flex-wrap gap-2.5 pt-1">
                    <button type="button" onclick="selectTip(0, this)" class="tip-btn px-4 py-2 rounded-xl text-xs font-bold border border-slate-950 bg-slate-950 text-white cursor-pointer transition">
                        No Tip
                    </button>
                    <button type="button" onclick="selectTip(20, this)" class="tip-btn px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 hover:border-slate-300 text-slate-700 bg-white cursor-pointer transition">
                        Rs 20
                    </button>
                    <button type="button" onclick="selectTip(30, this)" class="tip-btn px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 hover:border-slate-300 text-slate-700 bg-white cursor-pointer transition">
                        Rs 30 <span class="text-[10px] text-slate-400 font-medium ml-1">Popular</span>
                    </button>
                    <button type="button" onclick="selectTip(50, this)" class="tip-btn px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 hover:border-slate-300 text-slate-700 bg-white cursor-pointer transition">
                        Rs 50 <span class="text-[10px] text-slate-400 font-medium ml-1">Hero</span>
                    </button>
                </div>
                <input type="hidden" id="tip-amount-input" name="rider_tip" value="0">
            </div>

            <!-- Step 2: Payment Method -->
            <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-xl bg-slate-900 text-white font-bold text-xs flex items-center justify-center">2</span>
                        <h2 class="font-extrabold text-sm sm:text-base text-slate-950">Payment Method</h2>
                    </div>
                </div>

                @if($paymentMethods['postpayment'] ?? false)
                    {{-- Post-payment mode (set by admin): order first, then pay by QR / bank transfer. --}}
                    <label class="flex items-start gap-3.5 p-4 rounded-2xl border border-slate-900 bg-slate-50">
                        <input type="radio" name="payment_method" value="manual_transfer" checked class="mt-1 accent-slate-900">
                        <div class="flex-1">
                            <span class="font-bold text-xs text-slate-900">Pay after ordering (QR / Bank transfer)</span>
                            <p class="text-[11px] text-slate-500 mt-0.5">Place your order now. You&rsquo;ll then see our QR codes and bank details. Pay the total and write your order number in the payment remarks.</p>
                        </div>
                    </label>
                @else
                <div class="space-y-3">
                    <!-- COD Option with Multi-Level Rule Engine Feedback -->
                    <label class="flex items-start gap-3.5 p-4 rounded-2xl border transition-all duration-150 {{ $paymentMethods['cod'] ? 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 cursor-pointer has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50' : 'border-slate-200 bg-slate-50 opacity-60 cursor-not-allowed' }}">
                        <input 
                            type="radio" 
                            name="payment_method" 
                            value="cod" 
                            {{ $paymentMethods['cod'] ? 'checked' : 'disabled' }} 
                            class="mt-1 accent-slate-900"
                        >
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-xs text-slate-900">Cash on Delivery (COD)</span>
                                    <span class="text-[10px] text-slate-500">Cash or QR to Rider</span>
                                </div>
                                @if($paymentMethods['cod'])
                                @else
                                    <span class="text-[11px] text-rose-700 font-medium">Disabled</span>
                                @endif
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">Pay in cash or scan rider's QR code at your doorstep upon delivery.</p>
                            
                            @if(! $paymentMethods['cod'] && ! empty($paymentMethods['cod_disabled_reasons']))
                                <p class="text-[11px] font-semibold text-rose-600 mt-1.5 flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span>{{ implode(' ', $paymentMethods['cod_disabled_reasons']) }}</span>
                                </p>
                            @endif
                        </div>
                    </label>

                    <!-- eSewa Mobile Wallet -->
                    <label class="flex items-start gap-3.5 p-4 rounded-2xl border border-slate-200 hover:border-slate-300 hover:bg-slate-50 cursor-pointer transition-all duration-150 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50">
                        <input type="radio" name="payment_method" value="esewa" class="mt-1 accent-slate-900">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs text-slate-900">eSewa Mobile Wallet</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">Pay seamlessly using your registered eSewa balance or linked bank.</p>
                        </div>
                    </label>

                    <!-- Khalti Wallet -->
                    <label class="flex items-start gap-3.5 p-4 rounded-2xl border border-slate-200 hover:border-slate-300 hover:bg-slate-50 cursor-pointer transition-all duration-150 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50">
                        <input type="radio" name="payment_method" value="khalti" class="mt-1 accent-slate-900">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs text-slate-900">Khalti Digital Wallet</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">Pay online instantly using Khalti wallet, eBanking, or connectIPS.</p>
                        </div>
                    </label>

                    <!-- Fonepay QR -->
                    <label class="flex items-start gap-3.5 p-4 rounded-2xl border border-slate-200 hover:border-slate-300 hover:bg-slate-50 cursor-pointer transition-all duration-150 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50">
                        <input type="radio" name="payment_method" value="fonepay" class="mt-1 accent-slate-900">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-xs text-slate-900">Fonepay Interoperable QR</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">Scan & pay using any Nepali mobile banking app (Global, Nabil, NIC, Sanima, etc.).</p>
                        </div>
                    </label>
                </div>
                @endif
            </div>

        </div>

        <!-- Right 1 Column: Sticky Order Summary & Place Order CTA -->
        <div class="space-y-4">
            <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200 space-y-4 sticky top-20">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="font-extrabold text-sm text-slate-950">
                        Order Summary
                    </h3>
                    <span class="text-xs text-slate-500">
                        {{ $cart['item_count'] }} items
                    </span>
                </div>

                <!-- Cart Items Snapshot -->
                <div class="space-y-2.5 max-h-56 overflow-y-auto pr-1 text-xs divide-y divide-slate-100">
                    @foreach($cart['items'] as $item)
                        <div class="pt-2.5 flex justify-between gap-3">
                            <div class="min-w-0">
                                <span class="font-bold text-slate-900 block truncate">{{ $item['product_name'] }}</span>
                                <span class="text-slate-500 text-[11px]">Qty: {{ $item['quantity'] }} × Rs {{ number_format($item['unit_price']) }}</span>
                            </div>
                            <span class="font-extrabold text-slate-950 font-mono whitespace-nowrap">Rs {{ number_format($item['total']) }}</span>
                        </div>
                    @endforeach
                </div>

                <!-- Financial Totals -->
                <div class="space-y-2 pt-3 border-t border-slate-100 text-xs text-slate-600">
                    <div class="flex justify-between">
                        <span>Items Subtotal</span>
                        <span class="font-semibold text-slate-900 font-mono">Rs {{ number_format($cart['subtotal']) }}</span>
                    </div>

                    @if($cart['discount'] > 0)
                        <div class="flex justify-between text-emerald-700 font-semibold">
                            <span>Coupon Discount</span>
                            <span class="font-mono">- Rs {{ number_format($cart['discount']) }}</span>
                        </div>
                    @endif

                    <div class="flex justify-between">
                        <span>Delivery Fee @if(($weightMode ?? false) && ! empty($cart['cart_weight_kg']))<span class="text-slate-400">({{ rtrim(rtrim(number_format($cart['cart_weight_kg'], 2), '0'), '.') }} kg)</span>@endif</span>
                        <span class="font-semibold {{ $cart['delivery_fee'] == 0 ? 'text-emerald-700' : 'text-slate-900' }} font-mono">
                            {{ $cart['delivery_fee'] == 0 ? 'FREE' : 'Rs ' . number_format($cart['delivery_fee']) }}
                        </span>
                    </div>

                    <div class="flex justify-between" id="tip-summary-row" style="display: none;">
                        <span>Rider Tip</span>
                        <span id="tip-amount-display" class="font-mono font-semibold text-slate-900">Rs 0</span>
                    </div>

                    <!-- Promo Voucher Input Strip -->
                    <div class="pt-2 border-t border-slate-100">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Promo Coupon Code</label>
                        <div class="flex gap-2 text-xs">
                            <input 
                                type="text" 
                                name="coupon_code" 
                                placeholder="e.g. WELCOME50" 
                                value="{{ old('coupon_code', $cart['coupon_code'] ?? '') }}"
                                class="flex-1 rounded-xl border border-slate-300 p-2 uppercase font-mono text-xs focus:border-slate-900 focus:outline-none"
                            >
                            <span class="px-2 py-2 text-slate-500 text-[11px] flex items-center justify-center">
                                Auto-Apply
                            </span>
                        </div>
                    </div>

                    <div class="flex justify-between text-base font-black text-slate-950 pt-2.5 border-t border-slate-200">
                        <span>Grand Total</span>
                        <span id="grand-total-display" class="font-mono">Rs {{ number_format($cart['grand_total']) }}</span>
                    </div>
                </div>

                <!-- Submit Button -->
                <button 
                    type="submit" 
                    class="w-full py-4 bg-slate-900 hover:bg-black text-white font-semibold text-sm rounded-2xl transition cursor-pointer active:scale-98 flex items-center justify-center gap-2"
                >
                    <span>Place Order & Dispatch</span>
                </button>

                <div class="pt-2 text-center space-y-1">
                    <p class="text-[11px] text-slate-500 font-medium">
                        Dispatched directly from {{ $city->name }} Dark Store.
                    </p>
                    <p class="text-[10px] text-slate-600">
                        100% refund guarantee if cancelled before packing.
                    </p>
                </div>
            </div>
        </div>

    </form>

</div>

<script>
    const baseTotal = {{ (float) $cart['grand_total'] }};
    let currentTip = 0;

    function toggleNewAddressFieldsRequired(isRequired) {
        const fields = document.querySelectorAll('#new-address-fields [name="full_name"], #new-address-fields [name="delivery_zone_id"], #new-address-fields [name="street"], #new-address-fields [name="phone"]');
        fields.forEach(field => {
            if (isRequired) {
                field.setAttribute('required', 'required');
            } else {
                field.removeAttribute('required');
            }
        });
    }

    function useSavedAddress(addressId) {
        document.getElementById('address-id-input').value = addressId;
        document.getElementById('new-address-fields').classList.add('hidden');
        toggleNewAddressFieldsRequired(false);
    }

    function useNewAddress() {
        document.getElementById('address-id-input').value = '';
        document.getElementById('new-address-fields').classList.remove('hidden');
        toggleNewAddressFieldsRequired(true);
    }

    @if(isset($savedAddresses) && $savedAddresses->isNotEmpty())
        // A saved address is pre-selected on load, so the hidden manual fields start non-required.
        toggleNewAddressFieldsRequired(false);
    @endif

    function appendInstruction(text) {
        const textarea = document.getElementById('delivery-notes-input');
        if (! textarea) return;
        if (textarea.value.trim().length > 0) {
            textarea.value += ', ' + text;
        } else {
            textarea.value = text;
        }
    }

    function selectTip(amount, btnEl) {
        currentTip = amount;
        document.getElementById('tip-amount-input').value = amount;

        const tipRow = document.getElementById('tip-summary-row');
        const tipDisplay = document.getElementById('tip-amount-display');
        const totalDisplay = document.getElementById('grand-total-display');

        if (amount > 0) {
            tipRow.style.display = 'flex';
            tipDisplay.innerText = 'Rs ' + amount;
        } else {
            tipRow.style.display = 'none';
        }

        const newTotal = baseTotal + currentTip;
        totalDisplay.innerText = 'Rs ' + newTotal.toLocaleString();

        document.querySelectorAll('.tip-btn').forEach(btn => {
            btn.classList.remove('border-slate-950', 'bg-slate-950', 'text-white');
            btn.classList.add('border-slate-200', 'bg-white', 'text-slate-700');
        });

        btnEl.classList.add('border-slate-950', 'bg-slate-950', 'text-white');
        btnEl.classList.remove('border-slate-200', 'bg-white', 'text-slate-700');
    }
</script>
@endsection
