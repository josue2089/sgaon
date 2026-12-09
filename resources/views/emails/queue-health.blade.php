<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estado del correo</title>
</head>
<body style="font-family: Arial, sans-serif; color: #172554; line-height: 1.5;">
    <p>Hola {{ $user->name }},</p>
    @if($summary['failed'] > 0)
        <p>En las últimas {{ $summary['hours'] }} horas fallaron <strong>{{ $summary['failed'] }}</strong> correos o tareas del sistema.</p>
        <ul>
            @foreach($summary['by_type'] as $type => $total)
                <li>{{ $type }}: {{ $total }}</li>
            @endforeach
        </ul>
        @if($summary['top_error'])
            <p><strong>Error más frecuente:</strong> {{ $summary['top_error'] }}</p>
        @endif
    @endif
    @if($summary['paused'])
        <p><strong>El envío de correos está en pausa.</strong> {{ $summary['held'] }} correos esperan para salir cuando se reanude.</p>
    @endif
    <p>Detalle en <a href="{{ $url }}">Salud de datos</a>.</p>
    <p>ON English Academy Portal</p>
</body>
</html>
