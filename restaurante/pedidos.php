<?php
require_once "../config/db.php";
require_once "auth_check.php";
require_once "../includes/wa_etiqueta.php";

/*
    Estado de recepción de pedidos
*/
$stmtEstado = $conexion->prepare("SELECT valor FROM configuracion WHERE clave = 'recibir_pedidos' LIMIT 1");
$stmtEstado->execute();
$recibiendoPedidos = (int)($stmtEstado->fetchColumn() ?? 1);

$stmtMP = $conexion->prepare("SELECT valor FROM configuracion WHERE clave = 'modo_prueba' LIMIT 1");
$stmtMP->execute();
$modoPrueba = (int)($stmtMP->fetchColumn() ?? 0);

/*
    Ventana de fecha para no escanear todo el historial en cada carga —
    los pedidos aún no vistos siempre se incluyen sin importar su fecha.
*/
$fechaMinPedidos = date("Y-m-d", strtotime("-60 days"));

/*
    Obtener pedidos con ubicación y horario
*/
$sqlBase = "SELECT
                    p.id_pedido,
                    p.folio,
                    p.nombre_cliente,
                    p.telefono,
                    p.total,
                    p.metodo_pago,
                    p.estado,
                    p.estado_pago,
                    p.fecha_pedido,
                    p.visto,
                    p.comprobante_pago,
                    p.es_prueba,
                    h.hora_entrega,
                    u.nombre_ubicacion,
                    u.tipo AS tipo_ubicacion,
                    COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha_grupo_menu,
                    COALESCE(mc.num_menus, 0) AS num_menus,
                    (SELECT w.estado FROM wa_mensajes w WHERE w.id_pedido = p.id_pedido AND w.tipo = 'confirmacion' ORDER BY w.id DESC LIMIT 1) AS wa_confirmacion,
                    (SELECT w.estado FROM wa_mensajes w WHERE w.id_pedido = p.id_pedido AND w.tipo = 'llegada' ORDER BY w.id DESC LIMIT 1) AS wa_llegada
               FROM pedidos p
               INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
               INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
               LEFT JOIN (
                   SELECT pm2.id_pedido, MIN(md2.fecha) AS fecha_menu
                   FROM pedido_menus pm2
                   INNER JOIN detalle_pedido dp2 ON dp2.id_pedido_menu = pm2.id_pedido_menu
                   INNER JOIN productos pr2 ON pr2.id_producto = dp2.id_producto
                   INNER JOIN menu_dia md2 ON md2.id_menu = pr2.id_menu
                   GROUP BY pm2.id_pedido
               ) AS mi ON mi.id_pedido = p.id_pedido
               LEFT JOIN (
                   SELECT id_pedido, COUNT(*) AS num_menus
                   FROM pedido_menus
                   GROUP BY id_pedido
               ) AS mc ON mc.id_pedido = p.id_pedido";

$sqlPedidos = $sqlBase . " WHERE p.es_prueba = 0
               AND (COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
               ORDER BY COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) DESC, p.visto ASC, p.fecha_pedido DESC, p.id_pedido DESC";
$stmtPedidos = $conexion->prepare($sqlPedidos);
$stmtPedidos->execute([":fecha_min" => $fechaMinPedidos]);
$pedidos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

$sqlPedidosPrueba = $sqlBase . " WHERE p.es_prueba = 1
               ORDER BY COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) DESC, p.fecha_pedido DESC, p.id_pedido DESC";
$stmtPrueba = $conexion->prepare($sqlPedidosPrueba);
$stmtPrueba->execute();
$pedidosPrueba = $stmtPrueba->fetchAll(PDO::FETCH_ASSOC);

/*
    Contar pedidos nuevos actuales
*/
$totalNuevosActual = count(array_filter($pedidos, function ($pedido) {
    return (int)$pedido["visto"] === 0;
}));
// El último pedido registrado: si llega uno con id mayor, es nuevo (aunque en
// esos segundos hayan impreso otro y el número de "sin ver" no cambie)
$ultimoIdPedido = (int)$conexion->query("SELECT COALESCE(MAX(id_pedido), 0) FROM pedidos")->fetchColumn();

/*
    Pedidos TAB- sin ver para auto-impresión en esta página
*/
$tabAutoprint = array_values(array_filter($pedidos, function ($p) {
    return strpos($p["folio"], "TAB-") === 0 && (int)$p["visto"] === 0;
}));
$tabAutoprintJS = json_encode(array_map(function ($p) {
    return [
        "id"        => (int)$p["id_pedido"],
        "folio"     => $p["folio"],
        "num_menus" => (int)$p["num_menus"],
    ];
}, $tabAutoprint), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

/*
    Agrupar pedidos por fecha
*/
$pedidosPorFecha = [];

foreach ($pedidos as $pedido) {
    $fechaGrupo = $pedido["fecha_grupo_menu"];
    $pedidosPorFecha[$fechaGrupo][] = $pedido;
}

/*
    Obtener resumen de platos fuertes por fecha
*/
$sqlResumenPlatos = "SELECT
                        COALESCE(md.fecha, DATE(p.fecha_pedido)) AS fecha_grupo,
                        dp.nombre_producto,
                        COUNT(*) AS total,
                        MIN(pr.id_producto)    AS id_producto,
                        MAX(pr.agotado_manual) AS agotado_manual
                     FROM detalle_pedido dp
                     INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
                     INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
                     INNER JOIN productos pr ON pr.id_producto = dp.id_producto
                     LEFT JOIN menu_dia md ON md.id_menu = pr.id_menu
                     WHERE dp.categoria = 'Plato fuerte' AND p.es_prueba = 0
                       AND (COALESCE(md.fecha, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
                     GROUP BY COALESCE(md.fecha, DATE(p.fecha_pedido)), dp.nombre_producto
                     ORDER BY COALESCE(md.fecha, DATE(p.fecha_pedido)) DESC, dp.nombre_producto ASC";
$stmtResumenPlatos = $conexion->prepare($sqlResumenPlatos);
$stmtResumenPlatos->execute([":fecha_min" => $fechaMinPedidos]);
$resumenPlatosDB = $stmtResumenPlatos->fetchAll(PDO::FETCH_ASSOC);

$resumenPlatosPorFecha = [];

/*
    Desglose de opciones por plato (p. ej. aderezos de la Ensalada
    Ejecutiva), mismos filtros que el resumen de arriba.
*/
$stmtResumenOpciones = $conexion->prepare(
    "SELECT COALESCE(md.fecha, DATE(p.fecha_pedido)) AS fecha_grupo,
            dp.nombre_producto, dp.opcion, COUNT(*) AS total
     FROM detalle_pedido dp
     INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
     INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
     INNER JOIN productos pr ON pr.id_producto = dp.id_producto
     LEFT JOIN menu_dia md ON md.id_menu = pr.id_menu
     WHERE dp.categoria = 'Plato fuerte' AND p.es_prueba = 0
       AND dp.opcion IS NOT NULL AND dp.opcion <> ''
       AND (COALESCE(md.fecha, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
     GROUP BY COALESCE(md.fecha, DATE(p.fecha_pedido)), dp.nombre_producto, dp.opcion
     ORDER BY total DESC, dp.opcion ASC"
);
$stmtResumenOpciones->execute([":fecha_min" => $fechaMinPedidos]);
$resumenOpciones = [];
foreach ($stmtResumenOpciones->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    $resumenOpciones[$fila["fecha_grupo"]][$fila["nombre_producto"]][] = $fila["opcion"] . " " . (int)$fila["total"];
}

foreach ($resumenPlatosDB as $fila) {
    $fechaGrupo = $fila["fecha_grupo"];
    $resumenPlatosPorFecha[$fechaGrupo][] = [
        "nombre_producto" => $fila["nombre_producto"],
        "total"           => (int)$fila["total"],
        "id_producto"    => (int)$fila["id_producto"],
        "agotado_manual" => (int)$fila["agotado_manual"],
    ];
}

/*
    Obtener resumen de complementos por fecha
*/
$sqlResumenComplementos = "SELECT
                              COALESCE(md.fecha, DATE(p.fecha_pedido)) AS fecha_grupo,
                              dp.nombre_producto,
                              COUNT(*) AS total,
                              MIN(pr.id_producto)    AS id_producto,
                              MAX(pr.agotado_manual) AS agotado_manual
                           FROM detalle_pedido dp
                           INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
                           INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
                           INNER JOIN productos pr ON pr.id_producto = dp.id_producto
                           LEFT JOIN menu_dia md ON md.id_menu = pr.id_menu
                           WHERE dp.categoria IN ('Complemento', 'Agua') AND p.es_prueba = 0
                             AND (COALESCE(md.fecha, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
                           GROUP BY COALESCE(md.fecha, DATE(p.fecha_pedido)), dp.nombre_producto
                           ORDER BY COALESCE(md.fecha, DATE(p.fecha_pedido)) DESC, dp.nombre_producto ASC";
$stmtResumenComplementos = $conexion->prepare($sqlResumenComplementos);
$stmtResumenComplementos->execute([":fecha_min" => $fechaMinPedidos]);
$resumenComplementosDB = $stmtResumenComplementos->fetchAll(PDO::FETCH_ASSOC);

$resumenComplementosPorFecha = [];

foreach ($resumenComplementosDB as $fila) {
    $fechaGrupo = $fila["fecha_grupo"];
    $resumenComplementosPorFecha[$fechaGrupo][$fila["nombre_producto"]] = [
        "nombre_producto" => $fila["nombre_producto"],
        "total"           => (int)$fila["total"],
        "id_producto"    => (int)$fila["id_producto"],
        "agotado_manual" => (int)$fila["agotado_manual"],
    ];
}

// Sumar aguas de pedido_extras
$sqlAguasExtra = "SELECT
                      COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha_grupo,
                      pe.nombre AS nombre_producto,
                      SUM(pe.cantidad) AS total
                  FROM pedido_extras pe
                  INNER JOIN pedidos p ON pe.id_pedido = p.id_pedido
                  LEFT JOIN (
                      SELECT pm2.id_pedido, MIN(md2.fecha) AS fecha_menu
                      FROM pedido_menus pm2
                      INNER JOIN detalle_pedido dp2 ON dp2.id_pedido_menu = pm2.id_pedido_menu
                      INNER JOIN productos pr2 ON pr2.id_producto = dp2.id_producto
                      INNER JOIN menu_dia md2 ON md2.id_menu = pr2.id_menu
                      GROUP BY pm2.id_pedido
                  ) AS mi ON mi.id_pedido = p.id_pedido
                  WHERE pe.categoria = 'Agua' AND p.es_prueba = 0
                    AND (COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
                  GROUP BY fecha_grupo, pe.nombre
                  ORDER BY fecha_grupo DESC, pe.nombre ASC";
$stmtAguasExtra = $conexion->prepare($sqlAguasExtra);
$stmtAguasExtra->execute([":fecha_min" => $fechaMinPedidos]);
foreach ($stmtAguasExtra->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    $fechaGrupo = $fila["fecha_grupo"];
    $nombre     = $fila["nombre_producto"];
    if (isset($resumenComplementosPorFecha[$fechaGrupo][$nombre])) {
        $resumenComplementosPorFecha[$fechaGrupo][$nombre]["total"] += (int)$fila["total"];
    } else {
        $resumenComplementosPorFecha[$fechaGrupo][$nombre] = [
            "nombre_producto" => $nombre,
            "total"           => (int)$fila["total"],
        ];
    }
}

// Re-indexar a array simple ordenado por nombre
foreach ($resumenComplementosPorFecha as $fecha => $items) {
    ksort($resumenComplementosPorFecha[$fecha]);
    $resumenComplementosPorFecha[$fecha] = array_values($resumenComplementosPorFecha[$fecha]);
}

/*
    Totales por fecha (comidas = suma de platos fuertes; pedidos = conteo de pedidos)
*/
$totalComidasPorFecha = [];
foreach ($resumenPlatosPorFecha as $fecha => $platos) {
    $totalComidasPorFecha[$fecha] = array_sum(array_column($platos, "total"));
}

/*
    Resumen de ruta: menús por ubicación + horario + fecha
*/
$sqlResumenRuta = "SELECT
    COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha_grupo,
    u.nombre_ubicacion,
    h.hora_entrega,
    SUM(mc.num_menus) AS total_menus
FROM pedidos p
INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
LEFT JOIN (
    SELECT id_pedido, COUNT(*) AS num_menus FROM pedido_menus GROUP BY id_pedido
) AS mc ON mc.id_pedido = p.id_pedido
LEFT JOIN (
    SELECT pm2.id_pedido, MIN(md2.fecha) AS fecha_menu
    FROM pedido_menus pm2
    INNER JOIN detalle_pedido dp2 ON dp2.id_pedido_menu = pm2.id_pedido_menu
    INNER JOIN productos pr2 ON pr2.id_producto = dp2.id_producto
    INNER JOIN menu_dia md2 ON md2.id_menu = pr2.id_menu
    GROUP BY pm2.id_pedido
) AS mi ON mi.id_pedido = p.id_pedido
WHERE p.es_prueba = 0 AND p.estado != 'Cancelado'
  AND (COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
GROUP BY fecha_grupo, u.nombre_ubicacion, h.hora_entrega
ORDER BY fecha_grupo DESC, h.hora_entrega ASC, u.nombre_ubicacion ASC";

$stmtResumenRuta = $conexion->prepare($sqlResumenRuta);
$stmtResumenRuta->execute([":fecha_min" => $fechaMinPedidos]);
$resumenRutaDB = $stmtResumenRuta->fetchAll(PDO::FETCH_ASSOC);

/*
    Extras por ubicación + horario + fecha
*/
$sqlExtrasRuta = "SELECT
    COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha_grupo,
    u.nombre_ubicacion,
    h.hora_entrega,
    pe.nombre AS nombre_extra,
    SUM(pe.cantidad) AS total_cantidad
FROM pedido_extras pe
INNER JOIN pedidos p ON pe.id_pedido = p.id_pedido
INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
LEFT JOIN (
    SELECT pm2.id_pedido, MIN(md2.fecha) AS fecha_menu
    FROM pedido_menus pm2
    INNER JOIN detalle_pedido dp2 ON dp2.id_pedido_menu = pm2.id_pedido_menu
    INNER JOIN productos pr2 ON pr2.id_producto = dp2.id_producto
    INNER JOIN menu_dia md2 ON md2.id_menu = pr2.id_menu
    GROUP BY pm2.id_pedido
) AS mi ON mi.id_pedido = p.id_pedido
WHERE p.es_prueba = 0 AND p.estado != 'Cancelado'
  AND (COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) >= :fecha_min OR p.visto = 0)
GROUP BY fecha_grupo, u.nombre_ubicacion, h.hora_entrega, pe.nombre
ORDER BY fecha_grupo DESC, h.hora_entrega ASC, u.nombre_ubicacion ASC, pe.nombre ASC";

$stmtExtrasRuta = $conexion->prepare($sqlExtrasRuta);
$stmtExtrasRuta->execute([":fecha_min" => $fechaMinPedidos]);
$extrasRutaDB = $stmtExtrasRuta->fetchAll(PDO::FETCH_ASSOC);

// Indexar: [fecha][ubicacion||hora] = ['nombre_ubicacion', 'hora_entrega', 'total_menus', 'extras']
$resumenRutaPorFecha = [];
foreach ($resumenRutaDB as $fila) {
    $fecha = $fila["fecha_grupo"];
    $key   = $fila["nombre_ubicacion"] . "||" . $fila["hora_entrega"];
    $resumenRutaPorFecha[$fecha][$key] = [
        "nombre_ubicacion" => $fila["nombre_ubicacion"],
        "hora_entrega"     => $fila["hora_entrega"],
        "total_menus"      => (int)$fila["total_menus"],
        "extras"           => [],
    ];
}
foreach ($extrasRutaDB as $fila) {
    $fecha = $fila["fecha_grupo"];
    $key   = $fila["nombre_ubicacion"] . "||" . $fila["hora_entrega"];
    if (isset($resumenRutaPorFecha[$fecha][$key])) {
        $resumenRutaPorFecha[$fecha][$key]["extras"][] = [
            "nombre"   => $fila["nombre_extra"],
            "cantidad" => (int)$fila["total_cantidad"],
        ];
    }
}

/*
    Avisos de llegada de hoy: un renglón por punto y horario con pedidos,
    para ver de un vistazo cuáles faltan (antes se elegían en dos listas y
    un horario se podía quedar sin avisar sin que nadie lo notara).
*/
$hoyAvisos = date("Y-m-d");
$slotsAviso = [];
foreach ($pedidos as $p) {
    if ($p["fecha_grupo_menu"] !== $hoyAvisos) continue;
    $clave = $p["nombre_ubicacion"] . "||" . $p["hora_entrega"];
    $slot  = &$slotsAviso[$clave];
    $slot["ubicacion"] = $p["nombre_ubicacion"];
    $slot["hora"]      = $p["hora_entrega"];
    $slot["pedidos"]   = ($slot["pedidos"] ?? 0) + 1;
    $tel = preg_replace('/\D/', '', $p["telefono"] ?? "");
    $slot["con_wa"]    = ($slot["con_wa"] ?? 0) + ((strlen($tel) === 10 && !preg_match('/^0+$/', $tel)) ? 1 : 0);
    unset($slot);
}
$stmtAvisados = $conexion->prepare(
    "SELECT u.nombre_ubicacion, h.hora_entrega, n.enviado_en, n.total_enviados
     FROM notificaciones_ruta n
     INNER JOIN horarios_ubicacion h ON h.id_horario = n.id_horario
     INNER JOIN ubicaciones u ON u.id_ubicacion = h.id_ubicacion
     WHERE n.fecha_menu = :hoy"
);
$stmtAvisados->execute([":hoy" => $hoyAvisos]);
foreach ($stmtAvisados->fetchAll(PDO::FETCH_ASSOC) as $a) {
    $clave = $a["nombre_ubicacion"] . "||" . $a["hora_entrega"];
    if (isset($slotsAviso[$clave])) {
        $slotsAviso[$clave]["enviado_en"] = $a["enviado_en"];
        $slotsAviso[$clave]["enviados"]   = (int)$a["total_enviados"];
    }
}
uasort($slotsAviso, fn($a, $b) => [$a["hora"], $a["ubicacion"]] <=> [$b["hora"], $b["ubicacion"]]);

/*
    Opciones para filtros
*/
$ubicacionesFiltro = array_values(array_unique(array_column($pedidos, "nombre_ubicacion")));
sort($ubicacionesFiltro);

$horasFiltro = array_values(array_unique(array_map(function ($p) {
    return $p["hora_entrega"];
}, $pedidos)));
sort($horasFiltro);

/*
    Funciones auxiliares
*/
function obtenerClaseEstadoPago($estadoPago)
{
    switch ($estadoPago) {
        case "Pendiente de validación":
            return "estado estado-revision";
        case "Pago en efectivo":
            return "estado estado-efectivo";
        case "Pagado":
            return "estado estado-pagado";
        default:
            return "estado estado-pendiente";
    }
}

function obtenerTextoEstadoPago($estadoPago)
{
    switch ($estadoPago) {
        case "Pendiente de validación":
            return "Pago en revisión";
        case "Pago en efectivo":
            return "Pago al recibir";
        case "Pagado":
            return "Pago confirmado";
        default:
            return $estadoPago ?: "Pendiente";
    }
}

function formatearFechaBonita($fecha)
{
    $timestamp = strtotime($fecha);

    $dias = [
        'Sunday' => 'domingo',
        'Monday' => 'lunes',
        'Tuesday' => 'martes',
        'Wednesday' => 'miércoles',
        'Thursday' => 'jueves',
        'Friday' => 'viernes',
        'Saturday' => 'sábado'
    ];

    $meses = [
        '01' => 'enero',
        '02' => 'febrero',
        '03' => 'marzo',
        '04' => 'abril',
        '05' => 'mayo',
        '06' => 'junio',
        '07' => 'julio',
        '08' => 'agosto',
        '09' => 'septiembre',
        '10' => 'octubre',
        '11' => 'noviembre',
        '12' => 'diciembre'
    ];

    $diaSemana = $dias[date('l', $timestamp)] ?? date('l', $timestamp);
    $dia = date('j', $timestamp);
    $mes = $meses[date('m', $timestamp)] ?? date('m', $timestamp);
    $anio = date('Y', $timestamp);

    return ucfirst($diaSemana) . " " . $dia . " de " . $mes . " de " . $anio;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require __DIR__ . "/../includes/rz_app.php"; ?>
    <title>Pedidos | Restaurante Zabisu</title>
    <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
    <meta name="theme-color" content="#151413">
    <link rel="preload" href="../assets/fonts/kaushan-script-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="../assets/fonts/alfa-slab-one-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="../assets/css/menu-pizarron.css?v=5">
    <link rel="stylesheet" href="../assets/css/pedidos-pizarron.css?v=3">
</head>
<body class="pz">

<?php require __DIR__ . "/../includes/pz_filtros.php"; ?>

<main class="pp">
    <header class="pp-cab">
        <div class="pz-marca">
            <img src="../assets/img/LOGO_N_128.png" alt="">
            <div>
                <span class="pz-marca__nombre">Zabisu</span>
                <span class="pz-marca__lema">Sabor y Servicio</span>
            </div>
        </div>
        <h1 class="pz-titulo"><span class="pz-pincel"><span>Pedidos</span></span></h1>

        <nav class="pp-cab__acc" aria-label="Acciones del panel">
            <form method="POST" action="toggle_pedidos.php">
                <button type="submit" class="btn-toggle-pedidos <?php echo $recibiendoPedidos ? 'btn-toggle-pedidos--activo' : 'btn-toggle-pedidos--pausado'; ?>">
                    <i aria-hidden="true"></i>
                    <?php if ($recibiendoPedidos): ?>
                        Recibiendo pedidos <small>· Pausar</small>
                    <?php else: ?>
                        Pedidos pausados <small>· Reanudar</small>
                    <?php endif; ?>
                </button>
            </form>
            <button type="button" id="btn-toggle-notificacion" class="btn-notificar-ruta">
                Notificar llegada <span class="avisos-pendientes" id="avisos-pendientes" hidden></span>
            </button>
            <button type="button" id="btn-toggle-resumen-ruta" class="btn-notificar-ruta btn-resumen-ruta">
                Resumen de ruta
            </button>
            <a href="panel_general.php" class="btn-volver-panel">← Panel general</a>
            <button type="button" id="aviso-sonido" class="btn-activar-sonido" hidden>Activar sonido de pedidos nuevos</button>
        </nav>
    </header>

    <!-- ══ PANEL NOTIFICACIÓN DE RUTA ══════════════════════════ -->
    <div class="bloque-formulario bloque-notificacion-ruta" id="bloque-notificacion-ruta" style="display:none;">
        <h2>Notificar llegada al punto</h2>
        <p class="nota-formulario">
            Cada punto y horario de hoy con su botón. Al avisar, se marca con la hora; los que ya pasaron de su hora sin aviso salen en rojo.
        </p>

        <?php if (empty($slotsAviso)): ?>
            <p class="nota-formulario">Todavía no hay pedidos para hoy.</p>
        <?php else: ?>
        <ul class="avisos-hoy" id="avisos-hoy">
            <?php foreach ($slotsAviso as $slot): ?>
                <?php
                    $avisado = !empty($slot["enviado_en"]) && (int)$slot["enviados"] >= 0;
                    $sinWA   = (int)$slot["con_wa"] === 0;
                ?>
                <li class="aviso-hoy<?php echo $avisado ? ' aviso-hoy--listo' : ($sinWA ? ' aviso-hoy--sinwa' : ''); ?>"
                    data-ubicacion="<?php echo htmlspecialchars($slot["ubicacion"]); ?>"
                    data-hora="<?php echo htmlspecialchars($slot["hora"]); ?>">
                    <div class="aviso-hoy__info">
                        <strong class="aviso-hoy__hora"><?php echo date("g:i A", strtotime($slot["hora"])); ?></strong>
                        <span class="aviso-hoy__punto"><?php echo htmlspecialchars($slot["ubicacion"]); ?></span>
                        <span class="aviso-hoy__detalle">
                            <?php echo (int)$slot["pedidos"]; ?> pedido<?php echo (int)$slot["pedidos"] !== 1 ? "s" : ""; ?>,
                            <?php echo (int)$slot["con_wa"]; ?> con WhatsApp
                        </span>
                    </div>
                    <div class="aviso-hoy__accion">
                        <?php if ($avisado): ?>
                            <span class="aviso-hoy__estado">✓ Avisado <?php echo date("g:i A", strtotime($slot["enviado_en"])); ?>, <?php echo (int)$slot["enviados"]; ?> enviado<?php echo (int)$slot["enviados"] !== 1 ? "s" : ""; ?></span>
                        <?php elseif ($sinWA): ?>
                            <span class="aviso-hoy__estado">Sin WhatsApp (tableta)</span>
                        <?php else: ?>
                            <button type="button" class="btn-tabla btn-avisar">Avisar llegada</button>
                        <?php endif; ?>
                    </div>
                    <div class="aviso-hoy__resultado" hidden></div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <details class="aviso-manual">
            <summary>Envío manual (otra fecha u horario)</summary>
        <div class="notificacion-ruta__campos">
            <div class="notificacion-ruta__campo">
                <label for="notif-fecha">Fecha</label>
                <input type="date" id="notif-fecha" value="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="notificacion-ruta__campo">
                <label for="notif-ubicacion">Ubicación</label>
                <select id="notif-ubicacion">
                    <option value="">Selecciona una ubicación</option>
                    <?php foreach ($ubicacionesFiltro as $ub): ?>
                        <option value="<?php echo htmlspecialchars($ub); ?>">
                            <?php echo htmlspecialchars($ub); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="notificacion-ruta__campo">
                <label for="notif-hora">Horario</label>
                <select id="notif-hora">
                    <option value="">Selecciona un horario</option>
                    <?php foreach ($horasFiltro as $hora): ?>
                        <option value="<?php echo htmlspecialchars($hora); ?>">
                            <?php echo date("g:i A", strtotime($hora)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <button type="button" id="btn-enviar-notificacion" class="btn-principal" style="margin-top:16px;">
            Notificar llegada por WhatsApp
        </button>

        </details>

        <div id="notificacion-resultado" class="notificacion-resultado" style="display:none;"></div>
    </div>

    <!-- ══ PANEL RESUMEN DE RUTA ════════════════════════════════ -->
    <?php $puntosHoy = $resumenRutaPorFecha[date("Y-m-d")] ?? []; ?>
    <div class="bloque-formulario bloque-resumen-ruta" id="bloque-resumen-ruta" style="display:none;">
        <div class="ruta-panel-header">
            <div>
                <h2>Resumen de ruta</h2>
                <p class="nota-formulario" style="margin:4px 0 0;">
                    Pedidos de hoy — <?php echo htmlspecialchars(formatearFechaBonita(date("Y-m-d"))); ?>
                </p>
            </div>
            <?php if (!empty($puntosHoy)): ?>
            <div class="ruta-panel-total">
                <span class="ruta-panel-total__num"><?php echo array_sum(array_column($puntosHoy, "total_menus")); ?></span>
                <span class="ruta-panel-total__label">menús en total</span>
            </div>
            <?php endif; ?>
        </div>

        <?php if (empty($puntosHoy)): ?>
            <p class="nota-formulario" style="margin-top:16px;">No hay pedidos registrados para hoy.</p>
        <?php else: ?>
        <div class="tabla-pedidos-wrapper" style="margin-top:18px;">
            <table class="tabla-pedidos ruta-tabla">
                <thead>
                    <tr>
                        <th>Ubicación</th>
                        <th>Hora</th>
                        <th style="text-align:center;">Menús</th>
                        <th>Extras</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($puntosHoy as $punto): ?>
                    <tr>
                        <td>
                            <strong class="ruta-tabla__ubicacion">
                                <?php echo htmlspecialchars($punto["nombre_ubicacion"]); ?>
                            </strong>
                        </td>
                        <td>
                            <span class="ruta-tabla__hora">
                                <?php echo date("g:i A", strtotime($punto["hora_entrega"])); ?>
                            </span>
                        </td>
                        <td style="text-align:center;">
                            <span class="ruta-tabla__menus-badge">
                                <?php echo $punto["total_menus"]; ?>
                                <span class="ruta-tabla__menus-label"><?php echo $punto["total_menus"] === 1 ? "menú" : "menús"; ?></span>
                            </span>
                        </td>
                        <td>
                            <?php if (!empty($punto["extras"])): ?>
                                <div class="ruta-tabla__extras">
                                    <?php foreach ($punto["extras"] as $extra): ?>
                                    <span class="ruta-card__extra-chip">
                                        +<?php echo $extra["cantidad"]; ?> <?php echo htmlspecialchars($extra["nombre"]); ?>
                                    </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <span class="texto-secundario">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($pedidos)): ?>
    <div class="bloque-formulario filtros-pedidos">
        <div class="filtros-pedidos__fila">
            <div class="filtros-pedidos__busqueda">
                <input type="text" id="filtro-busqueda" placeholder="Buscar por folio o ID…" autocomplete="off">
            </div>
            <div class="filtros-pedidos__selects">
                <select id="filtro-ubicacion">
                    <option value="">Todas las ubicaciones</option>
                    <?php foreach ($ubicacionesFiltro as $ub): ?>
                        <option value="<?php echo htmlspecialchars($ub); ?>">
                            <?php echo htmlspecialchars($ub); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select id="filtro-hora">
                    <option value="">Todos los horarios</option>
                    <?php foreach ($horasFiltro as $hora): ?>
                        <option value="<?php echo htmlspecialchars($hora); ?>">
                            <?php echo date("g:i A", strtotime($hora)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="btn-limpiar-filtros" class="btn-limpiar-filtros">Limpiar</button>
            </div>
        </div>
        <p id="filtros-sin-resultados" class="filtros-sin-resultados" style="display:none;">
            No se encontraron pedidos con los filtros aplicados.
        </p>
    </div>
    <?php endif; ?>

    <?php if ($modoPrueba && !empty($pedidosPrueba)): ?>
    <div class="bloque-formulario pp-prueba">
        <div class="cabecera-modulo">
            <h2>Pedidos de prueba (<?php echo count($pedidosPrueba); ?>)</h2>
            <button type="button" id="btn-toggle-prueba" class="btn-tabla">Mostrar</button>
        </div>
        <div id="seccion-prueba" style="display:none;">
            <p class="nota-formulario" style="margin-bottom:16px;">
                Estos pedidos fueron generados con el modo prueba activo. No afectan las estadísticas reales.
            </p>
            <div class="tabla-pedidos-wrapper">
                <table class="tabla-pedidos">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Cliente</th>
                            <th>Ubicación</th>
                            <th>Hora</th>
                            <th>Pago</th>
                            <th>Total</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pedidosPrueba as $pedido): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($pedido["folio"]); ?></strong></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($pedido["nombre_cliente"]); ?></strong><br>
                                    <span class="texto-secundario"><?php echo htmlspecialchars($pedido["telefono"]); ?></span>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($pedido["nombre_ubicacion"]); ?><br>
                                    <span class="texto-secundario"><?php echo ucfirst(htmlspecialchars($pedido["tipo_ubicacion"])); ?></span>
                                </td>
                                <td><span class="pp-hora"><?php echo date("g:i A", strtotime($pedido["hora_entrega"])); ?></span></td>
                                <td>
                                    <span class="<?php echo obtenerClaseEstadoPago($pedido["estado_pago"]); ?>">
                                        <?php echo htmlspecialchars(obtenerTextoEstadoPago($pedido["estado_pago"])); ?>
                                    </span>
                                </td>
                                <td><strong>$<?php echo number_format((float)$pedido["total"], 2); ?></strong></td>
                                <td>
                                    <a class="btn-tabla" href="ver_pedido.php?id=<?php echo urlencode($pedido["id_pedido"]); ?>">
                                        Ver detalle
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="bloque-formulario pp-pedidos">
        <h2>Pedidos registrados</h2>

        <?php if (empty($pedidosPorFecha)): ?>
            <p class="nota-formulario">No hay pedidos registrados por el momento.</p>
        <?php else: ?>
            <?php foreach ($pedidosPorFecha as $fecha => $listaPedidos): ?>
                <div class="grupo-fecha-pedidos">
                    <div class="cabecera-fecha-pedidos">
                        <h3 class="titulo-fecha-pedidos pz-cinta pz-fibra">
                            <?php echo htmlspecialchars(formatearFechaBonita($fecha)); ?>
                        </h3>
                        <div class="stats-dia">
                            <div class="stat-dia">
                                <span class="stat-dia__numero">
                                    <?php echo $totalComidasPorFecha[$fecha] ?? 0; ?>
                                </span>
                                <span class="stat-dia__etiqueta">
                                    <?php echo ($totalComidasPorFecha[$fecha] ?? 0) === 1 ? "comida" : "comidas"; ?>
                                </span>
                            </div>
                            <div class="stat-dia stat-dia--secundario">
                                <span class="stat-dia__numero">
                                    <?php echo count($listaPedidos); ?>
                                </span>
                                <span class="stat-dia__etiqueta">
                                    <?php echo count($listaPedidos) === 1 ? "pedido" : "pedidos"; ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($resumenPlatosPorFecha[$fecha])): ?>
                        <div class="resumen-produccion-dia">
                            <h4 class="resumen-produccion-dia__titulo">Producción de platos fuertes <small>(toca para marcar agotado)</small></h4>

                            <div class="resumen-produccion-dia__grid">
                                <?php foreach ($resumenPlatosPorFecha[$fecha] as $plato): ?>
                                    <?php
                                        $idProd        = (int)($plato["id_producto"] ?? 0);
                                        $agotadoManual = (int)($plato["agotado_manual"] ?? 0);
                                        $claseExtra    = $agotadoManual ? 'tarjeta-produccion--agotado' : '';
                                    ?>
                                    <div class="tarjeta-produccion <?php echo $claseExtra; ?>"
                                         <?php if ($idProd): ?>
                                             data-id-producto="<?php echo $idProd; ?>"
                                             data-disponible="<?php echo $agotadoManual ? '0' : '1'; ?>"
                                             data-nombre="<?php echo htmlspecialchars($plato['nombre_producto']); ?>"
                                         <?php endif; ?>>
                                        <span class="pz-tira pz-fibra" aria-hidden="true"></span>
                                        <span class="tarjeta-produccion__nombre">
                                            <?php echo htmlspecialchars($plato["nombre_producto"]); ?>
                                            <?php if (!empty($resumenOpciones[$fecha][$plato["nombre_producto"]])): ?>
                                                <small class="tarjeta-produccion__opciones">
                                                    <?php echo htmlspecialchars(implode(" · ", $resumenOpciones[$fecha][$plato["nombre_producto"]])); ?>
                                                </small>
                                            <?php endif; ?>
                                        </span>
                                        <strong class="tarjeta-produccion__total">
                                            <?php echo (int)$plato["total"]; ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($resumenComplementosPorFecha[$fecha])): ?>
                        <div class="resumen-produccion-dia resumen-produccion-dia--secundario">
                            <h4 class="resumen-produccion-dia__titulo">Producción de complementos y aguas</h4>

                            <div class="resumen-produccion-dia__grid">
                                <?php foreach ($resumenComplementosPorFecha[$fecha] as $complemento): ?>
                                    <?php
                                        $idProd        = (int)($complemento["id_producto"] ?? 0);
                                        $agotadoManual = (int)($complemento["agotado_manual"] ?? 0);
                                        $claseExtra    = $agotadoManual ? 'tarjeta-produccion--agotado' : '';
                                    ?>
                                    <div class="tarjeta-produccion <?php echo $claseExtra; ?>"
                                         <?php if ($idProd): ?>
                                             data-id-producto="<?php echo $idProd; ?>"
                                             data-disponible="<?php echo $agotadoManual ? '0' : '1'; ?>"
                                             data-nombre="<?php echo htmlspecialchars($complemento['nombre_producto']); ?>"
                                         <?php endif; ?>>
                                        <span class="pz-tira pz-fibra" aria-hidden="true"></span>
                                        <span class="tarjeta-produccion__nombre">
                                            <?php echo htmlspecialchars($complemento["nombre_producto"]); ?>
                                        </span>
                                        <strong class="tarjeta-produccion__total">
                                            <?php echo (int)$complemento["total"]; ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="tabla-pedidos-wrapper">
                        <table class="tabla-pedidos">
                            <thead>
                                <tr>
                                    <th>Folio</th>
                                    <th>Cliente</th>
                                    <th>Ubicación</th>
                                    <th>Hora</th>
                                    <th>Pago</th>
                                    <th>Total</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($listaPedidos as $pedido): ?>
                                    <tr id="pedido-<?php echo (int)$pedido["id_pedido"]; ?>"
                                        class="<?php echo ((int)$pedido["visto"] === 0) ? 'fila-pedido-nuevo' : 'fila-pedido-visto'; ?> fila-pedido"
                                        data-folio="<?php echo strtolower(htmlspecialchars($pedido["folio"])); ?>"
                                        data-id="<?php echo (int)$pedido["id_pedido"]; ?>"
                                        data-ubicacion="<?php echo htmlspecialchars($pedido["nombre_ubicacion"]); ?>"
                                        data-hora="<?php echo htmlspecialchars($pedido["hora_entrega"]); ?>"
                                        data-telefono="<?php echo htmlspecialchars($pedido["telefono"] ?? ''); ?>"
                                        data-nombre="<?php echo htmlspecialchars($pedido["nombre_cliente"] ?? ''); ?>"
                                        data-total="<?php echo number_format((float)$pedido["total"], 2); ?>">
                                        <td>
                                            <div class="folio-pedido">
                                                <strong><?php echo htmlspecialchars($pedido["folio"]); ?></strong>
                                                <?php if ((int)$pedido["visto"] === 0): ?>
                                                    <span class="badge-nuevo">Nuevo</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($pedido["nombre_cliente"]); ?></strong><br>
                                            <span class="texto-secundario"><?php echo htmlspecialchars($pedido["telefono"]); ?></span>
                                            <div class="wa-estados" data-wa-id="<?php echo (int)$pedido["id_pedido"]; ?>"><?php
                                                echo etiquetaWA("Confirmación", $pedido["wa_confirmacion"]) . etiquetaWA("Llegada", $pedido["wa_llegada"]);
                                            ?></div>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($pedido["nombre_ubicacion"]); ?><br>
                                            <span class="texto-secundario">
                                                <?php echo ucfirst(htmlspecialchars($pedido["tipo_ubicacion"])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="pp-hora"><?php echo date("g:i A", strtotime($pedido["hora_entrega"])); ?></span>
                                            <span class="pp-comidas"><?php echo (int)$pedido["num_menus"]; ?> <?php echo (int)$pedido["num_menus"] === 1 ? "comida" : "comidas"; ?></span>
                                        </td>
                                        <td>
                                            <span class="<?php echo obtenerClaseEstadoPago($pedido["estado_pago"]); ?>">
                                                <?php echo htmlspecialchars(obtenerTextoEstadoPago($pedido["estado_pago"])); ?>
                                            </span>
                                            <br>
                                            <span class="texto-secundario">
                                                <?php echo htmlspecialchars($pedido["metodo_pago"]); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong>$<?php echo number_format((float)$pedido["total"], 2); ?></strong>
                                        </td>
                                        <td>
                                            <div class="acciones-fila">
                                                <a class="btn-tabla" href="ver_pedido.php?id=<?php echo urlencode($pedido["id_pedido"]); ?>">
                                                    Ver detalle
                                                </a>
                                                <?php if ($pedido["metodo_pago"] === "Transferencia" && $pedido["estado_pago"] === "Pendiente de validación"): ?>
                                                    <a class="btn-tabla btn-tabla--confirmar" href="confirmar_pago.php?id=<?php echo (int)$pedido["id_pedido"]; ?>"
                                                       data-id="<?php echo (int)$pedido["id_pedido"]; ?>" data-menus="<?php echo (int)$pedido["num_menus"]; ?>">
                                                        Confirmar pago
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (in_array($pedido["metodo_pago"], ["Efectivo", "Tarjeta"]) || $pedido["estado_pago"] === "Pagado"): ?>
                                                    <?php if ((int)$pedido["num_menus"] > 1): ?>
                                                        <button class="btn-tabla btn-tabla--imprimir btn-tabla--imprimir-sep" data-id="<?php echo (int)$pedido["id_pedido"]; ?>">
                                                            Imprimir separado
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn-tabla btn-tabla--imprimir" data-id="<?php echo (int)$pedido["id_pedido"]; ?>">
                                                            Imprimir ticket
                                                        </button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if (!empty($pedido["comprobante_pago"])): ?>
                                                    <?php $rutaComp = __DIR__ . "/../uploads/comprobantes/" . $pedido["comprobante_pago"]; ?>
                                                    <?php if (file_exists($rutaComp)): ?>
                                                        <a class="btn-tabla btn-tabla--comprobante" target="_blank" href="../uploads/comprobantes/<?php echo rawurlencode($pedido["comprobante_pago"]); ?>">
                                                            Ver comprobante
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>

<iframe id="iframe-ticket" style="display:none;"></iframe>

<audio id="audio-alerta-pedido" preload="auto">
    <source src="../assets/audio/notificacion.mp3" type="audio/mpeg">
</audio>

<script>
document.addEventListener("DOMContentLoaded", function () {

    // ============================================================
    // HELPERS WHATSAPP
    // ============================================================
    function normalizarTelefono(tel) {
        if (!tel) return "";
        var digitos = tel.replace(/\D/g, "");
        if (digitos.length === 10) digitos = "52" + digitos;
        return digitos;
    }

    function formatHoraWA(hora24) {
        if (!hora24) return hora24;
        var partes = hora24.split(":");
        var h = parseInt(partes[0], 10);
        var m = partes[1] || "00";
        var ampm = h >= 12 ? "PM" : "AM";
        if (h > 12) h -= 12;
        if (h === 0) h = 12;
        return h + ":" + m + " " + ampm;
    }

    function abrirWhatsAppConfirmacion(fila) {
        if (!fila) return;
        var tel      = normalizarTelefono(fila.dataset.telefono || "");
        var nombre   = fila.dataset.nombre    || "";
        var folio    = (fila.dataset.folio    || "").toUpperCase();
        var ubicacion = fila.dataset.ubicacion || "";
        var horaRaw  = fila.dataset.hora      || "";
        var total    = fila.dataset.total     || "";
        if (!tel) return;
        var texto = encodeURIComponent(
            "Hola *" + nombre + "* 👋 Tu pedido Zabisu está confirmado ✅\n" +
            "*Folio:* " + folio + "\n" +
            "*Punto de entrega:* " + ubicacion + "\n" +
            "*Horario:* " + formatHoraWA(horaRaw) + "\n" +
            "*Total:* $" + total + "\n" +
            "¡Gracias por tu preferencia! 🍱"
        );
        window.open("https://wa.me/" + tel + "?text=" + texto, "_blank");
    }

    // ============================================================
    // TOGGLE PEDIDOS DE PRUEBA
    // ============================================================
    var btnTogglePrueba = document.getElementById("btn-toggle-prueba");
    var seccionPrueba   = document.getElementById("seccion-prueba");

    if (btnTogglePrueba && seccionPrueba) {
        btnTogglePrueba.addEventListener("click", function () {
            var visible = seccionPrueba.style.display !== "none";
            seccionPrueba.style.display = visible ? "none" : "block";
            btnTogglePrueba.textContent = visible ? "Mostrar" : "Ocultar";
        });
    }

    // ============================================================
    // FILTROS DE PEDIDOS
    // ============================================================
    const filtroBusqueda   = document.getElementById("filtro-busqueda");
    const filtroUbicacion  = document.getElementById("filtro-ubicacion");
    const filtroHora       = document.getElementById("filtro-hora");
    const btnLimpiar       = document.getElementById("btn-limpiar-filtros");
    const sinResultados    = document.getElementById("filtros-sin-resultados");

    function aplicarFiltros() {
        const busqueda  = (filtroBusqueda  ? filtroBusqueda.value.toLowerCase().trim()  : "");
        const ubicacion = (filtroUbicacion ? filtroUbicacion.value                       : "");
        const hora      = (filtroHora      ? filtroHora.value                            : "");

        let totalVisibles = 0;

        document.querySelectorAll(".grupo-fecha-pedidos").forEach(function (grupo) {
            let visiblesEnGrupo = 0;

            grupo.querySelectorAll(".fila-pedido").forEach(function (fila) {
                const folio     = fila.dataset.folio     || "";
                const id        = String(fila.dataset.id || "");
                const filUb     = fila.dataset.ubicacion || "";
                const filHora   = fila.dataset.hora      || "";

                const coincideBusqueda  = !busqueda  || folio.includes(busqueda) || id.includes(busqueda);
                const coincideUbicacion = !ubicacion || filUb  === ubicacion;
                const coincideHora      = !hora      || filHora === hora;

                const visible = coincideBusqueda && coincideUbicacion && coincideHora;
                fila.style.display = visible ? "" : "none";
                if (visible) { visiblesEnGrupo++; totalVisibles++; }
            });

            grupo.style.display = visiblesEnGrupo > 0 ? "" : "none";
        });

        if (sinResultados) {
            sinResultados.style.display = totalVisibles === 0 ? "block" : "none";
        }
    }

    if (filtroBusqueda)  filtroBusqueda.addEventListener("input",  aplicarFiltros);
    if (filtroUbicacion) filtroUbicacion.addEventListener("change", aplicarFiltros);
    if (filtroHora)      filtroHora.addEventListener("change",      aplicarFiltros);

    if (btnLimpiar) {
        btnLimpiar.addEventListener("click", function () {
            if (filtroBusqueda)  filtroBusqueda.value  = "";
            if (filtroUbicacion) filtroUbicacion.value = "";
            if (filtroHora)      filtroHora.value       = "";
            aplicarFiltros();
        });
    }

    // ============================================================
    // ALERTAS DE NUEVOS PEDIDOS
    // ============================================================
    // El navegador solo deja sonar audio si alguien tocó la página. Como la
    // página se recarga sola con cada pedido, al cargar se prueba si puede
    // sonar; si no, se muestra el aviso "Activar sonido" hasta que lo toquen.
    let totalNuevosActual = <?php echo (int)$totalNuevosActual; ?>;
    let ultimoIdActual = <?php echo $ultimoIdPedido; ?>;
    const audioAlerta = document.getElementById("audio-alerta-pedido");
    const avisoSonido = document.getElementById("aviso-sonido");

    let sonidoListo = false;

    function marcarSonido(activo) {
        sonidoListo = activo;
        if (avisoSonido) avisoSonido.hidden = activo;
    }

    function probarSonido() {
        if (!audioAlerta) return;
        audioAlerta.volume = 0;
        audioAlerta.play().then(function () {
            audioAlerta.pause();
            audioAlerta.currentTime = 0;
            audioAlerta.volume = 1;
            marcarSonido(true);
        }).catch(function () {
            audioAlerta.volume = 1;
            marcarSonido(false);
        });
    }

    function habilitarAudio() {
        if (!sonidoListo) probarSonido();
    }

    document.addEventListener("click", habilitarAudio);
    document.addEventListener("keydown", habilitarAudio);
    document.addEventListener("touchend", habilitarAudio);
    probarSonido();

    function sonarYRecargar() {
        var recargado = false;
        function recargar() {
            if (recargado) return;
            recargado = true;
            window.location.reload();
        }
        if (audioAlerta) {
            audioAlerta.currentTime = 0;
            audioAlerta.volume = 1;
            audioAlerta.onended = recargar;
            audioAlerta.play().catch(function () { marcarSonido(false); });
        }
        // Se recarga al terminar el sonido (o a los 4 s si no pudo sonar)
        setTimeout(recargar, 4000);
    }

    function revisarNuevosPedidos() {
        fetch("check_nuevos_pedidos.php", {
            method: "GET",
            cache: "no-store"
        })
        .then(response => response.json())
        .then(data => {
            const totalNuevosServidor = parseInt(data.total_nuevos || 0, 10);
            const ultimoIdServidor = parseInt(data.ultimo_id || 0, 10);

            if (ultimoIdServidor > ultimoIdActual || totalNuevosServidor > totalNuevosActual) {
                ultimoIdActual = ultimoIdServidor;
                totalNuevosActual = totalNuevosServidor;
                sonarYRecargar();
                return;
            }

            ultimoIdActual = Math.max(ultimoIdActual, ultimoIdServidor);
            totalNuevosActual = totalNuevosServidor;
        })
        .catch(error => {
            console.error("Error al revisar nuevos pedidos:", error);
        });
    }

    setInterval(revisarNuevosPedidos, 10000);

    // ============================================================
    // PALOMITAS DE WHATSAPP (se actualizan solas con el webhook)
    // ============================================================
    function refrescarEstadosWA() {
        fetch("wa_estados.php", { cache: "no-store" })
            .then(function (r) { return r.ok ? r.json() : {}; })
            .then(function (estados) {
                Object.keys(estados).forEach(function (id) {
                    var caja = document.querySelector('.wa-estados[data-wa-id="' + id + '"]');
                    if (caja && caja.innerHTML !== estados[id]) caja.innerHTML = estados[id];
                });
            })
            .catch(function () {});
    }
    setInterval(refrescarEstadosWA, 10000);
    // Recién impreso: el envío y su primera palomita tardan unos segundos
    function revisarEstadosWAPronto() {
        setTimeout(refrescarEstadosWA, 2000);
        setTimeout(refrescarEstadosWA, 6000);
    }

    // Imprimir ticket directo sin abrir nueva pestaña. Un solo manejador para
    // "Imprimir ticket" e "Imprimir separado" (el separado también lleva la clase
    // --imprimir), que además sirve para los botones que aparecen al confirmar un pago.
    var iframeTicket = document.getElementById("iframe-ticket");

    // Imprime el ticket del iframe una sola vez, cuando ya cargaron sus letras
    // (ZABISU en Alfa Slab One); si tardan más de 1.5 s imprime de todos modos.
    // ticket.php no se imprime solo dentro del iframe, para que no salga doble.
    function imprimirTicketCargado() {
        var ventana = iframeTicket.contentWindow;
        var doc = iframeTicket.contentDocument;
        var impreso = false;
        function imprimir() {
            if (impreso) return;
            impreso = true;
            ventana.focus();
            ventana.print();
        }
        var listo = doc && doc.fonts && doc.fonts.ready ? doc.fonts.ready : Promise.resolve();
        listo.then(imprimir, imprimir);
        setTimeout(imprimir, 1500);
    }

    document.addEventListener("click", function (e) {
        var btn = e.target.closest(".btn-tabla--imprimir");
        if (!btn) return;
        var id = btn.dataset.id;
        var separado = btn.classList.contains("btn-tabla--imprimir-sep");
        var fila = btn.closest("tr");

        // Marcar fila como vista visualmente
        if (fila) {
            fila.classList.remove("fila-pedido-nuevo");
            fila.classList.add("fila-pedido-visto");
            var badge = fila.querySelector(".badge-nuevo");
            if (badge) badge.remove();
        }

        // Llamar imprimir_y_notificar para marcar visto (correo desactivado)
        fetch("imprimir_y_notificar.php?id=" + id, { cache: "no-store" }).then(revisarEstadosWAPronto);

        // Cargar ticket en iframe oculto y disparar print
        iframeTicket.onload = imprimirTicketCargado;
        iframeTicket.src = "ticket.php?id=" + id + (separado ? "&separado=1" : "");
    });

    // Confirmar pago por transferencia sin recargar: solo cambia esa fila,
    // la pantalla no se mueve y el botón pasa a "Imprimir ticket" en su lugar
    document.addEventListener("click", function (e) {
        var btn = e.target.closest(".btn-tabla--confirmar");
        if (!btn || btn.dataset.enviando) return;
        e.preventDefault();
        btn.dataset.enviando = "1";
        var textoOriginal = btn.textContent;
        btn.textContent = "Confirmando…";
        btn.style.pointerEvents = "none";
        btn.style.opacity = ".6";

        fetch("confirmar_pago.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded", "Accept": "application/json" },
            body: "id=" + encodeURIComponent(btn.dataset.id),
            cache: "no-store"
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.ok) throw new Error(data.mensaje || "No se pudo confirmar el pago.");
            var fila = btn.closest("tr");
            var estado = fila ? fila.querySelector("span.estado") : null;
            if (estado) {
                estado.className = data.clase;
                estado.textContent = data.texto;
            }
            var imprimir = document.createElement("button");
            var separado = parseInt(btn.dataset.menus, 10) > 1;
            imprimir.className = "btn-tabla btn-tabla--imprimir" + (separado ? " btn-tabla--imprimir-sep" : "");
            imprimir.dataset.id = btn.dataset.id;
            imprimir.textContent = separado ? "Imprimir separado" : "Imprimir ticket";
            btn.replaceWith(imprimir);
        })
        .catch(function (err) {
            alert(err.message || "No se pudo confirmar el pago. Revisa la conexión e intenta de nuevo.");
            btn.textContent = textoOriginal;
            btn.style.pointerEvents = "";
            btn.style.opacity = "";
            delete btn.dataset.enviando;
        });
    });

    // ============================================================
    // NOTIFICACIÓN DE LLEGADA AL PUNTO
    // ============================================================
    const btnToggleNotif   = document.getElementById("btn-toggle-notificacion");
    const bloqueNotif      = document.getElementById("bloque-notificacion-ruta");
    const btnEnviarNotif   = document.getElementById("btn-enviar-notificacion");
    const resultadoNotif   = document.getElementById("notificacion-resultado");
    const notifFecha       = document.getElementById("notif-fecha");
    const notifUbicacion   = document.getElementById("notif-ubicacion");
    const notifHora        = document.getElementById("notif-hora");

    if (btnToggleNotif && bloqueNotif) {
        btnToggleNotif.addEventListener("click", function () {
            const visible = bloqueNotif.style.display !== "none";
            bloqueNotif.style.display = visible ? "none" : "block";
            btnToggleNotif.classList.toggle("btn-notificar-ruta--activo", !visible);
            if (!visible) {
                bloqueNotif.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    }

    // ── AVISOS DE LLEGADA DE HOY (un botón por punto y horario) ──
    const listaAvisos     = document.getElementById("avisos-hoy");
    const badgePendientes = document.getElementById("avisos-pendientes");

    function horaATexto(hora24) {
        var p = hora24.split(":"), h = parseInt(p[0], 10);
        return (h % 12 || 12) + ":" + p[1] + " " + (h < 12 ? "AM" : "PM");
    }

    // Marca en rojo los horarios que ya pasaron de su hora sin aviso y
    // pone el número de pendientes atrasados en el botón del panel.
    function revisarAvisosAtrasados() {
        if (!listaAvisos) return;
        var ahora = new Date(), atrasados = 0;
        listaAvisos.querySelectorAll(".aviso-hoy").forEach(function (li) {
            var pendiente = !li.classList.contains("aviso-hoy--listo") && !li.classList.contains("aviso-hoy--sinwa");
            var p = li.dataset.hora.split(":");
            var limite = new Date(); limite.setHours(+p[0], +p[1], 0, 0);
            var atrasado = pendiente && ahora >= limite;
            li.classList.toggle("aviso-hoy--atrasado", atrasado);
            if (atrasado) atrasados++;
        });
        if (badgePendientes) {
            badgePendientes.hidden = atrasados === 0;
            badgePendientes.textContent = atrasados + " sin avisar";
        }
    }
    revisarAvisosAtrasados();
    setInterval(revisarAvisosAtrasados, 30000);

    function marcarAvisado(li, enviados) {
        var ahora = new Date();
        var hora = horaATexto(ahora.getHours() + ":" + String(ahora.getMinutes()).padStart(2, "0"));
        li.classList.remove("aviso-hoy--atrasado");
        li.classList.add("aviso-hoy--listo");
        li.querySelector(".aviso-hoy__accion").innerHTML =
            '<span class="aviso-hoy__estado">✓ Avisado ' + hora +
            (enviados !== null ? ", " + enviados + " enviado" + (enviados !== 1 ? "s" : "") : "") + "</span>";
        revisarAvisosAtrasados();
    }

    if (listaAvisos) {
        listaAvisos.addEventListener("click", function (e) {
            var btn = e.target.closest(".btn-avisar");
            if (!btn) return;
            var li = btn.closest(".aviso-hoy");
            var ubicacion = li.dataset.ubicacion, hora = li.dataset.hora;
            if (!confirm("¿Avisar a los clientes de " + ubicacion + ", " + horaATexto(hora) + " que su pedido ya llegó?")) return;

            var res = li.querySelector(".aviso-hoy__resultado");
            res.hidden = true;
            btn.disabled = true;
            btn.textContent = "Enviando…";

            var datos = new FormData();
            datos.append("fecha", "<?php echo date('Y-m-d'); ?>");
            datos.append("nombre_ubicacion", ubicacion);
            datos.append("hora_entrega", hora);

            fetch("notificar_ruta.php", { method: "POST", body: datos })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) {
                        if (/ya fue enviada/.test(data.mensaje || "")) { marcarAvisado(li, null); return; }
                        res.className = "aviso-hoy__resultado aviso-hoy__resultado--error";
                        res.textContent = data.mensaje || "No se pudo enviar.";
                        res.hidden = false;
                        btn.disabled = false;
                        btn.textContent = "Reintentar";
                        return;
                    }
                    marcarAvisado(li, data.enviados || 0);
                    var fallidos = data.fallidos || [];
                    if (fallidos.length) {
                        res.className = "aviso-hoy__resultado aviso-hoy__resultado--error";
                        res.innerHTML = "No les llegó a: " + fallidos.map(function (f) {
                            var tel = normalizarTelefono(f.telefono || "");
                            var nombre = String(f.nombre).replace(/[<>&"]/g, "");
                            return tel ? '<a href="https://wa.me/' + tel + '" target="_blank" rel="noopener">' + nombre + "</a>" : nombre;
                        }).join(", ") + ". Escríbeles desde el 55.";
                        res.hidden = false;
                    }
                    if (typeof refrescarEstadosWA === "function") setTimeout(refrescarEstadosWA, 3000);
                })
                .catch(function () {
                    res.className = "aviso-hoy__resultado aviso-hoy__resultado--error";
                    res.textContent = "No se pudo conectar con el servidor. Revisa el internet y reintenta.";
                    res.hidden = false;
                    btn.disabled = false;
                    btn.textContent = "Reintentar";
                });
        });
    }

    // ── RESUMEN DE RUTA ──────────────────────────────────────────
    const btnToggleResumenRuta = document.getElementById("btn-toggle-resumen-ruta");
    const bloqueResumenRuta    = document.getElementById("bloque-resumen-ruta");

    if (btnToggleResumenRuta && bloqueResumenRuta) {
        btnToggleResumenRuta.addEventListener("click", function () {
            const visible = bloqueResumenRuta.style.display !== "none";
            bloqueResumenRuta.style.display = visible ? "none" : "block";
            btnToggleResumenRuta.classList.toggle("btn-resumen-ruta--activo", !visible);
            if (!visible) {
                bloqueResumenRuta.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    }

    if (btnEnviarNotif) {
        btnEnviarNotif.addEventListener("click", function () {
            const fecha     = notifFecha     ? notifFecha.value     : "";
            const ubicacion = notifUbicacion ? notifUbicacion.value : "";
            const hora      = notifHora      ? notifHora.value      : "";

            if (!ubicacion || !hora) {
                mostrarResultadoNotif("error", "Selecciona una ubicación y un horario antes de enviar.");
                return;
            }

            btnEnviarNotif.disabled    = true;
            btnEnviarNotif.textContent = "Cargando…";

            const datos = new FormData();
            datos.append("fecha",            fecha);
            datos.append("nombre_ubicacion", ubicacion);
            datos.append("hora_entrega",     hora);

            fetch("notificar_ruta.php", { method: "POST", body: datos })
                .then(r => r.json())
                .then(function (data) {
                    if (!data.ok) {
                        mostrarResultadoNotif("error", data.mensaje || "Ocurrió un error.");
                        restablecerBotonNotif();
                        return;
                    }

                    // Por correo el envío termina en la misma petición
                    if (data.en_proceso === false) {
                        mostrarResultadoFinalNotif(data, ubicacion, hora);
                        return;
                    }

                    // El envío real ya no bloquea esta petición — se hace en
                    // segundo plano en wa-service. Se avisa de inmediato y se
                    // consulta el resultado real cada pocos segundos, sin
                    // dejar el panel colgado ni ocupar el servidor.
                    var total = data.total || 0;
                    btnEnviarNotif.textContent = "Enviando…";
                    mostrarResultadoNotif("info", "📨 Enviando WhatsApp a " + total + " cliente" + (total !== 1 ? "s" : "") + "… puedes seguir usando el panel mientras tanto.");
                    consultarEstadoNotificacion(data.job_id, fecha, ubicacion, hora, 0);
                })
                .catch(function () {
                    mostrarResultadoNotif("error", "No se pudo conectar con el servidor.");
                    restablecerBotonNotif();
                });
        });
    }

    function restablecerBotonNotif() {
        if (!btnEnviarNotif) return;
        btnEnviarNotif.disabled    = false;
        btnEnviarNotif.textContent = "Notificar llegada por WhatsApp";
    }

    function consultarEstadoNotificacion(jobId, fecha, ubicacion, hora, intento) {
        // Tope de ~6 minutos de reintentos (120 x 3s) — más que suficiente
        // incluso en el peor caso conocido de sesión de WhatsApp degradada.
        if (intento > 120) {
            mostrarResultadoNotif("error", "No se pudo confirmar el envío después de varios minutos. Revisa el resumen de ruta o reintenta más tarde.");
            restablecerBotonNotif();
            return;
        }

        const datos = new FormData();
        datos.append("job_id",           jobId);
        datos.append("fecha",            fecha);
        datos.append("nombre_ubicacion", ubicacion);
        datos.append("hora_entrega",     hora);

        fetch("notificar_ruta_estado.php", { method: "POST", body: datos })
            .then(r => r.json())
            .then(function (data) {
                if (!data.ok) {
                    mostrarResultadoNotif("error", data.mensaje || "No se pudo confirmar el envío.");
                    restablecerBotonNotif();
                    return;
                }

                if (data.en_proceso) {
                    setTimeout(function () {
                        consultarEstadoNotificacion(jobId, fecha, ubicacion, hora, intento + 1);
                    }, 3000);
                    return;
                }

                mostrarResultadoFinalNotif(data, ubicacion, hora);
            })
            .catch(function () {
                setTimeout(function () {
                    consultarEstadoNotificacion(jobId, fecha, ubicacion, hora, intento + 1);
                }, 5000);
            });
    }

    function mostrarResultadoFinalNotif(data, ubicacion, hora) {
        var enviados  = data.enviados || 0;
        var fallidos  = data.fallidos || [];
        var total     = data.total || 0;
        var tipo      = fallidos.length > 0 ? "advertencia" : "exito";
        var canal     = data.canal === "correo" ? "por correo" : "por WhatsApp";
        var msg       = "✅ " + enviados + " de " + total + " aviso" + (total !== 1 ? "s" : "") + " enviado" + (enviados !== 1 ? "s" : "") + " " + canal + ".";
        if (data.sin_contacto) {
            msg += "<div style='margin-top:6px;font-size:13px;opacity:.75;'>" + data.sin_contacto + " cliente" + (data.sin_contacto !== 1 ? "s" : "") + " sin " + (data.canal === "correo" ? "correo" : "WhatsApp") + " registrado.</div>";
        }

        if (fallidos.length > 0) {
            msg += "<div style='margin-top:8px;color:#c0392b;font-size:13px;'>⚠️ " + fallidos.length + " no se pudo" + (fallidos.length !== 1 ? "ieron" : "") + " confirmar:</div>";
            msg += "<ul style='margin:6px 0 0;padding-left:18px;font-size:13px;'>";
            fallidos.forEach(function (f) {
                msg += "<li>" + f.nombre + " (" + f.folio + ") — " + f.error + "</li>";
            });
            msg += "</ul>";
        }

        // Links manuales plegables como respaldo — sobre todo útiles para los que fallaron
        var conTel = (data.clientes || []).filter(function (c) { return c.telefono; });
        if (conTel.length > 0) {
            var horaBonita = formatHoraWA(hora);
            msg += "<details style='margin-top:12px;'><summary style='cursor:pointer;font-size:13px;opacity:.55;'>Ver links manuales (respaldo)</summary><div style='margin-top:8px;'>";
            conTel.forEach(function (cliente) {
                var tel   = normalizarTelefono(cliente.telefono || "");
                var texto = encodeURIComponent(
                    "Hola *" + cliente.nombre + "* 📍 Tu pedido Zabisu *" + cliente.folio +
                    "* ya llegó a *" + ubicacion + "*. ¡Pasa a recogerlo antes de las " + horaBonita + "! 🍱"
                );
                if (tel) {
                    msg += "<a href='https://wa.me/" + tel + "?text=" + texto + "' target='_blank' style='display:block;margin:4px 0;padding:8px 12px;background:#25D366;color:#fff;border-radius:8px;text-decoration:none;font-size:13px;'>📱 " + cliente.nombre + " · " + cliente.folio + "</a>";
                }
            });
            msg += "</div></details>";
        }

        mostrarResultadoNotif(tipo, msg);
        restablecerBotonNotif();
    }

    function mostrarResultadoNotif(tipo, html) {
        if (!resultadoNotif) return;
        resultadoNotif.className = "notificacion-resultado notificacion-resultado--" + tipo;
        resultadoNotif.innerHTML = html;
        resultadoNotif.style.display = "block";
    }

    // ============================================================
    // MARCAR PRODUCTO AGOTADO / RESTAURAR
    // ============================================================
    document.querySelectorAll(".tarjeta-produccion[data-id-producto]").forEach(function (tarjeta) {
        tarjeta.addEventListener("click", function () {
            var idProducto  = tarjeta.dataset.idProducto;
            var nombre      = tarjeta.dataset.nombre || "este producto";
            var disponible  = tarjeta.dataset.disponible === "1";
            var accion      = disponible ? "agotado" : "disponible";
            var msg         = disponible
                ? "¿Marcar \"" + nombre + "\" como AGOTADO?\nLos clientes ya no podrán seleccionarlo."
                : "¿Restaurar disponibilidad de \"" + nombre + "\"?\nLos clientes podrán volver a seleccionarlo.";

            if (!confirm(msg)) return;

            var fd = new FormData();
            fd.append("id_producto", idProducto);
            fd.append("accion", accion);

            fetch("agotado_ajax.php", { method: "POST", body: fd })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) { alert("Error: " + (data.error || "No se pudo actualizar.")); return; }
                    tarjeta.dataset.disponible = data.disponible ? "1" : "0";
                    tarjeta.classList.toggle("tarjeta-produccion--agotado", !data.disponible);
                })
                .catch(function () { alert("Error de red al actualizar el producto."); });
        });
    });

    // ============================================================
    // AUTO-IMPRESIÓN DE TICKETS TAB- (desde tableta)
    // ============================================================
    var tabAutoprint = <?= $tabAutoprintJS ?>;
    if (tabAutoprint.length > 0 && iframeTicket) {
        tabAutoprint.forEach(function (orden, idx) {
            var key = "tab_impreso_" + orden.id;
            if (localStorage.getItem(key)) return;
            localStorage.setItem(key, "1");
            setTimeout(function () {
                fetch("imprimir_y_notificar.php?id=" + orden.id, { cache: "no-store" }).then(revisarEstadosWAPronto);
                iframeTicket.onload = imprimirTicketCargado;
                iframeTicket.src = "ticket.php?id=" + orden.id + (orden.num_menus > 1 ? "&separado=1" : "");
            }, idx * 3000);
        });
    }
});
</script>

</body>
</html>