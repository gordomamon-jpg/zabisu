<?php
/*
    Avisos de pedidos nuevos en los celulares del restaurante.
    GET  → la clave pública VAPID para que el navegador se suscriba.
    POST → {suscripcion}: activa los avisos en este celular.
           {quitar: endpoint}: los desactiva.
    Se usa desde el botón "Avisos de pedidos nuevos" del panel general.
*/
require_once "../config/db.php";
require_once "auth_check.php";
require_once "../includes/push.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

try {
    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        echo json_encode(["ok" => true, "publica" => pushClaves($conexion)["publica"]]);
        exit;
    }
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        echo json_encode(["ok" => false]);
        exit;
    }

    $datos = json_decode((string)file_get_contents("php://input"), true);

    if (isset($datos["quitar"])) {
        pushRestauranteQuitar($conexion, (string)$datos["quitar"]);
        echo json_encode(["ok" => true]);
        exit;
    }

    $sub = $datos["suscripcion"] ?? null;
    if (!is_array($sub)) {
        echo json_encode(["ok" => false, "mensaje" => "Faltan datos."]);
        exit;
    }
    $ok = pushRestauranteGuardar(
        $conexion,
        $sub,
        (string)($_SESSION["restaurante_nombre"] ?? ""),
        (string)($_SERVER["HTTP_USER_AGENT"] ?? "")
    );
    echo json_encode($ok ? ["ok" => true] : ["ok" => false, "mensaje" => "Este celular no acepta avisos."]);
} catch (Throwable $e) {
    error_log("push_restaurante: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["ok" => false, "mensaje" => "Error al guardar."]);
}
