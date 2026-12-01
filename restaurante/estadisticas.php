<?php
require_once "../config/db.php";
require_once "auth_check.php";
require_once "../includes/origen.php";

/*
    Rango de fechas (por defecto: mes actual)
*/
$hoy        = date("Y-m-d");
$primerDia  = date("Y-m-01");

$fechaInicio = isset($_GET["fecha_inicio"]) && $_GET["fecha_inicio"] !== ""
    ? $_GET["fecha_inicio"]
    : $primerDia;

$fechaFin = isset($_GET["fecha_fin"]) && $_GET["fecha_fin"] !== ""
    ? $_GET["fecha_fin"]
    : $hoy;

// Asegurar que inicio <= fin
if ($fechaInicio > $fechaFin) {
    [$fechaInicio, $fechaFin] = [$fechaFin, $fechaInicio];
}

/*
    Subquery reutilizable: fecha del menú por pedido
*/
$subFecha = "(SELECT pm2.id_pedido, MIN(md2.fecha) AS fecha_menu
              FROM pedido_menus pm2
              INNER JOIN detalle_pedido dp2 ON dp2.id_pedido_menu = pm2.id_pedido_menu
              INNER JOIN productos pr2 ON pr2.id_producto = dp2.id_producto
              INNER JOIN menu_dia md2 ON md2.id_menu = pr2.id_menu
              GROUP BY pm2.id_pedido) AS mi";

/*
    KPIs generales (filtrados por fecha del menú, sin pedidos de prueba)
*/
$sqlKpis = "SELECT
                COUNT(*)                                                          AS total_pedidos,
                COALESCE(SUM(p.total), 0)                                         AS total_ventas,
                COALESCE(SUM(CASE WHEN p.metodo_pago = 'Transferencia' THEN p.total ELSE 0 END), 0) AS total_transferencia,
                COALESCE(SUM(CASE WHEN p.metodo_pago = 'Efectivo'       THEN p.total ELSE 0 END), 0) AS total_efectivo,
                COALESCE(SUM(CASE WHEN p.estado_pago = 'Pagado'                    THEN p.total ELSE 0 END), 0) AS total_confirmado,
                COALESCE(SUM(CASE WHEN p.estado_pago = 'Pendiente de validación'   THEN p.total ELSE 0 END), 0) AS total_por_confirmar
            FROM pedidos p
            LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
            WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
              AND p.es_prueba = 0";
$stmtKpis = $conexion->prepare($sqlKpis);
$stmtKpis->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$kpis = $stmtKpis->fetch(PDO::FETCH_ASSOC);

/*
    ¿De dónde llegan los pedidos? (?origen= de los links de redes; sin
    origen = directo). Cliente nuevo = su primer pedido con ese teléfono.
*/
$pedidosPorOrigen = [];
try {
    origenPrepararTabla($conexion);
    $stmtOrigen = $conexion->prepare(
        "SELECT COALESCE(po.origen, 'directo') AS origen,
                COUNT(*) AS pedidos,
                COALESCE(SUM(mc.num_menus), 0) AS comidas,
                SUM(CASE WHEN p.telefono <> '' AND NOT EXISTS (
                        SELECT 1 FROM pedidos p0
                        WHERE p0.telefono = p.telefono AND p0.es_prueba = 0 AND p0.id_pedido < p.id_pedido
                    ) THEN 1 ELSE 0 END) AS nuevos
         FROM pedidos p
         LEFT JOIN pedido_origen po ON po.id_pedido = p.id_pedido
         LEFT JOIN (SELECT id_pedido, COUNT(*) AS num_menus FROM pedido_menus GROUP BY id_pedido) mc
                ON mc.id_pedido = p.id_pedido
         LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
         WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
           AND p.es_prueba = 0
         GROUP BY COALESCE(po.origen, 'directo')
         ORDER BY pedidos DESC"
    );
    $stmtOrigen->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
    $pedidosPorOrigen = $stmtOrigen->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("estadisticas origen: " . $e->getMessage());
}
$nombresOrigen = ["instagram" => "Instagram", "facebook" => "Facebook", "whatsapp" => "WhatsApp",
                  "tiktok" => "TikTok", "directo" => "Directo / sin link"];

/*
    Total de comidas
*/
$sqlComidas = "SELECT COUNT(*) AS total_comidas
               FROM pedido_menus pm
               INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
               LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
               WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                 AND p.es_prueba = 0";
$stmtComidas = $conexion->prepare($sqlComidas);
$stmtComidas->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$totalComidas = (int)$stmtComidas->fetchColumn();

/*
    Ventas por fecha de menú
*/
$sqlPorDia = "SELECT
                COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha,
                COUNT(*)                                       AS pedidos,
                COALESCE(SUM(p.total), 0)                      AS total
              FROM pedidos p
              LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
              WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                AND p.es_prueba = 0
              GROUP BY COALESCE(mi.fecha_menu, DATE(p.fecha_pedido))
              ORDER BY fecha ASC";
$stmtPorDia = $conexion->prepare($sqlPorDia);
$stmtPorDia->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$ventasPorDia = $stmtPorDia->fetchAll(PDO::FETCH_ASSOC);

/*
    Ventas por ubicación
*/
$sqlPorUbicacion = "SELECT
                        u.nombre_ubicacion,
                        u.tipo,
                        COUNT(*)                  AS pedidos,
                        COALESCE(SUM(p.total), 0) AS total
                    FROM pedidos p
                    INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
                    INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
                    LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
                    WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                      AND p.es_prueba = 0
                    GROUP BY u.id_ubicacion, u.nombre_ubicacion, u.tipo
                    ORDER BY total DESC";
$stmtPorUbicacion = $conexion->prepare($sqlPorUbicacion);
$stmtPorUbicacion->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$ventasPorUbicacion = $stmtPorUbicacion->fetchAll(PDO::FETCH_ASSOC);

/*
    Distribución por método de pago
*/
$sqlPorMetodo = "SELECT
                    p.metodo_pago,
                    COUNT(*)                  AS pedidos,
                    COALESCE(SUM(p.total), 0) AS total
                 FROM pedidos p
                 LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
                 WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                   AND p.es_prueba = 0
                 GROUP BY p.metodo_pago
                 ORDER BY total DESC";
$stmtPorMetodo = $conexion->prepare($sqlPorMetodo);
$stmtPorMetodo->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$ventasPorMetodo = $stmtPorMetodo->fetchAll(PDO::FETCH_ASSOC);

/*
    Top platos más pedidos
*/
$sqlTopPlatos = "SELECT
                    dp.nombre_producto,
                    COUNT(*) AS total
                 FROM detalle_pedido dp
                 INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
                 INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
                 INNER JOIN productos pr ON pr.id_producto = dp.id_producto
                 LEFT JOIN menu_dia md ON md.id_menu = pr.id_menu
                 WHERE dp.categoria = 'Plato fuerte'
                   AND COALESCE(md.fecha, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                   AND p.es_prueba = 0
                 GROUP BY dp.nombre_producto
                 ORDER BY total DESC
                 LIMIT 10";
$stmtTopPlatos = $conexion->prepare($sqlTopPlatos);
$stmtTopPlatos->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$topPlatos = $stmtTopPlatos->fetchAll(PDO::FETCH_ASSOC);

/*
    Top complementos más pedidos
*/
$sqlTopComplementos = "SELECT
                          dp.nombre_producto,
                          COUNT(*) AS total
                       FROM detalle_pedido dp
                       INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
                       INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
                       INNER JOIN productos pr ON pr.id_producto = dp.id_producto
                       LEFT JOIN menu_dia md ON md.id_menu = pr.id_menu
                       WHERE dp.categoria = 'Complemento'
                         AND COALESCE(md.fecha, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                         AND p.es_prueba = 0
                       GROUP BY dp.nombre_producto
                       ORDER BY total DESC
                       LIMIT 10";
$stmtTopComplementos = $conexion->prepare($sqlTopComplementos);
$stmtTopComplementos->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$topComplementos = $stmtTopComplementos->fetchAll(PDO::FETCH_ASSOC);

/*
    Pedidos detallados del período
*/
$sqlDetallePeriodo = "SELECT
                         p.id_pedido,
                         p.folio,
                         p.nombre_cliente,
                         p.total,
                         p.metodo_pago,
                         p.estado_pago,
                         p.fecha_pedido,
                         COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) AS fecha_menu,
                         h.hora_entrega,
                         u.nombre_ubicacion
                      FROM pedidos p
                      INNER JOIN horarios_ubicacion h ON p.id_horario = h.id_horario
                      INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
                      LEFT JOIN $subFecha ON mi.id_pedido = p.id_pedido
                      WHERE COALESCE(mi.fecha_menu, DATE(p.fecha_pedido)) BETWEEN :fi AND :ff
                        AND p.es_prueba = 0
                      ORDER BY fecha_menu DESC, p.fecha_pedido DESC";
$stmtDetalle = $conexion->prepare($sqlDetallePeriodo);
$stmtDetalle->execute([":fi" => $fechaInicio, ":ff" => $fechaFin]);
$pedidosPeriodo = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

/*
    Helpers
*/
function fmtPeso($n)
{
    return "$" . number_format((float)$n, 2, ".", ",");
}

function fmtFecha($fecha)
{
    $meses = ["ene","feb","mar","abr","may","jun","jul","ago","sep","oct","nov","dic"];
    $t = strtotime($fecha);
    return date("j", $t) . " " . $meses[(int)date("n", $t) - 1] . " " . date("Y", $t);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require __DIR__ . "/../includes/rz_app.php"; ?>
    <title>Estadísticas | Restaurante Zabisu</title>
    <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
    <link rel="stylesheet" href="../assets/css/styles.css?v=8">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body>

<div class="contenedor">

    <div class="hero-zabisu">
        <div class="hero-zabisu__glow"></div>
        <div class="hero-zabisu__contenido">
            <p class="hero-zabisu__eyebrow">RESTAURANTE</p>
            <h1 class="hero-zabisu__titulo">Estadísticas de ventas</h1>
            <p class="hero-zabisu__texto">
                Consulta el desempeño de ventas, métodos de pago y productos más populares.
            </p>
            <a href="panel_general.php" class="btn-volver-panel">← Panel general</a>
        </div>
    </div>

    <!-- FILTRO DE FECHAS -->
    <div class="bloque-formulario estadisticas-filtro">
        <form method="GET" action="" class="estadisticas-filtro__form">
            <div class="estadisticas-filtro__grupo">
                <label for="fecha_inicio">Desde</label>
                <input type="date" id="fecha_inicio" name="fecha_inicio"
                       value="<?php echo htmlspecialchars($fechaInicio); ?>"
                       max="<?php echo $hoy; ?>">
            </div>
            <div class="estadisticas-filtro__grupo">
                <label for="fecha_fin">Hasta</label>
                <input type="date" id="fecha_fin" name="fecha_fin"
                       value="<?php echo htmlspecialchars($fechaFin); ?>"
                       max="<?php echo $hoy; ?>">
            </div>
            <div class="estadisticas-filtro__acciones">
                <button type="submit" class="btn-stepper btn-stepper--siguiente">Aplicar</button>
                <a href="estadisticas.php" class="btn-limpiar-filtros">Este mes</a>
                <a href="estadisticas.php?fecha_inicio=<?php echo date("Y-m-d", strtotime("monday this week")); ?>&fecha_fin=<?php echo $hoy; ?>" class="btn-limpiar-filtros">Esta semana</a>
                <a href="estadisticas.php?fecha_inicio=<?php echo $hoy; ?>&fecha_fin=<?php echo $hoy; ?>" class="btn-limpiar-filtros">Hoy</a>
                <a href="reporte_ventas.php?fecha_inicio=<?php echo urlencode($fechaInicio); ?>&fecha_fin=<?php echo urlencode($fechaFin); ?>" class="btn-tabla" style="text-decoration:none;padding:10px 18px;font-size:14px;">📄 Generar reporte</a>
            </div>
        </form>
        <p class="estadisticas-filtro__rango">
            Mostrando del <strong><?php echo fmtFecha($fechaInicio); ?></strong>
            al <strong><?php echo fmtFecha($fechaFin); ?></strong>
        </p>
    </div>

    <?php if (empty($pedidosPeriodo)): ?>
        <div class="bloque-formulario">
            <p class="nota-formulario">No hay pedidos registrados en el período seleccionado.</p>
        </div>
    <?php else: ?>

    <!-- KPI CARDS -->
    <div class="estadisticas-kpis">
        <div class="kpi-card kpi-card--principal">
            <span class="kpi-card__etiqueta">Ventas totales</span>
            <strong class="kpi-card__valor"><?php echo fmtPeso($kpis["total_ventas"]); ?></strong>
            <span class="kpi-card__sub"><?php echo (int)$kpis["total_pedidos"]; ?> pedido<?php echo (int)$kpis["total_pedidos"] !== 1 ? "s" : ""; ?> &middot; <?php echo $totalComidas; ?> comida<?php echo $totalComidas !== 1 ? "s" : ""; ?></span>
        </div>
        <div class="kpi-card">
            <span class="kpi-card__etiqueta">Transferencia</span>
            <strong class="kpi-card__valor"><?php echo fmtPeso($kpis["total_transferencia"]); ?></strong>
            <span class="kpi-card__sub">Pagos digitales</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-card__etiqueta">Efectivo</span>
            <strong class="kpi-card__valor"><?php echo fmtPeso($kpis["total_efectivo"]); ?></strong>
            <span class="kpi-card__sub">Pago al recibir</span>
        </div>
        <div class="kpi-card kpi-card--confirmado">
            <span class="kpi-card__etiqueta">Pago confirmado</span>
            <strong class="kpi-card__valor"><?php echo fmtPeso($kpis["total_confirmado"]); ?></strong>
            <span class="kpi-card__sub">Por confirmar: <?php echo fmtPeso($kpis["total_por_confirmar"]); ?></span>
        </div>
    </div>

    <!-- GRÁFICAS FILA 1 -->
    <div class="estadisticas-grid estadisticas-grid--70-30">

        <!-- Ventas por día -->
        <div class="bloque-formulario">
            <h2>Ventas por día</h2>
            <div class="estadisticas-chart-wrapper">
                <canvas id="chart-ventas-dia"></canvas>
            </div>
        </div>

        <!-- Distribución de pagos -->
        <div class="bloque-formulario">
            <h2>Método de pago</h2>
            <div class="estadisticas-chart-wrapper estadisticas-chart-wrapper--donut">
                <canvas id="chart-metodo-pago"></canvas>
            </div>
            <div class="estadisticas-leyenda">
                <?php foreach ($ventasPorMetodo as $metodo): ?>
                    <div class="estadisticas-leyenda__item">
                        <span class="estadisticas-leyenda__nombre">
                            <?php echo htmlspecialchars($metodo["metodo_pago"] ?: "Sin especificar"); ?>
                        </span>
                        <span class="estadisticas-leyenda__valor">
                            <?php echo fmtPeso($metodo["total"]); ?>
                            <em><?php echo (int)$metodo["pedidos"]; ?> ped.</em>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- GRÁFICAS FILA 2 -->
    <?php if (!empty($ventasPorUbicacion)): ?>
    <div class="bloque-formulario">
        <h2>Ventas por ubicación</h2>
        <div class="estadisticas-ubicaciones">
            <?php
            $maxUb = max(array_column($ventasPorUbicacion, "total")) ?: 1;
            foreach ($ventasPorUbicacion as $ub):
                $pct = round(($ub["total"] / $maxUb) * 100);
            ?>
                <div class="ubicacion-barra">
                    <div class="ubicacion-barra__info">
                        <span class="ubicacion-barra__nombre"><?php echo htmlspecialchars($ub["nombre_ubicacion"]); ?></span>
                        <span class="ubicacion-barra__tipo"><?php echo ucfirst(htmlspecialchars($ub["tipo"])); ?></span>
                    </div>
                    <div class="ubicacion-barra__track">
                        <div class="ubicacion-barra__fill" style="width:<?php echo $pct; ?>%"></div>
                    </div>
                    <div class="ubicacion-barra__nums">
                        <strong><?php echo fmtPeso($ub["total"]); ?></strong>
                        <span><?php echo (int)$ub["pedidos"]; ?> ped.</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ORIGEN DE LOS PEDIDOS -->
    <?php if (!empty($pedidosPorOrigen)): ?>
    <div class="bloque-formulario">
        <h2>¿De dónde llegan los pedidos?</h2>
        <p class="nota-formulario" style="margin:4px 0 14px;">
            Según el link con el que entró el cliente en los últimos 7 días (por ejemplo, el de Instagram).
            Se registra desde el 1 de diciembre de 2026.
        </p>
        <div class="estadisticas-ubicaciones">
            <?php
            $maxOr = max(array_column($pedidosPorOrigen, "pedidos")) ?: 1;
            foreach ($pedidosPorOrigen as $or):
                $pct = round(($or["pedidos"] / $maxOr) * 100);
                $nombreOr = $nombresOrigen[$or["origen"]] ?? ucfirst($or["origen"]);
            ?>
                <div class="ubicacion-barra">
                    <div class="ubicacion-barra__info">
                        <span class="ubicacion-barra__nombre"><?php echo htmlspecialchars($nombreOr); ?></span>
                        <span class="ubicacion-barra__tipo"><?php echo (int)$or["nuevos"]; ?> <?php echo (int)$or["nuevos"] === 1 ? "cliente nuevo" : "clientes nuevos"; ?></span>
                    </div>
                    <div class="ubicacion-barra__track">
                        <div class="ubicacion-barra__fill" style="width:<?php echo $pct; ?>%"></div>
                    </div>
                    <div class="ubicacion-barra__nums">
                        <strong><?php echo (int)$or["pedidos"]; ?> ped.</strong>
                        <span><?php echo (int)$or["comidas"]; ?> comidas</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- TOP PRODUCTOS -->
    <div class="estadisticas-grid estadisticas-grid--50-50">

        <?php if (!empty($topPlatos)): ?>
        <div class="bloque-formulario">
            <h2>Platos fuertes más pedidos</h2>
            <?php
            $maxP = max(array_column($topPlatos, "total")) ?: 1;
            foreach ($topPlatos as $i => $plato):
                $pct = round(($plato["total"] / $maxP) * 100);
            ?>
                <div class="ranking-item">
                    <span class="ranking-item__pos"><?php echo $i + 1; ?></span>
                    <div class="ranking-item__contenido">
                        <div class="ranking-item__nombre"><?php echo htmlspecialchars($plato["nombre_producto"]); ?></div>
                        <div class="ranking-item__barra">
                            <div class="ranking-item__fill" style="width:<?php echo $pct; ?>%"></div>
                        </div>
                    </div>
                    <span class="ranking-item__total"><?php echo (int)$plato["total"]; ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($topComplementos)): ?>
        <div class="bloque-formulario">
            <h2>Complementos más pedidos</h2>
            <?php
            $maxC = max(array_column($topComplementos, "total")) ?: 1;
            foreach ($topComplementos as $i => $comp):
                $pct = round(($comp["total"] / $maxC) * 100);
            ?>
                <div class="ranking-item">
                    <span class="ranking-item__pos"><?php echo $i + 1; ?></span>
                    <div class="ranking-item__contenido">
                        <div class="ranking-item__nombre"><?php echo htmlspecialchars($comp["nombre_producto"]); ?></div>
                        <div class="ranking-item__barra">
                            <div class="ranking-item__fill ranking-item__fill--secundario" style="width:<?php echo $pct; ?>%"></div>
                        </div>
                    </div>
                    <span class="ranking-item__total"><?php echo (int)$comp["total"]; ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>

    <!-- TABLA DETALLADA -->
    <div class="bloque-formulario">
        <h2>Detalle de pedidos del período</h2>
        <div class="tabla-pedidos-wrapper">
            <table class="tabla-pedidos">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Ubicación</th>
                        <th>Hora</th>
                        <th>Método</th>
                        <th>Estado pago</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pedidosPeriodo as $p): ?>
                        <tr>
                            <td>
                                <a class="btn-tabla" href="ver_pedido.php?id=<?php echo urlencode($p["id_pedido"]); ?>" style="padding:6px 12px;font-size:13px;">
                                    <?php echo htmlspecialchars($p["folio"]); ?>
                                </a>
                            </td>
                            <td><?php echo date("d/m/Y", strtotime($p["fecha_menu"])); ?></td>
                            <td><?php echo htmlspecialchars($p["nombre_cliente"]); ?></td>
                            <td><?php echo htmlspecialchars($p["nombre_ubicacion"]); ?></td>
                            <td><?php echo date("g:i A", strtotime($p["hora_entrega"])); ?></td>
                            <td><?php echo htmlspecialchars($p["metodo_pago"] ?: "—"); ?></td>
                            <td>
                                <?php
                                $clases = [
                                    "Pagado"                   => "estado estado-pagado",
                                    "Pago en efectivo"         => "estado estado-efectivo",
                                    "Pendiente de validación"  => "estado estado-revision",
                                ];
                                $cl = $clases[$p["estado_pago"]] ?? "estado estado-pendiente";
                                ?>
                                <span class="<?php echo $cl; ?>">
                                    <?php echo htmlspecialchars($p["estado_pago"] ?: "Pendiente"); ?>
                                </span>
                            </td>
                            <td><strong><?php echo fmtPeso($p["total"]); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="tabla-pedidos__total-row">
                        <td colspan="7"><strong>Total del período</strong></td>
                        <td><strong><?php echo fmtPeso($kpis["total_ventas"]); ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <?php endif; ?>

    <div class="estadisticas-nav-links">
        <a href="panel_general.php" class="btn-limpiar-filtros">← Panel general</a>
        <a href="pedidos.php" class="btn-limpiar-filtros">Ver pedidos</a>
    </div>

</div>

<script>
(function () {
    const ORANGE       = "rgba(255, 122, 0, 0.85)";
    const ORANGE_SOFT  = "rgba(255, 122, 0, 0.18)";
    const ORANGE_BORDER = "rgba(255, 122, 0, 1)";
    const GRID_COLOR   = "rgba(255, 255, 255, 0.07)";
    const TEXT_COLOR   = "#a7a7ad";

    Chart.defaults.color          = TEXT_COLOR;
    Chart.defaults.font.family    = "Arial, sans-serif";
    Chart.defaults.font.size      = 13;

    // ── VENTAS POR DÍA ──────────────────────────────────────────
    const ctxDia = document.getElementById("chart-ventas-dia");
    if (ctxDia) {
        const diasData = <?php echo json_encode(array_map(function ($r) {
            return ["fecha" => $r["fecha"], "total" => (float)$r["total"], "pedidos" => (int)$r["pedidos"]];
        }, $ventasPorDia)); ?>;

        const labels  = diasData.map(function (d) {
            const [y, m, dia] = d.fecha.split("-");
            return dia + "/" + m;
        });
        const totales = diasData.map(function (d) { return d.total; });
        const pedidos = diasData.map(function (d) { return d.pedidos; });

        new Chart(ctxDia, {
            type: "bar",
            data: {
                labels: labels,
                datasets: [
                    {
                        label: "Ventas ($)",
                        data: totales,
                        backgroundColor: ORANGE_SOFT,
                        borderColor: ORANGE_BORDER,
                        borderWidth: 2,
                        borderRadius: 8,
                        yAxisID: "y"
                    },
                    {
                        label: "Pedidos",
                        data: pedidos,
                        type: "line",
                        borderColor: "rgba(255,255,255,0.45)",
                        backgroundColor: "transparent",
                        borderWidth: 2,
                        pointBackgroundColor: "rgba(255,255,255,0.8)",
                        pointRadius: 4,
                        tension: 0.35,
                        yAxisID: "y2"
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { position: "top" },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                if (ctx.dataset.yAxisID === "y") {
                                    return " $" + ctx.parsed.y.toFixed(2);
                                }
                                return " " + ctx.parsed.y + " pedidos";
                            }
                        }
                    }
                },
                scales: {
                    x: { grid: { color: GRID_COLOR } },
                    y: {
                        grid: { color: GRID_COLOR },
                        ticks: {
                            callback: function (v) { return "$" + v.toLocaleString(); }
                        }
                    },
                    y2: {
                        position: "right",
                        grid: { drawOnChartArea: false },
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    // ── MÉTODO DE PAGO ───────────────────────────────────────────
    const ctxMetodo = document.getElementById("chart-metodo-pago");
    if (ctxMetodo) {
        const metodosData = <?php echo json_encode(array_map(function ($r) {
            return ["metodo" => $r["metodo_pago"] ?: "Sin especificar", "total" => (float)$r["total"]];
        }, $ventasPorMetodo)); ?>;

        const colores = [
            "rgba(255, 122,  0, 0.82)",
            "rgba(255, 200,  0, 0.72)",
            "rgba(255, 255, 255, 0.25)",
            "rgba(160, 160, 160, 0.35)"
        ];

        new Chart(ctxMetodo, {
            type: "doughnut",
            data: {
                labels: metodosData.map(function (d) { return d.metodo; }),
                datasets: [{
                    data: metodosData.map(function (d) { return d.total; }),
                    backgroundColor: colores,
                    borderColor: "rgba(0,0,0,0.3)",
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                cutout: "68%",
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return " $" + ctx.parsed.toFixed(2);
                            }
                        }
                    }
                }
            }
        });
    }
})();
</script>

</body>
</html>
