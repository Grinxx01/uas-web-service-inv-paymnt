<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dokumentasi API — Aruna Hospitality Cloud</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <style>
        body { margin: 0; font-family: 'Inter', system-ui, sans-serif; background: #f5f0e6; }
    </style>
</head>
<body>
    <div class="docs-nav">
        <a href="{{ route('landing') }}"><span style="display:inline-flex;width:30px;height:30px;border-radius:9px;background:#c9f25b;color:#0e1116;align-items:center;justify-content:center;font-weight:800;">A</span> Aruna</a>
        <span style="opacity:.35;">/</span>
        <a href="{{ route('docs') }}">Dokumentasi REST API v1</a>
        <span style="margin-left:auto;display:flex;gap:.6rem;flex-wrap:wrap;">
            <a href="{{ route('openapi') }}" target="_blank" rel="noopener">openapi.yaml</a>
            <a href="{{ route('app') }}">Dashboard</a>
            <a href="{{ route('landing') }}">Beranda</a>
        </span>
    </div>
    <redoc spec-url="{{ route('openapi') }}" theme='{"colors":{"primary":{"main":"#0E1116"},"success":{"main":"#5C8A00"},"warning":{"main":"#B07A00"},"error":{"main":"#D93A16"},"text":{"primary":"#0E1116"}},"typography":{"fontFamily":"Inter, system-ui, sans-serif","headings":{"fontFamily":"Space Grotesk, Inter, sans-serif"}},"sidebar":{"backgroundColor":"#F5F0E6","textColor":"#0E1116"}}'></redoc>
    <script src="{{ asset('vendor/redoc/redoc.standalone.js') }}"></script>
</body>
</html>
