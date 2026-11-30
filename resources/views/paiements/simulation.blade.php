<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Paiement simulé — SchoolPay</title>
    <style>
        :root {
            color-scheme: light;
            --navy: #10233f;
            --gold: #c6a15b;
            --paper: #fbf8f1;
            --ink: #1f2a3a;
            --muted: #6b6357;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 32px 18px;
            display: grid;
            place-items: center;
            font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(circle at top left, rgba(198, 161, 91, 0.24), transparent 32%),
                radial-gradient(circle at bottom right, rgba(16, 35, 63, 0.12), transparent 30%),
                linear-gradient(160deg, #fdfaf4, var(--paper));
        }

        .card {
            width: min(560px, 100%);
            overflow: hidden;
            border: 1px solid rgba(16, 35, 63, 0.16);
            border-radius: 22px;
            background: #fffdf8;
            box-shadow: 0 26px 70px rgba(16, 35, 63, 0.16);
        }

        .card-head {
            padding: 24px 28px;
            background: linear-gradient(135deg, var(--navy), #1d3b63);
            color: #fff;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 14px;
        }

        .brand img {
            width: 44px;
            height: 44px;
            object-fit: contain;
            border-radius: 10px;
            background: #fff;
            padding: 4px;
        }

        .brand span {
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-size: 0.78rem;
            color: rgba(255, 255, 255, 0.8);
        }

        h1 {
            margin: 0;
            font-size: clamp(1.35rem, 3vw, 1.8rem);
        }

        .head-note {
            margin: 8px 0 0;
            color: rgba(255, 255, 255, 0.76);
            font-size: 0.92rem;
            line-height: 1.5;
        }

        .body { padding: 26px 28px 30px; }

        .notice {
            margin-bottom: 20px;
            padding: 13px 15px;
            border: 1px solid rgba(198, 161, 91, 0.5);
            border-left: 4px solid var(--gold);
            border-radius: 12px;
            background: #fbf3e3;
            color: #7d5f28;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        dl {
            margin: 0;
            display: grid;
            gap: 12px;
        }

        .row {
            display: flex;
            justify-content: space-between;
            gap: 18px;
            padding-bottom: 12px;
            border-bottom: 1px dashed rgba(16, 35, 63, 0.14);
        }

        .row:last-child { border-bottom: 0; padding-bottom: 0; }

        dt { color: var(--muted); font-size: 0.86rem; }
        dd { margin: 0; font-weight: 700; text-align: right; overflow-wrap: anywhere; }

        .amount {
            font-size: 1.35rem;
            color: var(--navy);
            font-variant-numeric: tabular-nums;
        }

        .status {
            display: inline-flex;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .status.valide { background: #e7f1ea; color: #1f6f5c; }
        .status.echoue { background: #fdecea; color: #b33a2b; }
        .status.en_attente { background: #f7ecd5; color: #8a6a2f; }

        .actions {
            display: grid;
            gap: 10px;
            margin-top: 24px;
        }

        button {
            width: 100%;
            border: 0;
            border-radius: 12px;
            padding: 14px 18px;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: transform 160ms ease, box-shadow 160ms ease, opacity 160ms ease;
        }

        button:hover { transform: translateY(-1px); }

        .has-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .app-icon {
            width: 1.1em;
            height: 1.1em;
            flex: 0 0 auto;
            stroke-width: 1.8;
        }
        button:disabled { cursor: not-allowed; opacity: 0.6; transform: none; }

        .success {
            background: var(--navy);
            color: #fff;
            box-shadow: 0 12px 26px rgba(16, 35, 63, 0.22);
        }

        .failure {
            border: 1px solid rgba(179, 58, 43, 0.35);
            background: #fff;
            color: #b33a2b;
        }

        .button-link {
            display: block;
            width: 100%;
            border-radius: 12px;
            padding: 14px 18px;
            font-size: 0.95rem;
            font-weight: 700;
            text-align: center;
            text-decoration: none;
            transition: transform 160ms ease, box-shadow 160ms ease;
        }

        .button-link:hover { transform: translateY(-1px); }

        .footer-note {
            margin: 18px 0 0;
            color: var(--muted);
            font-size: 0.8rem;
            line-height: 1.5;
            text-align: center;
        }

        a { color: var(--navy); }
    </style>
</head>
<body>
    <main class="card">
        <header class="card-head">
            <div class="brand">
                <img src="{{ asset('images/schoolpay-logo.png') }}" alt="SchoolPay">
                <span>SchoolPay — environnement de test</span>
            </div>
            <h1>Guichet de paiement simulé</h1>
            <p class="head-note">
                Ce guichet remplace temporairement CinetPay. Aucun argent n’est débité et
                aucune transaction réelle n’est envoyée à un opérateur.
            </p>
        </header>

        <section class="body">
            <div class="notice">
                Mode démonstration : choisissez le résultat à simuler. Le paiement et son
                reçu restent enregistrés localement pour tester le parcours complet.
            </div>

            <dl>
                <div class="row">
                    <dt>Référence</dt>
                    <dd>{{ $paiement->reference_transaction }}</dd>
                </div>
                <div class="row">
                    <dt>Élève</dt>
                    <dd>{{ trim(($eleve->nom ?? '').' '.($eleve->prenom ?? '')) ?: '—' }}</dd>
                </div>
                <div class="row">
                    <dt>École</dt>
                    <dd>{{ $ecole->nom ?? '—' }}</dd>
                </div>
                <div class="row">
                    <dt>Montant</dt>
                    <dd class="amount">
                        {{ number_format((float) $paiement->montant, 0, ',', ' ') }}
                        {{ strtoupper((string) ($paiement->devise ?: 'XOF')) }}
                    </dd>
                </div>
                <div class="row">
                    <dt>Statut</dt>
                    <dd>
                        <span class="status {{ $paiement->statut }}">
                            @if ($paiement->statut === 'valide')
                                Validé
                            @elseif ($paiement->statut === 'echoue')
                                Échoué
                            @else
                                En attente
                            @endif
                        </span>
                    </dd>
                </div>
            </dl>

            @if ($termine)
                <div class="actions">
                    <a
                        class="success button-link"
                        href="{{ rtrim((string) config('app.frontend_url', config('app.url')), '/') }}/parent?paiement_ref={{ urlencode($paiement->reference_transaction) }}&paiement_statut={{ urlencode($paiement->statut) }}"
                    >Retour à mon espace parent</a>
                </div>
                <p class="footer-note">Ce paiement a déjà reçu un résultat définitif.</p>
            @else
                <div class="actions">
                    <form method="POST" action="{{ $action }}">
                        <input type="hidden" name="resultat" value="succes">
                        <button type="submit" class="success has-icon">
  <svg class="app-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M20 6 9 17l-5-5" />
  </svg>
  <span class="btn-label">Simuler un paiement réussi</span>
</button>
                    </form>

                    <form method="POST" action="{{ $action }}">
                        <input type="hidden" name="resultat" value="echec">
                        <button type="submit" class="failure has-icon">
  <svg class="app-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M18 6 6 18M6 6l12 12" />
  </svg>
  <span class="btn-label">Simuler un paiement refusé</span>
</button>
                    </form>
                </div>
                <p class="footer-note">
                    Ce lien est signé et expire automatiquement. Ne le partagez pas.
                </p>
            @endif
        </section>
    </main>
</body>
</html>
