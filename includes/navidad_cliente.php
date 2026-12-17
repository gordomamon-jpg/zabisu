<?php
/*
    Toque navideño del cliente: menú, pago y confirmación (16-dic-2026 al 4-ene-2027):
      · Nevada de gis: copos tenues que caen solo sobre el encabezado.
        Sin animación si el teléfono pide "reducir movimiento".
      · Ramita de pino a trazo de gis con una esfera naranja, colgando
        en la esquina derecha del encabezado.
    Solo decoración (aria-hidden, sin clics). Se apaga sola tras la fecha.
    ?navidad=1 la fuerza para revisar fuera de fechas.
*/

const NAVIDAD_CLIENTE_DESDE = '2026-12-16';
const NAVIDAD_CLIENTE_HASTA = '2027-01-04';

function navidadClienteActiva(): bool
{
    if (isset($_GET['navidad']) && $_GET['navidad'] === '1') return true;
    $hoy = date('Y-m-d');
    return $hoy >= NAVIDAD_CLIENTE_DESDE && $hoy <= NAVIDAD_CLIENTE_HASTA;
}

// Nevada: posiciones fijas (no al azar) para que no "brinque" entre cargas
function navidadNevada(bool $pagina = false): string
{
    // [izquierda %, tamaño px, duración s, retraso s, opacidad]
    $copos = [
        [6, 3, 9, -2, .22], [14, 2, 11, -7, .16], [23, 4, 10, -4, .18],
        [31, 2, 12, -9, .14], [40, 3, 9.5, -1, .2], [48, 2, 11.5, -6, .15],
        [57, 3, 10.5, -3, .19], [65, 2, 12.5, -10, .14], [72, 4, 9, -5, .17],
        [80, 2, 11, -8, .16], [88, 3, 10, -2.5, .2], [95, 2, 12, -6.5, .14],
    ];
    if ($pagina) {
        // Pantalla de vacaciones: copos por toda la pantalla, un poco más
        $copos = array_merge($copos, [
            [3, 3, 14, -3, .18], [19, 4, 16, -11, .15], [36, 3, 13, -6, .2],
            [52, 4, 15, -1, .16], [61, 3, 14.5, -12, .18], [76, 3, 13.5, -4, .2],
            [84, 4, 16.5, -9, .14], [92, 3, 15, -13, .17],
        ]);
    }
    $h = '<div class="nv-nieve' . ($pagina ? ' nv-nieve--pagina' : '') . '" aria-hidden="true">';
    foreach ($copos as [$x, $t, $d, $r, $o]) {
        $h .= "<i style=\"left:{$x}%;width:{$t}px;height:{$t}px;opacity:{$o};"
            . "animation-duration:{$d}s;animation-delay:{$r}s\"></i>";
    }
    return $h . '</div>';
}

// Ramita de pino colgando con su esfera
function navidadRamita(): string
{
    return <<<SVG
<svg class="nv-ramita" viewBox="0 0 120 100" aria-hidden="true" focusable="false">
  <g fill="none" stroke="#A5A29B" stroke-linecap="round" filter="url(#pz-tinta)">
    <path d="M118 4 C96 12 70 20 44 30" stroke-width="2.4"/>
    <path d="M92 12 C84 22 76 32 70 40" stroke-width="1.8"/>
    <path d="M112.7 5.9l7.4 -12.5M112.7 5.9l13.6 5.1M107.4 7.7l7.2 -12.1M107.4 7.7l13.1 4.9M102.1 9.6l6.9 -11.7M102.1 9.6l12.7 4.8M96.9 11.4l6.7 -11.2M96.9 11.4l12.2 4.6M91.6 13.3l6.4 -10.8M91.6 13.3l11.8 4.4M86.3 15.1l6.2 -10.4M86.3 15.1l11.3 4.3M81.0 17.0l5.9 -10.0M81.0 17.0l10.9 4.1M75.7 18.9l5.7 -9.6M75.7 18.9l10.4 3.9M70.4 20.7l5.4 -9.2M70.4 20.7l10.0 3.8M65.1 22.6l5.2 -8.8M65.1 22.6l9.5 3.6M59.9 24.4l4.9 -8.3M59.9 24.4l9.1 3.4M54.6 26.3l4.7 -7.9M54.6 26.3l8.6 3.2M49.3 28.1l4.5 -7.5M49.3 28.1l8.2 3.1" stroke-width="1.4" opacity=".8"/>
    <path d="M88.3 16.7l-0.3 -9.2M88.3 16.7l9.1 -1.9M84.7 21.3l-0.3 -8.5M84.7 21.3l8.3 -1.7M81.0 26.0l-0.2 -7.7M81.0 26.0l7.6 -1.6M77.3 30.7l-0.2 -7.0M77.3 30.7l6.9 -1.4M73.7 35.3l-0.2 -6.2M73.7 35.3l6.1 -1.3" stroke-width="1.2" opacity=".7"/>
  </g>
  <g class="nv-esfera">
  <path d="M74 21 C73 36 75 50 74 62" fill="none" stroke="#C49A6C" stroke-width="1" opacity=".75"/>
  <rect x="70.5" y="60" width="7" height="5" rx="1" fill="#C49A6C"/>
  <circle cx="74" cy="76" r="12" fill="#FF7A00"/>
  <path d="M66 72 a9 9 0 0 1 6 -6" fill="none" stroke="#ECEBE7" stroke-width="1.8" stroke-linecap="round" opacity=".5"/>
  </g>
</svg>
SVG;
}

// Lucecitas sobre el hilo del letrero (pantalla de vacaciones).
// El hilo va de (100,4) a (22,56) y a (178,56) en un cuadro de 200×60
// que mide 210×46 px: se colocan en % para seguir la línea.
function navidadLuces(): string
{
    $h = '<span class="nv-luces" aria-hidden="true">';
    $n = 0;
    foreach ([-1, 1] as $lado) {
        foreach ([.22, .42, .62, .82] as $t) {
            $x = (100 + 78 * $t * $lado) / 200 * 100;
            $y = (4 + 52 * $t) / 60 * 100;
            $tono = ($n++ % 2) ? 'nv-luz--gis' : 'nv-luz--naranja';
            $h .= sprintf('<i class="nv-luz %s" style="left:%.1f%%;top:%.1f%%;animation-delay:%.1fs"></i>',
                $tono, $x, $y, ($n % 4) * .45);
        }
    }
    return $h . '</span>';
}

// Destellos de gis (estrellitas de 4 picos) alrededor del letrero
function navidadDestellos(): string
{
    $h = '';
    foreach ([[9, 104, 14, 0], [86, 92, 11, 1.1], [16, 210, 9, 2.0], [80, 196, 13, .6]] as [$x, $y, $t, $r]) {
        $h .= "<svg class=\"nv-destello\" style=\"left:{$x}%;top:{$y}px;width:{$t}px;height:{$t}px;animation-delay:{$r}s\""
            . ' viewBox="0 0 20 20" aria-hidden="true"><path d="M10 0 Q11 9 20 10 Q11 11 10 20 Q9 11 0 10 Q9 9 10 0Z" fill="#ECEBE7"/></svg>';
    }
    return $h;
}
