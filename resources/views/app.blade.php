<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="/images/schoolpay-logo.png">
    <link rel="apple-touch-icon" href="/images/schoolpay-logo.png">
    <title>SchoolPay - Plateforme de paiement scolaire</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background:
                radial-gradient(circle at 12% 8%, rgba(198, 161, 91, 0.18), transparent 28%),
                radial-gradient(circle at 88% 92%, rgba(16, 35, 63, 0.08), transparent 30%),
                linear-gradient(135deg, #fbf8f1 0%, #f4efe5 55%, #efe7d9 100%);
            color: #14233b;
            min-height: 100vh;
        }

        #app {
            min-height: 100vh;
        }
    </style>
</head>
<body>
    <div id="app"></div>
</body>
</html>
