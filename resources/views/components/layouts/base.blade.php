{{-- Esqueleto HTML común a toda la aplicación. --}}
@props(['titulo' => null, 'cuerpo' => 'bg-white'])

<!DOCTYPE html>
<html lang="es-GT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ filled($titulo) ? $titulo.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="m-0 font-sans text-tinta {{ $cuerpo }}">
    {{ $slot }}
    @livewireScripts
</body>
</html>
