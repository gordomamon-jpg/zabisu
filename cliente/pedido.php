<?php
require_once "../config/db.php";
require_once "../includes/menu_programado.php";
menuActivarProgramado($conexion);
require_once "../includes/seguridad.php";
require_once "../includes/limite_platos.php";
require_once "../includes/opciones_plato.php";
require_once "../includes/modo_notificacion.php";
require_once "../includes/diseno.php";
require_once "../includes/agua_natural.php";
require_once "../includes/origen.php";
origenCapturar();

// Con la API oficial de WhatsApp se pide el WhatsApp; en modo correo, el correo
$contactoWA = MODO_NOTIFICACION === 'api';
iniciarSesionSegura();

/*
    Modo prueba: omite restricción de horario para poder simular pedidos
*/
$stmtMP = $conexion->prepare("SELECT valor FROM configuracion WHERE clave = 'modo_prueba' LIMIT 1");
$stmtMP->execute();
$modoPrueba = (int)($stmtMP->fetchColumn() ?? 0);

/*
    1. Obtener menú activo
*/
if ($modoPrueba) {
    $sqlMenu = "SELECT *
                FROM menu_dia
                WHERE activo = 1
                ORDER BY fecha DESC
                LIMIT 1";
} else {
    $sqlMenu = "SELECT *
                FROM menu_dia
                WHERE activo = 1
                  AND publicado_desde IS NOT NULL
                  AND pedido_hasta IS NOT NULL
                  AND NOW() BETWEEN publicado_desde AND pedido_hasta
                ORDER BY fecha ASC
                LIMIT 1";
}
$stmtMenu = $conexion->prepare($sqlMenu);
$stmtMenu->execute();
$menuActivo = $stmtMenu->fetch(PDO::FETCH_ASSOC);

if (!$menuActivo) {
    // Buscar el próximo menú programado
    $stmtProximo = $conexion->prepare(
        "SELECT fecha, publicado_desde, pedido_hasta
         FROM menu_dia
         WHERE activo = 1 AND publicado_desde > NOW()
         ORDER BY publicado_desde ASC
         LIMIT 1"
    );
    $stmtProximo->execute();
    $proximoMenu = $stmtProximo->fetch(PDO::FETCH_ASSOC);

    $diasES = ["Sunday"=>"domingo","Monday"=>"lunes","Tuesday"=>"martes","Wednesday"=>"miércoles","Thursday"=>"jueves","Friday"=>"viernes","Saturday"=>"sábado"];
    $mesesES = ["01"=>"enero","02"=>"febrero","03"=>"marzo","04"=>"abril","05"=>"mayo","06"=>"junio","07"=>"julio","08"=>"agosto","09"=>"septiembre","10"=>"octubre","11"=>"noviembre","12"=>"diciembre"];

    if ($disenoNuevo) {
        require_once "../includes/pz_aviso.php";
        $horaBonita = fn($ts) => date("g:i", $ts) . " " . (date("A", $ts) === "AM" ? "am" : "pm");
        $boleto = null;
        if ($proximoMenu) {
            $ts = strtotime($proximoMenu["publicado_desde"]);
            $tsCierre = strtotime($proximoMenu["pedido_hasta"]);
            $boleto = [
                "titulo" => "Próximos pedidos",
                "lineas" => [
                    "<b>" . ucfirst($diasES[date("l", $ts)] ?? "") . " " . date("j", $ts) . " de " . ($mesesES[date("m", $ts)] ?? "") . "</b>",
                    "Abrimos a las <b>" . $horaBonita($ts) . "</b> y cerramos a las <b>" . $horaBonita($tsCierre) . "</b>",
                ],
            ];
        }
        pzPantallaAviso([
            "titulo"   => "¡Ya cerramos por hoy!",
            "letrero"  => "Cerrado",
            "letrero2" => "Volvemos pronto",
            "texto"    => $proximoMenu
                ? "Por hoy ya no tomamos pedidos. ¡Gracias por tu antojo! Aquí abajo te decimos cuándo vuelve a abrir."
                : "Por hoy ya no tomamos pedidos. El menú del día se publica a las <b>6:00 pm</b>: regresa a esa hora para pedir.",
            "boleto"   => $boleto,
            "botones"  => [
                ["texto" => "Ver el menú", "url" => "menu.php", "tipo" => "principal"],
                ["texto" => "Consultar un pedido que ya hice", "url" => "estado_pedido.php", "tipo" => "liga"],
            ],
            "canal"    => true,
        ]);
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <script src="../assets/js/pwa.js?v=2"></script>
        <title>Sin menú disponible | Zabisu</title>
        <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
        <link rel="manifest" href="../manifest.json">
        <meta name="theme-color" content="#FF7A00">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Zabisu">
        <link rel="apple-touch-icon" href="../assets/img/app/cliente-180.png">
        <link rel="stylesheet" href="../assets/css/styles.css?v=8">
        <link rel="stylesheet" href="../assets/css/cliente-rediseno.css?v=4">
        <style>
            body, button, input, textarea, select { font-family: 'Instrument Sans', Arial, sans-serif; }
            body { background: var(--zb-negro) !important; }
            .md-hero__marca {
                background: none !important; -webkit-background-clip: initial !important; background-clip: initial !important;
                -webkit-text-fill-color: var(--zb-crema) !important; color: var(--zb-crema) !important;
                font-weight: 800; text-shadow: 0 0 40px rgba(var(--zb-naranja-rgb), .5);
            }
        </style>
    </head>
    <body>
        <div class="contenedor">
            <div class="md-hero">
                <div class="md-hero__glow-top"></div>
                <div class="md-hero__glow-bottom"></div>
                <p class="md-hero__eyebrow">ZABISU</p>
                <div class="md-hero__marca-grupo">
                    <img class="md-hero__logo" src="../assets/img/LOGO_BLANCO.png" alt="Zabisu">
                    <h1 class="md-hero__marca">Zabisu</h1>
                </div>
                <p class="md-hero__fecha">Ya cerramos por hoy</p>
            </div>

            <div class="bloque-formulario resumen-total">
                <h2>Pedidos cerrados</h2>
                <p class="nota-formulario" style="font-size:15px;line-height:1.6;">
                    El horario de pedidos de hoy ya terminó. ¡Gracias por tu interés en Zabisu!
                </p>

                <?php if ($proximoMenu): ?>
                    <?php
                        $ts = strtotime($proximoMenu["publicado_desde"]);
                        $tsCierre = strtotime($proximoMenu["pedido_hasta"]);
                        $diaSemana = $diasES[date("l", $ts)] ?? "";
                        $dia = date("j", $ts);
                        $mes = $mesesES[date("m", $ts)] ?? "";
                        $horaAbre = date("g:i A", $ts);
                        $horaCierra = date("g:i A", $tsCierre);
                    ?>
                    <div class="aviso-proximo-menu">
                        <span class="aviso-proximo-menu__icono"><svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg></span>
                        <div>
                            <strong>Próxima apertura de pedidos</strong>
                            <p>
                                <?php echo ucfirst($diaSemana) . " " . $dia . " de " . $mes; ?>
                                de <strong><?php echo $horaAbre; ?></strong> a <strong><?php echo $horaCierra; ?></strong>
                            </p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="sinmenu-card">
                        <div class="sinmenu-card__icono"><svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 13c0-3.5 3-6 6.5-6 1 0 1.8.4 2.6 1 1-1.6 2.8-2.6 4.9-2.6 3.6 0 6.5 2.6 6.5 6.4 0 3.9-3.4 7.2-9 7.2S3 16.9 3 13Z"/><circle cx="13" cy="12" r="2.4" fill="currentColor" stroke="none"/></svg></div>
                        <h3 class="sinmenu-card__titulo">Vuelve más tarde</h3>
                        <p class="sinmenu-card__texto">
                            El menú del día se publica a las <strong style="color:var(--naranja);">6:00 PM</strong>.<br>
                            Regresa en ese horario para hacer tu pedido.
                        </p>
                        <div class="sinmenu-card__divider"></div>
                        <p class="sinmenu-card__slogan">Sabor y Servicio — Zabisu</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/*
    Verificar si se están recibiendo pedidos
*/
$stmtConfig = $conexion->prepare("SELECT valor FROM configuracion WHERE clave = 'recibir_pedidos' LIMIT 1");
$stmtConfig->execute();
$recibiendoPedidos = (int)($stmtConfig->fetchColumn() ?? 1);

if (!$recibiendoPedidos) {
    if ($disenoNuevo) {
        require_once "../includes/pz_aviso.php";
        require_once "../includes/canal_whatsapp.php";
        pzPantallaAviso([
            "titulo"   => "Pausamos los pedidos",
            "letrero"  => "En pausa",
            "letrero2" => "Volvemos pronto",
            "texto"    => "Ahorita no estamos tomando pedidos nuevos. Intenta de nuevo en un rato o escríbenos y te ayudamos.",
            "botones"  => [
                ["texto" => "Escríbenos por WhatsApp", "url" => "https://wa.me/" . WHATSAPP_DUDAS . "?text=" . rawurlencode("Hola, quiero hacer un pedido"), "tipo" => "principal", "nueva" => true],
                ["texto" => "Ver el menú", "url" => "menu.php", "tipo" => "contorno"],
            ],
            "canal"    => false,
        ]);
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <script src="../assets/js/pwa.js?v=2"></script>
        <title>Pedidos pausados | Zabisu</title>
        <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#FF7A00">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Zabisu">
    <link rel="apple-touch-icon" href="../assets/img/app/cliente-180.png">
    <link rel="stylesheet" href="../assets/css/styles.css?v=8">
    <link rel="stylesheet" href="../assets/css/cliente-rediseno.css?v=4">
    <style>
        body, button, input, textarea, select { font-family: 'Instrument Sans', Arial, sans-serif; }
        body { background: var(--zb-negro) !important; }
        .md-hero__marca {
            background: none !important; -webkit-background-clip: initial !important; background-clip: initial !important;
            -webkit-text-fill-color: var(--zb-crema) !important; color: var(--zb-crema) !important;
            font-weight: 800; text-shadow: 0 0 40px rgba(var(--zb-naranja-rgb), .5);
        }
    </style>
    </head>
    <body>
    <div class="contenedor">
        <div class="md-hero">
            <div class="md-hero__glow-top"></div>
            <div class="md-hero__glow-bottom"></div>
            <p class="md-hero__eyebrow">ZABISU</p>
            <div class="md-hero__marca-grupo">
                <img class="md-hero__logo" src="../assets/img/LOGO_BLANCO.png" alt="Zabisu">
                <h1 class="md-hero__marca">Zabisu</h1>
            </div>
            <p class="md-hero__fecha">Pedidos temporalmente pausados</p>
        </div>
        <div class="bloque-formulario resumen-total">
            <h2>No estamos recibiendo pedidos</h2>
            <p class="nota-formulario">
                En este momento no estamos aceptando nuevos pedidos. Por favor intenta más tarde o contáctanos directamente.
            </p>
            <a href="menu.php" class="btn-link">← Ver menú del día</a>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

setlocale(LC_TIME, 'es_MX.UTF-8', 'es_ES.UTF-8', 'spanish');

/* ── Íconos SVG (reemplazan emojis en todo el flujo de pedido) ── */
$icoPlato = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><circle cx='12' cy='12' r='8.4'/><circle cx='12' cy='12' r='3.6'/></svg>";
$icoSopa  = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M3.5 12h17a7.5 7.5 0 0 1-15 0Z'/><path d='M9 8c-.9-.9-.9-1.8 0-2.7M14.5 8c-.9-.9-.9-1.8 0-2.7'/></svg>";
$icoComplemento = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M4.5 19.5c8.5 0 15-6.5 15-15-8.5 0-15 6.5-15 15Z'/><path d='M5 19c3.2-4 6.3-7.2 10.5-10.5'/></svg>";
$icoAgua  = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M6.2 3.5h11.6l-1.3 15.2a2 2 0 0 1-2 1.8H9.5a2 2 0 0 1-2-1.8L6.2 3.5Z'/><path d='M6.8 8.3h10.4'/></svg>";
$icoCortesia = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><rect x='4' y='9.5' width='16' height='9.5' rx='1.4'/><path d='M4 9.5h16M12 9.5v9.5'/><path d='M12 9.5c-1.6-3.8-5.8-3.7-5.8-1.1 0 1.1 1 1.1 5.8 1.1Zm0 0c1.6-3.8 5.8-3.7 5.8-1.1 0 1.1-1 1.1-5.8 1.1Z'/></svg>";
$icoPostre = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M4 11a8 8 0 0 1 16 0Z'/><path d='M2.5 11h19M6.3 11l.9 7.4a1.4 1.4 0 0 0 1.4 1.2h6.8a1.4 1.4 0 0 0 1.4-1.2l.9-7.4'/></svg>";
$icoHuevo  = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M3 13c0-3.5 3-6 6.5-6 1 0 1.8.4 2.6 1 1-1.6 2.8-2.6 4.9-2.6 3.6 0 6.5 2.6 6.5 6.4 0 3.9-3.4 7.2-9 7.2S3 16.9 3 13Z'/><circle cx='13' cy='12' r='2.4' fill='currentColor' stroke='none'/></svg>";
$icoAlerta = "<svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'><path d='M12 3.5 22 20.5H2Z'/><path d='M12 9.5v5M12 17.5h.01'/></svg>";

$fechaMenuFormateada = "";
if (!empty($menuActivo["fecha"])) {
    $timestampMenu = strtotime($menuActivo["fecha"]);

    $dias = [
        'Sunday' => 'domingo', 'Monday' => 'lunes', 'Tuesday' => 'martes',
        'Wednesday' => 'miércoles', 'Thursday' => 'jueves', 'Friday' => 'viernes', 'Saturday' => 'sábado'
    ];

    $meses = [
        '01' => 'enero', '02' => 'febrero', '03' => 'marzo', '04' => 'abril',
        '05' => 'mayo', '06' => 'junio', '07' => 'julio', '08' => 'agosto',
        '09' => 'septiembre', '10' => 'octubre', '11' => 'noviembre', '12' => 'diciembre'
    ];

    $diaSemanaIngles = date('l', $timestampMenu);
    $diaSemana = $dias[$diaSemanaIngles] ?? strtolower($diaSemanaIngles);
    $dia = date('j', $timestampMenu);
    $mes = $meses[date('m', $timestampMenu)] ?? date('m', $timestampMenu);

    $fechaMenuFormateada = "Menú del día: {$diaSemana} {$dia} de {$mes}.";
}

/*
    2. Obtener productos del menú activo
    (antes se asegura el "Agua natural" de cada tipo de menú)
*/
if (!empty($menuActivo["id_menu"])) {
    aguaNaturalAsegurar($conexion, (int)$menuActivo["id_menu"]);
}
$sqlProductos = "SELECT * FROM productos
                 WHERE id_menu = :id_menu
                 AND disponible = 1
                 ORDER BY tipo_menu, categoria, nombre";
$stmtProductos = $conexion->prepare($sqlProductos);
$stmtProductos->bindParam(":id_menu", $menuActivo["id_menu"], PDO::PARAM_INT);
$stmtProductos->execute();
$productos = $stmtProductos->fetchAll(PDO::FETCH_ASSOC);

/*
    2.1 Obtener conteo de pedidos por producto del menú activo
*/
$sqlConteoProductos = "SELECT
                           dp.id_producto,
                           COUNT(*) AS total_pedidos
                       FROM detalle_pedido dp
                       INNER JOIN pedido_menus pm ON dp.id_pedido_menu = pm.id_pedido_menu
                       INNER JOIN pedidos p ON pm.id_pedido = p.id_pedido
                       INNER JOIN productos pr ON dp.id_producto = pr.id_producto
                       WHERE p.estado != 'Cancelado'
                         AND p.es_prueba = 0
                         AND pr.id_menu = :id_menu_activo
                       GROUP BY dp.id_producto";
$stmtConteoProductos = $conexion->prepare($sqlConteoProductos);
$stmtConteoProductos->bindParam(":id_menu_activo", $menuActivo["id_menu"], PDO::PARAM_INT);
$stmtConteoProductos->execute();
$conteosProductosDB = $stmtConteoProductos->fetchAll(PDO::FETCH_ASSOC);

$conteosProductos = [];
foreach ($conteosProductosDB as $fila) {
    $conteosProductos[$fila["id_producto"]] = (int)$fila["total_pedidos"];
}

/*
    3. Organizar productos por tipo de menú y categoría
*/
$menusPorTipo = [];
$productosIndexados = [];

foreach ($productos as $producto) {
    $idProducto = (int)$producto["id_producto"];
    $tipoMenu = $producto["tipo_menu"];
    $categoria = $producto["categoria"];

    $totalPedidosActuales = $conteosProductos[$idProducto] ?? 0;
    $limitePedidos = isset($producto["limite_pedidos"]) ? (int)$producto["limite_pedidos"] : 0;

    $producto["agotado"] = false;

    if (
        $categoria === "Plato fuerte" &&
        !empty($producto["limite_pedidos"]) &&
        $totalPedidosActuales >= $limitePedidos
    ) {
        $producto["agotado"] = true;
    }

    if (!empty($producto["agotado_manual"])) {
        $producto["agotado"] = true;
    }

    $menusPorTipo[$tipoMenu][$categoria][] = $producto;
    $productosIndexados[$idProducto] = $producto;
}
aguaOrdenarMenus($menusPorTipo); // el agua del día primero, la natural después
// Si en Pedidos marcaron un agua como agotada, ya no se ofrece (queda la otra)
foreach ($menusPorTipo as $t => $cats) {
    $aguasDisp = array_values(array_filter($cats["Agua"] ?? [], fn($a) => empty($a["agotado"])));
    if ($aguasDisp) $menusPorTipo[$t]["Agua"] = $aguasDisp;
}

/*
    3.1 Obtener postre del día
*/
$sqlPostres = "SELECT * FROM productos WHERE id_menu = :id_menu AND categoria = 'Postre' AND disponible = 1 LIMIT 5";
$stmtPostres = $conexion->prepare($sqlPostres);
$stmtPostres->bindParam(":id_menu", $menuActivo["id_menu"], PDO::PARAM_INT);
$stmtPostres->execute();
$postres = $stmtPostres->fetchAll(PDO::FETCH_ASSOC);
$postresIndexados = [];
foreach ($postres as $p) {
    $postresIndexados[(int)$p["id_producto"]] = $p;
}

/*
    4. Obtener ubicaciones activas
*/
$sqlUbicaciones = "SELECT * FROM ubicaciones WHERE activo = 1 AND nombre_ubicacion != 'El Bigoton' ORDER BY tipo, nombre_ubicacion";
$stmtUbicaciones = $conexion->prepare($sqlUbicaciones);
$stmtUbicaciones->execute();
$ubicaciones = $stmtUbicaciones->fetchAll(PDO::FETCH_ASSOC);

/*
    5. Obtener horarios activos
*/
$sqlHorarios = "SELECT
                    h.id_horario,
                    h.hora_entrega,
                    u.id_ubicacion,
                    u.nombre_ubicacion,
                    u.tipo
                FROM horarios_ubicacion h
                INNER JOIN ubicaciones u ON h.id_ubicacion = u.id_ubicacion
                WHERE h.activo = 1 AND u.activo = 1 AND u.nombre_ubicacion != 'El Bigoton'
                ORDER BY u.tipo, u.nombre_ubicacion, h.hora_entrega";
$stmtHorarios = $conexion->prepare($sqlHorarios);
$stmtHorarios->execute();
$horarios = $stmtHorarios->fetchAll(PDO::FETCH_ASSOC);

/*
    6. Obtener precios de tipos de menú
*/
$sqlTiposMenu = "SELECT nombre_menu, precio FROM tipos_menu WHERE activo = 1";
$stmtTiposMenu = $conexion->prepare($sqlTiposMenu);
$stmtTiposMenu->execute();
$tiposMenuDB = $stmtTiposMenu->fetchAll(PDO::FETCH_ASSOC);

$preciosMenus = [];
foreach ($tiposMenuDB as $tipo) {
    $preciosMenus[$tipo["nombre_menu"]] = (float)$tipo["precio"];
}

/*
    7. Cantidad de menús
*/
$cantidadMenus = isset($_POST["cantidad_menus"]) ? (int)$_POST["cantidad_menus"] : 1;
if ($cantidadMenus < 1) $cantidadMenus = 1;
if ($cantidadMenus > 5) $cantidadMenus = 5;

/*
    8. Variables de control
*/
$errores = [];
$erroresMenus = [];
$scrollDestino = "";

/*
    9. Procesar formulario
*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["guardar_pedido"])) {
    $nombre_cliente  = trim($_POST["nombre_cliente"] ?? "");
    $telefono        = $contactoWA ? preg_replace('/\D/', '', $_POST["telefono"] ?? "") : "";
    $correo_cliente  = $contactoWA ? "" : mb_strtolower(trim($_POST["correo_cliente"] ?? ""), "UTF-8");
    $observaciones   = trim($_POST["observaciones"] ?? "");
    $id_horario      = $_POST["id_horario"] ?? "";
    $menusRecibidos  = $_POST["menus"] ?? [];

    if ($nombre_cliente === "") {
        $errores[] = "El nombre del cliente es obligatorio.";
    } elseif (!preg_match('/^[\p{L}\s]+$/u', $nombre_cliente)) {
        $errores[] = "El nombre solo puede contener letras y espacios.";
    }

    if ($contactoWA) {
        if ($telefono === "") {
            $errores[] = "Tu WhatsApp es obligatorio.";
        } elseif (!preg_match('/^\d{10}$/', $telefono)) {
            $errores[] = "Tu WhatsApp debe tener exactamente 10 dígitos.";
        }
    } elseif ($correo_cliente === "") {
        $errores[] = "El correo electrónico es obligatorio.";
    } elseif (mb_strlen($correo_cliente) > 150 || !filter_var($correo_cliente, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El correo electrónico no es válido.";
    }



    if (empty($menusRecibidos)) {
        $errores[] = "Debes capturar al menos un menú.";
    }

    if ($id_horario === "") {
        $errores[] = "Debes seleccionar un horario.";
        if ($scrollDestino === "") $scrollDestino = "bloque-entrega";
    }

    foreach ($menusRecibidos as $numeroMenu => $menu) {
        $tipo_menu    = $menu["tipo_menu"] ?? "";
        $plato_fuerte = $menu["plato_fuerte"] ?? "";
        $complementos = $menu["complementos"] ?? [];

        if ($tipo_menu === "" || !in_array($tipo_menu, ["Zabisu", "Ejecutivo"], true)) {
            $erroresMenus[$numeroMenu][] = "Selecciona un tipo de menú válido.";
        }
        if ($plato_fuerte === "") {
            $erroresMenus[$numeroMenu][] = "Falta seleccionar el plato fuerte.";
        }

        // Opción sin costo del plato (p. ej. aderezo de la ensalada)
        $menusRecibidos[$numeroMenu]["opcion"] = null;
        if ($plato_fuerte !== "" && isset($productosIndexados[$plato_fuerte])) {
            $resOpcion = validarOpcionPlato($productosIndexados[$plato_fuerte], $menu["opcion"] ?? "");
            if ($resOpcion["error"]) $erroresMenus[$numeroMenu][] = $resOpcion["error"];
            $menusRecibidos[$numeroMenu]["opcion"] = $resOpcion["opcion"];
        }
        if (empty($complementos)) $erroresMenus[$numeroMenu][] = "Falta seleccionar al menos un complemento.";
        $maxComp = ($plato_fuerte !== "" && isset($productosIndexados[$plato_fuerte]) && !empty($productosIndexados[$plato_fuerte]["complementos_max"]))
            ? (int)$productosIndexados[$plato_fuerte]["complementos_max"]
            : 2;
        if (count($complementos) > $maxComp) {
            $erroresMenus[$numeroMenu][] = $maxComp === 1
                ? "Este plato solo incluye 1 complemento."
                : "Solo puedes elegir hasta {$maxComp} complementos.";
        }

        $productosAValidar = array_filter(
            array_merge([$plato_fuerte], $complementos),
            fn($v) => $v !== null && $v !== ""
        );

        foreach ($productosAValidar as $idProducto) {
            if (!isset($productosIndexados[$idProducto])) {
                $erroresMenus[$numeroMenu][] = "Uno de los productos seleccionados no es válido.";
                continue;
            }
            if ($productosIndexados[$idProducto]["tipo_menu"] !== $tipo_menu) {
                $erroresMenus[$numeroMenu][] = "Hay un producto que no corresponde al tipo de menú seleccionado.";
            }
        }
    }

    // Cupo: sumar cuántos menús de este pedido llevan el mismo plato
    $platosPedido = [];
    foreach ($menusRecibidos as $menu) {
        $idPlato = (int)($menu["plato_fuerte"] ?? 0);
        if ($idPlato) $platosPedido[$idPlato] = ($platosPedido[$idPlato] ?? 0) + 1;
    }
    foreach (validarCupoPlatos($conexion, $platosPedido) as $idPlato => $info) {
        foreach ($menusRecibidos as $numeroMenu => $menu) {
            if ((int)($menu["plato_fuerte"] ?? 0) === $idPlato) {
                $erroresMenus[$numeroMenu][] = mensajeCupoPlato($info);
            }
        }
    }

    if (!empty($erroresMenus)) {
        foreach ($erroresMenus as $numeroMenu => $listaErrores) {
            foreach ($listaErrores as $mensaje) {
                $errores[] = "Menú {$numeroMenu}: {$mensaje}";
            }
        }
        if ($scrollDestino === "") {
            $scrollDestino = "menu-bloque-" . array_key_first($erroresMenus);
        }
    }

    if (empty($errores)) {
        // Auto-asignar sopa y cortesia (están fijas); el agua la elige el cliente (del día o natural)
        foreach ($menusRecibidos as $num => &$menuData) {
            $tipo = $menuData["tipo_menu"] ?? "";
            foreach (["Sopa" => "sopa", "Cortesia" => "cortesia"] as $cat => $key) {
                if (!empty($menusPorTipo[$tipo][$cat])) {
                    $menuData[$key] = (string)$menusPorTipo[$tipo][$cat][0]["id_producto"];
                }
            }
            $menuData["agua"] = aguaElegida($menusPorTipo[$tipo]["Agua"] ?? [], $menuData["agua_tipo"][$tipo] ?? "");
            unset($menuData["agua_tipo"]);
        }
        unset($menuData);

        $totalPedido = 0.00;
        foreach ($menusRecibidos as $menu) {
            $totalPedido += $preciosMenus[$menu["tipo_menu"] ?? ""] ?? 0;
        }

        $extrasSeleccionados = [];
        $PRECIOS_EXTRA_SERVER = ["Sopa" => 25.00, "Complemento" => 25.00, "Agua" => 20.00];
        foreach ($_POST["extras"] ?? [] as $idProducto => $cantidad) {
            $cantidad = min((int)$cantidad, 5);
            if ($cantidad <= 0 || !isset($productosIndexados[$idProducto])) continue;
            $prod        = $productosIndexados[$idProducto];
            $precioExtra = $PRECIOS_EXTRA_SERVER[$prod["categoria"]] ?? 25.00;
            $extrasSeleccionados[] = [
                "id_producto"     => (int)$idProducto,
                "nombre"          => $prod["nombre"],
                "categoria"       => $prod["categoria"],
                "cantidad"        => $cantidad,
                "precio_unitario" => $precioExtra,
            ];
            $totalPedido += $cantidad * $precioExtra;
        }

        // Extra fijo: Huevo sobre arroz
        $cantidadHuevo = min((int)($_POST["huevo_extra"] ?? 0), 5);
        if ($cantidadHuevo > 0) {
            $extrasSeleccionados[] = [
                "id_producto"     => null,
                "nombre"          => "Huevo sobre arroz",
                "categoria"       => "Extra fijo",
                "cantidad"        => $cantidadHuevo,
                "precio_unitario" => 10.00,
            ];
            $totalPedido += $cantidadHuevo * 10.00;
        }

        // Postres del día
        foreach ($_POST["postres"] ?? [] as $idProducto => $cantidad) {
            $cantidad = min((int)$cantidad, 5);
            if ($cantidad <= 0 || !isset($postresIndexados[$idProducto])) continue;
            $prod = $postresIndexados[$idProducto];
            $precioPostre = (float)($prod["precio"] ?? 0);
            $extrasSeleccionados[] = [
                "id_producto"     => (int)$idProducto,
                "nombre"          => $prod["nombre"],
                "categoria"       => "Postre",
                "cantidad"        => $cantidad,
                "precio_unitario" => $precioPostre,
            ];
            $totalPedido += $cantidad * $precioPostre;
        }

        $_SESSION["pedido_temporal"] = [
            "nombre_cliente"  => $nombre_cliente,
            "telefono"        => $telefono,
            "correo_cliente"  => $correo_cliente,
            "observaciones"   => $observaciones,
            "id_horario"      => $id_horario,
            "menus"           => $menusRecibidos,
            "extras"          => $extrasSeleccionados,
            "total"           => $totalPedido,
            "fecha_menu"      => $menuActivo["fecha"] ?? null,
            "creado_en"       => date("Y-m-d H:i:s")
        ];

        header("Location: pago.php");
        exit;
    }
}

/*
    10. Determinar paso inicial del stepper
*/
$pasoInicial = 1;
if ($scrollDestino === "bloque-entrega") {
    $pasoInicial = 3;
} elseif (!empty($erroresMenus) || strpos($scrollDestino, "menu-bloque-") === 0) {
    $pasoInicial = 2;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="../assets/js/pwa.js?v=2"></script>
    <title>Realizar pedido | Zabisu</title>
    <link rel="icon" type="image/png" href="../assets/img/LOGO_NARA.png">
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#FF7A00">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Zabisu">
    <link rel="apple-touch-icon" href="../assets/img/app/cliente-180.png">
    <link rel="stylesheet" href="../assets/css/styles.css?v=8">
    <link rel="stylesheet" href="../assets/css/cliente-rediseno.css?v=4">
    <?php if ($disenoNuevo): ?>
    <link rel="preload" href="../assets/fonts/kaushan-script-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="../assets/fonts/alfa-slab-one-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="../assets/css/menu-pizarron.css?v=2">
    <link rel="stylesheet" href="../assets/css/pedido-pizarron.css?v=2">
    <link rel="stylesheet" href="../assets/css/cliente-fluido.css?v=1">
    <?php else: ?>
    <style>
        /* ── Rediseño: tipografía, marca sólida, vidrio y atmósfera ── */
        body, button, input, textarea, select {
            font-family: 'Instrument Sans', Arial, sans-serif;
        }

        body { position: relative; background: var(--zb-negro) !important; }
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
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
        .md-hero {
            background: rgba(30,24,20,.16) !important;
            backdrop-filter: blur(16px) saturate(150%);
            -webkit-backdrop-filter: blur(16px) saturate(150%);
            box-shadow: inset 0 1px 0 rgba(247,236,220,.16) !important;
        }
        .bloque-formulario {
            background: rgba(255,255,255,.045) !important;
            border-color: rgba(247,236,220,.12) !important;
            backdrop-filter: blur(16px) saturate(150%);
            -webkit-backdrop-filter: blur(16px) saturate(150%);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.1);
        }
        .opcion-producto, .extra-item, .ticket-menu, .stepper-circulo {
            backdrop-filter: blur(12px) saturate(150%);
            -webkit-backdrop-filter: blur(12px) saturate(150%);
        }

        /* Marca sólida — resetea el degradado/shimmer heredado */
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
        .md-hero__logo {
            filter: drop-shadow(0 0 26px rgba(var(--zb-naranja-rgb), .6)) !important;
        }
        .md-hero__tagline {
            font-family: 'Instrument Serif', serif;
            font-style: italic;
            font-size: 16px;
            color: var(--zb-naranja);
            margin: 4px 0 6px;
        }

        .grupo-categoria h3, .menu-incluye__titulo, .titulo-tipo-ubicacion {
            display: flex; align-items: center; gap: 8px; color: var(--zb-naranja);
        }
        .grupo-categoria h3 svg, .menu-incluye__item-emoji svg, .extras-toggle__icono svg { flex-shrink: 0; }
        .menu-incluye__item-emoji { color: var(--zb-naranja); display: inline-flex; align-items: center; }

        .opcion-producto { text-transform: none !important; font-weight: normal !important; letter-spacing: normal !important; }

        /* ── Aviso de autocompletado ── */
        .autocomplete-aviso {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            padding: 11px 14px;
            background: rgba(74,200,110,.07);
            border: 1px solid rgba(74,200,110,.2);
            border-radius: 12px;
            font-size: 13px;
            color: rgba(255,255,255,.65);
            line-height: 1.5;
            margin-top: 14px;
            opacity: 0;
            transform: translateY(5px);
            transition: opacity .3s ease, transform .3s ease;
            pointer-events: none;
        }
        .autocomplete-aviso.visible {
            opacity: 1;
            transform: translateY(0);
            pointer-events: auto;
        }
        .autocomplete-aviso__icono { color: #4ac86e; font-weight: 800; flex-shrink: 0; font-size: 14px; margin-top: 1px; }
    </style>
    <?php endif; ?>
</head>
<body<?php echo $disenoNuevo ? ' class="pz pz-pedido"' : ''; ?>>
<?php if ($disenoNuevo) require "../includes/pz_filtros.php"; ?>

<!-- ── Marca de agua fija (se queda fija al hacer scroll, le da vida al vidrio) ── -->
<img class="zb-marca-watermark" src="../assets/img/LOGO_BLANCO.png" alt="">

<!-- ── Splash de apertura ── -->
<div class="zb-splash" id="zbSplash">
    <div class="zb-splash__glow"></div>
    <img class="zb-splash__icono" src="../assets/img/LOGO_BLANCO.png" alt="Zabisu">
    <div class="zb-splash__nombre">Zabisu</div>
    <div class="zb-splash__tagline">Sabor y Servicio</div>
    <div class="zb-splash__barra"><i></i></div>
</div>

<?php require_once "../includes/aviso_birria.php"; ?>
<?php require_once "../includes/aviso_incremento.php"; ?>

<!-- Modal: Sugerencia de plato fuerte -->
<!-- Burbuja flotante -->
<button type="button" id="burbuja-sugerencia" class="zb-burbuja" aria-label="Sugerir plato fuerte">
    <?php echo $icoPlato; ?>
</button>

<!-- Tarjeta flotante -->
<div id="modal-sugerencia" class="zb-flotante">
    <div class="zb-flotante__header">
        <span class="zb-flotante__titulo"><?php echo $icoPlato; ?> ¿Qué se te antoja?</span>
        <button type="button" id="btn-omitir-sugerencia" class="zb-flotante__cerrar" aria-label="Cerrar">✕</button>
    </div>
    <p class="zb-flotante__desc">¡Tu opinión cuenta! Cuéntanos qué platillos te gustaría ver en futuros menús y haz que tu idea llegue al plato.</p>
    <textarea id="sugerencia-texto" class="zb-modal__textarea" placeholder="Tu sugerencia..." maxlength="200" rows="2"></textarea>
    <div class="zb-flotante__acciones">
        <button type="button" id="btn-enviar-sugerencia" class="btn-principal" style="flex:1;">Enviar</button>
    </div>
    <p class="zb-modal__gracias" id="sugerencia-gracias" style="display:none;">¡Gracias!</p>
</div>

<div class="contenedor">

    <?php if ($disenoNuevo): ?>
    <header class="pz-cab">
        <a class="pz-marca" href="menu.php" aria-label="Zabisu, ver el menú del día">
            <img src="../assets/img/LOGO_N_128.png" alt="">
            <div>
                <span class="pz-marca__nombre">Zabisu</span>
                <span class="pz-marca__lema">Sabor y Servicio</span>
            </div>
        </a>
    </header>
    <h1 class="pz-titulo"><span class="pz-pincel"><span>Tu pedido</span></span></h1>
    <p class="pp-fecha"><?php echo htmlspecialchars($fechaMenuFormateada); ?></p>
    <a href="menu.php" class="pp-volver">Ver el menú del día</a>
    <?php else: ?>
    <div class="md-hero">
        <div class="md-hero__glow-top"></div>
        <div class="md-hero__glow-bottom"></div>
        <p class="md-hero__eyebrow">Pedido del día</p>
        <div class="md-hero__marca-grupo">
            <img class="md-hero__logo" src="../assets/img/LOGO_BLANCO.png" alt="Zabisu">
            <h1 class="md-hero__marca">Zabisu</h1>
        </div>
        <p class="md-hero__tagline">Sabor y Servicio</p>
        <p class="md-hero__fecha"><?php echo htmlspecialchars($fechaMenuFormateada); ?></p>
        <a href="menu.php" class="btn-volver-panel">← Ver menú del día</a>
    </div>
    <?php endif; ?>

    <?php if (!empty($errores)): ?>
        <div class="mensaje-error">
            <ul>
                <?php foreach ($errores as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Stepper indicator -->
    <div class="stepper-indicador">
        <div class="stepper-paso-item" data-paso="1">
            <div class="stepper-circulo">1</div>
            <span class="stepper-etiqueta">Tus datos</span>
        </div>
        <div class="stepper-linea"></div>
        <div class="stepper-paso-item" data-paso="2">
            <div class="stepper-circulo">2</div>
            <span class="stepper-etiqueta">Tu menú</span>
        </div>
        <div class="stepper-linea"></div>
        <div class="stepper-paso-item" data-paso="3">
            <div class="stepper-circulo">3</div>
            <span class="stepper-etiqueta">Entrega</span>
        </div>
        <div class="stepper-linea"></div>
        <div class="stepper-paso-item" data-paso="4">
            <div class="stepper-circulo">4</div>
            <span class="stepper-etiqueta">Confirmar</span>
        </div>
    </div>

    <form action="" method="POST" class="formulario-pedido" id="formulario-pedido">

        <!-- ======================================================
             PASO 1: DATOS DEL CLIENTE
        ====================================================== -->
        <div class="paso-stepper" data-paso="1">
            <div class="paso-stepper__errores"></div>

            <section class="bloque-formulario" id="bloque-datos-cliente">
                <h2>Tus datos</h2>

                <?php if ($contactoWA): ?>
                <label for="telefono">Tu WhatsApp</label>
                <input type="tel" name="telefono" id="telefono"
                       maxlength="10" inputmode="numeric" autocomplete="tel-national"
                       placeholder="10 dígitos"
                       value="<?php echo htmlspecialchars($_POST["telefono"] ?? ""); ?>">
                <p class="nota-formulario" style="margin:6px 0 0;">Zabisu te enviará por WhatsApp la confirmación de tu pedido y el aviso cuando llegue a tu punto de entrega.</p>
                <?php else: ?>
                <label for="correo_cliente">Correo electrónico</label>
                <input type="email" name="correo_cliente" id="correo_cliente"
                       maxlength="150" inputmode="email" autocomplete="email"
                       autocapitalize="off" spellcheck="false"
                       placeholder="tucorreo@ejemplo.com"
                       value="<?php echo htmlspecialchars($_POST["correo_cliente"] ?? ""); ?>">
                <p class="nota-formulario" style="margin:6px 0 0;">Ahí te enviaremos la confirmación de tu pedido y el aviso cuando llegue a tu punto de entrega. Si no lo ves, revisa tu carpeta de <strong>Spam</strong> y márcanos como <strong>"No es spam"</strong>.</p>
                <?php endif; ?>

                <label for="nombre_cliente">Nombre completo</label>
                <input type="text" name="nombre_cliente" id="nombre_cliente"
                       maxlength="100" autocomplete="name"
                       value="<?php echo htmlspecialchars($_POST["nombre_cliente"] ?? ""); ?>">

                <div class="autocomplete-aviso" id="autocomplete-aviso">
                    <span class="autocomplete-aviso__icono">✓</span>
                    <span>Completamos tus datos y ubicación de entrega basándonos en tu último pedido. Puedes cambiarlos si lo necesitas.</span>
                </div>
            </section>

            <div class="stepper-nav">
                <div></div>
                <button type="button" class="btn-stepper btn-stepper--siguiente" data-siguiente="2">
                    <?php echo $disenoNuevo ? "Siguiente" : "Siguiente →"; ?>
                </button>
            </div>
        </div>

        <!-- ======================================================
             PASO 2: MENÚS
        ====================================================== -->
        <div class="paso-stepper" data-paso="2">
            <div class="paso-stepper__errores"></div>

            <section class="bloque-formulario" id="bloque-cantidad-menus">
                <h2>Tu menú</h2>

                <label for="cantidad_menus">¿Cuántos menús vas a pedir?</label>
                <select name="cantidad_menus" id="cantidad_menus">
                    <?php for ($n = 1; $n <= 5; $n++): ?>
                        <option value="<?php echo $n; ?>" <?php echo ($cantidadMenus === $n) ? "selected" : ""; ?>>
                            <?php echo $n; ?> menú<?php echo $n > 1 ? "s" : ""; ?>
                        </option>
                    <?php endfor; ?>
                </select>

                <p class="nota-formulario">
                    Elige cuántos menús quieres incluir en este pedido. Después podrás configurar cada uno por separado.
                </p>
            </section>

            <?php for ($i = 1; $i <= 5; $i++):
                $tipoSeleccionado = $_POST["menus"][$i]["tipo_menu"] ?? "Zabisu";
                $precioMenuActual = $preciosMenus[$tipoSeleccionado] ?? 0;
                $esVisible = $i <= $cantidadMenus;
            ?>
                <section class="bloque-formulario bloque-menu-individual <?php echo !empty($erroresMenus[$i]) ? 'bloque-con-error' : ''; ?>"
                         id="menu-bloque-<?php echo $i; ?>"
                         <?php echo !$esVisible ? 'style="display:none;"' : ''; ?>>

                    <h2>Menú <?php echo $i; ?></h2>

                    <?php if (!empty($erroresMenus[$i])): ?>
                        <div class="mensaje-error-menu">
                            <ul>
                                <?php foreach ($erroresMenus[$i] as $errorMenu): ?>
                                    <li><?php echo htmlspecialchars($errorMenu); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <label for="tipo_menu_<?php echo $i; ?>">Tipo de menú</label>
                    <select name="menus[<?php echo $i; ?>][tipo_menu]"
                            id="tipo_menu_<?php echo $i; ?>"
                            class="selector-tipo-menu"
                            data-menu="<?php echo $i; ?>"
                            onchange="actualizarOpcionesMenu(<?php echo $i; ?>)">
                        <option value="Zabisu" <?php echo ($tipoSeleccionado === "Zabisu") ? "selected" : ""; ?>>Menú Zabisu</option>
                        <option value="Ejecutivo" <?php echo ($tipoSeleccionado === "Ejecutivo") ? "selected" : ""; ?>>Menú Ejecutivo</option>
                    </select>

                    <p class="precio-menu" id="precio-menu-<?php echo $i; ?>">
                        Precio de este menú: <strong>$<?php echo number_format($precioMenuActual, 2); ?></strong>
                    </p>

                    <?php foreach (["Zabisu", "Ejecutivo"] as $tipoMenu): ?>
                        <?php
                        $sopaIncluida   = $menusPorTipo[$tipoMenu]["Sopa"][0]["nombre"]   ?? "";
                        $aguaIncluida   = $menusPorTipo[$tipoMenu]["Agua"][0]["nombre"]   ?? "";
                        $cortesiaIncluida = $menusPorTipo[$tipoMenu]["Cortesia"][0]["nombre"] ?? "";
                        ?>
                        <div class="opciones-menu-tipo menu-<?php echo $i; ?>-tipo"
                             data-menu="<?php echo $i; ?>"
                             data-tipo="<?php echo $tipoMenu; ?>"
                             data-sopa="<?php echo htmlspecialchars($sopaIncluida); ?>"
                             data-agua="<?php echo htmlspecialchars($aguaIncluida); ?>"
                             data-cortesia="<?php echo htmlspecialchars($cortesiaIncluida); ?>"
                             style="<?php echo ($tipoSeleccionado === $tipoMenu) ? 'display:block;' : 'display:none;'; ?>">

                            <?php if (!empty($menusPorTipo[$tipoMenu]["Plato fuerte"])): ?>
                                <div class="grupo-categoria">
                                    <h3><?php echo $icoPlato; ?> Plato fuerte <span class="cat-hint"><?php echo $disenoNuevo ? "elige 1" : "· elige 1"; ?></span></h3>
                                    <?php foreach ($menusPorTipo[$tipoMenu]["Plato fuerte"] as $item): ?>
                                        <label class="opcion-producto <?php echo !empty($item["agotado"]) ? 'producto-agotado' : ''; ?>">
                                            <input type="radio"
                                                   name="menus[<?php echo $i; ?>][plato_fuerte]"
                                                   value="<?php echo $item["id_producto"]; ?>"
                                                   data-complementos-max="<?php echo !empty($item['complementos_max']) ? (int)$item['complementos_max'] : 2; ?>"
                                                   <?php echo (($_POST["menus"][$i]["plato_fuerte"] ?? "") == $item["id_producto"]) ? "checked" : ""; ?>
                                                   <?php echo !empty($item["agotado"]) ? 'disabled' : ''; ?>>
                                            <strong><?php echo htmlspecialchars($item["nombre"]); ?></strong>
                                            <?php if ($disenoNuevo): ?><span class="pp-desc"><?php echo htmlspecialchars($item["descripcion"]); ?></span><?php else: ?>— <?php echo htmlspecialchars($item["descripcion"]); ?><?php endif; ?>
                                            <?php if (!empty($item["agotado"])): ?>
                                                <span class="badge-agotado">Agotado</span>
                                            <?php endif; ?>
                                        </label>
                                        <?php echo htmlOpcionesPlato($item, "menus[{$i}]", $_POST["menus"][$i]["opcion"] ?? null); ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($menusPorTipo[$tipoMenu]["Complemento"])): ?>
                                <div class="grupo-categoria grupo-complementos" data-max="2">
                                    <h3><?php echo $icoComplemento; ?> Complementos <span class="cat-hint complementos-hint"><?php echo $disenoNuevo ? "elige hasta 2" : "· elige hasta 2"; ?></span></h3>
                                    <?php foreach ($menusPorTipo[$tipoMenu]["Complemento"] as $item): ?>
                                        <label class="opcion-producto <?php echo !empty($item['agotado']) ? 'producto-agotado' : ''; ?>">
                                            <input type="checkbox"
                                                   name="menus[<?php echo $i; ?>][complementos][]"
                                                   value="<?php echo $item["id_producto"]; ?>"
                                                   <?php echo (in_array($item["id_producto"], $_POST["menus"][$i]["complementos"] ?? [])) ? "checked" : ""; ?>
                                                   <?php echo !empty($item["agotado"]) ? 'disabled' : ''; ?>>
                                            <strong><?php echo htmlspecialchars($item["nombre"]); ?></strong>
                                            <?php if ($disenoNuevo): ?><span class="pp-desc"><?php echo htmlspecialchars($item["descripcion"]); ?></span><?php else: ?>— <?php echo htmlspecialchars($item["descripcion"]); ?><?php endif; ?>
                                            <?php if (!empty($item["agotado"])): ?>
                                                <span class="badge-agotado">Agotado</span>
                                            <?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php $aguasTipo = $menusPorTipo[$tipoMenu]["Agua"] ?? []; ?>
                            <?php if (count($aguasTipo) > 1):
                                $aguaPost = $_POST["menus"][$i]["agua_tipo"][$tipoMenu] ?? "";
                                $aguaSel  = aguaElegida($aguasTipo, $aguaPost);
                            ?>
                                <div class="grupo-categoria grupo-agua">
                                    <h3><?php echo $icoAgua; ?> Agua <span class="cat-hint"><?php echo $disenoNuevo ? "elige 1" : "· elige 1"; ?></span></h3>
                                    <?php foreach ($aguasTipo as $agua): ?>
                                        <label class="opcion-producto">
                                            <input type="radio"
                                                   name="menus[<?php echo $i; ?>][agua_tipo][<?php echo $tipoMenu; ?>]"
                                                   value="<?php echo (int)$agua["id_producto"]; ?>"
                                                   data-nombre="<?php echo htmlspecialchars($agua["nombre"]); ?>"
                                                   <?php echo $aguaSel === (string)$agua["id_producto"] ? "checked" : ""; ?>>
                                            <strong><?php echo htmlspecialchars($agua["nombre"]); ?></strong>
                                            <?php $descAgua = aguaEsNatural($agua) ? "Natural, sin sabor" : "El agua del día"; ?>
                                            <?php if ($disenoNuevo): ?><span class="pp-desc"><?php echo $descAgua; ?></span><?php else: ?>— <?php echo $descAgua; ?><?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php $aguaIncluida = ""; // ya se eligió arriba: no se repite en "también incluye" ?>
                            <?php endif; ?>

                            <?php if ($sopaIncluida || $aguaIncluida || $cortesiaIncluida): ?>
                            <div class="menu-incluye">
                                <p class="menu-incluye__titulo">Tu menú también incluye:</p>
                                <div class="menu-incluye__items">
                                    <?php if ($sopaIncluida): ?>
                                        <div class="menu-incluye__item">
                                            <span class="menu-incluye__item-emoji"><?php echo $icoSopa; ?></span>
                                            <span class="menu-incluye__item-nombre"><?php echo htmlspecialchars($sopaIncluida); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($aguaIncluida): ?>
                                        <div class="menu-incluye__item">
                                            <span class="menu-incluye__item-emoji"><?php echo $icoAgua; ?></span>
                                            <span class="menu-incluye__item-nombre"><?php echo htmlspecialchars($aguaIncluida); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($cortesiaIncluida): ?>
                                        <div class="menu-incluye__item">
                                            <span class="menu-incluye__item-emoji"><?php echo $icoCortesia; ?></span>
                                            <span class="menu-incluye__item-nombre"><?php echo htmlspecialchars($cortesiaIncluida); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endfor; ?>

            <?php
            // Extras disponibles (deduplicados por nombre)
            $PRECIOS_EXTRA = ["Sopa" => 25, "Complemento" => 25, "Agua" => 20];
            $extrasForm        = [];
            $nombresExtrasForm = [];
            foreach (["Sopa", "Complemento", "Agua"] as $catEx) {
                foreach ($menusPorTipo as $tipoMenu => $cats) {
                    if (!empty($cats[$catEx])) {
                        foreach ($cats[$catEx] as $prod) {
                            if (aguaEsNatural($prod)) continue; // la natural no se vende como extra
                            if (!in_array($prod["nombre"], $nombresExtrasForm)) {
                                $nombresExtrasForm[] = $prod["nombre"];
                                $extrasForm[$catEx][] = $prod;
                            }
                        }
                    }
                }
            }
            $iconosExtra = ["Sopa" => $icoSopa, "Complemento" => $icoComplemento, "Agua" => $icoAgua];
            ?>

            <?php if (!empty($postres)): ?>
            <section class="bloque-formulario" id="bloque-postre">
                <h2><?php echo $icoPostre; ?> Postre del día</h2>
                <?php foreach ($postres as $postre):
                    $cantPostre = (int)($_POST["postres"][$postre["id_producto"]] ?? 0);
                ?>
                <div class="extra-item <?php echo $cantPostre > 0 ? 'extra-item--activo' : ''; ?>"
                     data-precio="<?php echo number_format((float)$postre["precio"], 2, ".", ""); ?>">
                    <div style="flex:1;min-width:0;">
                        <span class="extra-item__nombre"><?php echo htmlspecialchars($postre["nombre"]); ?></span>
                        <?php if (!empty($postre["descripcion"])): ?>
                        <span style="font-size:12px;color:rgba(255,255,255,.4);display:block;margin-top:3px;"><?php echo htmlspecialchars($postre["descripcion"]); ?></span>
                        <?php endif; ?>
                    </div>
                    <span class="extra-item__precio-hint">+$<?php echo number_format((float)$postre["precio"], 2); ?></span>
                    <div class="extra-item__contador">
                        <button type="button" class="extra-btn-menos">−</button>
                        <input type="number"
                               name="postres[<?php echo (int)$postre["id_producto"]; ?>]"
                               class="extra-cantidad"
                               value="<?php echo $cantPostre; ?>"
                               min="0" max="5" readonly>
                        <button type="button" class="extra-btn-mas">+</button>
                    </div>
                </div>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

            <section class="bloque-formulario" id="bloque-extras">
                <h2>Extras</h2>
                <button type="button" class="extras-toggle" id="btn-extras-toggle">
                    <span class="extras-toggle__icono">+</span>
                    <span class="extras-toggle__texto">¿Quieres agregar algo extra?</span>
                </button>

                <div class="extras-contenido" id="extras-contenido" style="display:none;">
                    <?php foreach ($extrasForm as $cat => $items): ?>
                    <div class="grupo-categoria">
                        <h3><?php echo $iconosExtra[$cat]; ?> <?php echo htmlspecialchars($cat === "Complemento" ? "Complemento extra" : $cat . " extra"); ?></h3>
                        <?php foreach ($items as $item): ?>
                        <?php $precioItem = $PRECIOS_EXTRA[$cat] ?? 25; ?>
                        <div class="extra-item <?php echo (int)($_POST["extras"][$item["id_producto"]] ?? 0) > 0 ? 'extra-item--activo' : ''; ?>" data-precio="<?php echo $precioItem; ?>">
                            <span class="extra-item__nombre"><?php echo htmlspecialchars($item["nombre"]); ?></span>
                            <span class="extra-item__precio-hint">$<?php echo $precioItem; ?> c/u</span>
                            <div class="extra-item__contador">
                                <button type="button" class="extra-btn-menos">−</button>
                                <input type="number"
                                       name="extras[<?php echo (int)$item["id_producto"]; ?>]"
                                       class="extra-cantidad"
                                       value="<?php echo (int)($_POST["extras"][$item["id_producto"]] ?? 0); ?>"
                                       min="0" max="5" readonly>
                                <button type="button" class="extra-btn-mas">+</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>

                    <!-- Extra fijo: Huevo sobre arroz -->
                    <div class="grupo-categoria">
                        <h3><?php echo $icoHuevo; ?> Extra especial</h3>
                        <div class="extra-item <?php echo (int)($_POST["huevo_extra"] ?? 0) > 0 ? 'extra-item--activo' : ''; ?>" data-precio="10">
                            <span class="extra-item__nombre">Huevo sobre arroz</span>
                            <span class="extra-item__precio-hint">$10 c/u</span>
                            <div class="extra-item__contador">
                                <button type="button" class="extra-btn-menos">−</button>
                                <input type="number"
                                       name="huevo_extra"
                                       class="extra-cantidad"
                                       value="<?php echo (int)($_POST["huevo_extra"] ?? 0); ?>"
                                       min="0" max="5" readonly>
                                <button type="button" class="extra-btn-mas">+</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div class="stepper-nav">
                <button type="button" class="btn-stepper btn-stepper--anterior" data-anterior="1"><?php echo $disenoNuevo ? "Anterior" : "← Anterior"; ?></button>
                <button type="button" class="btn-stepper btn-stepper--siguiente" data-siguiente="3"><?php echo $disenoNuevo ? "Siguiente" : "Siguiente →"; ?></button>
            </div>
        </div>

        <!-- ======================================================
             PASO 3: ENTREGA
        ====================================================== -->
        <div class="paso-stepper" data-paso="3">
            <div class="paso-stepper__errores"></div>

            <section class="bloque-formulario" id="bloque-entrega">
                <h2>¿Cómo recibirás tu pedido?</h2>

                <?php /* PICKUP TEMPORALMENTE DESHABILITADO — para reactivar, cambia "if (false)" por "if (true)" */ ?>
                <?php if (false): ?>
                <div class="grupo-tipo-ubicacion">
                    <h3 class="titulo-tipo-ubicacion">Pickup</h3>
                    <?php foreach ($ubicaciones as $ubicacion): ?>
                        <?php if ($ubicacion["tipo"] === "pickup"): ?>
                            <div class="grupo-ubicacion-selector">
                                <label class="opcion-ubicacion pickup">
                                    <input type="radio"
                                           name="ubicacion_selector"
                                           value="<?php echo $ubicacion["id_ubicacion"]; ?>"
                                           class="radio-ubicacion">
                                    <strong><?php echo htmlspecialchars($ubicacion["nombre_ubicacion"]); ?></strong>
                                </label>
                                <div class="horarios-ocultos oculto" id="horarios-<?php echo $ubicacion["id_ubicacion"]; ?>">
                                    <?php foreach ($horarios as $horario): ?>
                                        <?php if ($horario["id_ubicacion"] == $ubicacion["id_ubicacion"]): ?>
                                            <label class="opcion-horario">
                                                <input type="radio"
                                                       name="id_horario"
                                                       value="<?php echo $horario["id_horario"]; ?>"
                                                       <?php echo (($_POST["id_horario"] ?? "") == $horario["id_horario"]) ? "checked" : ""; ?>>
                                                <?php echo date("g:i A", strtotime($horario["hora_entrega"])); ?>
                                            </label>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="grupo-tipo-ubicacion">
                    <h3 class="titulo-tipo-ubicacion">Entregas</h3>
                    <?php foreach ($ubicaciones as $ubicacion): ?>
                        <?php if ($ubicacion["tipo"] === "entrega"): ?>
                            <div class="grupo-ubicacion-selector">
                                <label class="opcion-ubicacion entrega">
                                    <input type="radio"
                                           name="ubicacion_selector"
                                           value="<?php echo $ubicacion["id_ubicacion"]; ?>"
                                           class="radio-ubicacion">
                                    <strong><?php echo htmlspecialchars($ubicacion["nombre_ubicacion"]); ?></strong>
                                </label>
                                <div class="horarios-ocultos oculto" id="horarios-<?php echo $ubicacion["id_ubicacion"]; ?>">
                                    <?php foreach ($horarios as $horario): ?>
                                        <?php if ($horario["id_ubicacion"] == $ubicacion["id_ubicacion"]): ?>
                                            <label class="opcion-horario">
                                                <input type="radio"
                                                       name="id_horario"
                                                       value="<?php echo $horario["id_horario"]; ?>"
                                                       <?php echo (($_POST["id_horario"] ?? "") == $horario["id_horario"]) ? "checked" : ""; ?>>
                                                <?php echo date("g:i A", strtotime($horario["hora_entrega"])); ?>
                                            </label>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>

            <div class="stepper-nav">
                <button type="button" class="btn-stepper btn-stepper--anterior" data-anterior="2"><?php echo $disenoNuevo ? "Anterior" : "← Anterior"; ?></button>
                <button type="button" class="btn-stepper btn-stepper--siguiente" data-siguiente="4"><?php echo $disenoNuevo ? "Siguiente" : "Siguiente →"; ?></button>
            </div>
        </div>

        <!-- ======================================================
             PASO 4: RESUMEN Y CONFIRMAR
        ====================================================== -->
        <div class="paso-stepper" data-paso="4">

            <div class="bloque-formulario resumen-total" id="bloque-resumen">
                <h2>Resumen del pedido</h2>
                <div id="resumen-menus" class="ticket-resumen">
                    <p class="ticket-vacio">Selecciona tus menús para ver el resumen.</p>
                </div>
                <div class="ticket-total">
                    <span>Total estimado</span>
                    <strong id="total-general">$0.00</strong>
                </div>
            </div>

            <section class="bloque-formulario" id="bloque-continuar">
                <h2>Observaciones y confirmar</h2>

                <label for="observaciones">Observaciones</label>
                <textarea name="observaciones" id="observaciones" rows="4"
                          placeholder="Ej. sin cubiertos..."><?php echo htmlspecialchars($_POST["observaciones"] ?? ""); ?></textarea>

                <p class="nota-formulario">
                    En el siguiente paso podrás seleccionar tu método de pago y finalizar tu pedido.
                </p>

                <button type="submit" name="guardar_pedido" value="1" class="btn-principal">
                    Continuar al pago
                </button>
            </section>

            <div class="stepper-nav">
                <button type="button" class="btn-stepper btn-stepper--anterior" data-anterior="3"><?php echo $disenoNuevo ? "Anterior" : "← Anterior"; ?></button>
                <div></div>
            </div>
        </div>

    </form>
</div>

<script>
const CONTACTO_WA = <?php echo $contactoWA ? "true" : "false"; ?>;
document.addEventListener("DOMContentLoaded", function () {

    // ============================================================
    // STEPPER
    // ============================================================
    let pasoActual = <?php echo (int)$pasoInicial; ?>;
    let primerPaso = true;

    function irAPaso(n) {
        document.querySelectorAll(".paso-stepper").forEach(function (p) {
            p.classList.remove("paso-stepper--activo", "paso-stepper--entra-adelante", "paso-stepper--entra-atras");
        });

        const pasoEl = document.querySelector(".paso-stepper[data-paso='" + n + "']");
        if (pasoEl) {
            pasoEl.classList.add("paso-stepper--activo");
            // El paso nuevo entra deslizándose (adelante o atrás); el primero al cargar, no
            if (!primerPaso && n !== pasoActual) {
                void pasoEl.offsetWidth;
                pasoEl.classList.add(n > pasoActual ? "paso-stepper--entra-adelante" : "paso-stepper--entra-atras");
            }
        }
        primerPaso = false;

        document.querySelectorAll(".stepper-paso-item").forEach(function (item) {
            const num = parseInt(item.dataset.paso);
            const circulo = item.querySelector(".stepper-circulo");
            item.classList.remove("activo", "completado");

            if (num === n) {
                item.classList.add("activo");
                circulo.textContent = num;
            } else if (num < n) {
                item.classList.add("completado");
                circulo.textContent = "✓";
            } else {
                circulo.textContent = num;
            }
        });

        pasoActual = n;
        window.scrollTo({ top: 0, behavior: "smooth" });

        if (n === 3) inicializarEntrega();
        if (n === 4) actualizarResumenTotal();
    }

    // ── Toast ─────────────────────────────────────────────────
    var stack = document.getElementById("pedido-toast-stack");

    function mostrarToast(mensajes) {
        if (!stack) return;

        // Limpiar toasts anteriores
        stack.innerHTML = "";

        mensajes.forEach(function (m, idx) {
            var item = document.createElement("div");
            item.className = "pedido-toast-item";
            item.innerHTML =
                "<span class='pedido-toast-item__icono'><?php echo $icoAlerta; ?></span>" +
                "<span class='pedido-toast-item__texto'>" + m + "</span>";
            stack.appendChild(item);

            // Animar entrada con pequeño delay escalonado
            setTimeout(function () {
                item.classList.add("pedido-toast-item--visible");
            }, idx * 80);

            // Salida automática
            setTimeout(function () {
                item.classList.remove("pedido-toast-item--visible");
                setTimeout(function () { if (item.parentNode) item.parentNode.removeChild(item); }, 250);
            }, 3500 + idx * 80);
        });
    }

    function mostrarErroresPaso(mensajes, pasoNum) {
        const contenedor = document.querySelector(".paso-stepper[data-paso='" + pasoNum + "'] .paso-stepper__errores");
        if (contenedor) {
            contenedor.style.display = "none";
            contenedor.innerHTML = "";
        }
        if (mensajes.length) {
            mostrarToast(mensajes);
            if (window.zbVibrar) window.zbVibrar("error");
        }
    }

    function validarPaso(n) {
        const errores = [];

        if (n === 1) {
            const nombre = (document.getElementById("nombre_cliente").value || "").trim();
            const contactoInput = document.getElementById(CONTACTO_WA ? "telefono" : "correo_cliente");
            const contacto = (contactoInput.value || "").trim();

            if (!nombre) {
                errores.push("El nombre es obligatorio.");
            } else if (!/^[\p{L}\s]+$/u.test(nombre)) {
                errores.push("El nombre solo puede contener letras y espacios.");
            }

            if (CONTACTO_WA) {
                if (!contacto) {
                    errores.push("Tu WhatsApp es obligatorio.");
                } else if (!/^\d{10}$/.test(contacto)) {
                    errores.push("Tu WhatsApp debe tener exactamente 10 dígitos.");
                }
            } else if (!contacto) {
                errores.push("El correo electrónico es obligatorio.");
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(contacto)) {
                errores.push("Revisa tu correo electrónico, parece que está incompleto.");
            }
        }

        if (n === 2) {
            const cantidad = parseInt(document.getElementById("cantidad_menus").value) || 1;

            for (let i = 1; i <= cantidad; i++) {
                const bloque = document.getElementById("menu-bloque-" + i);
                if (!bloque || bloque.style.display === "none") continue;

                const plato = bloque.querySelector("input[name='menus[" + i + "][plato_fuerte]']:checked:not([disabled])");
                const complementos = bloque.querySelectorAll("input[name='menus[" + i + "][complementos][]']:checked:not([disabled])");

                var grupoComp = bloque ? bloque.querySelector(".grupo-complementos") : null;
                var maxComp   = grupoComp ? (parseInt(grupoComp.dataset.max) || 2) : 2;

                if (!plato) errores.push("Menú " + i + ": falta el plato fuerte.");
                var tipoVisible = bloque.querySelector(".opciones-menu-tipo[style*='block']");
                if (plato && window.opcionesPlatoPendientes && opcionesPlatoPendientes(tipoVisible || bloque).length) {
                    errores.push("Menú " + i + ": elige una opción para tu plato fuerte.");
                }
                if (complementos.length === 0) errores.push("Menú " + i + ": falta al menos un complemento.");
                if (complementos.length > maxComp) errores.push("Menú " + i + ": máximo " + maxComp + " complemento" + (maxComp === 1 ? "" : "s") + ".");
            }
        }

        if (n === 3) {
            const horario = document.querySelector("input[name='id_horario']:checked");
            if (!horario) {
                errores.push("Selecciona una ubicación y horario de entrega.");
            }
        }

        mostrarErroresPaso(errores, n);
        return errores.length === 0;
    }

    document.querySelectorAll("[data-siguiente]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const siguiente = parseInt(this.dataset.siguiente);
            if (validarPaso(siguiente - 1)) {
                mostrarErroresPaso([], siguiente - 1);
                irAPaso(siguiente);
            }
        });
    });

    document.querySelectorAll("[data-anterior]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            mostrarErroresPaso([], pasoActual);
            irAPaso(parseInt(this.dataset.anterior));
        });
    });

    irAPaso(pasoActual);

    // ============================================================
    // CANTIDAD DE MENÚS
    // ============================================================
    function actualizarBloquesMenues(cantidad) {
        for (let i = 1; i <= 5; i++) {
            const bloque = document.getElementById("menu-bloque-" + i);
            if (!bloque) continue;

            const visible = i <= cantidad;
            bloque.style.display = visible ? "" : "none";

            if (!visible) {
                bloque.querySelectorAll("input, select").forEach(function (input) {
                    if (!input.disabled) {
                        input.disabled = true;
                        input.dataset.stepperDisabled = "1";
                    }
                });
            } else {
                bloque.querySelectorAll("[data-stepper-disabled]").forEach(function (input) {
                    input.disabled = false;
                    delete input.dataset.stepperDisabled;
                });
            }
        }

        actualizarResumenTotal();
    }

    const selectorCantidadMenus = document.getElementById("cantidad_menus");
    if (selectorCantidadMenus) {
        selectorCantidadMenus.addEventListener("change", function () {
            actualizarBloquesMenues(parseInt(this.value) || 1);
        });
    }

    // ============================================================
    // NOMBRE / TELÉFONO
    // ============================================================
    const nombreInput = document.getElementById("nombre_cliente");
    if (nombreInput) {
        nombreInput.addEventListener("input", function () {
            this.value = this.value.replace(/[^\p{L}\s]/gu, "").toUpperCase();
        });
    }

    const contactoInput = document.getElementById(CONTACTO_WA ? "telefono" : "correo_cliente");
    if (CONTACTO_WA && contactoInput) {
        contactoInput.addEventListener("input", function () {
            this.value = this.value.replace(/\D/g, "").slice(0, 10);
        });
    }

    // ── Autocompletar desde último pedido ────────────────────────
    var autocompleteTimer = null;
    var avisoAutocomp = document.getElementById("autocomplete-aviso");

    if (contactoInput) {
        contactoInput.addEventListener("input", function () {
            clearTimeout(autocompleteTimer);
            var valor = this.value.trim().toLowerCase();
            if (CONTACTO_WA ? !/^\d{10}$/.test(valor) : !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor)) return;

            autocompleteTimer = setTimeout(function () {
                fetch("ultimo_pedido.php?" + (CONTACTO_WA ? "telefono=" : "correo=") + encodeURIComponent(valor))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data.encontrado) return;

                        var campoNombre = document.getElementById("nombre_cliente");

                        if (campoNombre && !campoNombre.value.trim()) {
                            campoNombre.value = data.nombre_cliente;
                        }

                        // Pre-seleccionar ubicación y horario para el paso 3
                        if (data.id_horario) {
                            var radioHorario = document.querySelector(
                                "input[name='id_horario'][value='" + data.id_horario + "']"
                            );
                            if (radioHorario) radioHorario.checked = true;
                        }
                        if (data.id_ubicacion) {
                            var radioUbicacion = document.querySelector(
                                "input.radio-ubicacion[value='" + data.id_ubicacion + "']"
                            );
                            if (radioUbicacion) radioUbicacion.checked = true;
                        }

                        if (avisoAutocomp) avisoAutocomp.classList.add("visible");
                    })
                    .catch(function () {});
            }, 500);
        });
    }

    // Evitar que Enter envíe el form en pasos intermedios
    document.getElementById("formulario-pedido").addEventListener("keydown", function (e) {
        if (e.key !== "Enter") return;
        if (pasoActual >= 4) return; // en el último paso sí se permite submit
        e.preventDefault();
        var btnSig = document.querySelector(".paso-stepper[data-paso='" + pasoActual + "'] .btn-stepper--siguiente");
        if (btnSig) btnSig.click();
    });

    // ============================================================
    // UBICACIONES Y HORARIOS
    // Se inicializa al llegar al paso 3 (elementos ya visibles en ese momento)
    // ============================================================
    function inicializarEntrega() {
        // Ocultar todos via inline style (máxima especificidad, nada lo sobreescribe)
        document.querySelectorAll(".horarios-ocultos").forEach(function (b) {
            b.style.display = "none";
        });

        // Asignar onclick directamente en cada label de ubicación
        document.querySelectorAll(".opcion-ubicacion").forEach(function (label) {
            label.onclick = function () {
                // Marcar el radio asociado
                var radio = this.querySelector(".radio-ubicacion");
                if (radio) radio.checked = true;

                // Quitar estado activo de todos los labels
                document.querySelectorAll(".opcion-ubicacion").forEach(function (l) {
                    l.classList.remove("ubicacion-activa");
                });
                this.classList.add("ubicacion-activa");

                // Ocultar todos los horarios
                document.querySelectorAll(".horarios-ocultos").forEach(function (b) {
                    b.style.display = "none";
                });
                document.querySelectorAll("input[name='id_horario']").forEach(function (r) {
                    r.required = false;
                });

                // Mostrar solo el bloque de esta ubicación
                var grupo = this.closest(".grupo-ubicacion-selector");
                if (!grupo) return;
                var bloque = grupo.querySelector(".horarios-ocultos");
                if (!bloque) return;
                bloque.style.display = "block";
                bloque.querySelectorAll("input[name='id_horario']").forEach(function (r) {
                    r.required = true;
                });
            };
        });

        // Restaurar selección previa si hay datos de POST
        var horarioSeleccionado = document.querySelector("input[name='id_horario']:checked");
        if (horarioSeleccionado) {
            var contenedor = horarioSeleccionado.closest(".horarios-ocultos");
            if (contenedor) {
                contenedor.style.display = "block";
                contenedor.querySelectorAll("input[name='id_horario']").forEach(function (r) {
                    r.required = true;
                });
                var grupoRestore = contenedor.closest(".grupo-ubicacion-selector");
                if (grupoRestore) {
                    var radioUbicacion = grupoRestore.querySelector(".radio-ubicacion");
                    if (radioUbicacion) radioUbicacion.checked = true;
                    var labelRestore = grupoRestore.querySelector(".opcion-ubicacion");
                    if (labelRestore) labelRestore.classList.add("ubicacion-activa");
                }
            }
        }
    }

    // Si el paso inicial ya es 3 (vuelta al formulario por errores), inicializar de inmediato
    if (<?php echo $pasoInicial; ?> === 3) inicializarEntrega();

    // ============================================================
    // RESUMEN Y TOTAL
    // ============================================================
    const preciosMenus = {
        Zabisu: <?php echo json_encode($preciosMenus["Zabisu"] ?? 0); ?>,
        Ejecutivo: <?php echo json_encode($preciosMenus["Ejecutivo"] ?? 0); ?>
    };

    const selectoresTipoMenu = document.querySelectorAll(".selector-tipo-menu");
    const resumenMenus = document.getElementById("resumen-menus");
    const totalGeneral = document.getElementById("total-general");

    actualizarBloquesMenues(<?php echo (int)$cantidadMenus; ?>);

    function obtenerTextoSeleccionado(selector) {
        if (!selector) return "Sin seleccionar";

        const label = selector.closest("label");
        if (!label) return "Sin seleccionar";

        const strong = label.querySelector("strong");
        if (strong) {
            return strong.textContent.replace(/\s+/g, " ").trim();
        }

        const texto = label.textContent.replace(/\s+/g, " ").trim();
        return texto || "Sin seleccionar";
    }

    document.addEventListener("change", function (e) {
        if (e.target && /\[opcion\]$/.test(e.target.name || "")) actualizarResumenTotal();
    });

    function actualizarResumenTotal() {
        let total = 0;
        let htmlResumen = "";

        selectoresTipoMenu.forEach(function (selector) {
            const numeroMenu = selector.getAttribute("data-menu");
            const bloque = document.getElementById("menu-bloque-" + numeroMenu);
            if (bloque && bloque.style.display === "none") return;

            const tipo = selector.value;
            const precio = preciosMenus[tipo] || 0;
            total += precio;

            const precioElemento = document.getElementById("precio-menu-" + numeroMenu);
            if (precioElemento) {
                precioElemento.innerHTML = "Precio de este menú: <strong>$" + precio.toFixed(2) + "</strong>";
            }

            const platoSel = document.querySelector("input[name='menus[" + numeroMenu + "][plato_fuerte]']:checked");
            const opcionSel = document.querySelector("input[name='menus[" + numeroMenu + "][opcion]']:checked:not([disabled])");
            const opcionTexto = opcionSel
                ? " (" + opcionSel.value.replace(/[&<>"]/g, function (c) { return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]; }) + ")"
                : "";
            const compSel  = document.querySelectorAll("input[name='menus[" + numeroMenu + "][complementos][]']:checked");
            const bloqueActivo = document.querySelector(".opciones-menu-tipo[data-menu='" + numeroMenu + "'][data-tipo='" + tipo + "']");

            const sopaNombre   = bloqueActivo ? (bloqueActivo.dataset.sopa   || "—") : "—";
            const aguaSel      = bloqueActivo ? bloqueActivo.querySelector("input[name*='[agua_tipo]']:checked") : null;
            const aguaNombre   = aguaSel ? aguaSel.dataset.nombre : (bloqueActivo ? (bloqueActivo.dataset.agua || "—") : "—");
            const cortesiaNombre = bloqueActivo ? (bloqueActivo.dataset.cortesia || "—") : "—";

            let complementosTexto = "Sin seleccionar";
            if (compSel.length > 0) {
                const lista = [];
                compSel.forEach(function (item) {
                    lista.push(obtenerTextoSeleccionado(item));
                });
                complementosTexto = lista.join("<br>");
            }

            htmlResumen += `
                <div class="ticket-menu">
                    <div class="ticket-menu__header">
                        <span>Menú ${numeroMenu}</span>
                        <strong>${tipo}</strong>
                    </div>

                    <div class="ticket-linea">
                        <span>Plato fuerte</span>
                        <span>${obtenerTextoSeleccionado(platoSel)}${opcionTexto}</span>
                    </div>

                    <div class="ticket-linea">
                        <span>Complementos</span>
                        <span>${complementosTexto}</span>
                    </div>

                    <div class="ticket-linea ticket-linea--incluido">
                        <span><svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M3.5 12h17a7.5 7.5 0 0 1-15 0Z'/><path d='M9 8c-.9-.9-.9-1.8 0-2.7M14.5 8c-.9-.9-.9-1.8 0-2.7'/></svg> Sopa</span>
                        <span>${sopaNombre}</span>
                    </div>

                    <div class="ticket-linea ticket-linea--incluido">
                        <span><svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M6.2 3.5h11.6l-1.3 15.2a2 2 0 0 1-2 1.8H9.5a2 2 0 0 1-2-1.8L6.2 3.5Z'/><path d='M6.8 8.3h10.4'/></svg> Agua</span>
                        <span>${aguaNombre}</span>
                    </div>

                    <div class="ticket-linea ticket-linea--incluido">
                        <span><svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><rect x='4' y='9.5' width='16' height='9.5' rx='1.4'/><path d='M4 9.5h16M12 9.5v9.5'/><path d='M12 9.5c-1.6-3.8-5.8-3.7-5.8-1.1 0 1.1 1 1.1 5.8 1.1Zm0 0c1.6-3.8 5.8-3.7 5.8-1.1 0 1.1-1 1.1-5.8 1.1Z'/></svg> Cortesia</span>
                        <span>${cortesiaNombre}</span>
                    </div>

                    <div class="ticket-subtotal">
                        <span>Subtotal</span>
                        <strong>$${precio.toFixed(2)}</strong>
                    </div>
                </div>
            `;
        });

        // Postres (sección independiente)
        var totalPostres = 0;
        var htmlPostres  = "";
        document.querySelectorAll("#bloque-postre .extra-item").forEach(function (item) {
            var cant = parseInt(item.querySelector(".extra-cantidad").value) || 0;
            if (cant > 0) {
                var precio = parseFloat(item.dataset.precio) || 0;
                var nombre = item.querySelector(".extra-item__nombre").textContent;
                totalPostres += cant * precio;
                htmlPostres  += "<div class='ticket-linea'><span>" + nombre + " ×" + cant + "</span><span>$" + (cant * precio).toFixed(2) + "</span></div>";
            }
        });
        if (htmlPostres) {
            htmlResumen += "<div class='ticket-menu'><div class='ticket-menu__header'><span><svg width='1em' height='1em' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M4 11a8 8 0 0 1 16 0Z'/><path d='M2.5 11h19M6.3 11l.9 7.4a1.4 1.4 0 0 0 1.4 1.2h6.8a1.4 1.4 0 0 0 1.4-1.2l.9-7.4'/></svg> Postre</span><strong>$" + totalPostres.toFixed(2) + "</strong></div>" + htmlPostres + "</div>";
        }
        total += totalPostres;

        // Extras
        var totalExtras = 0;
        var htmlExtras  = "";
        document.querySelectorAll("#bloque-extras .extra-item").forEach(function (item) {
            var cant   = parseInt(item.querySelector(".extra-cantidad").value) || 0;
            if (cant > 0) {
                var precio = parseFloat(item.dataset.precio) || 25;
                var nombre = item.querySelector(".extra-item__nombre").textContent;
                totalExtras += cant * precio;
                htmlExtras  += "<div class='ticket-linea'><span>" + nombre + " ×" + cant + "</span><span>$" + (cant * precio).toFixed(2) + "</span></div>";
            }
        });
        if (htmlExtras) {
            htmlResumen += "<div class='ticket-menu'><div class='ticket-menu__header'><span>Extras</span><strong>$" + totalExtras.toFixed(2) + "</strong></div>" + htmlExtras + "</div>";
        }
        total += totalExtras;

        if (resumenMenus) {
            resumenMenus.innerHTML = htmlResumen || '<p class="ticket-vacio">Selecciona tus menús para ver el resumen.</p>';
        }

        if (totalGeneral) {
            totalGeneral.textContent = "$" + total.toFixed(2);
        }
    }

    selectoresTipoMenu.forEach(function (selector) {
        selector.addEventListener("change", function () {
            actualizarOpcionesMenu(this.getAttribute("data-menu"));
            actualizarResumenTotal();
        });
    });

    document.querySelectorAll("input[type='radio'][name*='menus['], input[type='checkbox'][name*='menus[']").forEach(function (input) {
        input.addEventListener("change", actualizarResumenTotal);
    });

    // Highlight opción seleccionada
    function actualizarSeleccionVisual() {
        document.querySelectorAll(".opcion-producto").forEach(function (label) {
            var input = label.querySelector("input");
            if (input) label.classList.toggle("opcion-seleccionada", input.checked && !input.disabled);
        });
    }

    document.querySelectorAll(".opcion-producto input").forEach(function (input) {
        input.addEventListener("change", function () {
            if (this.type === "radio") {
                document.querySelectorAll("input[name='" + this.name + "']").forEach(function (r) {
                    var lbl = r.closest(".opcion-producto");
                    if (lbl) lbl.classList.remove("opcion-seleccionada");
                });
            }
            var lbl = this.closest(".opcion-producto");
            if (lbl) lbl.classList.toggle("opcion-seleccionada", this.checked);
        });
    });

    actualizarSeleccionVisual();

    // ── COMPLEMENTOS MAX SEGÚN PLATO FUERTE ──────────────────────────
    function aplicarMaxComplementos(bloqueOpciones) {
        var platoRadio = bloqueOpciones.querySelector("input[name*='[plato_fuerte]']:checked");
        var maxComp    = platoRadio ? (parseInt(platoRadio.dataset.complementosMax) || 2) : 2;
        var grupo      = bloqueOpciones.querySelector(".grupo-complementos");
        var hint       = bloqueOpciones.querySelector(".complementos-hint");

        if (grupo) grupo.dataset.max = maxComp;
        var sep = document.body.classList.contains("pz") ? "" : "· ";
        if (hint)  hint.textContent  = sep + (maxComp === 1 ? "elige 1" : "elige hasta " + maxComp);

        // Si ya hay más marcados de los permitidos, desmarcar el exceso
        var checks = Array.from(bloqueOpciones.querySelectorAll("input[name*='[complementos][]']:checked"));
        if (checks.length > maxComp) {
            checks.slice(maxComp).forEach(function(c) { c.checked = false; });
            actualizarSeleccionVisual();
            actualizarResumenTotal();
        }
    }

    // Inicializar en carga de página (por si hay POST con errores)
    document.querySelectorAll(".opciones-menu-tipo").forEach(function(bloque) {
        aplicarMaxComplementos(bloque);
    });

    // Al cambiar plato fuerte
    document.querySelectorAll("input[type='radio'][name*='[plato_fuerte]']").forEach(function(radio) {
        radio.addEventListener("change", function() {
            var bloque = this.closest(".opciones-menu-tipo");
            if (bloque) aplicarMaxComplementos(bloque);
        });
    });

    // Al marcar un complemento: respetar el límite activo
    document.querySelectorAll("input[type='checkbox'][name*='[complementos][]']").forEach(function(cb) {
        cb.addEventListener("change", function() {
            if (!this.checked) return;
            var bloque = this.closest(".opciones-menu-tipo");
            if (!bloque) return;
            var grupo  = bloque.querySelector(".grupo-complementos");
            var maxComp = grupo ? (parseInt(grupo.dataset.max) || 2) : 2;
            var checks  = Array.from(bloque.querySelectorAll("input[name*='[complementos][]']:checked"));
            if (checks.length > maxComp) {
                // Desmarcar los más viejos, conservar el recién marcado
                checks.filter(function(c) { return c !== cb; })
                      .slice(0, checks.length - maxComp)
                      .forEach(function(c) { c.checked = false; });
                actualizarSeleccionVisual();
                actualizarResumenTotal();
            }
        });
    });

    // Al cambiar tipo de menú (Zabisu ↔ Ejecutivo): re-evaluar max
    document.querySelectorAll("select[name*='[tipo_menu]']").forEach(function(sel) {
        sel.addEventListener("change", function() {
            var menuIdx = this.name.match(/\[(\d+)\]/)?.[1];
            if (!menuIdx) return;
            var bloque = document.querySelector(".opciones-menu-tipo[data-menu='" + menuIdx + "'][data-tipo='" + this.value + "']");
            if (bloque) aplicarMaxComplementos(bloque);
        });
    });

    actualizarResumenTotal();

    // ── EXTRAS ──────────────────────────────────────────────────────
    var btnExtrasToggle  = document.getElementById("btn-extras-toggle");
    var extrasContenido  = document.getElementById("extras-contenido");

    if (btnExtrasToggle && extrasContenido) {
        btnExtrasToggle.addEventListener("click", function () {
            var abierto = extrasContenido.style.display !== "none";
            extrasContenido.style.display = abierto ? "none" : "block";
            btnExtrasToggle.querySelector(".extras-toggle__icono").textContent = abierto ? "+" : "−";
        });

        // Si hay extras pre-seleccionados (vuelta de POST con errores), abrir el panel
        var hayExtras = false;
        document.querySelectorAll(".extra-cantidad").forEach(function (inp) {
            if (parseInt(inp.value) > 0) hayExtras = true;
        });
        if (hayExtras) {
            extrasContenido.style.display = "block";
            btnExtrasToggle.querySelector(".extras-toggle__icono").textContent = "−";
        }
    }

    document.querySelectorAll(".extra-item").forEach(function (item) {
        var menos = item.querySelector(".extra-btn-menos");
        var mas   = item.querySelector(".extra-btn-mas");
        var input = item.querySelector(".extra-cantidad");

        menos.addEventListener("click", function () {
            var v = parseInt(input.value) || 0;
            if (v > 0) {
                input.value = v - 1;
                item.classList.toggle("extra-item--activo", (v - 1) > 0);
                actualizarResumenTotal();
            }
        });
        mas.addEventListener("click", function () {
            var v = parseInt(input.value) || 0;
            if (v < 5) {
                input.value = v + 1;
                item.classList.add("extra-item--activo");
                actualizarResumenTotal();
            }
        });
    });
});

function actualizarOpcionesMenu(numeroMenu) {
    const selector = document.getElementById("tipo_menu_" + numeroMenu);
    const tipoSeleccionado = selector.value;

    document.querySelectorAll(".menu-" + numeroMenu + "-tipo").forEach(function (bloque) {
        if (bloque.getAttribute("data-tipo") === tipoSeleccionado) {
            bloque.style.display = "block";
            // El agua siempre lleva una elegida: si se borró al cambiar de tipo, vuelve la del día
            var aguas = bloque.querySelectorAll("input[name*='[agua_tipo]']");
            if (aguas.length && !bloque.querySelector("input[name*='[agua_tipo]']:checked")) {
                aguas[0].checked = true;
                aguas[0].closest(".opcion-producto").classList.add("opcion-seleccionada");
            }
        } else {
            bloque.style.display = "none";
            bloque.querySelectorAll("input").forEach(function (input) {
                input.checked = false;
            });
        }
    });
}
</script>

<div id="pedido-toast-stack"></div>

<script>
(function () {
    const KEY     = "zb_sugerencia_enviada";
    const burbuja = document.getElementById("burbuja-sugerencia");
    const card    = document.getElementById("modal-sugerencia");
    const btnEnviar = document.getElementById("btn-enviar-sugerencia");
    const btnOmitir = document.getElementById("btn-omitir-sugerencia");
    const texto   = document.getElementById("sugerencia-texto");
    const gracias = document.getElementById("sugerencia-gracias");

    // Si ya envió, ocultar todo
    if (sessionStorage.getItem(KEY)) {
        burbuja.style.visibility = "hidden";
        burbuja.style.opacity    = "0";
        return;
    }

    function abrirTarjeta() {
        card.classList.add("zb-flotante--visible");
    }
    function cerrarTarjeta() {
        card.classList.remove("zb-flotante--visible");
    }
    function ocultarBurbuja() {
        burbuja.classList.remove("zb-burbuja--visible");
    }

    burbuja.addEventListener("click", function () {
        burbuja.classList.add("zb-burbuja--abierta");
        card.classList.contains("zb-flotante--visible") ? cerrarTarjeta() : abrirTarjeta();
    });

    btnOmitir.addEventListener("click", cerrarTarjeta);

    btnEnviar.addEventListener("click", function () {
        const val = texto.value.trim();
        if (!val) { texto.focus(); return; }
        btnEnviar.disabled = true;
        const fd = new FormData();
        fd.append("sugerencia", val);
        fetch("guardar_sugerencia.php", { method: "POST", body: fd })
            .then(function (r) { return r.json(); })
            .then(function () {
                sessionStorage.setItem(KEY, "1");
                texto.style.display = "none";
                card.querySelector(".zb-flotante__acciones").style.display = "none";
                card.querySelector(".zb-flotante__desc").style.display     = "none";
                gracias.style.display = "block";
                setTimeout(function () {
                    cerrarTarjeta();
                    setTimeout(ocultarBurbuja, 400);
                }, 2000);
            })
            .catch(cerrarTarjeta);
    });

    // Mostrar burbuja con pequeño delay
    setTimeout(function () { burbuja.classList.add("zb-burbuja--visible"); }, 800);
})();
</script>

<script>
(function () {
    var splash = document.getElementById("zbSplash");
    if (!splash) return;
    var reducido = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    var espera = reducido ? 400 : 1800;
    setTimeout(function () {
        splash.classList.add("zb-splash--salir");
        setTimeout(function () { splash.style.display = "none"; }, 650);
    }, espera);
})();
</script>

<footer class="cliente-footer">
    <span class="cliente-footer__slogan">© 2026 Zabisu - Sabor y Servicio. Todos los derechos reservados.</span>
</footer>

<?php echo scriptOpcionesPlato(); ?>
</body>
</html>
