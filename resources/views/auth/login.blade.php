<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · ContiSign Gateway</title>
    <link rel="stylesheet" href="{{ asset('css/contisign.css') }}">
    {{-- FontAwesome 6 (free). For air-gapped on-prem, self-host and swap this href. --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body style="display:grid;place-items:center;min-height:100vh;padding:20px">
<div class="card pad" style="width:min(400px,100%);box-shadow:0 20px 70px #14346a22">
    <div class="brand" style="color:var(--ink);margin-bottom:18px">
        <span class="mark"><i class="fa-solid fa-power-off"></i></span>
        <span><strong style="color:var(--ink);font-family:Space,sans-serif">contisign<span style="color:var(--mint)">.</span></strong>
        <small style="color:var(--muted)">Gateway documental</small></span>
    </div>

    <h2 style="margin-bottom:4px">Iniciar sesión</h2>
    <p class="muted" style="font-size:13px;margin-bottom:18px">Panel de administración y portal del cliente.</p>

    @if ($errors->any())
        <div class="client-banner" style="background:#f9eae7;border-color:#e7c7c2;color:#a84d43;margin-bottom:14px">
            <b>{{ $errors->first() }}</b>
        </div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" style="display:grid;gap:12px">
        @csrf
        <label style="display:grid;gap:5px;font-size:12px;color:var(--muted)">Correo
            <input class="field" type="email" name="email" value="{{ old('email') }}" required autofocus
                   style="padding:11px 12px;font-size:14px">
        </label>
        <label style="display:grid;gap:5px;font-size:12px;color:var(--muted)">Contraseña
            <input class="field" type="password" name="password" required
                   style="padding:11px 12px;font-size:14px">
        </label>
        <label style="display:flex;gap:7px;align-items:center;font-size:12px;color:var(--muted)">
            <input type="checkbox" name="remember"> Recordarme
        </label>
        <button class="btn primary" type="submit" style="justify-content:center;padding:11px">Entrar</button>
    </form>
</div>
</body>
</html>
