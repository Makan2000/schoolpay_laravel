<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Valider les emails — SchoolPay (Local)</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #fbf8f1 0%, #f4efe5 55%, #efe7d9 100%);
            color: #14233b;
            margin: 0;
            padding: 2rem;
            line-height: 1.5;
        }
        .container { max-width: 800px; margin: 0 auto; }
        h1 { font-size: 1.5rem; margin-bottom: 0.5rem; color: #14233b; }
        .subtitle { color: #6b7280; margin-bottom: 2rem; font-size: 0.95rem; }
        table { width: 100%; border-collapse: collapse; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
        th, td { padding: 0.875rem 1rem; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f3f4f6; font-weight: 600; font-size: 0.875rem; text-transform: uppercase; color: #374151; }
        tr:last-child td { border-bottom: none; }
        .badge {
            display: inline-block; padding: 0.15rem 0.5rem; border-radius: 9999px;
            font-size: 0.75rem; font-weight: 600;
        }
        .badge-parent { background: #dbeafe; color: #1e40af; }
        .badge-superadmin { background: #fce7f3; color: #9d174d; }
        .btn {
            display: inline-block; padding: 0.5rem 1rem; background: #14233b; color: #fff;
            text-decoration: none; border-radius: 6px; font-size: 0.875rem; font-weight: 500;
            border: none; cursor: pointer;
        }
        .btn:hover { background: #0f1a2a; }
        .btn-sm { padding: 0.35rem 0.7rem; font-size: 0.8rem; }
        .btn-success { background: #15803d; }
        .btn-success:hover { background: #14532d; }
        .empty { text-align: center; padding: 3rem; color: #6b7280; }
        .alert { padding: 0.875rem 1rem; border-radius: 6px; margin-bottom: 1.5rem; font-size: 0.95rem; }
        .alert-success { background: #dcfce7; color: #14532d; border: 1px solid #86efac; }
        .alert-info { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .local-badge {
            display: inline-block; margin-bottom: 1rem; padding: 0.35rem 0.75rem;
            background: #f59e0b; color: #fff; border-radius: 6px; font-size: 0.8rem; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.05em;
        }
        a.home { color: #14233b; text-decoration: underline; font-size: 0.9rem; }
        a.home:hover { color: #0f1a2a; }
    </style>
</head>
<body>
    <div class="container">
        <span class="local-badge">ENVIRONNEMENT LOCAL UNIQUEMENT</span>

        <h1>Valider les adresses email</h1>
        <p class="subtitle">
            Cette page liste les utilisateurs dont l'email n'est pas encore vérifié.
            Cliquez sur « Valider » pour confirmer immédiatement leur adresse, sans passer par les logs d'emails.
        </p>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('info'))
            <div class="alert alert-info">{{ session('info') }}</div>
        @endif

        @if ($users->isEmpty())
            <div class="empty">
                <p>Aucun utilisateur avec un email en attente de vérification.</p>
                <p><a href="/" class="home">Retour à l'accueil</a></p>
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Email</th>
                        <th>Rôle</th>
                        <th>Créé le</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>{{ e($user->nom) }}</td>
                            <td>{{ e($user->email) }}</td>
                            <td>
                                <span class="badge badge-{{ $user->role }}">
                                    {{ ucfirst($user->role) }}
                                </span>
                            </td>
                            <td>{{ $user->created_at->format('d/m/Y H:i') }}</td>
                            <td>
                                <form action="{{ route('email.verify-local.verify', $user) }}" method="POST" style="display:inline;">
                                    @csrf
                                    <input type="hidden" name="confirm" value="1">
                                    <button type="submit" class="btn btn-success btn-sm"
                                            onclick="return confirm('Valider l\'email de {{ e($user->email) }} ?')">
                                        Valider
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p style="margin-top: 2rem;">
            <a href="/" class="home">← Retour à l'accueil</a>
        </p>
    </div>
</body>
</html>
