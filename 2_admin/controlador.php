<?php
/*
 * controlador.php (admin)
 * -----------------------
 * Punto de entrada de TODAS las llamadas fetch del panel:
 *     controlador.php?idopc=nombre_de_la_operacion
 * Siempre responde JSON. El orden de los filtros es importante:
 *   1. Sesión: si no hay admin logueado, se corta aquí (excepto 'login').
 *   2. Método y CSRF: toda operación que CAMBIA datos debe ser POST
 *      y traer el token CSRF correcto.
 *   3. switch: llama a la función de operaciones.php que corresponde.
 */
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';
require_once __DIR__ . '/operaciones.php';
require_once __DIR__ . '/vistas.php';

iniciar_sesion();
cabeceras_admin();
header('Content-Type: application/json; charset=utf-8');

// Manda la respuesta en JSON y termina.
function responder(array $datos, int $codigoHttp = 200): void
{
    http_response_code($codigoHttp);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

$idopc = is_string($_GET['idopc'] ?? null) ? $_GET['idopc'] : '';

// --- 1. Sesión ---
if ($idopc !== 'login' && !admin_logueado()) {
    // 401: funciones.js lo detecta y manda al login
    responder(['ok' => false, 'mensaje' => 'Tu sesión terminó. Vuelve a entrar.'], 401);
}

// --- 2. Método y CSRF ---
// Estas operaciones solo LEEN datos, se permiten por GET.
$soloLectura = ['listar_platillos', 'obtener_platillo', 'listar_categorias',
                'listar_pedidos', 'detalle_pedido', 'contar_nuevos'];
if (!in_array($idopc, $soloLectura, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
    }
    // Si el archivo subido pasa de post_max_size, PHP deja $_POST vacío
    // (y el token CSRF se pierde). Lo detectamos para dar un mensaje claro.
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        responder(['ok' => false, 'mensaje' => 'El archivo es demasiado grande.'], 413);
    }
    if (!verificar_csrf($_POST['csrf'] ?? null)) {
        responder(['ok' => false, 'mensaje' => 'La página caducó. Recárgala e intenta de nuevo.'], 403);
    }
}

// --- 3. Operación ---
try {
    switch ($idopc) {
        // ---------- Sesión ----------
        case 'login':
            $r = login($_POST['usuario'] ?? '', $_POST['password'] ?? '');
            break;

        case 'logout':
            cerrar_sesion();
            $r = ['ok' => true, 'mensaje' => 'Sesión cerrada.'];
            break;

        // ---------- Categorías ----------
        case 'listar_categorias':
            $r = ['ok' => true, 'html' => vista_filas_categorias(listar_categorias())];
            break;

        case 'guardar_categoria':
            $r = guardar_categoria($_POST['id'] ?? '', $_POST['nombre'] ?? '');
            break;

        case 'eliminar_categoria':
            $r = eliminar_categoria($_POST['id'] ?? '');
            break;

        case 'activar_categoria':
            $r = activar_categoria($_POST['id'] ?? '', $_POST['valor'] ?? '');
            break;

        case 'mover_categoria':
            $r = mover_categoria($_POST['id'] ?? '', $_POST['direccion'] ?? '');
            break;

        // ---------- Platillos ----------
        case 'listar_platillos':
            $r = ['ok' => true, 'html' => vista_tarjetas_platillos(listar_platillos())];
            break;

        case 'obtener_platillo':
            $r = obtener_platillo($_GET['id'] ?? '');
            break;

        case 'guardar_platillo':
            $r = guardar_platillo($_POST, $_FILES);
            break;

        case 'eliminar_platillo':
            $r = eliminar_platillo($_POST['id'] ?? '');
            break;

        case 'estado_platillo':
            $r = cambiar_estado_platillo($_POST['id'] ?? '', $_POST['campo'] ?? '', $_POST['valor'] ?? '');
            break;

        case 'mover_platillo':
            $r = mover_platillo($_POST['id'] ?? '', $_POST['direccion'] ?? '');
            break;

        // ---------- Pedidos ----------
        case 'listar_pedidos':
            // Se usa cada 15 segundos (polling). También regresa el contador
            // de nuevos y los ids, para resaltar los que acaban de llegar.
            $pedidos = listar_pedidos_hoy(is_string($_GET['estado'] ?? null) ? $_GET['estado'] : '');
            $r = [
                'ok'     => true,
                'html'   => vista_filas_pedidos($pedidos),
                'ids'    => array_map('intval', array_column($pedidos, 'id')),
                'nuevos' => contar_pedidos_nuevos(),
                'hora'   => date('g:i:s a'),
            ];
            break;

        case 'contar_nuevos':
            $r = ['ok' => true, 'nuevos' => contar_pedidos_nuevos()];
            break;

        case 'detalle_pedido':
            $pedido = obtener_pedido($_GET['id'] ?? '');
            $r = $pedido
                ? ['ok' => true, 'html' => vista_detalle_pedido($pedido)]
                : ['ok' => false, 'mensaje' => 'El pedido no existe.'];
            break;

        case 'estado_pedido':
            $r = cambiar_estado_pedido($_POST['id'] ?? '', $_POST['estado'] ?? '');
            break;

        default:
            responder(['ok' => false, 'mensaje' => 'Operación no válida.'], 400);
    }
} catch (Throwable $ex) {
    // Cualquier error inesperado: el detalle va al log del servidor,
    // al navegador solo un mensaje genérico (nunca el error de MySQL).
    error_log('Admin [' . $idopc . ']: ' . $ex->getMessage());
    responder(['ok' => false, 'mensaje' => 'Ocurrió un error. Intenta de nuevo.'], 500);
}

responder($r);
