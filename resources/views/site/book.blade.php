@php($site = app(\App\Support\SiteContent::class))
<x-layouts.site title="Book Accommodation" :noindex="true">
    <x-site.page-header title="Book your stay" :summary="$type->name.' · '.$stay->arrival->format('D j M').' – '.$stay->departure->format('D j M Y')" />

    <form method="POST" action="{{ route('book.store') }}" class="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[3fr_2fr]" novalidate>
        @csrf
        <x-site.honeypot />
        <input type="hidden" name="accommodation_type_id" value="{{ $type->id }}">
        <input type="hidden" name="arrival" value="{{ $stay->arrivalString() }}">
        <input type="hidden" name="departure" value="{{ $stay->departureString() }}">
        <input type="hidden" name="adults" value="{{ $adults }}">
        <input type="hidden" name="children" value="{{ $children }}">
        @if ($priceListToken)
            <input type="hidden" name="price_list" value="{{ $priceListToken }}">
        @endif

        <div class="space-y-10">
            @unless ($isAvailable)
                <div class="rounded-2xl bg-red-50 p-5 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                    Sorry, this room type has just been taken for these dates.
                    <a class="font-semibold underline" href="{{ route('availability', ['arrival' => $stay->arrivalString(), 'departure' => $stay->departureString(), 'adults' => $adults, 'children' => $children]) }}">See what else is free</a>.
                </div>
            @endunless

            @if ($errors->any())
                <div class="rounded-2xl bg-red-50 p-5 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                    <p class="font-semibold">Please check the form:</p>
                    <ul class="mt-2 list-disc pl-5">
                        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @if ($extras->isNotEmpty())
                <fieldset>
                    <legend class="font-display text-2xl font-semibold text-lodge-900">Add to your stay</legend>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($extras as $extra)
                            <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-sand-200 bg-white p-4 has-[:checked]:border-lodge-700 has-[:checked]:ring-2 has-[:checked]:ring-lodge-700/20">
                                <input type="checkbox" name="extras[]" value="{{ $extra->id }}" @checked(in_array($extra->id, old('extras', []))) class="mt-1 size-4 rounded border-sand-300 text-lodge-800">
                                <span>
                                    <span class="flex items-center gap-2 font-semibold text-ink-900">{{ $extra->name }} @if ($extra->is_demo)<x-site.demo-badge />@endif</span>
                                    <span class="block text-sm text-ink-900/70">{{ $extra->price_cents->format() }} {{ $extra->pricing_unit->label() }}</span>
                                    @if ($extra->description)<span class="mt-1 block text-xs text-ink-900/60">{{ $extra->description }}</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <fieldset class="space-y-5">
                <legend class="font-display text-2xl font-semibold text-lodge-900">Your details</legend>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-site.field name="first_name" label="First name" required autocomplete="given-name" />
                    <x-site.field name="last_name" label="Surname" required autocomplete="family-name" />
                    <x-site.field name="email" label="Email" type="email" required autocomplete="email" hint="We send your invoice and confirmation here." />
                    <x-site.field name="phone" label="Mobile number" type="tel" required autocomplete="tel" hint="Used for your booking and the in-room guest portal code." />
                    <x-site.field name="id_number" label="ID or passport number" required autocomplete="off" hint="Kept private and only used for your registration at check-in." />
                    <div>
                        <label for="field-country" class="block text-sm font-semibold text-ink-900">Country of residence <span class="text-red-700" aria-hidden="true">*</span></label>
                        <select id="field-country" name="country" required autocomplete="country"
                            @error('country') aria-invalid="true" aria-describedby="field-country-error" @enderror
                            class="mt-1 w-full rounded-lg border border-sand-300 bg-white px-3 py-2.5 focus:border-lodge-700 focus:ring-2 focus:ring-lodge-700/30 focus:outline-none">
                            @foreach (\App\Support\Countries::options() as $code => $name)
                                <option value="{{ $code }}" @selected(old('country', \App\Support\Countries::DEFAULT) === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('country')<p id="field-country-error" class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{--
                    Private guests see "Tax number"; ticking the company box swaps it for the company fields,
                    including the company's VAT number (no JavaScript needed).
                --}}
                <div class="rounded-2xl border border-sand-200 bg-sand-50 p-4">
                    <input type="checkbox" id="field-is_company" name="is_company" value="1" @checked(old('is_company')) class="peer size-4 rounded border-sand-300 text-lodge-800 align-middle">
                    <label for="field-is_company" class="ml-2 align-middle text-sm font-semibold text-ink-900">I am booking for a company</label>
                    <div class="mt-4 grid gap-5 peer-checked:hidden sm:grid-cols-2">
                        <x-site.field name="tax_number" label="Tax number (if you have one)" autocomplete="off" />
                    </div>
                    <div class="mt-4 hidden gap-5 peer-checked:grid sm:grid-cols-2">
                        <x-site.field name="company_name" label="Company name" autocomplete="organization" />
                        <x-site.field name="vat_number" label="Company VAT number (if any)" autocomplete="off" />
                        <x-site.field name="company_contact_person" label="Contact person" autocomplete="off" />
                        <x-site.field name="company_phone" label="Company phone number" type="tel" autocomplete="off" />
                        <div class="sm:col-span-2"><x-site.field name="company_address" label="Company address" autocomplete="street-address" /></div>
                    </div>
                </div>
                <x-site.field name="special_requests" label="Special requests (optional)" type="textarea" />
            </fieldset>

            <fieldset>
                <legend class="font-display text-2xl font-semibold text-lodge-900">How would you like to pay?</legend>
                {{-- A greyed-out choice is never sent by the browser, so only an available method starts ticked. --}}
                @php($isUnavailable = fn (\App\Enums\PaymentMethod $method): bool => $method === \App\Enums\PaymentMethod::Eft && ! $bankDetailsAvailable)
                @php($firstAvailable = collect($methods)->first(fn ($method) => ! $isUnavailable($method)))
                @if ($firstAvailable === null)
                    <p class="mt-4 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-medium text-red-800" role="alert">
                        @if ($priceListToken)
                            Bank transfer is not available yet, so this booking cannot be made online. Please reply on WhatsApp and we will help you.
                        @else
                            We cannot take website bookings at the moment. Please <a class="underline" href="{{ route('contact') }}">contact us</a> and we will help you book.
                        @endif
                    </p>
                @endif
                <div class="mt-4 space-y-3">
                    @foreach ($methods as $index => $method)
                        @php($disabled = $isUnavailable($method))
                        <label @class([
                            'flex items-start gap-3 rounded-2xl border border-sand-200 bg-white p-4 has-[:checked]:border-lodge-700 has-[:checked]:ring-2 has-[:checked]:ring-lodge-700/20',
                            'cursor-pointer' => ! $disabled,
                            'opacity-60' => $disabled,
                        ])>
                            <input type="radio" name="payment_method" value="{{ $method->value }}" required @disabled($disabled)
                                @checked(! $disabled && old('payment_method', $firstAvailable?->value) === $method->value) class="mt-1 size-4 border-sand-300 text-lodge-800">
                            <span>
                                <span class="font-semibold text-ink-900">{{ $method->label() }}</span>
                                @if ($index === 0)<span class="ml-2 rounded-full bg-lodge-800/10 px-2 py-0.5 text-xs font-semibold text-lodge-800">Recommended</span>@endif
                                <span class="block text-sm text-ink-900/70">{{ $disabled ? 'Not available yet.' : $method->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @if ($priceListToken)
                    <p class="mt-3 text-sm text-ink-900/70">Bookings from a WhatsApp price list are paid by bank transfer. You will see our banking details and your payment reference after booking. Your room is held while we wait for the money.</p>
                @elseif ($methods === [\App\Enums\PaymentMethod::Eft])
                    <p class="mt-3 text-sm text-ink-900/70">You will see our banking details and your payment reference after booking. Your room is held for {{ $holdMinutes }} minutes; your booking is confirmed once the money reaches our account.</p>
                @else
                    <p class="mt-3 text-sm text-ink-900/70">Your room is held for {{ $holdMinutes }} minutes while you pay. Card details are only ever entered on our payment provider's secure page.</p>
                @endif
            </fieldset>

            <div class="space-y-3">
                <label class="flex items-start gap-3 text-sm text-ink-900/85">
                    <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms')) class="mt-1 size-4 rounded border-sand-300 text-lodge-800"
                        @error('accept_terms') aria-invalid="true" aria-describedby="accept-terms-error" @enderror>
                    <span>
                        I have read the
                        @if ($url = $site->pageUrl('policies'))<a class="font-medium text-lodge-700 underline" href="{{ $url }}" target="_blank">booking and cancellation policies</a>@else booking and cancellation policies @endif
                        @if ($url = $site->pageUrl('house-rules')) and <a class="font-medium text-lodge-700 underline" href="{{ $url }}" target="_blank">house rules</a>@endif.
                    </span>
                </label>
                @error('accept_terms')<p id="accept-terms-error" class="text-sm font-medium text-red-700">{{ $message }}</p>@enderror
                <label class="flex items-start gap-3 text-sm text-ink-900/80">
                    <input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent')) class="mt-1 size-4 rounded border-sand-300 text-lodge-800">
                    <span>Optional: send me occasional news and specials.</span>
                </label>
            </div>

            <button type="submit" @disabled(! $isAvailable || $firstAvailable === null) class="w-full rounded-full bg-lodge-800 px-6 py-3.5 font-semibold text-white transition hover:bg-lodge-700 disabled:opacity-50 sm:w-auto">
                Continue to payment
            </button>
        </div>

        <aside class="h-fit rounded-2xl border border-sand-200 bg-white p-6 shadow-sm lg:sticky lg:top-24" aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="font-display text-xl font-semibold text-lodge-900">Your stay</h2>
            <p class="mt-1 text-sm text-ink-900/70">{{ $type->name }} · {{ $adults }} {{ \Illuminate\Support\Str::plural('adult', $adults) }}@if ($children), {{ $children }} {{ \Illuminate\Support\Str::plural('child', $children) }}@endif</p>
            <table class="mt-4 w-full text-sm">
                <caption class="sr-only">Nightly rates</caption>
                <tbody class="divide-y divide-sand-200">
                    @foreach ($quote->nightlyRates as $date => $rate)
                        <tr>
                            <th scope="row" class="py-2 text-left font-normal text-ink-900/80">{{ \Carbon\CarbonImmutable::parse($date)->format('D j M') }}</th>
                            <td class="py-2 text-right">{{ $rate->format() }}</td>
                        </tr>
                    @endforeach
                    @if ($quote->extraGuests > 0)
                        <tr>
                            <th scope="row" class="py-2 text-left font-normal text-ink-900/80">{{ $quote->extraGuests }} extra {{ \Illuminate\Support\Str::plural('guest', $quote->extraGuests) }}</th>
                            <td class="py-2 text-right">{{ $quote->extraGuestTotal()->format() }}</td>
                        </tr>
                    @endif
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-ink-900/20">
                        <th scope="row" class="pt-3 text-left font-semibold">Room total</th>
                        <td class="pt-3 text-right text-lg font-semibold text-lodge-900">{{ $quote->total()->format() }}</td>
                    </tr>
                </tfoot>
            </table>
            <p class="mt-3 text-xs text-ink-900/60">
                Extras you choose are added on the next page.
                @if ($depositPercent < 100) A {{ $depositPercent }}% payment confirms your booking. @else Full payment confirms your booking. @endif
            </p>
        </aside>
    </form>
</x-layouts.site>
