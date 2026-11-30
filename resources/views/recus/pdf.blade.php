<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu {{ $recu->codeFormate() }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #14233b;
            font-size: 12px;
            margin: 24px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #10233f;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .header h1 {
            margin: 0;
            font-size: 20px;
            color: #10233f;
        }
        .header p {
            margin: 4px 0 0;
            color: #746b5d;
        }
        .badge {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 10px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 11px;
        }
        .badge.valide { background: #e7f1ea; color: #1f6f5c; }
        .badge.invalide { background: #fdecea; color: #b33a2b; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        th, td {
            border: 1px solid #d8d0c2;
            padding: 8px 10px;
            text-align: left;
            vertical-align: top;
        }
        th {
            background: #f3eee4;
            width: 34%;
            font-weight: 700;
        }
        .footer {
            margin-top: 20px;
            text-align: center;
            color: #746b5d;
            font-size: 10px;
        }
        .code {
            font-family: DejaVu Sans Mono, monospace;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>SchoolPay — Reçu de paiement</h1>
        <p>Document généré le {{ now()->format('d/m/Y H:i') }}</p>
        <span class="badge {{ $valide ? 'valide' : 'invalide' }}">
            {{ $valide ? 'Reçu authentique' : 'Reçu non valide' }}
        </span>
    </div>

    <table>
        <tr>
            <th>Code du reçu</th>
            <td class="code">{{ $recu->codeFormate() }}</td>
        </tr>
        <tr>
            <th>Référence transaction</th>
            <td>{{ $recu->reference_transaction }}</td>
        </tr>
        <tr>
            <th>Élève</th>
            <td>{{ $recu->eleve_nom }}</td>
        </tr>
        <tr>
            <th>École</th>
            <td>{{ $recu->ecole_nom }}</td>
        </tr>
        <tr>
            <th>Classe</th>
            <td>{{ $recu->classe_nom }}</td>
        </tr>
        <tr>
            <th>Année scolaire</th>
            <td>{{ $recu->annee_scolaire ?: 'Non précisée' }}</td>
        </tr>
        <tr>
            <th>Montant</th>
            <td>{{ number_format((float) $recu->montant, 0, ',', ' ') }} FCFA</td>
        </tr>
        <tr>
            <th>Mode de paiement</th>
            <td>{{ $recu->mode_paiement }}</td>
        </tr>
        <tr>
            <th>Date du paiement</th>
            <td>{{ $recu->date_paiement?->format('d/m/Y H:i') ?: '—' }}</td>
        </tr>
        <tr>
            <th>Émis le</th>
            <td>{{ $recu->emis_le?->format('d/m/Y H:i') ?: '—' }}</td>
        </tr>
        <tr>
            <th>Statut du paiement</th>
            <td>{{ $recu->paiement?->statut ?? 'inconnu' }}</td>
        </tr>
    </table>

    <div class="footer">
        Les informations de ce reçu sont figées au moment de l’émission.
    </div>
</body>
</html>