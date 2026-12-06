<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $personnage->name }} · fiche de personnage</title>
    <style>
        /* Une page pensée pour le PAPIER : encre noire, pas d'aplats, des
           filets. L'écran n'est qu'un aperçu avant impression. */
        :root {
            --encre: #1c1611;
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
            line-height: 1.45;
        }

        .page {
            max-width: 19cm;
            margin: 1.2rem auto;
            background: #fffdf6;
            padding: 1.6cm 1.7cm;
            box-shadow: 0 10px 30px rgba(60, 46, 28, 0.25);
            border: 1px solid var(--filet);
        }

        /* Le cadre au double filet, comme une fiche d'archive. */
        .cadre {
            border: 1.6px solid var(--encre);
            outline: 1px solid var(--encre);
            outline-offset: 3px;
            padding: 1.1cm 1cm 0.9cm;
        }

        header { text-align: center; }

        .mention {
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.56rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.22em;
            color: var(--sourdine);
        }

        h1 {
            font-size: 1.9rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            margin: 0.25rem 0 0.2rem;
        }

        .identite {
            margin: 0.2rem 0 0;
            font-size: 0.86rem;
            font-style: italic;
            color: var(--sourdine);
        }

        .ornement {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            margin: 0.85rem auto 0;
            max-width: 11cm;
            color: var(--filet);
        }
        .ornement::before, .ornement::after {
            content: '';
            flex: 1;
            border-top: 1px solid currentColor;
        }
        .ornement span {
            width: 7px; height: 7px;
            border: 1px solid currentColor;
            transform: rotate(45deg);
        }

        .tuiles {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(2.6cm, 1fr));
            gap: 0.35cm;
            margin-top: 0.8cm;
        }

        .tuile {
            border: 1px solid var(--encre);
            padding: 0.22cm 0.15cm 0.26cm;
            text-align: center;
            break-inside: avoid;
        }

        .tuile .mention { display: block; margin-bottom: 0.1cm; }

        .tuile strong {
            font-size: 1.15rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }

        section { margin-top: 0.75cm; break-inside: avoid; }

        h2 {
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.18em;
            margin: 0 0 0.25cm;
            padding-bottom: 0.12cm;
            border-bottom: 1px solid var(--filet);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
        }

        th {
            text-align: left;
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.56rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: var(--sourdine);
            padding: 0 0.3cm 0.08cm 0;
        }

        td {
            padding: 0.09cm 0.3cm 0.09cm 0;
            border-top: 1px solid #e4dac2;
            vertical-align: top;
        }

        .paires {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(7cm, 1fr));
            gap: 0.06cm 0.8cm;
            font-size: 0.84rem;
            margin: 0;
        }

        .paires div { display: flex; gap: 0.25cm; align-items: baseline; }

        .paires dt {
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.6rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--sourdine);
            white-space: nowrap;
        }

        .paires dd { margin: 0; }

        ul.enumeration {
            margin: 0;
            padding: 0;
            list-style: none;
            font-size: 0.84rem;
            columns: 2;
            column-gap: 1cm;
        }

        ul.enumeration li {
            break-inside: avoid;
            padding: 0.05cm 0;
            border-bottom: 1px dotted #d8cbab;
        }

        .notes-libres {
            margin-top: 0.75cm;
        }

        .notes-libres .ligne {
            border-bottom: 1px dotted var(--filet);
            height: 0.62cm;
        }

        footer {
            margin-top: 0.8cm;
            display: flex;
            justify-content: space-between;
            font-size: 0.66rem;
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
            body { background: #fff; }
            .page {
                margin: 0;
                max-width: none;
                box-shadow: none;
                border: 0;
                padding: 0;
            }
            .imprimer { display: none; }
            @page { size: A4; margin: 1.4cm; }
        }
    </style>
</head>
<body>
    <button type="button" class="imprimer" onclick="window.print()">
        Imprimer
    </button>

    <div class="page">
        <div class="cadre">
            <header>
                <p class="mention">{{ $systeme }} · {{ $partie->title }}</p>
                <h1>{{ $personnage->name }}</h1>
                @if ($presentation['identite'] !== [])
                    <p class="identite">
                        {{ collect($presentation['identite'])->map(
                            fn ($valeur, $libelle) => in_array($libelle, ['Peuple', 'Race', 'Classe', 'Rôle', 'Role'], true)
                                ? $valeur
                                : mb_strtolower($libelle).' : '.$valeur
                        )->implode(' · ') }}
                    </p>
                @endif
                <div class="ornement" aria-hidden="true"><span></span></div>
            </header>

            @if ($presentation['tuiles'] !== [])
                <div class="tuiles">
                    @foreach ($presentation['tuiles'] as $libelle => $valeur)
                        <div class="tuile">
                            <span class="mention">{{ $libelle }}</span>
                            <strong>{{ $valeur }}</strong>
                        </div>
                    @endforeach
                </div>
            @endif

            @foreach ($presentation['sections'] as $section)
                <section>
                    <h2>{{ $section['titre'] }}</h2>

                    @if ($section['type'] === 'tuiles')
                        <div class="tuiles" style="margin-top: 0;">
                            @foreach ($section['donnees'] as $libelle => $valeur)
                                <div class="tuile">
                                    <span class="mention">{{ $libelle }}</span>
                                    <strong>{{ $valeur }}</strong>
                                </div>
                            @endforeach
                        </div>
                    @elseif ($section['type'] === 'table')
                        <table>
                            <thead>
                                <tr>
                                    @foreach ($section['colonnes'] as $colonne)
                                        <th>{{ $colonne }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($section['donnees'] as $ligne)
                                    <tr>
                                        @foreach ($ligne as $valeur)
                                            <td>{{ $valeur }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @elseif ($section['type'] === 'liste')
                        <ul class="enumeration">
                            @foreach ($section['donnees'] as $valeur)
                                <li>{{ $valeur }}</li>
                            @endforeach
                        </ul>
                    @else
                        <dl class="paires">
                            @foreach ($section['donnees'] as $libelle => $valeur)
                                <div>
                                    <dt>{{ $libelle }}</dt>
                                    <dd>{{ $valeur }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </section>
            @endforeach

            {{-- Des lignes à soi : une fiche de papier vit au crayon. --}}
            <section class="notes-libres">
                <h2>Notes de la table</h2>
                @for ($i = 0; $i < 5; $i++)
                    <div class="ligne"></div>
                @endfor
            </section>

            <footer>
                <span>{{ config('app.name') }} · {{ $partie->title }}</span>
                <span>Imprimée le {{ now()->translatedFormat('j F Y') }}</span>
            </footer>
        </div>
    </div>
</body>
</html>
