# Déploiement production — SchoolPay

## 1. Prérequis

- PHP 8.2+ avec `mbstring`, `pdo_mysql` ou `pdo_pgsql`, `openssl`, `curl`, `intl`
- Composer 2
- Node.js 20+ et npm
- MySQL 8+ ou PostgreSQL 14+
- Serveur web (Nginx ou Apache) avec HTTPS
- Cron et worker de queue

## 2. Variables d’environnement

Copier `.env.example` vers `.env`, puis renseigner au minimum :

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://schoolpay.example.com
FRONTEND_URL=https://schoolpay.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=schoolpay
DB_USERNAME=schoolpay
DB_PASSWORD=change-me

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@schoolpay.example.com
MAIL_FROM_NAME="SchoolPay"

QUEUE_CONNECTION=database
SANCTUM_TOKEN_EXPIRATION=10080

SMS_DRIVER=textbelt
TEXTBELT_KEY=...
# ou TWILIO_ACCOUNT_SID / TWILIO_AUTH_TOKEN / TWILIO_FROM

PAYMENT_DRIVER=cinetpay
CINETPAY_ENVIRONNEMENT=sandbox
CINETPAY_API_KEY=sk_test_...
CINETPAY_API_PASSWORD=...
PAYMENT_RETOUR_URL=https://schoolpay.example.com/api/paiements/retour
PAYMENT_WEBHOOK_URL=https://schoolpay.example.com/api/paiements/webhook/cinetpay
```

## 3. Installation

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan key:generate
php artisan migrate --force
php artisan storage:link
```

Créer le premier administrateur :

```bash
php artisan schoolpay:create-admin
```

## 4. Optimisation Laravel

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

## 5. Tâches planifiées

Ajouter au cron :

```cron
* * * * * cd /var/www/schoolpay && php artisan schedule:run >> /dev/null 2>&1
```

Tâches gérées automatiquement :
- relances d’échéances ;
- purge du journal d’audit ;
- purge des codes OTP ;
- purge des tokens Sanctum expirés.

## 6. Worker de queue

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

En production, utiliser Supervisor ou systemd pour maintenir le worker actif.

## 7. Sécurité

- Activer HTTPS et HSTS.
- Restreindre CORS.
- Conserver `APP_DEBUG=false`.
- Ne jamais exposer `npm run dev`.
- Ne jamais committer les clés CinetPay, SMTP ou SMS.
- Changer ou supprimer les comptes de démonstration.
- Vérifier `composer audit` et `npm audit` avant chaque déploiement.

## 8. Paiements

- Tester un paiement sandbox de bout en bout :
  - initiation ;
  - guichet ;
  - retour navigateur ;
  - webhook ;
  - statut ;
  - reçu.
- Vérifier l’activation des opérateurs Mobile Money.
- Vérifier que les URL de retour et webhook sont HTTPS et inférieures à 120 caractères.

## 9. Sauvegardes

- Sauvegarder la base avant chaque migration.
- Sauvegarder `storage/app` et les fichiers uploadés.
- Tester la restauration régulièrement.

## 10. Vérification post-déploiement

```bash
php artisan about
php artisan route:list --path=api
php artisan test
npm run build
```

Vérifier aussi :
- connexion parent et admin ;
- envoi d’email ;
- envoi SMS ;
- OTP téléphone ;
- paiement sandbox ;
- génération et vérification publique d’un reçu ;
- journal d’audit.