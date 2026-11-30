<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Relances d'échéances
    |--------------------------------------------------------------------------
    |
    | Les relances sont envoyées aux parents des factures non soldées qui
    | possèdent une échéance dans les prochains jours ou déjà dépassée.
    | Une même facture est relancée au maximum une fois par période de
    | refroidissement, quel que soit le type de relance.
    |
    */

    'relances' => [
        'jours_avant' => (int) env('RELANCE_JOURS_AVANT', 7),
        'cooldown_jours' => (int) env('RELANCE_COOLDOWN_JOURS', 7),
        'heure' => env('RELANCE_HEURE', '08:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Journal d'audit
    |--------------------------------------------------------------------------
    |
    | Les actions administratives sensibles sont conservées dans le journal
    | pendant la durée de rétention configurée. La purge est exécutée par une
    | commande planifiée et refuse une rétention inférieure à 30 jours.
    |
    */

    'audit' => [
        'retention_jours' => max(30, (int) env('AUDIT_RETENTION_JOURS', 365)),
        'payload_max_octets' => max(1024, (int) env('AUDIT_PAYLOAD_MAX_OCTETS', 8192)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Téléphone et OTP
    |--------------------------------------------------------------------------
    |
    | Les numéros locaux sont convertis au format E.164 avec l'indicatif
    | configuré. Les codes OTP sont hachés, expirent après quelques minutes
    | et sont limités en tentatives et en renvois.
    |
    */

    'telephone' => [
        'indicatif' => env('TELEPHONE_INDICATIF', '+223'),
        'longueur_locale_min' => max(4, (int) env('TELEPHONE_LONGUEUR_MIN', 8)),
        'longueur_locale_max' => max(4, (int) env('TELEPHONE_LONGUEUR_MAX', 9)),
    ],

    'otp' => [
        'longueur' => max(4, min(8, (int) env('OTP_LONGUEUR', 6))),
        'validite_minutes' => max(1, (int) env('OTP_VALIDITE_MINUTES', 10)),
        'max_tentatives' => max(1, (int) env('OTP_MAX_TENTATIVES', 5)),
        'cooldown_secondes' => max(0, (int) env('OTP_COOLDOWN_SECONDES', 60)),
        'purge_jours' => max(1, (int) env('OTP_PURGE_JOURS', 7)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Envoi de SMS
    |--------------------------------------------------------------------------
    |
    | Le pilote log écrit les codes dans les logs et reste réservé au
    | développement. Textbelt et Twilio permettent de brancher un service
    | externe avec un palier gratuit limité.
    |
    */

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'timeout' => max(1, (int) env('SMS_TIMEOUT', 10)),
        'textbelt' => [
            'key' => env('TEXTBELT_KEY', 'textbelt'),
            'url' => env('TEXTBELT_URL', 'https://textbelt.com/text'),
        ],
        'twilio' => [
            'sid' => env('TWILIO_ACCOUNT_SID'),
            'token' => env('TWILIO_AUTH_TOKEN'),
            'from' => env('TWILIO_FROM'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Paiements en ligne
    |--------------------------------------------------------------------------
    |
    | Le pilote "simulation" permet de tester le parcours complet sans compte
    | marchand. Le pilote "cinetpay" utilise l'API REST v1 de CinetPay.
    | En production, le pilote simulation est refusé.
    |
    */

    'paiement' => [
        'driver' => env('PAYMENT_DRIVER', 'simulation'),
        'devise' => env('PAYMENT_DEVISE', 'XOF'),
        'pays' => env('PAYMENT_PAYS', 'ML'),
        'montant_min' => max(100, (int) env('PAYMENT_MONTANT_MIN', 1000)),
        'montant_max' => max(100, (int) env('PAYMENT_MONTANT_MAX', 2500000)),
        'cooldown_verification_secondes' => max(
            0,
            (int) env('PAYMENT_VERIFICATION_COOLDOWN', 10)
        ),
        'retour_url' => env('PAYMENT_RETOUR_URL')
            ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/paiements/retour',
        'webhook_url' => env('PAYMENT_WEBHOOK_URL')
            ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/paiements/webhook/cinetpay',

        'simulation' => [
            'duree_lien_minutes' => max(5, (int) env('PAYMENT_SIMULATION_DUREE_MINUTES', 60)),
        ],

        'cinetpay' => [
            'api_key' => env('CINETPAY_API_KEY'),
            'api_password' => env('CINETPAY_API_PASSWORD'),
            'environnement' => env('CINETPAY_ENVIRONNEMENT', 'sandbox'),
            'base_url' => env('CINETPAY_BASE_URL'),
            'pays' => env('CINETPAY_PAYS', 'ML'),
            'devise' => env('CINETPAY_DEVISE', 'XOF'),
            'timeout' => max(1, (int) env('CINETPAY_TIMEOUT', 15)),
            'connect_timeout' => max(1, (int) env('CINETPAY_CONNECT_TIMEOUT', 5)),
            // Facultatif : PUSH, OTP ou QRCODE selon l'offre activée.
            'canal' => env('CINETPAY_CANAL'),
        ],
    ],

];
