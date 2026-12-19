<?php
/*
 * operaciones.php (página pública)
 * --------------------------------
 * Lógica de la página de clientes: leer el menú, saber si está abierto
 * y GUARDAR PEDIDOS. Regla principal del pedido:
 *   el navegador solo manda QUÉ platillos y CUÁNTOS. El precio y el total
 *   se calculan aquí con los precios de la base de datos. Nunca se confía
 *   en un precio que venga del navegador (se puede alterar con F12).
 */

// ---------------------------------------------------------------------
// Datos del negocio (cámbialos aquí si cambia el horario o el teléfono)
// ---------------------------------------------------------------------
define('HORA_APERTURA', '07:00');       // formato 24 h
define('HORA_CIERRE', '18:00');
define('TELEFONO_WHATSAPP', '524831142390');   // 52 + 10 dígitos, para wa.me
define('MAX_PEDIDOS_POR_HORA', 5);              // límite anti-spam por IP

// ¿Se aceptan pedidos con el comedor cerrado?
// En local SÍ (para poder probar de noche); en producción NO.
define('ACEPTAR_PEDIDOS_CERRADO', APP_ENV === 'local');

// Etiquetas legibles de los ENUM de la tabla pedidos
const TIPOS_PEDIDO = ['domicilio' => 'A domicilio', 'recoger' => 'Para recoger', 'local' => 'Comer en el local'];
const FORMAS_PAGO  = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'];

// ¿Está abierto ahora? Compara la hora actual (zona de México) como texto
// "HH:MM": funciona porque siempre tiene 2 dígitos ("07:00" < "18:00").
function comedor_abierto(): bool
{
    $ahora = date('H:i');
    return $ahora >= HORA_APERTURA && $ahora < HORA_CIERRE;
}

function acepta_pedidos(): bool
{
    return comedor_abierto() || ACEPTAR_PEDIDOS_CERRADO;
}

/*
 * Menú para la página: solo platillos activos de categorías activas.
 * Regresa:
 *   'categorias' => [ ['id'=>1, 'nombre'=>'Huasteco', 'platillos'=>[...]], ... ]
 *   'hoy'        => platillos marcados como "Comida del día"
 * Una sola consulta: se agrupan por categoría aquí en PHP.
 */
function obtener_menu(): array
{
    // Sin p.precio: la página pública no muestra precios (solo van en el WhatsApp).
    $sql = 'SELECT c.id AS categoria_id, c.nombre AS categoria,
                   p.id, p.nombre, p.descripcion, p.en_comida_del_dia,
                   p.imagen_version, (p.imagen IS NOT NULL) AS tiene_imagen
            FROM platillos p
            JOIN categorias c ON c.id = p.categoria_id
            WHERE p.activo = 1 AND c.activo = 1
            ORDER BY c.orden, c.id, p.orden, p.id';
    $filas = conectar()->query($sql)->fetch_all(MYSQLI_ASSOC);

    $categorias = [];
    $hoy = [];
    foreach ($filas as $p) {
        $idCat = (int) $p['categoria_id'];
        if (!isset($categorias[$idCat])) {
            $categorias[$idCat] = ['id' => $idCat, 'nombre' => $p['categoria'], 'platillos' => []];
        }
        $categorias[$idCat]['platillos'][] = $p;
        if ((int) $p['en_comida_del_dia'] === 1) {
            $hoy[] = $p;
        }
    }
    return ['categorias' => array_values($categorias), 'hoy' => $hoy];
}

/*
 * IP del cliente, para el límite anti-spam.
 * En local es REMOTE_ADDR. En Render hay un proxy delante: REMOTE_ADDR sería
 * la IP del proxy (¡la misma para todos!) y la IP real viene en la cabecera
 * X-Forwarded-For, que es una lista "cliente, proxy1, proxy2...".
 * Render pone la IP real del cliente AL PRINCIPIO, por eso se toma la primera.
 * Decisión consciente: un tramposo podría inventar esa primera IP y saltarse
 * el límite, pero tomar la última sería peor: si es la IP del proxy, TODOS los
 * clientes contarían como uno solo y tras 5 pedidos nadie más podría pedir.
 */
function obtener_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (APP_ENV === 'produccion' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $primera = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($primera, FILTER_VALIDATE_IP)) {
            $ip = $primera;
        }
    }
    return substr($ip, 0, 45);
}

function error_pedido(string $mensaje, array $extra = []): array
{
    return ['ok' => false, 'mensaje' => $mensaje] + $extra;
}

function dinero(float $cantidad): string
{
    return '$' . number_format($cantidad, 2);
}

/*
 * Valida y guarda un pedido. $post es $_POST:
 *   nombre, telefono, tipo, direccion, forma_pago, notas,
 *   carrito  -> texto JSON: [{"id":5,"cantidad":2}, ...]
 *   sitio_web -> "trampa" para robots: campo oculto que una persona nunca llena
 */
function guardar_pedido(array $post, string $ip): array
{
    // --- 0. Trampa anti-robots (honeypot) ---
    if (!empty($post['sitio_web'])) {
        return error_pedido('No se pudo enviar el pedido.');
    }

    if (!acepta_pedidos()) {
        return error_pedido('En este momento estamos cerrados. Recibimos pedidos de 7:00 a.m. a 6:00 p.m.');
    }

    // --- 1. Datos del cliente ---
    $nombre = texto($post['nombre'] ?? null, 80);
    if (!$nombre || mb_strlen($nombre) < 2) {
        return error_pedido('Escribe tu nombre.');
    }

    // Se quitan espacios, guiones y paréntesis: "483 114-2390" -> "4831142390"
    $telefono = preg_replace('/[\s\-().]/', '', (string) ($post['telefono'] ?? ''));
    if (!preg_match('/^\d{10}$/', $telefono)) {
        return error_pedido('El teléfono debe tener 10 dígitos (sin +52).');
    }

    $tipo = $post['tipo'] ?? '';
    if (!is_string($tipo) || !array_key_exists($tipo, TIPOS_PEDIDO)) {
        return error_pedido('Elige si es a domicilio, para recoger o para comer aquí.');
    }

    // La dirección solo se pide (y solo se guarda) si es a domicilio.
    $direccion = null;
    if ($tipo === 'domicilio') {
        $direccion = texto($post['direccion'] ?? null, 255);
        if (!$direccion || mb_strlen($direccion) < 5) {
            return error_pedido('Escribe la dirección de entrega.');
        }
    }

    $formaPago = $post['forma_pago'] ?? '';
    if (!is_string($formaPago) || !array_key_exists($formaPago, FORMAS_PAGO)) {
        return error_pedido('Elige la forma de pago.');
    }

    $notas = texto($post['notas'] ?? '', 500);
    if ($notas === null) {
        return error_pedido('Las notas son de máximo 500 caracteres.');
    }
    $notas = $notas === '' ? null : $notas;

    // --- 2. Carrito: solo ids y cantidades ---
    $carrito = json_decode((string) ($post['carrito'] ?? ''), true);
    if (!is_array($carrito) || count($carrito) === 0) {
        return error_pedido('Tu carrito está vacío.');
    }
    if (count($carrito) > 30) {
        return error_pedido('El pedido tiene demasiados platillos distintos.');
    }

    $cantidades = []; // [id_platillo => cantidad]
    foreach ($carrito as $item) {
        $id = is_array($item) ? id_valido($item['id'] ?? null) : null;
        $cantidad = is_array($item)
            ? filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]])
            : false;
        if (!$id || $cantidad === false) {
            return error_pedido('Cada platillo debe tener de 1 a 20 piezas.');
        }
        if (isset($cantidades[$id])) {
            return error_pedido('El carrito tiene un platillo repetido.');
        }
        $cantidades[$id] = $cantidad;
    }

    $cn = conectar();

    // --- 3. Límite anti-spam: máximo N pedidos por IP en la última hora ---
    $stmt = $cn->prepare('SELECT COUNT(*) AS n FROM pedidos WHERE ip = ? AND fecha > NOW() - INTERVAL 1 HOUR');
    $stmt->bind_param('s', $ip);
    $stmt->execute();
    if ((int) $stmt->get_result()->fetch_assoc()['n'] >= MAX_PEDIDOS_POR_HORA) {
        return error_pedido('Recibimos varios pedidos desde tu conexión. Espera un rato o llámanos.');
    }

    // --- 4. Precios REALES desde la base ---
    // Se arma "IN (?, ?, ?)" con un ? por cada id. Los ? los escribimos
    // nosotros; los valores van por bind_param, así que sigue siendo seguro.
    $ids = array_keys($cantidades);
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $cn->prepare(
        "SELECT p.id, p.nombre, p.precio
         FROM platillos p
         JOIN categorias c ON c.id = p.categoria_id
         WHERE p.activo = 1 AND c.activo = 1 AND p.id IN ($marcas)"
    );
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $platillos = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) {
        $platillos[(int) $fila['id']] = $fila;
    }

    // Si alguno no existe o se desactivó, se avisa cuál para quitarlo del carrito.
    $noDisponibles = array_values(array_diff($ids, array_keys($platillos)));
    if ($noDisponibles) {
        return error_pedido('Algún platillo de tu pedido ya no está disponible. Lo quitamos del carrito: revisa y vuelve a confirmar.',
                            ['no_disponibles' => $noDisponibles]);
    }

    // --- 5. Total en CENTAVOS (enteros) para no tener errores de redondeo ---
    $totalCentavos = 0;
    $renglones = [];
    foreach ($cantidades as $id => $cantidad) {
        $precioCentavos = (int) round((float) $platillos[$id]['precio'] * 100);
        $totalCentavos += $precioCentavos * $cantidad;
        $renglones[] = [
            'id'       => $id,
            'nombre'   => $platillos[$id]['nombre'],
            'precio'   => $platillos[$id]['precio'],
            'cantidad' => $cantidad,
            'subtotal' => $precioCentavos * $cantidad / 100,
        ];
    }
    $total = number_format($totalCentavos / 100, 2, '.', '');

    // --- 6. Guardar en una TRANSACCIÓN: el pedido y sus renglones se guardan
    // juntos; si algo falla a la mitad, no queda un pedido incompleto. ---
    $cn->begin_transaction();
    try {
        $stmt = $cn->prepare(
            'INSERT INTO pedidos (nombre_cliente, telefono, tipo, direccion, forma_pago, notas, total, estado, fecha, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'nuevo\', NOW(), ?)'
        );
        $stmt->bind_param('ssssssss', $nombre, $telefono, $tipo, $direccion, $formaPago, $notas, $total, $ip);
        $stmt->execute();
        $pedidoId = $cn->insert_id;

        // Se copia el nombre y el precio de HOY: si mañana cambia el menú,
        // este pedido sigue mostrando lo que realmente se cobró.
        $stmt = $cn->prepare(
            'INSERT INTO pedido_detalle (pedido_id, platillo_id, nombre_platillo, precio_unitario, cantidad)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($renglones as $r) {
            $stmt->bind_param('iissi', $pedidoId, $r['id'], $r['nombre'], $r['precio'], $r['cantidad']);
            $stmt->execute();
        }
        $cn->commit();
    } catch (Throwable $ex) {
        $cn->rollback();
        throw $ex; // controlador.php lo registra en el log y responde un error genérico
    }

    return [
        'ok'       => true,
        'mensaje'  => 'Pedido recibido.',
        'numero'   => $pedidoId,
        // El total y los precios van SOLO dentro del mensaje de WhatsApp.
        'whatsapp' => enlace_whatsapp($pedidoId, $renglones, $totalCentavos / 100, $nombre, $tipo, $direccion, $formaPago, $notas),
    ];
}

/*
 * Arma el enlace wa.me con el resumen del pedido ya escrito.
 * Se arma en el servidor con los datos YA GUARDADOS, así el mensaje
 * coincide exactamente con lo que quedó en la base.
 * rawurlencode convierte espacios, saltos de línea y acentos para la URL.
 */
function enlace_whatsapp(int $numero, array $renglones, float $total, string $nombre,
                         string $tipo, ?string $direccion, string $formaPago, ?string $notas): string
{
    $lineas = ["Hola, hice el pedido #$numero en Comedor Nony's:", ''];
    foreach ($renglones as $r) {
        $lineas[] = $r['cantidad'] . ' x ' . $r['nombre'] . ' — ' . dinero($r['subtotal']);
    }
    $lineas[] = '';
    $lineas[] = 'Total: ' . dinero($total);
    $lineas[] = 'Nombre: ' . $nombre;
    $lineas[] = 'Entrega: ' . TIPOS_PEDIDO[$tipo] . ($direccion ? ' — ' . $direccion : '');
    $lineas[] = 'Pago: ' . FORMAS_PAGO[$formaPago];
    if ($notas) {
        $lineas[] = 'Notas: ' . $notas;
    }
    return 'https://wa.me/' . TELEFONO_WHATSAPP . '?text=' . rawurlencode(implode("\n", $lineas));
}
