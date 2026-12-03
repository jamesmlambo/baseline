{{--
    Who a document is for: everything collected except the ID or passport number and the country of
    residence (client requirement). Company: name, contact person, address, phone and VAT number, then the
    guest who booked. Private guest: name, email, phone and tax number.
    Expects $billTo (?BillTo), $name (the guest's name), and optional $email / $phone fallbacks.
--}}
@php
    $email = $billTo?->email ?? ($email ?? null);
    $phone = $billTo?->guestPhone ?? ($phone ?? null);
@endphp
@if ($billTo?->isCompany)
    <div class="card-value">{{ $billTo->companyName }}</div>
    @if ($billTo->contactPerson)<div class="card-sub">Attn: {{ $billTo->contactPerson }}</div>@endif
    @if ($billTo->address)<div class="card-sub">{!! nl2br(e($billTo->address)) !!}</div>@endif
    @if ($billTo->phone)<div class="card-sub">Tel {{ $billTo->phone }}</div>@endif
    @if ($billTo->vatNumber)<div class="card-sub">VAT no. {{ $billTo->vatNumber }}</div>@endif
    <div class="card-sub" style="margin-top:4pt;">Booked by {{ $name }}</div>
@else
    <div class="card-value">{{ $name }}</div>
@endif
@if ($email)<div class="card-sub">{{ $email }}</div>@endif
@if ($phone)<div class="card-sub">{{ $phone }}</div>@endif
@if (! $billTo?->isCompany && $billTo?->taxNumber)<div class="card-sub">Tax no. {{ $billTo->taxNumber }}</div>@endif
