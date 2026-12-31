<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title inertia>Taverns &amp; Tomes Admin</title>
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        {{-- The fonts of the web app that the panel uses --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=MedievalSharp&family=Montserrat:wght@400..700&display=swap" rel="stylesheet">

        @vite('resources/admin/app.ts')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
