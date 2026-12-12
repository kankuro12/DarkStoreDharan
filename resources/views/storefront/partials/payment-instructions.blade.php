{{-- Post-payment orders: where to pay, with the order number to quote in the remarks. --}}
<div id="payment-instructions" class="bg-white rounded-3xl p-6 sm:p-8 border-2 border-amber-300 shadow-xs space-y-4">
    <div>
        <h2 class="text-sm font-extrabold text-slate-950">Complete your payment</h2>
        <p class="text-xs text-slate-600 mt-1">
            Pay <strong class="font-mono text-slate-950">Rs {{ number_format($instructions['amount'], 2) }}</strong>
            to any account below and write your order number in the payment remarks:
        </p>
        <p class="mt-2 inline-block rounded-xl bg-amber-50 border border-amber-200 px-3 py-1.5 font-mono font-black text-slate-950 text-sm">{{ $instructions['reference'] }}</p>
        <p class="text-[11px] text-slate-500 mt-2">We&rsquo;ll mark your order paid once we see the payment. Your order is already being prepared.</p>
    </div>

    @if(empty($instructions['accounts']))
        <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">Payment details for your city aren&rsquo;t listed yet. Our team will contact you about payment.</p>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @foreach($instructions['accounts'] as $account)
                <div class="rounded-2xl border border-slate-200 p-4 space-y-2 text-xs">
                    <strong class="block text-slate-950 text-sm">{{ $account['title'] }}</strong>
                    @if($account['qr_image_url'])
                        <img src="{{ $account['qr_image_url'] }}" alt="QR code: {{ $account['title'] }}" class="w-full max-w-[220px] aspect-square object-contain rounded-xl border border-slate-100 mx-auto">
                    @endif
                    @if($account['bank_name'] || $account['account_number'])
                        <dl class="space-y-1 text-slate-600">
                            @if($account['bank_name'])<div class="flex justify-between gap-2"><dt>Bank</dt><dd class="font-semibold text-slate-900 text-right">{{ $account['bank_name'] }}</dd></div>@endif
                            @if($account['account_name'])<div class="flex justify-between gap-2"><dt>Account name</dt><dd class="font-semibold text-slate-900 text-right">{{ $account['account_name'] }}</dd></div>@endif
                            @if($account['account_number'])<div class="flex justify-between gap-2"><dt>Account no.</dt><dd class="font-mono font-bold text-slate-900 text-right select-all">{{ $account['account_number'] }}</dd></div>@endif
                            @if($account['branch'])<div class="flex justify-between gap-2"><dt>Branch</dt><dd class="font-semibold text-slate-900 text-right">{{ $account['branch'] }}</dd></div>@endif
                        </dl>
                    @endif
                    @if($account['instructions'])<p class="text-[11px] text-slate-500">{{ $account['instructions'] }}</p>@endif
                </div>
            @endforeach
        </div>
    @endif
</div>
