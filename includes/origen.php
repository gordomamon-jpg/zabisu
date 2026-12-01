<?php
/*
    Origen del pedido: de dónde llegó el cliente (instagram, facebook,
    whatsapp…), sin preguntarle nada.

    Los links de redes traen ?origen=instagram. Al entrar, se guarda en una
    cookie por 7 días: así cuenta aunque el cliente navegue entre pantallas
    o regrese a pedir otro día de esa semana. Si entra después con otro
    origen, gana el más reciente. Al confirmar el pedido, se anota en la
    tabla pedido_origen (se crea sola). Pedido sin origen = llegó directo.
*/

const ORIGEN_COOKIE   = "zb_origen";
const ORIGEN_DURACION = 7 * 24 * 60 * 60;

// Deja solo letras, números, - y _, en minúsculas; vacío si no sirve
function origenLimpio($valor): string
{
    $valor = strtolower(trim((string)$valor));
    return preg_match('/^[a-z0-9_-]{1,30}$/', $valor) ? $valor : "";
}

// Llamar al inicio de las páginas de entrada, antes de mandar cualquier HTML
function origenCapturar(): void
{
    $origen = origenLimpio($_GET["origen"] ?? "");
    if ($origen === "" || headers_sent()) return;

    $esHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");

    setcookie(ORIGEN_COOKIE, $origen, [
        "expires"  => time() + ORIGEN_DURACION,
        "path"     => "/",
        "secure"   => $esHttps,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    $_COOKIE[ORIGEN_COOKIE] = $origen;
}

function origenPrepararTabla(PDO $c): void
{
    static $lista = false;
    if ($lista) return;
    $c->exec("CREATE TABLE IF NOT EXISTS pedido_origen (
        id_pedido INT NOT NULL PRIMARY KEY,
        origen    VARCHAR(30) NOT NULL,
        creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_origen (origen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $lista = true;
}

/*
    Anota el origen del pedido recién confirmado. Va después del commit
    (el CREATE TABLE cerraría la transacción) y nunca tumba el pedido:
    si algo falla, el pedido ya quedó guardado y solo se pierde el dato.
*/
function origenGuardar(PDO $c, int $idPedido): void
{
    $origen = origenLimpio($_COOKIE[ORIGEN_COOKIE] ?? "");
    if ($origen === "" || $idPedido <= 0) return;
    try {
        origenPrepararTabla($c);
        $c->prepare("INSERT IGNORE INTO pedido_origen (id_pedido, origen) VALUES (:id, :o)")
          ->execute([":id" => $idPedido, ":o" => $origen]);
    } catch (Throwable $e) {
        error_log("origenGuardar: " . $e->getMessage());
    }
}
