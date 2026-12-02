<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Moras</title>
    <style>
        @page { margin: 100px 50px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; }
        header { position: fixed; top: -80px; left: 0; right: 0; height: 60px; text-align: right; font-size: 12px; color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table th, table td { border: 1px solid #aaa; padding: 4px; text-align: center; }
        table th { background-color: #f2f2f2; }
    </style>
</head>
<body>
    <header>
        Generado el {{ now()->format('d/m/Y H:i') }}
    </header>

    <main>
        <h2 style="text-align: center; margin-bottom: 10px;">Reporte de Moras</h2>

        <table>
            <thead>
                <tr>
                    <th>Prestamo</th>
                    <th>Grupo / Cliente</th>
                    <th>N Cuota</th>
                    <th>Monto de Cuota</th>
                    <th>Fecha Vencimiento</th>
                    <th>Dias de Atraso</th>
                    <th>Monto Mora</th>
                    <th>Estado</th>
                    <th>Fecha Calculo</th>
                </tr>
            </thead>
            <tbody>
            @foreach($cuotas_mora as $cuota)
                @php
                    $prestamo = $cuota->participacion?->prestamo;
                    $deudor = $prestamo?->grupo?->nombre
                        ?? trim(($cuota->participacion?->cliente?->persona?->nombre ?? '') . ' ' . ($cuota->participacion?->cliente?->persona?->apellidos ?? ''));
                @endphp
                <tr>
                    <td>#{{ $prestamo?->id ?? '-' }}</td>
                    <td>{{ $deudor !== '' ? $deudor : '-' }}</td>
                    <td>{{ $cuota->numero_cuota }}</td>
                    <td>S/ {{ $cuota->monto_total }}</td>
                    <td>{{ \Carbon\Carbon::parse($cuota->fecha_vencimiento)->format('d/m/Y') }}</td>
                    <td>{{ $cuota->mora->dias_atraso }}</td>
                    <td>S/ {{ $cuota->mora->monto_mora }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $cuota->mora->estado)) }}</td>
                    <td>{{ $cuota->mora->fecha_calculo ? \Carbon\Carbon::parse($cuota->mora->fecha_calculo)->format('d/m/Y') : '-' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </main>
</body>
</html>
