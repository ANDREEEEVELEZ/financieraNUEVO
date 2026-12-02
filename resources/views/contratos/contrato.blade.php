<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>CONTRATO - PAGARE POR MUTUO DINERARIO</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        h2, h3 { color: #2F5496; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #333; padding: 4px; text-align: center; }
        .section-title { background: #D9E1F2; font-weight: bold; }
        .resaltado { color: #2F5496; font-weight: bold; }
        .advertencia { color: #0070C0; font-weight: bold; }
        .cuadro { border: 1px solid #333; padding: 8px; margin-top: 10px; }
    </style>
</head>
<body>
    @foreach ($contratos as $contrato)
        @php($cliente = $contrato['cliente'])
        <h2 style="text-align:center;">CONTRATO - PAGARE POR MUTUO DINERARIO</h2>
        <p>
            Consta por el presente contrato Privado de una parte <b>"EMPRENDE CONMIGO SAC"</b> que en adelante se le denominara <b>PRESTAMISTA</b> y de otra parte la Sra. <b>{{ $cliente->nombre ?? '' }} {{ $cliente->apellidos ?? '' }}</b>, identificada con DNI: <b>{{ $cliente->dni ?? '' }}</b> y domiciliado en <b>{{ $cliente->direccion ?? '' }}</b> a quien en adelante se le denominara <b>PRESTATARIO</b>.
        </p>
        <p><b>Ambas partes llegan a los siguientes acuerdos:</b></p>
        <p><b>PRIMERO.</b> EL PRESTAMISTA cedera en calidad de prestamo al PRESTATARIO la suma S/. <b>{{ $contrato['monto'] }}</b>. Este monto sera pagado por el PRESTATARIO una vez culminado el plazo pactado.</p>
        <p><b>SEGUNDO.</b> Con la firma del siguiente documento, el PRESTATARIO se compromete a devolver el prestamo en <b>{{ $contrato['plazo'] }}</b> cuotas y el pago sera de manera {{ $prestamo->frecuencia_pago }}, generando un interes del <b>{{ $contrato['tasa_interes'] }}%</b>. Por tanto, el PRESTATARIO esta en el deber de devolver la cantidad de S/. <b>{{ $contrato['total'] }}</b> una vez culminado el presente contrato.</p>
        <p><b>TERCERO.</b> En caso de incumplimiento de pago por parte del PRESTATARIO, el PRESTAMISTA tomara las medidas de cobranza necesarias para la recuperacion del credito.</p>
        <p><b>CUARTO.</b> Ambas PARTES senalan y aseguran que en la celebracion del presente contrato no ha mediado error, dolo o nulidad que pudiera invalidar el contenido del mismo, por lo que proceden a firmar en el lugar y fecha correspondiente.</p>

        <div class="cuadro">
            <span class="section-title">CREDITO / DESEMBOLSO</span>
            <table>
                <tr>
                    <th>MONTO</th>
                    <th>INTERES</th>
                    <th>CUOTAS</th>
                    <th>CAPITAL + INTERES</th>
                </tr>
                <tr>
                    <td>S/. {{ $contrato['monto'] }}</td>
                    <td>{{ $contrato['tasa_interes'] }}%</td>
                    <td>{{ $contrato['plazo'] }}</td>
                    <td>S/. {{ $contrato['total'] }}</td>
                </tr>
            </table>
            <br>
            <span class="section-title">CRONOGRAMA DE PAGOS INDIVIDUALES</span>
            <table>
                <tr>
                    <th>CUOTA</th>
                    <th>FECHA</th>
                    <th>CAPITAL</th>
                    <th>INTERES</th>
                    <th>TOTAL A PAGAR</th>
                </tr>
                @foreach ($contrato['cuotas'] as $cuota)
                    <tr>
                        <td>{{ $cuota->numero_cuota }}</td>
                        <td>{{ \Carbon\Carbon::parse($cuota->fecha_vencimiento)->format('d/m/Y') }}</td>
                        <td>S/. {{ $cuota->monto_capital }}</td>
                        <td>S/. {{ $cuota->monto_interes }}</td>
                        <td>S/. {{ $cuota->monto_total }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
        <br>
        <p class="advertencia">*Estimado cliente EVITE EL PAGO DE INTERES MORATORIO. La mora se calcula sobre la cuota vencida segun la tasa registrada en el prestamo.</p>
        <div class="cuadro">
            <b>CUENTA BCP:</b> 535026353940327<br>
            <b>CCI:</b> 00253510263539403237<br>
            <span style="color:#C00000; font-weight:bold;">IMPORTANTE: TODO PAGO DEBE SER REALIZADO A LA CUENTA BRINDADA. EL ASESOR NO ESTA AUTORIZADO A RECIBIR DINERO FISICO NI VIRTUAL (YAPE/TRANSFERENCIAS)</span><br>
            <b>NRO PARA CONSULTAS:</b> 922 185 917
        </div>
        @if (! $loop->last)
            <div style="page-break-after: always;"></div>
        @endif
    @endforeach
</body>
</html>
