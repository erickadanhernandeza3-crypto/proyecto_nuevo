<?php
/*
 * controlador.php (página pública)
 * --------------------------------
 * Recibe las llamadas fetch de la página de clientes:
 *     controlador.php?idopc=guardar_pedido   (POST)
 * Siempre responde JSON. No usa sesión: el cliente no se registra.
 */
require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/seguridad.php';
require_once __DIR__ . '/operaciones.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function responder(array $datos, int $codigoHttp = 200): void
{
    http_response_code($codigoHttp);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$idopc = is_string($_GET['idopc'] ?? null) ? $_GET['idopc'] : '';

try {
    switch ($idopc) {
        case 'guardar_pedido':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
            }
            $r = guardar_pedido($_POST, obtener_ip());
            break;

        default:
            responder(['ok' => false, 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (Throwable $ex) {
    error_log('Público [' . $idopc . ']: ' . $ex->getMessage());
    responder(['ok' => false, 'mensaje' => 'No pudimos guardar tu pedido. Intenta de nuevo o llámanos.'], 500);
}

responder($r);
