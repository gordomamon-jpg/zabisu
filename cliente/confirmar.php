<?php
require_once "../config/db.php";
require_once "../includes/opciones_plato.php";
require_once "../includes/canal_whatsapp.php";
require_once "../includes/modo_notificacion.php";
require_once "../includes/diseno.php";

$folio = trim($_GET["folio"] ?? "");

// Folio vacío o que no existe: en el diseño nuevo, pantalla de aviso en vez de texto suelto
function confPedidoNoEncontrado(bool $disenoNuevo, string $textoViejo): void
{
    if (!$disenoNuevo) die($textoViejo);
    require_once "../includes/pz_aviso.php";
    pzPantallaAviso([
        "titulo"   => "No encontramos tu pedido",
        "letrero"  => "¿Folio?",
        "letrero2" => "Revisa el enlace",
        "texto"    => "El enlace no trae un folio válido. Busca tu pedido con el folio que te dimos al confirmarlo.",
        "botones"  => [
            ["texto" => "Buscar mi pedido", "url" => "estado_pedido.php", "tipo" => "principal"],
            ["texto" => "Ver el menú", "url" => "menu.php", "tipo" => "contorno"],
        ],
    ]);
    exit;
}

if ($folio === "") {
    confPedidoNoEncontrado($disenoNuevo, "No se recibió un pedido válido.");
}

/*
    1. Obtener pedido principal con horario y ubicación
*/
$sqlPedido = "SELECT
                p.*,
                h.hora_entrega,
                u.nombre_ubicacion,
                u.tipo AS tipo_ubicacion
              FROM pedidos p
              INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
              INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
              WHERE p.folio = :folio
              LIMIT 1";
$stmtPedido = $conexion->prepare($sqlPedido);
$stmtPedido->bindParam(":folio", $folio);
$stmtPedido->execute();
$pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

if (!$pedido) {
    confPedidoNoEncontrado($disenoNuevo, "No se encontró el pedido.");
}

$id_pedido = (int)$pedido["id_pedido"];

/*
    2. Obtener menús del pedido
*/
$sqlMenus = "SELECT *
             FROM pedido_menus
             WHERE id_pedido = :id_pedido
             ORDER BY numero_menu ASC";
$stmtMenus = $conexion->prepare($sqlMenus);
$stmtMenus->bindParam(":id_pedido", $id_pedido, PDO::PARAM_INT);
$stmtMenus->execute();
$menusPedido = $stmtMenus->fetchAll(PDO::FETCH_ASSOC);

/*
    3. Obtener extras del pedido
*/
$sqlExtras = "SELECT * FROM pedido_extras WHERE id_pedido = :id_pedido ORDER BY id_extra ASC";
$stmtExtras = $conexion->prepare($sqlExtras);
$stmtExtras->bindParam(":id_pedido", $id_pedido, PDO::PARAM_INT);
$stmtExtras->execute();
$extrasConfirmar = $stmtExtras->fetchAll(PDO::FETCH_ASSOC);

/*
    4. Obtener detalle de cada menú
*/
$detallePorMenu = [];

$sqlDetalle = "SELECT *
               FROM detalle_pedido
               WHERE id_pedido_menu = :id_pedido_menu
               ORDER BY id_detalle ASC";
$stmtDetalle = $conexion->prepare($sqlDetalle);

foreach ($menusPedido as $menu) {
    $stmtDetalle->bindParam(":id_pedido_menu", $menu["id_pedido_menu"], PDO::PARAM_INT);
    $stmtDetalle->execute();
    $detallePorMenu[$menu["id_pedido_menu"]] = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);
}

$sqlPrecios = "SELECT nombre_menu, precio FROM tipos_menu WHERE activo = 1";
$stmtPrecios = $conexion->prepare($sqlPrecios);
$stmtPrecios->execute();
$preciosMenus = [];
foreach ($stmtPrecios->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $preciosMenus[$r["nombre_menu"]] = (float)$r["precio"];
}

function agruparDetallePorCategoria($detalles)
{
    $agrupado = [];

    foreach ($detalles as $detalle) {
        $agrupado[$detalle["categoria"]][] = nombreConOpcion($detalle);
    }

    return $agrupado;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="../assets/js/pwa.js?v=2"></script>
    <title>Pedido confirmado | Zabisu</title>
    <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#FF7A00">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Zabisu">
    <link rel="apple-touch-icon" href="../assets/img/app/cliente-180.png">
    <link rel="stylesheet" href="../assets/css/styles.css?v=8">
    <link rel="stylesheet" href="../assets/css/cliente-rediseno.css?v=4">
    <style>
    *, *::before, *::after { box-sizing: border-box; }

    /* ── Rediseño: tipografía, marca sólida, vidrio y atmósfera ── */
    body, button, input, textarea, select {
        font-family: 'Instrument Sans', Arial, sans-serif;
    }
    body { position: relative; background: var(--zb-negro) !important; }
    body::before {
        content: '';
        position: fixed; inset: 0; z-index: -1; pointer-events: none;
        background:
            radial-gradient(36vw 30vh at 8% 4%,    rgba(var(--zb-naranja-rgb), .12), transparent 68%),
            radial-gradient(30vw 26vh at 100% 46%, rgba(var(--zb-naranja-rgb), .07), transparent 65%),
            radial-gradient(36vw 30vh at 4% 94%,   rgba(var(--zb-naranja-rgb), .07), transparent 65%),
            var(--zb-negro);
    }
    body::after {
        content: '';
        position: fixed; inset: 0; z-index: -1; pointer-events: none; opacity: .4; mix-blend-mode: overlay;
        background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='120' height='120'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='2' stitchTiles='stitch'/><feColorMatrix type='matrix' values='0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 0.05 0'/></filter><rect width='100%25' height='100%25' filter='url(%23n)'/></svg>");
    }

    .contenedor {
        background: rgba(30,24,20,.28) !important;
        backdrop-filter: blur(22px) saturate(160%);
        -webkit-backdrop-filter: blur(22px) saturate(160%);
        box-shadow: inset 0 1px 0 rgba(247,236,220,.14) !important;
    }
    .conf-hero {
        background: rgba(30,24,20,.16) !important;
        backdrop-filter: blur(18px) saturate(160%);
        -webkit-backdrop-filter: blur(18px) saturate(160%);
    }
    .conf-canal { text-align: center; }
    .conf-canal__titulo { margin: 0 0 6px; font-weight: 800; font-size: 16px; color: var(--zb-crema); }
    .conf-canal__texto  { margin: 0 0 14px; font-size: 14px; line-height: 1.5; color: rgba(247,236,220,.8); }
    .conf-canal__btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        width: 100%; padding: 14px 18px; border-radius: 16px;
        background: var(--zb-naranja); color: #0a0908; font-weight: 800; font-size: 15px;
        text-decoration: none; box-shadow: 0 8px 22px rgba(var(--zb-naranja-rgb), .3);
    }
    .conf-canal__btn:active { transform: scale(.98); }
    .conf-aviso-correo {
        border-color: rgba(var(--zb-naranja-rgb), .55) !important;
        background: rgba(var(--zb-naranja-rgb), .08) !important;
    }
    .conf-aviso-correo__titulo { margin: 0 0 8px; font-weight: 800; font-size: 16px; color: var(--zb-crema); }
    .conf-aviso-correo__texto  { margin: 0 0 8px; font-size: 14px; line-height: 1.5; color: rgba(247,236,220,.85); word-break: break-word; }
    .conf-aviso-correo__texto:last-child { margin-bottom: 0; }
    .conf-aviso-correo strong { color: var(--zb-crema); }
    .conf-card {
        backdrop-filter: blur(16px) saturate(150%);
        -webkit-backdrop-filter: blur(16px) saturate(150%);
    }
    .md-hero__marca {
        font-weight: 800;
        letter-spacing: -.02em;
        background: none !important;
        -webkit-background-clip: initial !important;
        background-clip: initial !important;
        -webkit-text-fill-color: var(--zb-crema) !important;
        color: var(--zb-crema) !important;
        text-shadow: 0 0 40px rgba(var(--zb-naranja-rgb), .5);
    }
    .md-hero__logo { filter: drop-shadow(0 0 26px rgba(var(--zb-naranja-rgb), .6)) !important; }
    .md-hero__tagline {
        font-family: 'Instrument Serif', serif;
        font-style: italic;
        font-size: 16px;
        color: var(--zb-naranja);
        margin: 4px 0 0;
    }

    /* ── Hero de confirmación ── */
    .conf-hero {
        position: relative;
        overflow: hidden;
        text-align: center;
        padding: 40px 24px 32px;
        margin-bottom: 18px;
        border-radius: 26px;
        background:
            radial-gradient(ellipse at 50% 0%, rgba(255,122,0,.22) 0%, transparent 65%),
            linear-gradient(180deg, rgba(255,122,0,.08) 0%, rgba(12,12,15,.7) 100%);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.12), 0 12px 30px -18px rgba(0,0,0,.5);
    }

    /* Checkmark animado */
    .conf-check { display: flex; justify-content: center; margin-bottom: 20px; }
    .conf-check svg { overflow: visible; }
    .conf-check__circle {
        fill: none; stroke: #4ac86e; stroke-width: 3;
        stroke-dasharray: 166; stroke-dashoffset: 166;
        animation: conf-circle .5s cubic-bezier(.65,0,.45,1) .1s forwards;
    }
    .conf-check__tick {
        fill: none; stroke: #4ac86e; stroke-width: 3;
        stroke-linecap: round; stroke-linejoin: round;
        stroke-dasharray: 48; stroke-dashoffset: 48;
        animation: conf-tick .35s cubic-bezier(.65,0,.45,1) .55s forwards;
    }
    @keyframes conf-circle {
        to { stroke-dashoffset: 0; }
    }
    @keyframes conf-tick {
        to { stroke-dashoffset: 0; }
    }

    .conf-titulo {
        font-size: 26px; font-weight: 900; color: #fff;
        margin: 0 0 6px; letter-spacing: -.4px;
        animation: conf-fadein .4s ease .7s both;
    }
    .conf-subtitulo {
        font-size: 13px; color: rgba(255,255,255,.4);
        margin: 0 0 22px;
        animation: conf-fadein .4s ease .8s both;
    }
    .conf-folio-wrap {
        display: inline-block;
        background: rgba(255,122,0,.1);
        border: 1px solid rgba(255,122,0,.3);
        border-radius: 18px;
        padding: 12px 24px;
        margin-bottom: 20px;
        animation: conf-popin .45s cubic-bezier(.34,1.56,.64,1) .85s both;
    }
    .conf-folio-label {
        font-size: 10px; font-weight: 700; letter-spacing: 2px;
        text-transform: uppercase; color: rgba(255,122,0,.6);
        display: block; margin-bottom: 4px;
    }
    .conf-folio-num {
        font-size: 22px; font-weight: 900; color: #ff7a00;
        letter-spacing: 1px;
    }
    .conf-pills {
        display: flex; justify-content: center; flex-wrap: wrap;
        gap: 8px;
        animation: conf-fadein .4s ease 1s both;
    }
    .conf-pill {
        display: inline-flex; align-items: center; gap: 5px;
        background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.09);
        border-radius: 999px; padding: 6px 14px;
        font-size: 13px; font-weight: 600; color: rgba(255,255,255,.7);
    }

    @keyframes conf-fadein {
        from { opacity: 0; transform: translateY(8px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    @keyframes conf-popin {
        from { opacity: 0; transform: scale(.88); }
        to   { opacity: 1; transform: scale(1); }
    }

    /* ── Cuerpo ── */
    .conf-body {
        max-width: 560px;
        margin: 0 auto;
        padding: 0 16px 48px;
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    /* ── Tarjetas ── */
    .conf-card {
        background: rgba(255,255,255,.055);
        border: 1px solid rgba(247,236,220,.14);
        border-radius: 22px;
        padding: 20px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.12), 0 12px 30px -18px rgba(0,0,0,.5);
    }
    .conf-card__titulo {
        font-size: 12px; font-weight: 700; letter-spacing: 2px;
        text-transform: uppercase; color: rgba(255,255,255,.3);
        margin: 0 0 14px;
    }

    /* Grid de datos */
    .conf-datos {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px 12px;
    }
    .conf-dato__label {
        font-size: 11px; color: rgba(255,255,255,.3);
        font-weight: 600; letter-spacing: .5px;
        text-transform: uppercase; display: block; margin-bottom: 3px;
    }
    .conf-dato__val {
        font-size: 14px; font-weight: 700; color: #e0e0e0;
    }
    .conf-dato__val--pagado { color: #4ac86e; }
    .conf-dato__val--pendiente { color: #facc15; }
    .conf-obs {
        margin-top: 14px; padding-top: 14px;
        border-top: 1px solid rgba(255,255,255,.06);
        font-size: 13px; color: rgba(255,255,255,.5);
    }
    .conf-obs strong { color: rgba(255,255,255,.7); }

    /* Líneas de detalle */
    .conf-linea {
        display: flex; justify-content: space-between; align-items: baseline;
        padding: 7px 0; border-bottom: 1px solid rgba(255,255,255,.05);
        gap: 12px;
    }
    .conf-linea:last-child { border-bottom: none; padding-bottom: 0; }
    .conf-linea__cat { font-size: 12px; color: rgba(255,255,255,.35); flex-shrink: 0; }
    .conf-linea__val { font-size: 13px; color: #ccc; text-align: right; }
    .conf-menu-header {
        display: flex; justify-content: space-between; align-items: center;
        margin-bottom: 10px; padding-bottom: 10px;
        border-bottom: 1px solid rgba(255,255,255,.07);
    }
    .conf-menu-header__nombre { font-size: 13px; font-weight: 700; color: rgba(255,255,255,.6); }
    .conf-menu-header__precio { font-size: 14px; font-weight: 800; color: #ff7a00; }
    .conf-menu-sep { margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,.05); }

    /* Total */
    .conf-card--total {
        display: flex; justify-content: space-between; align-items: center;
        background: rgba(255,122,0,.07); border-color: rgba(255,122,0,.2);
    }
    .conf-total-label { font-size: 15px; font-weight: 700; color: rgba(255,255,255,.5); }
    .conf-total-val   { font-size: 32px; font-weight: 900; color: #ff7a00; letter-spacing: -1px; }

    /* Feedback */
    .conf-feedback__estrellas {
        display: flex; gap: 8px; justify-content: center; margin-bottom: 14px;
    }

    /* Acciones finales */
    .conf-acciones {
        display: flex; flex-direction: column; gap: 10px;
        text-align: center;
    }
    .conf-wa {
        display: inline-flex; align-items: center; justify-content: center;
        gap: 8px; background: #25d366; color: #fff; text-decoration: none;
        font-size: 15px; font-weight: 700; padding: 14px 24px;
        border-radius: 999px; transition: opacity .15s;
    }
    .conf-wa:active { opacity: .85; }
    .conf-btn-nuevo {
        display: inline-block; color: rgba(255,255,255,.4);
        text-decoration: none; font-size: 14px; font-weight: 600;
        padding: 10px; transition: color .15s;
    }
    .conf-btn-nuevo:hover { color: rgba(255,255,255,.7); }
    .conf-correo {
        font-size: 12px; color: rgba(255,255,255,.25);
        line-height: 1.5;
    }
    .conf-correo strong { color: rgba(255,255,255,.4); }
    </style>
    <?php if ($disenoNuevo): ?>
    <link rel="preload" href="../assets/fonts/kaushan-script-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="../assets/fonts/alfa-slab-one-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="../assets/css/menu-pizarron.css?v=2">
    <link rel="stylesheet" href="../assets/css/cliente-pizarron.css?v=7">
    <link rel="stylesheet" href="../assets/css/cliente-fluido.css?v=1">
    <?php require_once "../includes/navidad_cliente.php"; $pcNavidad = navidadClienteActiva(); ?>
    <?php if ($pcNavidad): ?><link rel="stylesheet" href="../assets/css/navidad-cliente.css?v=2"><?php endif; ?>
    <?php endif; ?>
</head>
<body<?php echo $disenoNuevo ? ' class="pz pz-cliente"' : ''; ?>>
<?php if ($disenoNuevo) require "../includes/pz_filtros.php"; ?>

<!-- ── Marca de agua fija ── -->
<img class="zb-marca-watermark" src="../assets/img/LOGO_BLANCO.png" alt="">

<?php
$esPagoEfectivo    = ($pedido["metodo_pago"] ?? "") !== "Transferencia";
$estadoPagoClass   = str_contains(strtolower($pedido["estado_pago"] ?? ""), "pagado") ? "conf-dato__val--pagado" : "conf-dato__val--pendiente";
$waPath            = "M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z";
?>

<div class="contenedor<?php echo !empty($pcNavidad) ? ' nv' : ''; ?>">

<!-- ══ HERO ══════════════════════════════════════════════════ -->
<?php if ($disenoNuevo): ?>
<?php if ($pcNavidad) echo navidadNevada(); ?>
<header class="pz-cab">
    <?php if ($pcNavidad) echo navidadRamita(); ?>
    <a class="pz-marca" href="menu.php" aria-label="Zabisu, ver el menú del día">
        <img src="../assets/img/LOGO_N_128.png" alt="">
        <div>
            <span class="pz-marca__nombre">Zabisu</span>
            <span class="pz-marca__lema">Sabor y Servicio</span>
        </div>
    </a>
</header>
<h1 class="pz-titulo pc-titulo-anim"><span class="pz-pincel"><span>¡Pedido confirmado!</span></span></h1>
<p class="pc-sub"><?php echo $esPagoEfectivo ? "Pagarás al recibir tu pedido." : "Tu pago está en revisión; te avisamos al validarlo."; ?></p>
<div class="pz-boleto pc-boleto">
    <span class="pc-sello" aria-hidden="true">
        <svg viewBox="0 0 100 100">
            <circle cx="50" cy="50" r="46" fill="none" stroke="currentColor" stroke-width="4"/>
            <circle cx="50" cy="50" r="39" fill="none" stroke="currentColor" stroke-width="1.6"/>
            <path d="M28 52 L44 67 L73 34" fill="none" stroke="currentColor" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </span>
    <div class="pz-boleto__papel">
        <span class="pz-boleto__ojo" aria-hidden="true"></span>
        <p class="pz-boleto__titulo">Folio <b class="pc-folio"><?php echo htmlspecialchars($pedido["folio"]); ?></b></p>
        <hr class="pz-boleto__corte">
        <p><b><?php echo htmlspecialchars($pedido["nombre_ubicacion"]); ?></b></p>
        <p>Entrega a las <b><?php echo date("g:i", strtotime($pedido["hora_entrega"])) . " " . (date("A", strtotime($pedido["hora_entrega"])) === "AM" ? "am" : "pm"); ?></b></p>
        <?php
        $pcTel       = preg_replace('/\D/', '', $pedido["telefono"] ?? "");
        $pcTelBonito = strlen($pcTel) === 10 ? substr($pcTel, 0, 2) . " " . substr($pcTel, 2, 4) . " " . substr($pcTel, 6) : $pcTel;
        $pcAvisoWA   = MODO_NOTIFICACION === 'api' && empty($pedido["correo_cliente"]) && strlen($pcTel) === 10 && !preg_match('/^0+$/', $pcTel);
        ?>
        <?php if ($pcAvisoWA): ?>
        <hr class="pz-boleto__corte">
        <div class="pc-avisos">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1s-.5-.1-.7.1-.8 1-1 1.2-.4.2-.7.1a8.2 8.2 0 0 1-4-3.5c-.3-.5.3-.5.9-1.6.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4s-1 1-1 2.5 1 2.9 1.2 3.1 2 3.1 5 4.4c1.9.8 2.6.9 3.5.7.6-.1 1.8-.7 2-1.4s.3-1.3.2-1.4l-.4-.4ZM12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Z"/></svg>
            <p>Te avisamos por WhatsApp al <b class="pc-nowrap"><?php echo htmlspecialchars($pcTelBonito); ?></b>: la confirmación y cuando lleguemos. Te escribimos como <b>Zabisu</b> desde el <span class="pc-nowrap">220 680 9490</span>.</p>
        </div>
        <?php elseif (!empty($pedido["correo_cliente"])): ?>
        <hr class="pz-boleto__corte">
        <div class="pc-avisos">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6 8.5 7 8.5-7"/></svg>
            <p>Te avisamos por correo a <b><?php echo htmlspecialchars($pedido["correo_cliente"]); ?></b>. Si no lo ves, búscalo en <b>Spam</b> o <b>Promociones</b>.</p>
        </div>
        <?php endif; ?>
    </div>
</div>
<!-- Avisos en este celular (notificaciones push). Lo muestra el JS según el celular. -->
<section class="pc-push" id="pc-push" data-folio="<?php echo htmlspecialchars($pedido["folio"]); ?>" hidden>
    <span class="pc-push__ico" aria-hidden="true">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
    </span>
    <div class="pc-push__texto">
        <div data-estado="pedir">
            <p class="pc-push__titulo">¿Te avisamos en este celular?</p>
            <p>Te llega una notificación cuando suba el menú del día y cuando confirmemos tu pedido, recibamos tu pago y lleguemos a tu punto.</p>
            <button type="button" class="pc-push__btn" id="pc-push-btn">Activar avisos</button>
        </div>
        <div data-estado="activo" hidden>
            <p class="pc-push__titulo">Avisos activados</p>
            <p>Te avisaremos en este celular del menú del día y de tus pedidos.</p>
        </div>
        <div data-estado="bloqueado" hidden>
            <p class="pc-push__titulo">Los avisos están bloqueados</p>
            <p>Para recibirlos, permite las notificaciones de Zabisu en los ajustes de tu celular.</p>
        </div>
        <p class="pc-push__error" hidden>No pudimos activarlos. Intenta de nuevo en un momento.</p>
    </div>
</section>

<!-- Invitación a instalar la app: tarjeta chica (siempre que se pueda instalar) -->
<section class="pc-app" id="pc-app" hidden>
    <span class="pc-app__ico"><img src="../assets/img/app/cliente-192.png" alt="" width="44" height="44"></span>
    <div class="pc-app__texto">
        <p class="pc-app__titulo">Instala la app de Zabisu</p>
        <p>Avisos del menú del día y de tu pedido</p>
    </div>
    <button type="button" class="pc-app__btn" data-app-abrir>Instalar</button>
</section>

<!-- Invitación a instalar la app: hoja que sube (máx. una vez por semana) -->
<dialog class="pc-hoja" id="pc-app-hoja" aria-labelledby="pc-hoja-titulo">
    <div class="pc-hoja__asa" aria-hidden="true"></div>

    <div data-paso="invitar">
        <span class="pc-hoja__cinta">¡Nueva app!</span>
        <div class="pc-hoja__cabeza">
            <div class="pc-hoja__app">
                <img src="../assets/img/app/cliente-192.png" alt="" width="84" height="84">
                <span>Zabisu</span>
            </div>
            <div>
                <h2 class="pc-hoja__titulo" id="pc-hoja-titulo">Instala la app de Zabisu</h2>
                <ul class="pc-hoja__etiquetas">
                    <li>Gratis</li><li>Sin tienda de apps</li><li>Casi no ocupa espacio</li>
                </ul>
            </div>
        </div>
        <p class="pc-hoja__nota">
            <svg width="20" height="16" viewBox="0 0 30 22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M27 18C18 19 10 14 7 4"/><path d="M3 8l4-5 4 5"/></svg>
            queda en tu celular junto a tus otras apps
        </p>
        <ul class="pc-hoja__lista">
            <li><span aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg></span>Te avisamos cuando suba el menú del día</li>
            <li><span aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></span>Y cuando tu pedido llegue a tu punto</li>
            <li><span aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9z"/></svg></span>Se abre directo al menú, a pantalla completa</li>
        </ul>
        <div class="pc-hoja__acciones">
            <button type="button" class="pc-hoja__btn" data-app-instalar>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
                <span>Instalar la app</span>
            </button>
            <button type="button" class="pc-hoja__luego" data-app-ahora-no>Ahora no</button>
        </div>
    </div>

    <div data-paso="ios" hidden>
        <div class="pc-hoja__cabeza pc-hoja__cabeza--chica">
            <img class="pc-hoja__app-chica" src="../assets/img/app/cliente-192.png" alt="" width="60" height="60">
            <div>
                <h2 class="pc-hoja__titulo">Instala la app en 3 toques</h2>
                <p class="pc-hoja__sub" id="pc-ios-sub">Desde Safari, solo una vez.</p>
            </div>
        </div>
        <ol class="pc-pasos">
            <li>
                <p><b>1.</b> <span id="pc-ios-paso1">Toca Compartir, abajo al centro</span></p>
                <div class="pc-pasos__barra" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m15 18-6-6 6-6"/></svg>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5A5A5E" stroke-width="2" stroke-linecap="round"><path d="m9 18 6-6-6-6"/></svg>
                    <span class="pc-pasos__marca"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 7 4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg></span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h6a2 2 0 0 1 2 2v12a2 2 0 0 0-2-2H4zM20 5h-6a2 2 0 0 0-2 2v12a2 2 0 0 1 2-2h6z"/></svg>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="11" height="11" rx="2"/><rect x="9" y="9" width="11" height="11" rx="2"/></svg>
                </div>
            </li>
            <li>
                <p><b>2.</b> Baja y elige "Agregar a inicio"</p>
                <div class="pc-pasos__fila pc-pasos__fila--marca" aria-hidden="true">
                    Agregar a inicio
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8v8M8 12h8"/></svg>
                </div>
            </li>
            <li>
                <p><b>3.</b> Toca "Agregar", arriba a la derecha</p>
                <div class="pc-pasos__fila" aria-hidden="true">
                    <span class="pc-pasos__azul">Cancelar</span>
                    <b>Agregar a inicio</b>
                    <span class="pc-pasos__azul pc-pasos__marca-txt">Agregar</span>
                </div>
            </li>
        </ol>
        <p class="pc-hoja__sub">Al abrirla desde el ícono, entra a <b>Mi pedido</b> y activa los avisos.</p>
        <div class="pc-hoja__acciones">
            <button type="button" class="pc-hoja__btn" data-app-cerrar><span>Entendido</span></button>
        </div>
    </div>

    <div data-paso="listo" hidden>
        <div class="pc-hoja__listo">
            <span class="pc-hoja__listo-ico">
                <img src="../assets/img/app/cliente-192.png" alt="" width="76" height="76">
                <span aria-hidden="true"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
            </span>
            <h2 class="pc-hoja__titulo">¡App instalada!</h2>
            <p class="pc-hoja__sub">La app de Zabisu ya está en tu celular. Ábrela desde ahí y pide en 2 toques.</p>
        </div>
        <div class="pc-hoja__acciones">
            <button type="button" class="pc-hoja__btn" data-app-cerrar><span>Ver mi pedido</span></button>
        </div>
    </div>
</dialog>
<?php else: ?>
<div class="conf-hero">
    <div class="md-hero__glow-top"></div>
    <div class="md-hero__glow-bottom"></div>

    <div class="md-hero__marca-grupo" style="margin-bottom:6px;">
        <img class="md-hero__logo" src="../assets/img/LOGO_BLANCO.png" alt="Zabisu">
        <h1 class="md-hero__marca">Zabisu</h1>
    </div>
    <p class="md-hero__tagline" style="margin-bottom:22px;">Sabor y Servicio</p>

    <div class="conf-check">
        <svg width="72" height="72" viewBox="0 0 52 52">
            <circle class="conf-check__circle" cx="26" cy="26" r="25"/>
            <path class="conf-check__tick" d="M14 27 l8 8 l16-16"/>
        </svg>
    </div>
    <p class="md-hero__eyebrow" style="margin-top:8px;">¡Pedido confirmado!</p>
    <p class="conf-subtitulo"><?php echo $esPagoEfectivo ? "Pagarás al recibir tu pedido" : "Pago pendiente de validación"; ?></p>

    <div class="conf-folio-wrap">
        <span class="conf-folio-label">Folio</span>
        <span class="conf-folio-num"><?php echo htmlspecialchars($pedido["folio"]); ?></span>
    </div>

    <div class="conf-pills">
        <span class="conf-pill"><svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.1-7-11.5A7 7 0 0 1 19 9.5C19 14.9 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.4"/></svg> <?php echo htmlspecialchars($pedido["nombre_ubicacion"]); ?></span>
        <span class="conf-pill"><svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg> <?php echo date("g:i A", strtotime($pedido["hora_entrega"])); ?></span>
    </div>
</div>

<?php endif; ?>

<!-- ══ CUERPO ════════════════════════════════════════════════ -->
<div class="conf-body">

    <?php if ($disenoNuevo): ?>
    <!-- Invitación al Canal con el menú diario -->
    <a class="pc-canal" href="<?php echo htmlspecialchars(CANAL_WHATSAPP_URL); ?>" target="_blank" rel="noopener">
        <span class="pc-canal__ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg></span>
        <span class="pc-canal__txt">
            <b>¿Quieres el menú todos los días?</b>
            <span>Únete a nuestro Canal de WhatsApp: ahí lo publicamos de lunes a jueves.</span>
        </span>
        <span class="pc-canal__btn">Unirme al Canal</span>
    </a>
    <?php else: ?>
    <?php if (!empty($pedido["correo_cliente"])): ?>
    <!-- Aviso de correo: los primeros correos de Zabisu pueden caer en spam -->
    <div class="conf-card conf-aviso-correo">
        <p class="conf-aviso-correo__titulo">📧 Revisa tu correo</p>
        <p class="conf-aviso-correo__texto">
            Te enviamos la confirmación a <strong><?php echo htmlspecialchars($pedido["correo_cliente"]); ?></strong>
            y ahí mismo te avisaremos cuando tu pedido llegue a tu punto de entrega.
        </p>
        <p class="conf-aviso-correo__texto">
            Si no lo ves en tu bandeja, búscalo en <strong>Spam</strong> o <strong>Promociones</strong> y márcalo como
            <strong>"No es spam"</strong> para que el aviso de llegada sí te aparezca.
        </p>
    </div>
    <?php endif; ?>

    <?php if (MODO_NOTIFICACION === 'api' && empty($pedido["correo_cliente"]) && preg_match('/^\d{10}$/', $pedido["telefono"] ?? "") && !preg_match('/^0+$/', $pedido["telefono"])): ?>
    <!-- Avisos por la API oficial de WhatsApp -->
    <div class="conf-card conf-aviso-correo">
        <p class="conf-aviso-correo__titulo">Te avisamos por WhatsApp</p>
        <p class="conf-aviso-correo__texto">
            Te llegará la confirmación de tu pedido al <strong><?php echo htmlspecialchars($pedido["telefono"]); ?></strong>
            desde el WhatsApp de avisos de Zabisu (<strong style="white-space:nowrap">220 680 9490</strong>), y ahí mismo te avisaremos cuando llegue a tu punto de entrega.
        </p>
    </div>
    <?php endif; ?>

    <!-- Canal de WhatsApp con el menú diario -->
    <div class="conf-card conf-canal">
        <p class="conf-canal__titulo">🍽️ ¿Quieres ver el menú todos los días?</p>
        <p class="conf-canal__texto">Síguenos en nuestro canal de WhatsApp: ahí publicamos el menú de lunes a jueves. Activa la 🔔 para que te llegue en cuanto salga.</p>
        <a class="conf-canal__btn" href="<?php echo htmlspecialchars(CANAL_WHATSAPP_URL); ?>" target="_blank" rel="noopener">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 2s.8 2.3 1 2.5c.1.2 1.6 2.5 4 3.5 1.5.6 2 .7 2.8.6.4-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.1-1.2l-.1-.2Z"/></svg> Seguir el canal de Zabisu
        </a>
    </div>

    <?php endif; ?>

    <!-- Datos del pedido -->
    <div class="conf-card">
        <p class="conf-card__titulo">Datos del pedido</p>
        <div class="conf-datos">
            <div>
                <span class="conf-dato__label">Cliente</span>
                <span class="conf-dato__val"><?php echo htmlspecialchars($pedido["nombre_cliente"]); ?></span>
            </div>
            <div>
                <span class="conf-dato__label">Método de pago</span>
                <span class="conf-dato__val"><?php echo htmlspecialchars($pedido["metodo_pago"]); ?></span>
            </div>
            <div>
                <span class="conf-dato__label">Estado de pago</span>
                <span class="conf-dato__val <?php echo $estadoPagoClass; ?>"><?php echo htmlspecialchars($pedido["estado_pago"]); ?></span>
            </div>
            <?php if (!empty($pedido["telefono"]) && $pedido["telefono"] !== "0000000000"): ?>
            <div>
                <span class="conf-dato__label">Teléfono</span>
                <span class="conf-dato__val"><?php echo htmlspecialchars($pedido["telefono"]); ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php if (!empty($pedido["observaciones"])): ?>
        <div class="conf-obs"><strong>Nota:</strong> <?php echo htmlspecialchars($pedido["observaciones"]); ?></div>
        <?php endif; ?>
    </div>

    <!-- Detalle del pedido -->
    <?php if (!empty($menusPedido)): ?>
    <div class="conf-card">
        <p class="conf-card__titulo">Tu pedido</p>
        <?php foreach ($menusPedido as $idx => $menu):
            $agrupado = agruparDetallePorCategoria($detallePorMenu[$menu["id_pedido_menu"]] ?? []);
        ?>
            <?php if ($idx > 0): ?><div class="conf-menu-sep"></div><?php endif; ?>
            <div class="conf-menu-header">
                <span class="conf-menu-header__nombre">Menú <?php echo (int)$menu["numero_menu"]; ?> · <?php echo htmlspecialchars($menu["tipo_menu"]); ?></span>
                <?php if (isset($preciosMenus[$menu["tipo_menu"]])): ?>
                <span class="conf-menu-header__precio">$<?php echo number_format($preciosMenus[$menu["tipo_menu"]], 2); ?></span>
                <?php endif; ?>
            </div>
            <?php foreach ($agrupado as $categoria => $items): ?>
            <div class="conf-linea">
                <span class="conf-linea__cat"><?php echo htmlspecialchars($categoria); ?></span>
                <span class="conf-linea__val"><?php echo htmlspecialchars(implode(", ", $items)); ?></span>
            </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Extras -->
    <?php if (!empty($extrasConfirmar)): ?>
    <div class="conf-card">
        <p class="conf-card__titulo">Extras</p>
        <?php $totalExtras = 0; ?>
        <?php foreach ($extrasConfirmar as $extra):
            $sub = $extra["cantidad"] * $extra["precio_unitario"];
            $totalExtras += $sub;
        ?>
        <div class="conf-linea">
            <span class="conf-linea__cat"><?php echo htmlspecialchars($extra["categoria"]); ?></span>
            <span class="conf-linea__val">
                <?php echo htmlspecialchars($extra["nombre"]); ?> ×<?php echo (int)$extra["cantidad"]; ?>
                &nbsp;<strong style="color:#ff7a00;">$<?php echo number_format($sub, 2); ?></strong>
            </span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Total -->
    <div class="conf-card conf-card--total">
        <span class="conf-total-label">Total</span>
        <span class="conf-total-val">$<?php echo number_format((float)$pedido["total"], 2); ?></span>
    </div>

    <!-- Feedback -->
    <div class="conf-card" id="bloque-feedback">
        <p class="conf-card__titulo">¿Cómo fue tu experiencia?</p>
        <div class="conf-feedback__estrellas zb-estrellas" id="estrellas">
            <?php for ($s = 1; $s <= 5; $s++): ?>
                <button type="button" class="zb-estrella" data-valor="<?php echo $s; ?>">★</button>
            <?php endfor; ?>
        </div>
        <textarea id="feedback-comentario" class="zb-modal__textarea" placeholder="Comentario opcional..." maxlength="500" rows="3"></textarea>
        <button type="button" id="btn-enviar-feedback" class="btn-principal" style="margin-top:12px;width:100%;" disabled>Enviar opinión</button>
        <p class="zb-modal__gracias" id="feedback-gracias" style="display:none;text-align:center;margin-top:10px;">¡Gracias! Tu opinión fue registrada.</p>
    </div>

    <!-- Acciones -->
    <div class="conf-acciones">
        <a class="conf-wa"
           href="https://wa.me/525560908778?text=Hola%2C%20tengo%20una%20duda%20sobre%20mi%20pedido%20Zabisu%20%F0%9F%8D%BD%EF%B8%8F"
           target="_blank" rel="noopener">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="<?php echo $waPath; ?>"/></svg>
            ¿Dudas con tu pedido? Escríbenos
        </a>

        <?php if (!empty($pedido["correo_cliente"])): ?>
        <p class="conf-correo">
            Te enviamos un correo a <strong><?php echo htmlspecialchars($pedido["correo_cliente"]); ?></strong><br>
            Si no lo ves, revisa spam.
        </p>
        <?php endif; ?>

        <a href="pedido.php" class="conf-btn-nuevo">+ Hacer otro pedido</a>
    </div>

</div>

</div><!-- /.contenedor -->

<script>
(function () {
    const folio = <?php echo json_encode($pedido["folio"] ?? ""); ?>;
    let calSeleccionada = 0;
    const estrellas = document.querySelectorAll(".zb-estrella");
    const btnEnviar = document.getElementById("btn-enviar-feedback");
    const gracias   = document.getElementById("feedback-gracias");
    const bloque    = document.getElementById("bloque-feedback");

    estrellas.forEach(function (btn) {
        btn.addEventListener("mouseenter", function () {
            const v = parseInt(this.dataset.valor);
            estrellas.forEach(function (b) {
                b.classList.toggle("zb-estrella--hover", parseInt(b.dataset.valor) <= v);
            });
        });
        btn.addEventListener("mouseleave", function () {
            estrellas.forEach(function (b) { b.classList.remove("zb-estrella--hover"); });
        });
        btn.addEventListener("click", function () {
            calSeleccionada = parseInt(this.dataset.valor);
            estrellas.forEach(function (b) {
                b.classList.toggle("zb-estrella--activa", parseInt(b.dataset.valor) <= calSeleccionada);
            });
            btnEnviar.disabled = false;
        });
    });

    btnEnviar.addEventListener("click", function () {
        if (!calSeleccionada) return;
        btnEnviar.disabled = true;
        const fd = new FormData();
        fd.append("calificacion", calSeleccionada);
        fd.append("comentario", document.getElementById("feedback-comentario").value.trim());
        fd.append("folio", folio);
        fetch("guardar_feedback.php", { method: "POST", body: fd })
            .then(function (r) { return r.json(); })
            .then(function () {
                bloque.querySelector(".zb-estrellas").style.display = "none";
                bloque.querySelector("#feedback-comentario").style.display = "none";
                btnEnviar.style.display = "none";
                bloque.querySelector(".nota-formulario").style.display = "none";
                gracias.style.display = "block";
            });
    });
})();
</script>

<script>
/* ── Avisos en este celular (notificaciones push) ── */
(function () {
    var caja = document.getElementById("pc-push");
    if (!caja) return;
    var folio = caja.dataset.folio;
    var btn   = document.getElementById("pc-push-btn");
    var error = caja.querySelector(".pc-push__error");

    function mostrar(estado) {
        caja.hidden = false;
        error.hidden = true;
        caja.querySelectorAll("[data-estado]").forEach(function (el) {
            el.hidden = el.dataset.estado !== estado;
        });
    }

    var esIOS  = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
    var esApp  = (window.matchMedia && window.matchMedia("(display-mode: standalone)").matches) || navigator.standalone === true;
    var soporta = "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;

    // En iPhone solo hay avisos con la app instalada: ahí lo explica la invitación (pc-app)
    if (!soporta) return;
    if (Notification.permission === "denied") { mostrar("bloqueado"); return; }

    function claveBytes(b64) {
        var s = atob((b64 + "===".slice((b64.length + 3) % 4)).replace(/-/g, "+").replace(/_/g, "/"));
        var a = new Uint8Array(s.length);
        for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i);
        return a;
    }

    function suscribir() {
        return navigator.serviceWorker.register("../sw.js")
            .then(function () { return navigator.serviceWorker.ready; })
            .then(function (reg) {
                return reg.pushManager.getSubscription().then(function (sub) {
                    if (sub) return sub;
                    return fetch("push_suscribir.php", { cache: "no-store" })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: claveBytes(d.publica) });
                        });
                });
            })
            .then(function (sub) {
                return fetch("push_suscribir.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ folio: folio, suscripcion: sub.toJSON() })
                }).then(function (r) { return r.json(); });
            })
            .then(function (d) {
                if (!d || !d.ok) throw new Error((d && d.mensaje) || "sin respuesta");
                mostrar("activo");
            });
    }

    // Si este celular ya aceptó avisos antes, este pedido se liga solo
    if (Notification.permission === "granted") {
        suscribir().catch(function () { mostrar("pedir"); });
        return;
    }

    mostrar("pedir");
    btn.addEventListener("click", function () {
        btn.disabled = true;
        Promise.resolve(Notification.requestPermission()).then(function (permiso) {
            if (permiso === "granted") return suscribir();
            if (permiso === "denied") { mostrar("bloqueado"); return; }
            btn.disabled = false;
        }).catch(function () {
            error.hidden = false;
            btn.disabled = false;
            if (window.zbVibrar) window.zbVibrar("error");
        });
    });
})();
</script>

<script>
/* ── Invitación a instalar la app ──
   - Android: botón real "Instalar la app" (aviso de Chrome guardado en pwa.js).
   - iPhone: Apple no deja instalar con un botón; la hoja explica los 3 pasos.
   - Nada si ya la abrió como app, o si el navegador no permite instalarla.
   - La hoja sube casi junto con la confirmación (0.7 s, cuando cae el boleto),
     para que la vean antes de salirse.
   - Semana de inauguración (hasta INAUGURACION_HASTA): sale en cada pedido.
     Después: máximo una vez por semana y hasta que diga "Ahora no" 3 veces.
   - La tarjeta chica queda siempre mientras no la instale. */
(function () {
    var hoja    = document.getElementById("pc-app-hoja");
    var tarjeta = document.getElementById("pc-app");
    if (!hoja || !tarjeta) return;

    var ua    = navigator.userAgent;
    var esApp = (window.matchMedia && window.matchMedia("(display-mode: standalone)").matches) || navigator.standalone === true;
    var esIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
    if (esApp) return;

    var CLAVE = "zb_invitacion_app";
    var SEMANA = 7 * 24 * 3600 * 1000;
    var INAUGURACION_HASTA = new Date("2026-11-29T23:59:59-06:00").getTime();
    var RETRASO_HOJA = 700;
    function leer()   { try { return JSON.parse(localStorage.getItem(CLAVE)) || {}; } catch (e) { return {}; } }
    function guardar(d) { try { localStorage.setItem(CLAVE, JSON.stringify(d)); } catch (e) {} }

    var modo = null; // "android" | "ios"

    function paso(nombre) {
        hoja.querySelectorAll("[data-paso]").forEach(function (el) { el.hidden = el.dataset.paso !== nombre; });
    }
    function abrir(nombre) {
        paso(nombre);
        if (hoja.open) return;
        if (typeof hoja.showModal === "function") hoja.showModal(); else hoja.setAttribute("open", "");
    }
    function cerrar() {
        if (!hoja.open) return;
        if (typeof hoja.close === "function") hoja.close(); else hoja.removeAttribute("open");
    }

    function preparar() {
        var ios = modo === "ios";
        hoja.querySelector("[data-app-instalar] span").textContent = ios ? "Cómo instalar la app" : "Instalar la app";
        tarjeta.querySelector("[data-app-abrir]").textContent = ios ? "Cómo" : "Instalar";
        tarjeta.hidden = false;

        var d = leer();
        var inauguracion = Date.now() <= INAUGURACION_HASTA;
        if (inauguracion || ((d.veces || 0) < 3 && (!d.ultima || Date.now() - d.ultima > SEMANA))) {
            setTimeout(function () {
                if (hoja.open) return;
                abrir("invitar");
                d.ultima = Date.now();
                guardar(d);
            }, RETRASO_HOJA);
        }
    }

    function instalar() {
        if (modo === "ios") { abrir("ios"); return; }
        var aviso = window.zbAvisoInstalar;
        if (!aviso) return;
        window.zbAvisoInstalar = null; // Chrome deja usarlo una sola vez
        aviso.prompt();
        aviso.userChoice.then(function (r) {
            if (r && r.outcome === "accepted") {
                tarjeta.hidden = true;
                abrir("listo");
            } else {
                // Sin aviso nuevo de Chrome no se puede volver a ofrecer
                tarjeta.hidden = true;
                cerrar();
            }
        }).catch(function () { cerrar(); });
    }

    hoja.addEventListener("click", function (e) {
        // Toque en el fondo oscuro (fuera de la hoja): se cierra
        if (e.target === hoja) {
            var r = hoja.getBoundingClientRect();
            if (e.clientY < r.top) cerrar();
            return;
        }
        var b = e.target.closest("button");
        if (!b) return;
        if (b.hasAttribute("data-app-instalar")) {
            instalar();
        } else if (b.hasAttribute("data-app-ahora-no")) {
            var d = leer();
            d.veces = (d.veces || 0) + 1;
            d.ultima = Date.now();
            guardar(d);
            cerrar();
        } else if (b.hasAttribute("data-app-cerrar")) {
            cerrar();
        }
    });

    tarjeta.querySelector("[data-app-abrir]").addEventListener("click", function () {
        if (modo === "ios") abrir("ios"); else instalar();
    });

    window.addEventListener("appinstalled", function () {
        tarjeta.hidden = true;
        abrir("listo");
    });

    if (esIOS) {
        modo = "ios";
        // En Chrome, Firefox o Edge del iPhone, Compartir está arriba, junto a la dirección
        if (/CriOS|FxiOS|EdgiOS/.test(ua)) {
            document.getElementById("pc-ios-paso1").textContent = "Toca Compartir, arriba junto a la dirección";
            document.getElementById("pc-ios-sub").textContent = "Desde tu navegador, solo una vez.";
        }
        preparar();
    } else if (/Android/i.test(ua)) {
        var listo = function () {
            if (!window.zbAvisoInstalar) return;
            if (!modo) { modo = "android"; preparar(); }
            else tarjeta.hidden = false;
        };
        if (window.zbAvisoInstalar) listo();
        document.addEventListener("zb-instalable", listo);
    }
})();
</script>

<footer class="cliente-footer">
    <span class="cliente-footer__slogan">© 2026 Zabisu - Sabor y Servicio. Todos los derechos reservados.</span>
</footer>

</body>
</html>