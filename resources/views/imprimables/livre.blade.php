<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $livre['titre'] }} · livre de la campagne</title>
    <style>
        /* Un LIVRE : grandes marges, serif, lettrines, et rien qui ne
           s'imprime pas. L'écran n'est qu'un aperçu avant le papier. */
        :root {
            --encre: #241c13;
            --sourdine: #6b5d49;
            --filet: #b4a382;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Iowan Old Style', 'Palatino Linotype', Palatino,
                'Book Antiqua', Georgia, serif;
            color: var(--encre);
            background: #e9e0cc;
            line-height: 1.68;
            font-size: 1.02rem;
        }

        .page {
            max-width: 17.5cm;
            margin: 1.2rem auto;
            background: #fffdf6;
            padding: 2cm 2.2cm;
            box-shadow: 0 10px 30px rgba(60, 46, 28, 0.25);
            border: 1px solid var(--filet);
        }

        .mention {
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.6rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.22em;
            color: var(--sourdine);
        }

        /* ---- La page de titre. ---- */
        .titre-page {
            min-height: 60vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
            page-break-after: always;
        }

        h1 {
            font-size: 2.6rem;
            font-weight: 600;
            line-height: 1.15;
            margin: 1rem 0 0.6rem;
            text-wrap: balance;
        }

        .titre-page .dates {
            font-style: italic;
            color: var(--sourdine);
            font-size: 0.95rem;
        }

        .ornement {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            margin: 1.4rem auto;
            max-width: 9cm;
            color: var(--filet);
        }
        .ornement::before, .ornement::after {
            content: '';
            flex: 1;
            border-top: 1px solid currentColor;
        }
        .ornement i {
            width: 7px; height: 7px;
            border: 1px solid currentColor;
            transform: rotate(45deg);
        }

        .compagnie { margin-top: 2.2rem; }
        .compagnie p { margin: 0.15rem 0; font-size: 0.95rem; }
        .compagnie .destin { font-style: italic; color: var(--sourdine); }

        /* ---- La page de garde cartographique, au trait. ---- */
        .carte-page {
            page-break-after: always;
            text-align: center;
        }
        .carte-page svg {
            width: 100%;
            height: auto;
            margin-top: 0.8rem;
            color: var(--encre);
        }
        .carte-page .route { stroke: var(--sourdine); }
        .carte-page .lieu-texte {
            font-family: inherit;
            letter-spacing: 0.04em;
            fill: var(--encre);
        }
        .carte-page .oui-dire { opacity: 0.55; }
        .carte-page .evoques {
            font-style: italic;
            font-size: 0.85rem;
            color: var(--sourdine);
            margin-top: 0.4rem;
        }

        /* ---- Les chapitres. ---- */
        .chapitre { page-break-before: always; margin-top: 3rem; }
        .chapitre:first-of-type { margin-top: 0; }

        .chapitre > header {
            text-align: center;
            margin-bottom: 1.6rem;
        }

        h2 {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0.4rem 0 0;
            text-wrap: balance;
        }

        .narration { margin: 0 0 1.05rem; text-align: justify; hyphens: auto; }

        /* La lettrine ouvre le chapitre : c'est elle qui dit « un livre ». */
        .narration.ouvre-chapitre::first-letter {
            float: left;
            font-size: 3.3em;
            line-height: 0.82;
            padding: 0.04em 0.08em 0 0;
            font-weight: 600;
            color: #8f6320;
        }

        .replique { font-style: italic; }

        .action {
            margin: 0 0 1.05rem 1.2cm;
            font-size: 0.88rem;
            color: var(--sourdine);
            border-left: 1.5px solid var(--filet);
            padding-left: 0.4cm;
        }

        .action strong {
            font-weight: 600;
            font-style: normal;
            color: var(--encre);
        }

        figure { margin: 1.4rem 0; text-align: center; page-break-inside: avoid; }

        figure img {
            max-width: 100%;
            max-height: 11cm;
            border: 1px solid var(--filet);
            padding: 3px;
            background: #fff;
        }

        /* ---- Ce que le monde retiendra. ---- */
        .chronique { page-break-before: always; margin-top: 3rem; }
        .chronique article { margin-top: 1.2rem; page-break-inside: avoid; }
        .chronique h3 { margin: 0; font-size: 1.1rem; font-weight: 600; }
        .chronique .destin { font-style: italic; color: var(--sourdine); font-size: 0.9rem; }
        .chronique p { margin: 0.3rem 0 0; font-size: 0.95rem; }

        .colophon {
            margin-top: 3rem;
            text-align: center;
            font-size: 0.8rem;
            font-style: italic;
            color: var(--sourdine);
        }

        .imprimer {
            position: fixed;
            top: 1rem;
            right: 1rem;
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.85rem;
            font-weight: 600;
            padding: 0.5rem 1rem;
            border-radius: 0.4rem;
            border: 1px solid #8f6320;
            background: linear-gradient(#b8842e, #8f6320);
            color: #fbf6ea;
            cursor: pointer;
        }

        @media print {
            body { background: #fff; font-size: 11pt; }
            .page {
                margin: 0;
                max-width: none;
                box-shadow: none;
                border: 0;
                padding: 0;
            }
            .imprimer { display: none; }
            @page { size: A4; margin: 2cm 2.2cm; }
        }
    </style>
</head>
<body>
    <button type="button" class="imprimer" onclick="window.print()">
        Imprimer le livre
    </button>

    <div class="page">
        <header class="titre-page">
            <p class="mention">{{ $livre['systeme'] }}</p>
            <h1>{{ $livre['titre'] }}</h1>
            <div class="ornement" aria-hidden="true"><i></i></div>
            <p class="dates">
                @if ($livre['close'])
                    Une chronique jouée
                    @if ($livre['du'])du {{ $livre['du'] }}@endif
                    @if ($livre['au'] && $livre['au'] !== $livre['du'])au {{ $livre['au'] }}@endif
                @else
                    Une chronique commencée
                    @if ($livre['du'])le {{ $livre['du'] }}@endif,
                    et qui se poursuit
                @endif
            </p>

            @if ($livre['compagnie'] !== [])
                <div class="compagnie">
                    <p class="mention">La compagnie</p>
                    @foreach ($livre['compagnie'] as $membre)
                        <p>
                            <strong>{{ $membre['nom'] }}</strong>@if ($membre['joueur']),
                                joué par {{ $membre['joueur'] }}@endif
                            <span class="destin">
                                @switch($membre['destin'])
                                    @case('mort') · tombé en chemin @break
                                    @case('perdu') · perdu dans l'Ombre @break
                                    @default
                                @endswitch
                            </span>
                        </p>
                    @endforeach
                </div>
            @endif
        </header>

        {{-- La carte du voyage : le même monde que la modale de la salle,
             figé pour le papier. Routes parcourues en trait plein, routes
             seulement racontées en pointillés, lieux d'ouï-dire plus
             pâles : le voyage se lit sans légende. --}}
        @if ($livre['carte'] !== null)
            <section class="carte-page">
                <p class="mention">La carte du voyage</p>
                <div class="ornement" aria-hidden="true"><i></i></div>
                <svg viewBox="0 0 100 75" role="img"
                     aria-label="La carte des lieux traversés ou évoqués par la chronique">
                    @foreach ($livre['carte']['routes'] as $route)
                        <path d="{{ $route['d'] }}" fill="none"
                              class="route"
                              stroke-width="{{ $route['parcourue'] ? '0.35' : '0.45' }}"
                              @unless ($route['parcourue']) stroke-dasharray="0.01 1.6" @endunless
                              stroke-linecap="round" />
                    @endforeach
                    @foreach ($livre['carte']['lieux'] as $lieu)
                        <g @unless ($lieu['visite']) class="oui-dire" @endunless>
                            <circle cx="{{ $lieu['x'] }}" cy="{{ $lieu['y'] }}" r="0.8"
                                    fill="currentColor" />
                            <circle cx="{{ $lieu['x'] }}" cy="{{ $lieu['y'] }}" r="1.5"
                                    fill="none" stroke="currentColor" stroke-width="0.25"
                                    @unless ($lieu['visite']) stroke-dasharray="0.9 0.9" @endunless />
                            <text x="{{ $lieu['x'] }}"
                                  y="{{ $lieu['y'] + ($lieu['etiquette_bas'] ? 4.2 : -3.2) }}"
                                  text-anchor="middle" font-size="2.6"
                                  class="lieu-texte">{{ $lieu['nom'] }}</text>
                        </g>
                    @endforeach
                </svg>
                {{-- Les lieux seulement évoqués n'ont pas de point :
                     entendre nommer une ville ne dit pas où elle est. --}}
                @if ($livre['carte']['evoques'] !== [])
                    <p class="evoques">
                        Entendus en chemin, sans qu'on sache encore où :
                        {{ implode(' · ', $livre['carte']['evoques']) }}.
                    </p>
                @endif
            </section>
        @endif

        @foreach ($livre['chapitres'] as $chapitre)
            <section class="chapitre">
                <header>
                    <p class="mention">Chapitre {{ $chapitre['numero'] }}</p>
                    @if ($chapitre['titre'])
                        <h2>{{ $chapitre['titre'] }}</h2>
                    @endif
                    <div class="ornement" aria-hidden="true"><i></i></div>
                </header>

                @php $premiereNarration = true; @endphp

                @foreach ($chapitre['entrees'] as $entree)
                    @if ($entree['type'] === 'narration')
                        @foreach ($entree['paragraphes'] as $indice => $paragraphe)
                            <p
                                class="narration {{ $premiereNarration && $indice === 0 ? 'ouvre-chapitre' : '' }}"
                            >@foreach ($paragraphe as $segment)@if ($segment['dialogue'])<span class="replique">{{ $segment['texte'] }}</span>@else{{ $segment['texte'] }}@endif@endforeach</p>
                        @endforeach
                        @php $premiereNarration = false; @endphp
                    @elseif ($entree['type'] === 'action')
                        <p class="action">
                            <strong>{{ $entree['personnage'] }}</strong> ·
                            {{ $entree['texte'] }}
                        </p>
                    @elseif ($entree['type'] === 'image')
                        <figure>
                            <img src="{{ $entree['url'] }}" alt="Illustration de la scène">
                        </figure>
                    @endif
                @endforeach
            </section>
        @endforeach

        @if ($livre['chroniques'] !== [])
            <section class="chronique">
                <header style="text-align: center;">
                    <p class="mention">Ce que le monde retiendra</p>
                    <div class="ornement" aria-hidden="true"><i></i></div>
                </header>

                @foreach ($livre['chroniques'] as $entree)
                    <article>
                        <h3>{{ $entree['nom'] }}</h3>
                        <p class="destin">{{ $entree['destin'] }}</p>
                        <p>{{ $entree['actes'] }}</p>
                    </article>
                @endforeach
            </section>
        @endif

        <p class="colophon">
            Relié par {{ config('app.name') }},
            le {{ now()->translatedFormat('j F Y') }}.
        </p>
    </div>
</body>
</html>
