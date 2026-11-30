<?php

namespace Database\Seeders;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Jeu de données de démonstration.
 *
 * Réservé aux environnements `local` et `testing` : en production, le
 * seeder s'arrête immédiatement avec un avertissement, pour éviter de créer
 * des comptes aux mots de passe connus.
 *
 * Contenu :
 *  - un super administrateur (`admin@schoolpay.com`) ;
 *  - cinq écoles béninoises de démonstration ;
 *  - sept niveaux de classe par école ;
 *  - trois parents (`jean.dupont@email.com`, etc.) ;
 *  - cinq élèves répartis entre les parents ;
 *  - trente paiements validés sur les deux derniers mois.
 *
 * Les mots de passe sont volontairement simples : ils ne servent qu'au
 * développement local.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Exécute le peuplement.
     *
     * Aucune transaction globale n'est ouverte : le seeder est appelé par
     * `db:seed`, souvent après `migrate:fresh`, et les données de
     * démonstration doivent rester visibles même en cas d'arrêt partiel.
     */
    public function run(): void
    {
        // Garde-fou : jamais de données de démo en production.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DatabaseSeeder ignoré : données de démonstration réservées au local/testing.');

            return;
        }

        // Création de l'Administrateur
        User::create([
            'nom' => 'Administrateur',
            'email' => 'admin@schoolpay.com',
            'password' => Hash::make('password123'),
            'role' => 'superadmin',
            'telephone' => app(\App\Services\TelephoneService::class)->normaliser('690000000'),
            'email_verified_at' => now(),
        ]);

        // Création des écoles
        $ecoles = [
            ['nom' => 'Complexe Scolaire Catholique Bienheureuse Mère Térésa', 'email' => 'mere.teresa@school.com', 'telephone' => '699123456', 'adresse' => 'Papané'],
            ['nom' => 'Collège Catholique Pierre Joseph de Clorivière', 'email' => 'cloriviere@school.com', 'telephone' => '699789012', 'adresse' => 'Cotonou'],
            ['nom' => 'Université Africain de Développement Coopératif', 'email' => 'uadc@school.com', 'telephone' => '699345678', 'adresse' => 'Parakou'],
            ['nom' => 'OAK INTERNATIONAL SCHOOL', 'email' => 'oak@school.com', 'telephone' => '699456789', 'adresse' => 'Cotonou'],
            ['nom' => 'Complexe Scolaire Catholique La Salle', 'email' => 'lasalle@school.com', 'telephone' => '699567890', 'adresse' => 'Akassato'],
        ];

        foreach ($ecoles as $ecoleData) {
            Ecole::create($ecoleData);
        }

        // Création des classes pour chaque école
        // Les écoles sont rechargées pour disposer des identifiants générés.
        $allEcoles = Ecole::all();
        $classesNames = ['6ème', '5ème', '4ème', '3ème', 'Seconde', 'Première', 'Tle'];

        foreach ($allEcoles as $ecole) {
            foreach ($classesNames as $className) {
                Classe::create([
                    'nom' => $className,
                    'ecole_id' => $ecole->id,
                ]);
            }
        }

        // Création des parents
        // Le service est récupéré une fois et réutilisé pour les trois numéros.
        $telephoneService = app(\App\Services\TelephoneService::class);

        $parents = [
            ['nom' => 'Jean Dupont', 'email' => 'jean.dupont@email.com', 'password' => Hash::make('parent123'), 'telephone' => $telephoneService->normaliser('699111222')],
            ['nom' => 'Marie Camara', 'email' => 'marie.camara@email.com', 'password' => Hash::make('parent123'), 'telephone' => $telephoneService->normaliser('699333444')],
            ['nom' => 'Paul Fokou', 'email' => 'paul.fokou@email.com', 'password' => Hash::make('parent123'), 'telephone' => $telephoneService->normaliser('699555666')],
        ];

        $createdParents = [];
        foreach ($parents as $parentData) {
            $createdParents[] = User::create($parentData);
        }

        // Création des élèves
        // Chaque entrée référence ses parents/école/classe par index, ce qui
        // évite de dépendre d'identifiants auto-incrémentés inconnus.
        $elevesData = [
            ['nom' => 'Sophie', 'prenom' => 'Dupont', 'parent_index' => 0, 'ecole_index' => 0, 'classe_index' => 0],
            ['nom' => 'Lucas', 'prenom' => 'Dupont', 'parent_index' => 0, 'ecole_index' => 0, 'classe_index' => 1],
            ['nom' => 'Amara', 'prenom' => 'Camara', 'parent_index' => 1, 'ecole_index' => 1, 'classe_index' => 2],
            ['nom' => 'Kadiatou', 'prenom' => 'Camara', 'parent_index' => 1, 'ecole_index' => 1, 'classe_index' => 3],
            ['nom' => 'Kevin', 'prenom' => 'Fokou', 'parent_index' => 2, 'ecole_index' => 2, 'classe_index' => 4],
        ];

        foreach ($elevesData as $eleveData) {
            // `skip()` sélectionne le n-ième niveau de l'école visée.
            $classe = Classe::where('ecole_id', $allEcoles[$eleveData['ecole_index']]->id)
                ->skip($eleveData['classe_index'])
                ->first();

            // Si la classe n'existe pas, l'élève est simplement ignoré plutôt
            // que de créer un rattachement incohérent.
            if ($classe) {
                Eleve::create([
                    'nom' => $eleveData['nom'],
                    'prenom' => $eleveData['prenom'],
                    'date_naissance' => fake()->date('Y-m-d', '2010-01-01'),
                    'parent_id' => $createdParents[$eleveData['parent_index']]->id,
                    'ecole_id' => $allEcoles[$eleveData['ecole_index']]->id,
                    'classe_id' => $classe->id,
                ]);
            }
        }

        // Création des paiements
        // Trente paiements répartis aléatoirement sur les élèves existants,
        // avec des dates échelonnées pour alimenter les statistiques mensuelles.
        $allEleves = Eleve::all();

        for ($i = 0; $i < 30; $i++) {
            $eleve = $allEleves->random();
            $montant = rand(25000, 150000);

            Paiement::create([
                'parent_id' => $eleve->parent_id,
                'eleve_id' => $eleve->id,
                'ecole_id' => $eleve->ecole_id,
                'classe_id' => $eleve->classe_id,
                'montant' => $montant,
                'statut' => 'valide',
                // Triple garantie d'unicité : uniqid, timestamp et index de boucle.
                'reference_transaction' => 'SCHOOLPAY_'.strtoupper(uniqid()).'_'.time().'_'.$i,
                'mode_paiement' => rand(0, 1) ? 'mobile_money' : 'carte_bancaire',
                'date_paiement' => now()->subDays(rand(1, 60)),
                'created_at' => now()->subDays(rand(1, 60)),
            ]);
        }
    }
}
