{{-- Recordatorio de pago: una lista por alumno con todas sus cuotas. #543 --}}
@php($labels = ['overdue' => 'Vencida', 'due_today' => 'Vence hoy', 'upcoming' => 'Por vencer'])
<div style="font-family:Arial,sans-serif;color:#17305c;line-height:1.5;">
    <h2 style="margin:0 0 12px;">Recordatorio de pago</h2>
    <p>Hola, estas son las cuotas con saldo pendiente:</p>
    @foreach($groups as $group)
        <h3 style="margin:18px 0 6px;">{{ $group['student'] }}</h3>
        {{-- Dos columnas: cabe en el teléfono, donde se lee la mayoría de estos correos. --}}
        <table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;">
            <thead>
            <tr>
                <th scope="col" align="left" style="padding:6px 8px 6px 0;border-bottom:2px solid #d8e1ef;">Cuota</th>
                <th scope="col" align="right" style="padding:6px 0 6px 8px;border-bottom:2px solid #d8e1ef;">Saldo</th>
            </tr>
            </thead>
            <tbody>
            @foreach($group['lines'] as $line)
                <tr>
                    <td style="padding:8px 8px 8px 0;border-bottom:1px solid #d8e1ef;">
                        {{ $line['concept'] }}<br>
                        <span style="color:#52617a;">{{ $labels[$line['type']] }} · {{ $line['due'] }}</span>
                    </td>
                    <td align="right" valign="top" style="padding:8px 0 8px 8px;border-bottom:1px solid #d8e1ef;">
                        <strong>{{ $line['outstanding'] }}</strong><br>
                        <span style="color:#52617a;">Monto: {{ $line['amount'] }}</span>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach
    <p style="margin-top:16px;"><strong>Saldo total:</strong> {{ $totals->implode(' + ') }}</p>
    <p>Ingresa al portal para cargar el comprobante de pago y esperar validación administrativa.</p>
    <p><a href="{{ route('dashboard') }}" style="display:inline-block;padding:10px 14px;background:#0a1e5e;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;">Ir al portal</a></p>
</div>
