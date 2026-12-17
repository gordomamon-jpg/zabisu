<?php
/*
    Textos de la pantalla de "cerrado" (menu.php y pedido.php): qué pasó,
    desde cuándo se puede volver a pedir y hasta qué hora.

    - Si el siguiente menú ya está cargado, usa su fecha y sus horas reales.
    - Si no, calcula el siguiente día de servicio (lunes a jueves) y dice
      "en la noche", sin prometer una hora.
    - Si ya pasó el momento de publicarlo y no ha salido: "Ya casi".

    Devuelve titulo, letrero, letrero2, texto y boleto para pzPantallaAviso().
    $seActualiza: la página se recarga sola cuando sale el menú.
    $ahora: solo para pruebas.
*/
const CERRADO_HORA_PUBLICA = "18:30"; // desde aquí se dice "ya casi"; no se muestra
const CERRADO_HORA_CIERRE  = "11:50";

// Vacaciones de fin de año: si no hay menú cargado, pantalla navideña
// (pz_aviso la decora por la clave "navidad"). ?vacaciones=1 la fuerza.
const VACACIONES_DESDE = "2026-12-17";
const VACACIONES_HASTA = "2027-01-05";

function menuCerradoAviso(PDO $c, bool $seActualiza = false, ?int $ahora = null): array
{
    date_default_timezone_set("America/Mexico_City");
    $ahora   = $ahora ?? time();
    $hoy     = date("Y-m-d", $ahora);
    $manana  = date("Y-m-d", strtotime("$hoy +1 day"));
    $momento = date("Y-m-d H:i:s", $ahora);

    $dias = ["domingo", "lunes", "martes", "miércoles", "jueves", "viernes", "sábado"];
    $dia  = fn(int $ts) => $dias[(int)date("w", $ts)];
    $hora = fn(int $ts) => date("g:i", $ts) . " " . date("a", $ts);
    $cuando = function (int $ts) use ($hoy, $manana, $dia) {
        $f = date("Y-m-d", $ts);
        return $f === $hoy ? "hoy" : ($f === $manana ? "mañana" : "el " . $dia($ts));
    };

    // Siguiente menú ya cargado (con platillos) que todavía no cierra
    $st = $c->prepare(
        "SELECT m.fecha, m.publicado_desde, m.pedido_hasta FROM menu_dia m
          WHERE m.publicado_desde IS NOT NULL AND m.pedido_hasta > :a
            AND EXISTS (SELECT 1 FROM productos p WHERE p.id_menu = m.id_menu)
          ORDER BY m.publicado_desde ASC LIMIT 1"
    );
    $st->execute([":a" => $momento]);
    $menu = $st->fetch(PDO::FETCH_ASSOC);

    $forzarVac = ($_GET["vacaciones"] ?? "") === "1";
    // Termina el 5-ene a la hora de cierre: después ya no tiene sentido "regresamos el lunes 5"
    if ($forzarVac || (!$menu && $hoy >= VACACIONES_DESDE && $momento < VACACIONES_HASTA . " " . CERRADO_HORA_CIERRE . ":00")) {
        return [
            "titulo"   => "Nos vemos en 2027",
            "letrero"  => "Vacaciones",
            "letrero2" => "¡Felices fiestas!",
            "texto"    => "La cocina descansa unos días. Gracias por comer con nosotros este año.",
            "boleto"   => ["titulo" => "Regresamos el lunes 5 de enero", "lineas" => [
                "El menú sale el <b>domingo 4 en la noche</b>",
                "Como siempre, de lunes a jueves",
            ]],
            "navidad"  => true,
        ];
    }

    if ($menu) {
        $tsMenu    = strtotime($menu["fecha"]);
        $tsPublica = strtotime($menu["publicado_desde"]);
        $tsCierre  = strtotime($menu["pedido_hasta"]);
        $desde     = $cuando($tsPublica) . " a las " . $hora($tsPublica);
    } else {
        $f = $hoy;
        while ((int)date("N", strtotime($f)) > 4 || strtotime($f . " " . CERRADO_HORA_CIERRE) <= $ahora) {
            $f = date("Y-m-d", strtotime("$f +1 day"));
        }
        $tsMenu    = strtotime($f);
        $tsPublica = strtotime(date("Y-m-d", strtotime("$f -1 day")) . " " . CERRADO_HORA_PUBLICA);
        $tsCierre  = strtotime($f . " " . CERRADO_HORA_CIERRE);
        $desde     = $cuando($tsPublica) . " en la noche";
    }

    // "Menú de mañana, jueves 3" / "Menú del lunes 7"
    $fMenu  = date("Y-m-d", $tsMenu);
    $diaNum = $dia($tsMenu) . " " . date("j", $tsMenu);
    $tituloBoleto = $fMenu === $hoy ? "Menú de hoy, $diaNum"
                  : ($fMenu === $manana ? "Menú de mañana, $diaNum" : "Menú del $diaNum");
    $lineaCierre  = "Tienes hasta <b>" . $cuando($tsCierre) . " a las " . $hora($tsCierre) . "</b>";

    if ($tsPublica <= $ahora) {
        return [
            "titulo"   => "Ya casi sale el menú",
            "letrero"  => "Cerrado",
            "letrero2" => "Ya casi",
            "texto"    => "Estamos por publicarlo. " . ($seActualiza
                ? "Esta página se actualiza sola en cuanto salga."
                : "Vuelve en un ratito para pedir."),
            "boleto"   => ["titulo" => $tituloBoleto, "lineas" => [$lineaCierre]],
        ];
    }

    $boleto = ["titulo" => $tituloBoleto, "lineas" => ["Pídelo desde <b>$desde</b>", $lineaCierre]];

    // ¿Hoy hubo menú? (en fin de semana no se dice "ya cerramos por hoy")
    $st = $c->prepare("SELECT MAX(pedido_hasta) FROM menu_dia WHERE fecha = :f AND pedido_hasta <= :a");
    $st->execute([":f" => $hoy, ":a" => $momento]);
    $cerroHoy = $st->fetchColumn();

    if (!$cerroHoy) {
        return [
            "titulo"   => "Volvemos " . $cuando($tsMenu),
            "letrero"  => "Cerrado",
            "letrero2" => "Nos vemos pronto",
            "texto"    => "Hoy no hay servicio, pero ya puedes ir pensando en tu próximo antojo.",
            "boleto"   => $boleto,
        ];
    }

    return [
        "titulo"   => "¡Ya cerramos por hoy!",
        "letrero"  => "Cerrado",
        "letrero2" => "Gracias por hoy",
        "texto"    => "Recibimos pedidos hasta las " . $hora(strtotime($cerroHoy)) . ", pero ya puedes ir pensando en el antojo "
                    . ($fMenu === $manana ? "de mañana" : "del " . $dia($tsMenu)) . ".",
        "boleto"   => $boleto,
    ];
}
