<?php
/*
    Ticket navideño (13 al 17 de diciembre de 2026): logo grande con el
    nombre ZABISU, y una de tres decoraciones al azar por folio:
      11 = Gorrito (gorro de Santa sobre la Z y nevada a los lados)
      12 = Guirnalda (esferas colgando y separadores con estrellas)
      13 = Suéter (bandas tejidas y ZABISU en negativo)
    Todo en negro: la impresora térmica no imprime grises.
    Lo usa includes/decoracion_ticket.php; ?tema=11|12|13 fuerza uno.
*/

const TICKET_NAVIDAD_DESDE = '2026-12-13';
const TICKET_NAVIDAD_HASTA = '2026-12-17';
const TEMAS_NAVIDAD = [11, 12, 13];

// Ancho útil del ticket compacto: 72 mm ≈ 272 px
const NAV_ANCHO = 272;

function esTemaNavidad(int $tema): bool
{
    return in_array($tema, TEMAS_NAVIDAD, true);
}

function temaNavidadDelDia(string $folio): int
{
    $hoy = date('Y-m-d');
    if ($hoy < TICKET_NAVIDAD_DESDE || $hoy > TICKET_NAVIDAD_HASTA) return 0;
    return TEMAS_NAVIDAD[abs(crc32("navidad-" . $folio)) % count(TEMAS_NAVIDAD)];
}

// ── Piezas sueltas ──────────────────────────────────────────────

function navF(float $n): string
{
    return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
}

function navCopo(float $cx, float $cy, float $r, float $grosor = 1.4): string
{
    $s = "";
    for ($a = 0; $a < 180; $a += 60) {
        $dx = $r * cos(deg2rad($a)); $dy = $r * sin(deg2rad($a));
        $s .= "<line x1='" . navF($cx - $dx) . "' y1='" . navF($cy - $dy) . "' x2='" . navF($cx + $dx) . "' y2='" . navF($cy + $dy) . "'/>";
    }
    for ($a = 0; $a < 360; $a += 60) {
        $bx = $cx + .6 * $r * cos(deg2rad($a)); $by = $cy + .6 * $r * sin(deg2rad($a));
        foreach ([-40, 40] as $d) {
            $ex = $bx + .32 * $r * cos(deg2rad($a + $d)); $ey = $by + .32 * $r * sin(deg2rad($a + $d));
            $s .= "<line x1='" . navF($bx) . "' y1='" . navF($by) . "' x2='" . navF($ex) . "' y2='" . navF($ey) . "'/>";
        }
    }
    return "<g stroke='#000' stroke-width='{$grosor}' stroke-linecap='round'>{$s}</g>";
}

function navEstrella(float $cx, float $cy, float $r, string $relleno = "#000"): string
{
    $pts = [];
    for ($i = 0; $i < 10; $i++) {
        $rr = $i % 2 === 0 ? $r : $r * .45;
        $a = deg2rad(-90 + $i * 36);
        $pts[] = navF($cx + $rr * cos($a)) . "," . navF($cy + $rr * sin($a));
    }
    return "<polygon points='" . implode(" ", $pts) . "' fill='{$relleno}'/>";
}

function navEsfera(float $cx, float $cy, float $r, int $motivo): string
{
    $s = "<rect x='" . navF($cx - $r * .35) . "' y='" . navF($cy - $r - 3) . "' width='" . navF($r * .7) . "' height='3' fill='#000'/>"
       . "<circle cx='" . navF($cx) . "' cy='" . navF($cy) . "' r='" . navF($r) . "' fill='#000'/>";
    if ($motivo === 0) {
        $s .= "<path d='M" . navF($cx - $r) . "," . navF($cy) . " q" . navF($r / 2) . ",-" . navF($r / 3) . " " . navF($r) . ",0 t" . navF($r) . ",0' stroke='#fff' stroke-width='1.3' fill='none'/>";
    } elseif ($motivo === 1) {
        $s .= "<circle cx='" . navF($cx - $r * .35) . "' cy='" . navF($cy - $r * .35) . "' r='" . navF($r * .22) . "' fill='#fff'/>";
    } else {
        $s .= navEstrella($cx, $cy, $r * .55, "#fff");
    }
    return $s;
}

function navSvg(int $ancho, int $alto, string $contenido, string $extra = ""): string
{
    return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 {$ancho} {$alto}' style='display:block;width:100%;height:auto{$extra}' aria-hidden='true'>{$contenido}</svg>";
}

// Gorro de Santa que se acomoda sobre la Z del logo (logo de 120 px)
function navGorro(): string
{
    return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 52' aria-hidden='true' style='position:absolute;left:67px;top:13px;width:53px;transform:rotate(14deg)'>"
         . "<path d='M6,40 C10,18 30,4 54,10 C46,16 44,28 46,40 Z' fill='#000'/>"
         . "<rect x='3' y='36' width='48' height='12' rx='6' fill='#fff' stroke='#000' stroke-width='2.6'/>"
         . "<circle cx='55' cy='10' r='7' fill='#fff' stroke='#000' stroke-width='2.6'/></svg>";
}

// Nevada a los lados del logo (rellena el blanco sin alargar el ticket)
function navNevadaLado(bool $derecha): string
{
    $copos = $derecha
        ? [[50, 14, 7], [20, 44, 4.5], [62, 66, 5.5], [28, 96, 7.5], [58, 112, 4]]
        : [[26, 16, 5.5], [58, 38, 7.5], [16, 64, 4], [46, 86, 6], [20, 112, 5]];
    $s = "";
    foreach ($copos as [$x, $y, $r]) $s .= navCopo($x, $y, $r, 1.3);
    return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 76 124' aria-hidden='true' style='display:block;width:76px;height:124px'>{$s}</svg>";
}

function navFilaCopos(int $n = 7): string
{
    $paso = NAV_ANCHO / $n; $s = "";
    for ($i = 0; $i < $n; $i++) $s .= navCopo($paso * $i + $paso / 2, 9, $i % 2 === 0 ? 5.6 : 3.6, 1.3);
    return navSvg(NAV_ANCHO, 18, $s);
}

function navGuirnalda(): string
{
    $w = NAV_ANCHO;
    $d = "M0,6 Q" . ($w / 4) . ",24 " . ($w / 2) . ",8 T{$w},6";
    $s = "<path d='{$d}' stroke='#000' stroke-width='7' fill='none' stroke-dasharray='1.6 1.8'/>"
       . "<path d='{$d}' stroke='#000' stroke-width='2.4' fill='none'/>";
    foreach ([[32, 14, 0], [76, 24, 1], [120, 11, 2], [164, 21, 0], [208, 13, 1], [244, 22, 2]] as [$x, $largo, $m]) {
        $y0 = max(6, min(21, 6 + 14 * abs(sin(M_PI * 2 * $x / $w))));
        $s .= "<line x1='{$x}' y1='" . navF($y0) . "' x2='{$x}' y2='" . navF($y0 + $largo) . "' stroke='#000' stroke-width='1'/>";
        $s .= navEsfera($x, $y0 + $largo + 9, 7, $m);
    }
    return navSvg($w, 50, $s, ";overflow:visible");
}

function navTejido(int $alto = 24): string
{
    $w = NAV_ANCHO; $n = 23; $p = $w / $n;
    $s = "<rect x='0' y='0' width='{$w}' height='{$alto}' fill='#000'/>";
    for ($i = 0; $i < $n; $i++) {
        $s .= "<path d='M" . navF($i * $p) . ",0 l" . navF($p / 2) . ",5 l" . navF($p / 2) . ",-5 z' fill='#fff'/>";
        $s .= "<path d='M" . navF($i * $p) . ",{$alto} l" . navF($p / 2) . ",-5 l" . navF($p / 2) . ",5 z' fill='#fff'/>";
    }
    for ($i = 0; $i < 8; $i++) {
        $x = $w / 8 * $i + $w / 16; $y = $alto / 2;
        if ($i % 2 === 0) {
            foreach ([[0,0],[-3,0],[3,0],[0,-3],[0,3],[-2.4,-2.4],[2.4,2.4],[-2.4,2.4],[2.4,-2.4]] as [$dx, $dy]) {
                $s .= "<rect x='" . navF($x + $dx - 1) . "' y='" . navF($y + $dy - 1) . "' width='2' height='2' fill='#fff'/>";
            }
        } else {
            $s .= "<path d='M" . navF($x) . "," . navF($y - 4) . " l3,4 l-3,4 l-3,-4 z' fill='#fff'/>";
        }
    }
    return navSvg($w, $alto, $s);
}

function navSeparadorEstrellas(): string
{
    $w = NAV_ANCHO;
    $s = "<line x1='0' y1='6' x2='{$w}' y2='6' stroke='#000' stroke-width='1' stroke-dasharray='4 3'/>";
    foreach ([$w * .25, $w * .5, $w * .75] as $x) {
        $s .= "<rect x='" . navF($x - 8) . "' y='0' width='16' height='12' fill='#fff'/>" . navEstrella($x, 6, 5.4);
    }
    return "<div class='nav-sep'>" . navSvg($w, 12, $s) . "</div>";
}

function navLogo(int $px): string
{
    return "<img src='../assets/img/dd.png' alt='Zabisu' style='width:{$px}px;height:{$px}px;display:block;object-fit:contain;flex-shrink:0'>";
}

// ── Lo que usa decoracion_ticket.php ────────────────────────────

function cssNavidadTicket(): string
{
    return "
        @font-face { font-family: 'Alfa Slab One'; src: url('../assets/fonts/alfa-slab-one-400.woff2') format('woff2'); font-display: block; }
        @font-face { font-family: 'Kaushan Script'; src: url('../assets/fonts/kaushan-script-400.woff2') format('woff2'); font-display: block; }
        .nav-marca { font-family: 'Alfa Slab One', Georgia, serif; line-height: 1; color: #000; }
        .nav-mano { font-family: 'Kaushan Script', cursive; }
        .nav-chico { font-size: 11px; font-weight: 800; letter-spacing: 2px; }
        .nav-sep { margin: 7px 0; }
        .nav-folio { margin-top: 8px; }
        .nav-pie { text-align: center; margin-top: 6px; }
        .nav-negativo { background: #000; padding: 5px 8px 3px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .nav-negativo .nav-marca { color: #fff; }
    ";
}

// Versión grande (15-dic): ~24-26 cm por ticket; se pasaba del tamaño de
// papel de la impresora y dejaba una hoja casi en blanco. Se ve con ?nav=grande.
function encabezadoNavidadGrande(int $tema, string $folio, string $fecha): string
{
    $folioHtml = "<div class='nav-folio'><div class='folio'>" . htmlspecialchars($folio) . "</div>"
               . "<div class='small'>" . htmlspecialchars($fecha) . "</div></div>";

    if ($tema === 11) {
        return "<div style='display:flex;justify-content:center;align-items:center'>"
             . navNevadaLado(false)
             . "<div style='position:relative;width:120px;height:120px'>" . navLogo(120) . navGorro() . "</div>"
             . navNevadaLado(true) . "</div>"
             . "<div style='text-align:center'><div class='nav-marca' style='font-size:37px;letter-spacing:3px;margin-top:5px'>ZABISU</div>"
             . "<div class='nav-mano' style='font-size:15px;margin-top:4px'>Feliz Navidad</div></div>"
             . "<div class='line'></div>" . $folioHtml;
    }
    if ($tema === 12) {
        return navGuirnalda()
             . "<div style='display:flex;align-items:center;gap:10px;margin-top:3px'>" . navLogo(90)
             . "<div><div class='nav-marca' style='font-size:35px;letter-spacing:2px'>ZABISU</div>"
             . "<div class='nav-chico' style='margin-top:5px'>COMIDA CASERA</div></div></div>"
             . navSeparadorEstrellas() . $folioHtml;
    }
    if ($tema === 13) {
        return navTejido(24)
             . "<div style='display:flex;align-items:center;justify-content:center;gap:10px;padding:10px 0 8px'>" . navLogo(77)
             . "<div><div class='nav-negativo'><div class='nav-marca' style='font-size:32px;letter-spacing:2px'>ZABISU</div></div>"
             . "<div class='nav-chico' style='margin-top:4px'>EDICIÓN NAVIDEÑA</div></div></div>"
             . navTejido(18) . $folioHtml;
    }
    return "";
}

function separadorNavidadGrande(int $tema): string
{
    return $tema === 12 ? navSeparadorEstrellas() : "<div class='line'></div>";
}

function pieNavidadGrande(int $tema): string
{
    if ($tema === 11) {
        return "<div class='line'></div>" . navFilaCopos()
             . "<div class='nav-pie nav-chico' style='letter-spacing:1px'>GRACIAS POR COMER CON NOSOTROS</div>";
    }
    if ($tema === 12) {
        return navSeparadorEstrellas()
             . "<div class='nav-pie'><div class='nav-mano' style='font-size:19px'>¡Feliz Navidad!</div>"
             . "<div class='nav-chico' style='letter-spacing:1px;margin-top:2px'>TE DESEA TODO EL EQUIPO ZABISU</div></div>";
    }
    if ($tema === 13) {
        return "<div class='line'></div>"
             . "<div class='nav-pie' style='font-size:12px;font-weight:800;letter-spacing:1px;margin:0 0 6px'>¡JO, JO, JO! BUEN PROVECHO</div>"
             . navTejido(18);
    }
    return "";
}

// ── Versión corta (la que se imprime): mide casi lo mismo que el ticket normal ──

function navidadGrande(): bool
{
    return ($_GET["nav"] ?? "") === "grande";
}

// Gorro chico para el logo de 80 px
function navGorroChico(): string
{
    return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 52' aria-hidden='true' style='position:absolute;left:40px;top:7px;width:32px;transform:rotate(14deg)'>"
         . "<path d='M6,40 C10,18 30,4 54,10 C46,16 44,28 46,40 Z' fill='#000'/>"
         . "<rect x='3' y='36' width='48' height='12' rx='6' fill='#fff' stroke='#000' stroke-width='3'/>"
         . "<circle cx='55' cy='10' r='7' fill='#fff' stroke='#000' stroke-width='3'/></svg>";
}

// Guirnalda delgada: ~7 mm
function navGuirnaldaChica(): string
{
    $w = NAV_ANCHO;
    $s = "<path d='M0,4 H{$w}' stroke='#000' stroke-width='5' fill='none' stroke-dasharray='1.4 1.6'/>"
       . "<path d='M0,4 H{$w}' stroke='#000' stroke-width='1.8' fill='none'/>";
    foreach ([[24, 0], [78, 1], [136, 2], [194, 0], [248, 1]] as [$x, $m]) {
        $s .= navEsfera($x, 14.5, 6, $m);
    }
    return navSvg($w, 21, $s);
}

// Copos en la esquina del encabezado (al lado de ZABISU, no gasta papel)
function navCoposEsquina(): string
{
    $s = navCopo(30, 8, 6, 1.3) . navCopo(12, 22, 4, 1.2) . navCopo(32, 34, 4.5, 1.2) . navCopo(14, 48, 5.5, 1.3) . navCopo(32, 62, 3.5, 1.1);
    return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 70' aria-hidden='true' style='display:block;width:40px;height:70px'>{$s}</svg>";
}

function navFilaCoposChica(): string
{
    $n = 9; $paso = NAV_ANCHO / $n; $s = "";
    for ($i = 0; $i < $n; $i++) $s .= navCopo($paso * $i + $paso / 2, 6, $i % 2 === 0 ? 4.5 : 3, 1.2);
    return navSvg(NAV_ANCHO, 12, $s);
}

// Logo (72 px ≈ 19 mm) con ZABISU, folio y fecha al lado, como el ticket normal
function navRenglonMarca(int $tema, string $folio, string $fecha): string
{
    $logo = "<div style='position:relative;width:72px;height:72px;flex-shrink:0'>" . navLogo(72)
          . ($tema === 11 ? navGorroChico() : "") . "</div>";
    $marca = "<div class='nav-marca' style='font-size:30px;letter-spacing:1px'>ZABISU</div>";
    if ($tema === 13) $marca = "<div class='nav-negativo' style='display:inline-block;padding:3px 6px 1px'>{$marca}</div>";
    $copos = $tema === 11 ? "<div style='position:absolute;right:0;top:0'>" . navCoposEsquina() . "</div>" : "";
    return "<div style='position:relative;display:flex;align-items:center;gap:8px'>{$copos}{$logo}<div style='min-width:0'>{$marca}"
         . "<div class='folio' style='font-size:15px;margin-top:4px;white-space:nowrap'>" . htmlspecialchars($folio) . "</div>"
         . "<div class='small'>" . htmlspecialchars($fecha) . "</div></div></div>";
}

function encabezadoNavidad(int $tema, string $folio, string $fecha): string
{
    if (navidadGrande()) return encabezadoNavidadGrande($tema, $folio, $fecha);
    if ($tema === 12) return navGuirnaldaChica() . navRenglonMarca($tema, $folio, $fecha);
    if ($tema === 13) return "<div style='margin-bottom:4px'>" . navTejido(12) . "</div>" . navRenglonMarca($tema, $folio, $fecha);
    return navRenglonMarca($tema, $folio, $fecha);
}

function separadorNavidad(int $tema): string
{
    return navidadGrande() ? separadorNavidadGrande($tema) : "<div class='line'></div>";
}

// Pie de un solo renglón
function pieNavidad(int $tema): string
{
    if (navidadGrande()) return pieNavidadGrande($tema);
    // Sin pie: cada milímetro cuenta para no pasarse del papel
    return "";
}
