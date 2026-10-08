<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Certificat d'adhésion {{ $serial }}</title>
<style>
    @page { size: A4 portrait; margin: 0; }
    html, body { margin: 0; padding: 0; }
</style>
@include('certificates.partials.membership-style')
</head>
<body>
    @include('certificates.partials.membership-sheet', ['inline' => false])
</body>
</html>
