<x-filament-panels::page>
    @php($usage = $this->usage())

    <x-filament::section>
        <x-slot name="heading">Privacy (POPIA)</x-slot>
        <p class="text-sm">
            When the assistant is used, the text of the emails in that conversation (without attachments and with long
            numbers such as ID, card and bank numbers removed) is sent to Anthropic, which processes it outside South
            Africa. Before switching it on, make sure the privacy notice tells guests this, as listed in
            COMPLIANCE_TODO.
        </p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">This month</x-slot>
        <p class="text-sm">
            Spent {{ $usage['spent'] }}@if ($usage['cap']) of {{ $usage['cap'] }} ({{ $usage['percent'] }}%)@else (no limit set: the assistant stays off)@endif.
            {{ $usage['calls'] }} {{ \Illuminate\Support\Str::plural('request', $usage['calls']) }}@if ($usage['failed']), {{ $usage['failed'] }} failed @endif.
        </p>
    </x-filament::section>

    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Save</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
