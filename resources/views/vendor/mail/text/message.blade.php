<x-mail::layout>
    {{-- En-tete --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Corps --}}
    {{ $slot }}

    {{-- Rappel du lien --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Pied --}}
    <x-slot:footer>
        <x-mail::footer>
{{ config('app.name') }}, jeu de rôle narratif au tour de table.
Mentions légales : {{ route('mentions-legales') }}
Confidentialité : {{ route('confidentialite') }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
