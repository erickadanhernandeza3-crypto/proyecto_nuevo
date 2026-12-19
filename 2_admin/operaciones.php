<?php
/*
 * operaciones.php (admin)
 * -----------------------
 * Aquí está TODA la lógica: validar datos y hablar con la base de datos.
 * Cada función regresa un arreglo que controlador.php convierte a JSON:
 *     ['ok' => true,  'mensaje' => '...']   o   ['ok' => false, 'mensaje' => '...']
 * Reglas:
 *   - Todas las consultas que llevan datos usan consultas PREPARADAS (?)
 *   - Todo lo que llega del navegador se valida aquí, aunque el formulario
 *     ya lo haya validado (el navegador se puede saltar con facilidad).
 */

// =====================================================================
//  AYUDANTES DE VALIDACIÓN
// =====================================================================

// Respuestas cortas para no repetir el arreglo en todos lados.
function error_op(string $mensaje): array
{
    return ['ok' => false, 'mensaje' => $mensaje];
}

function exito(string $mensaje, array $extra = []): array
{
    return ['ok' => true, 'mensaje' => $mensaje] + $extra;
}

// texto() e id_valido() están en config/seguridad.php (también las usa la página pública).

// =====================================================================
//  LOGIN
// =====================================================================

function login($usuario, $password): array
{
    $usuario  = texto($usuario, 50);
    $password = is_string($password) ? $password : '';
    if (!$usuario || $password === '' || strlen($password) > 200) {
        return error_op('Escribe tu usuario y contraseña.');
    }

    $cn = conectar();
    $stmt = $cn->prepare('SELECT id, usuario, password_hash FROM admins WHERE usuario = ?');
    $stmt->bind_param('s', $usuario);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        // Pausa de 1 segundo: hace muy lento probar miles de contraseñas.
        sleep(1);
        // Mensaje genérico: no decimos si falló el usuario o la contraseña.
        return error_op('Usuario o contraseña incorrectos.');
    }

    // Nuevo ID de sesión al entrar: evita la "fijación de sesión"
    // (que alguien nos haga usar un ID de sesión que él ya conoce).
    session_regenerate_id(true);
    $_SESSION['admin_id']      = (int) $admin['id'];
    $_SESSION['admin_usuario'] = $admin['usuario'];
    $_SESSION['ultimo_acceso'] = time();
    $_SESSION['csrf']          = bin2hex(random_bytes(32)); // token nuevo tras entrar

    // Si PHP cambió su algoritmo recomendado, actualizamos el hash guardado.
    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        $nuevo = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $cn->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $nuevo, $admin['id']);
        $stmt->execute();
    }

    return exito('Bienvenido.');
}

// =====================================================================
//  REORDENAR (lo usan categorías y platillos)
// =====================================================================

/*
 * Recibe la lista de ids YA ORDENADA, mueve $id un lugar arriba o abajo
 * y vuelve a numerar "orden" de 1 en adelante para toda la lista.
 * Renumerar todo es más simple que intercambiar dos valores y además
 * corrige empates (dos registros con el mismo orden).
 * $tabla solo puede ser 'categorias' o 'platillos' (viene de nuestro código,
 * nunca del navegador), por eso se puede poner en el texto de la consulta.
 */
function mover_en_lista(string $tabla, array $ids, int $id, string $direccion): array
{
    $pos = array_search($id, $ids, true);
    if ($pos === false) {
        return error_op('Registro no encontrado.');
    }

    $destino = $direccion === 'arriba' ? $pos - 1 : $pos + 1;
    if ($destino < 0 || $destino >= count($ids)) {
        return exito('Ya está en el límite.'); // ya es el primero o el último
    }

    // Intercambia los dos elementos del arreglo
    [$ids[$pos], $ids[$destino]] = [$ids[$destino], $ids[$pos]];

    // Guarda el nuevo orden. La transacción hace que se guarde todo o nada.
    $cn = conectar();
    $cn->begin_transaction();
    $stmt = $cn->prepare("UPDATE $tabla SET orden = ? WHERE id = ?");
    foreach ($ids as $i => $idActual) {
        $orden = $i + 1;
        $stmt->bind_param('ii', $orden, $idActual);
        $stmt->execute();
    }
    $cn->commit();

    return exito('Orden actualizado.');
}

// =====================================================================
//  CATEGORÍAS
// =====================================================================

// Todas las categorías con cuántos platillos tiene cada una.
function listar_categorias(): array
{
    $sql = 'SELECT c.id, c.nombre, c.orden, c.activo, COUNT(p.id) AS total_platillos
            FROM categorias c
            LEFT JOIN platillos p ON p.categoria_id = c.id
            GROUP BY c.id, c.nombre, c.orden, c.activo
            ORDER BY c.orden, c.id';
    return conectar()->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// Crea (id vacío) o edita (id con valor) una categoría.
function guardar_categoria($id, $nombre): array
{
    $nombre = texto($nombre, 60);
    if (!$nombre) {
        return error_op('El nombre es obligatorio (máximo 60 caracteres).');
    }

    $cn = conectar();
    try {
        if ($id === '' || $id === null) {
            // Nueva: va al final de la lista
            $orden = (int) $cn->query('SELECT COALESCE(MAX(orden), 0) + 1 AS siguiente FROM categorias')
                              ->fetch_assoc()['siguiente'];
            $stmt = $cn->prepare('INSERT INTO categorias (nombre, orden, activo) VALUES (?, ?, 1)');
            $stmt->bind_param('si', $nombre, $orden);
            $stmt->execute();
            return exito('Categoría creada.');
        }

        $id = id_valido($id);
        if (!$id) {
            return error_op('Categoría no válida.');
        }
        $stmt = $cn->prepare('UPDATE categorias SET nombre = ? WHERE id = ?');
        $stmt->bind_param('si', $nombre, $id);
        $stmt->execute();
        return exito('Categoría actualizada.');
    } catch (mysqli_sql_exception $ex) {
        // 1062 = valor duplicado (la columna nombre es UNIQUE)
        if ($ex->getCode() === 1062) {
            return error_op('Ya existe una categoría con ese nombre.');
        }
        throw $ex; // otro error: lo atrapa controlador.php
    }
}

function eliminar_categoria($id): array
{
    $id = id_valido($id);
    if (!$id) {
        return error_op('Categoría no válida.');
    }

    $cn = conectar();
    // No se permite borrar si tiene platillos (además, la llave foránea RESTRICT lo impide).
    $stmt = $cn->prepare('SELECT COUNT(*) AS n FROM platillos WHERE categoria_id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $n = (int) $stmt->get_result()->fetch_assoc()['n'];
    if ($n > 0) {
        return error_op("No se puede eliminar: tiene $n platillo(s). Muévelos a otra categoría o elimínalos primero.");
    }

    $stmt = $cn->prepare('DELETE FROM categorias WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->affected_rows ? exito('Categoría eliminada.') : error_op('La categoría ya no existe.');
}

// Activa (1) o desactiva (0) una categoría.
function activar_categoria($id, $valor): array
{
    $id = id_valido($id);
    if (!$id) {
        return error_op('Categoría no válida.');
    }
    $valor = $valor === '1' ? 1 : 0;

    $stmt = conectar()->prepare('UPDATE categorias SET activo = ? WHERE id = ?');
    $stmt->bind_param('ii', $valor, $id);
    $stmt->execute();
    return exito($valor ? 'Categoría activada.' : 'Categoría desactivada.');
}

function mover_categoria($id, $direccion): array
{
    $id = id_valido($id);
    if (!$id || !in_array($direccion, ['arriba', 'abajo'], true)) {
        return error_op('Datos no válidos.');
    }
    $filas = conectar()->query('SELECT id FROM categorias ORDER BY orden, id')->fetch_all(MYSQLI_ASSOC);
    $ids = array_map('intval', array_column($filas, 'id'));
    return mover_en_lista('categorias', $ids, $id, $direccion);
}

// =====================================================================
//  PLATILLOS
// =====================================================================

// Todos los platillos para las tarjetas. NO se trae la columna imagen
// (pesada): solo si tiene foto o no.
function listar_platillos(): array
{
    $sql = 'SELECT p.id, p.categoria_id, c.nombre AS categoria, p.nombre, p.descripcion, p.precio,
                   p.activo, p.en_comida_del_dia, p.imagen_version,
                   (p.imagen IS NOT NULL) AS tiene_imagen
            FROM platillos p
            JOIN categorias c ON c.id = p.categoria_id
            ORDER BY c.orden, c.id, p.orden, p.id';
    return conectar()->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// Un platillo, para llenar el modal de "Editar".
function obtener_platillo($id): array
{
    $id = id_valido($id);
    if (!$id) {
        return error_op('Platillo no válido.');
    }
    $stmt = conectar()->prepare(
        'SELECT id, categoria_id, nombre, descripcion, precio, en_comida_del_dia, imagen_version,
                (imagen IS NOT NULL) AS tiene_imagen
         FROM platillos WHERE id = ?'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $p = $stmt->get_result()->fetch_assoc();
    return $p ? exito('', ['platillo' => $p]) : error_op('El platillo no existe.');
}

/*
 * Valida la foto subida y la deja lista para guardarse en la BD.
 * Regresa ['ok'=>true, 'datos'=>bytes, 'tipo'=>mime]  o un error.
 * Pasos:
 *   1. Que PHP la haya recibido bien y pese máximo 5 MB.
 *   2. Tipo REAL con finfo: lee los primeros bytes del archivo (la "firma"),
 *      no la extensión. Un virus.php renombrado a foto.jpg no pasa.
 *   3. GD la abre y la vuelve a crear desde cero (máximo 800 px de ancho).
 *      Al re-crearla se pierde cualquier cosa escondida en el archivo y
 *      también los datos EXIF (como la ubicación GPS del celular).
 */
function procesar_imagen(array $archivo): array
{
    if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE) {
        return error_op('La foto pesa más de 5 MB.');
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return error_op('No se pudo subir la foto. Intenta de nuevo.');
    }
    if ($archivo['size'] > 5 * 1024 * 1024) {
        return error_op('La foto pesa más de 5 MB.');
    }

    // Tipo real según el contenido del archivo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $tipo  = $finfo->file($archivo['tmp_name']);
    $permitidos = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($tipo, $permitidos, true)) {
        return error_op('Solo se permiten fotos JPG, PNG o WebP.');
    }

    // Dimensiones. Se limita a 40 megapíxeles: una foto enorme podría
    // acabarse la memoria del servidor al abrirla con GD.
    $info = @getimagesize($archivo['tmp_name']);
    if (!$info || $info[0] * $info[1] > 40000000) {
        return error_op('La foto está dañada o es demasiado grande.');
    }
    [$ancho, $alto] = $info;

    ini_set('memory_limit', '256M'); // GD necesita memoria para fotos de celular

    $origen = match ($tipo) {
        'image/jpeg' => @imagecreatefromjpeg($archivo['tmp_name']),
        'image/png'  => @imagecreatefrompng($archivo['tmp_name']),
        'image/webp' => @imagecreatefromwebp($archivo['tmp_name']),
    };
    if (!$origen) {
        return error_op('La foto está dañada y no se pudo abrir.');
    }

    // Nuevo tamaño: máximo 800 px de ancho, conservando la proporción.
    $nuevoAncho = min(800, $ancho);
    $nuevoAlto  = (int) round($alto * $nuevoAncho / $ancho);

    $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    if ($tipo !== 'image/jpeg') {
        // PNG y WebP pueden tener fondo transparente: hay que conservarlo.
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
    }
    imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

    // Guardamos la imagen nueva en una variable (no en disco) con ob_start.
    ob_start();
    match ($tipo) {
        'image/jpeg' => imagejpeg($destino, null, 82),  // calidad 82: buena y ligera
        'image/png'  => imagepng($destino, null, 6),    // compresión 6 de 9
        'image/webp' => imagewebp($destino, null, 82),
    };
    $bytes = ob_get_clean();

    imagedestroy($origen);
    imagedestroy($destino);

    return ['ok' => true, 'datos' => $bytes, 'tipo' => $tipo];
}

/*
 * Crea (id vacío) o edita un platillo. Llega como multipart/form-data
 * porque puede traer foto ($_FILES['imagen']).
 */
function guardar_platillo(array $post, array $files): array
{
    // --- Validar campos de texto ---
    $nombre = texto($post['nombre'] ?? null, 100);
    if (!$nombre) {
        return error_op('El nombre es obligatorio (máximo 100 caracteres).');
    }
    $descripcion = texto($post['descripcion'] ?? '', 500);
    if ($descripcion === null) {
        return error_op('La descripción es de máximo 500 caracteres.');
    }

    // Precio: número con máximo 2 decimales, mayor a 0 y que quepa en DECIMAL(8,2).
    $precio = is_string($post['precio'] ?? null) ? trim($post['precio']) : '';
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $precio) || (float) $precio <= 0) {
        return error_op('Escribe un precio válido, por ejemplo 95 o 95.50.');
    }

    $comidaDelDia = ($post['en_comida_del_dia'] ?? '') === '1' ? 1 : 0;

    // La categoría debe existir de verdad en la BD.
    $categoriaId = id_valido($post['categoria_id'] ?? null);
    $cn = conectar();
    if ($categoriaId) {
        $stmt = $cn->prepare('SELECT id FROM categorias WHERE id = ?');
        $stmt->bind_param('i', $categoriaId);
        $stmt->execute();
        $categoriaId = $stmt->get_result()->fetch_assoc() ? $categoriaId : null;
    }
    if (!$categoriaId) {
        return error_op('Elige una categoría válida.');
    }

    // --- Foto (opcional) ---
    $foto = null;
    if (isset($files['imagen']) && $files['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $foto = procesar_imagen($files['imagen']);
        if (!$foto['ok']) {
            return $foto; // trae el mensaje de error
        }
    }

    $idTexto = $post['id'] ?? '';

    // --- NUEVO platillo ---
    if ($idTexto === '') {
        // Va al final de su categoría
        $stmt = $cn->prepare('SELECT COALESCE(MAX(orden), 0) + 1 AS siguiente FROM platillos WHERE categoria_id = ?');
        $stmt->bind_param('i', $categoriaId);
        $stmt->execute();
        $orden = (int) $stmt->get_result()->fetch_assoc()['siguiente'];

        $imagen  = $foto['datos'] ?? null;
        $tipo    = $foto['tipo'] ?? null;
        $version = $foto ? 1 : 0;

        // La imagen se manda como 's' (texto): mysqli la trata como binario sin
        // problema, siempre que no pase de max_allowed_packet de MySQL.
        $stmt = $cn->prepare(
            'INSERT INTO platillos (categoria_id, nombre, descripcion, precio, imagen, imagen_tipo,
                                    imagen_version, activo, en_comida_del_dia, orden)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $stmt->bind_param('isssssiii', $categoriaId, $nombre, $descripcion, $precio,
                          $imagen, $tipo, $version, $comidaDelDia, $orden);
        $stmt->execute();
        return exito('Platillo agregado.');
    }

    // --- EDITAR platillo ---
    $id = id_valido($idTexto);
    if (!$id) {
        return error_op('Platillo no válido.');
    }
    $stmt = $cn->prepare('SELECT categoria_id, orden FROM platillos WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $actual = $stmt->get_result()->fetch_assoc();
    if (!$actual) {
        return error_op('El platillo ya no existe.');
    }

    // Si cambió de categoría, lo mandamos al final de la nueva.
    $orden = (int) $actual['orden'];
    if ((int) $actual['categoria_id'] !== $categoriaId) {
        $stmt = $cn->prepare('SELECT COALESCE(MAX(orden), 0) + 1 AS siguiente FROM platillos WHERE categoria_id = ?');
        $stmt->bind_param('i', $categoriaId);
        $stmt->execute();
        $orden = (int) $stmt->get_result()->fetch_assoc()['siguiente'];
    }

    $stmt = $cn->prepare(
        'UPDATE platillos SET categoria_id = ?, nombre = ?, descripcion = ?, precio = ?,
                              en_comida_del_dia = ?, orden = ?
         WHERE id = ?'
    );
    $stmt->bind_param('isssiii', $categoriaId, $nombre, $descripcion, $precio, $comidaDelDia, $orden, $id);
    $stmt->execute();

    // Solo si subieron foto nueva se reemplaza (si no, se conserva la anterior).
    if ($foto) {
        $stmt = $cn->prepare(
            'UPDATE platillos SET imagen = ?, imagen_tipo = ?, imagen_version = imagen_version + 1 WHERE id = ?'
        );
        $stmt->bind_param('ssi', $foto['datos'], $foto['tipo'], $id);
        $stmt->execute();
    }

    return exito('Platillo actualizado.');
}

/*
 * Borra un platillo. Los pedidos viejos NO se pierden: pedido_detalle tiene
 * ON DELETE SET NULL y guarda su propia copia del nombre y el precio.
 */
function eliminar_platillo($id): array
{
    $id = id_valido($id);
    if (!$id) {
        return error_op('Platillo no válido.');
    }
    $stmt = conectar()->prepare('DELETE FROM platillos WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->affected_rows ? exito('Platillo eliminado.') : error_op('El platillo ya no existe.');
}

/*
 * Cambia un interruptor del platillo: 'activo' o 'comida' (comida del día).
 * El nombre de una columna NO se puede poner como "?" en una consulta
 * preparada, por eso se traduce con match a una lista fija: si el navegador
 * manda cualquier otra cosa, se rechaza.
 */
function cambiar_estado_platillo($id, $campo, $valor): array
{
    $id = id_valido($id);
    $columna = match ($campo) {
        'activo' => 'activo',
        'comida' => 'en_comida_del_dia',
        default  => null,
    };
    if (!$id || !$columna) {
        return error_op('Datos no válidos.');
    }
    $valor = $valor === '1' ? 1 : 0;

    $stmt = conectar()->prepare("UPDATE platillos SET $columna = ? WHERE id = ?");
    $stmt->bind_param('ii', $valor, $id);
    $stmt->execute();

    $mensajes = [
        'activo' => $valor ? 'Platillo activado.' : 'Platillo desactivado (ya no se ve en el menú).',
        'comida' => $valor ? 'Agregado a la comida del día.' : 'Quitado de la comida del día.',
    ];
    return exito($mensajes[$campo]);
}

// Sube o baja un platillo dentro de SU categoría.
function mover_platillo($id, $direccion): array
{
    $id = id_valido($id);
    if (!$id || !in_array($direccion, ['arriba', 'abajo'], true)) {
        return error_op('Datos no válidos.');
    }
    $cn = conectar();
    $stmt = $cn->prepare(
        'SELECT id FROM platillos
         WHERE categoria_id = (SELECT categoria_id FROM platillos WHERE id = ?)
         ORDER BY orden, id'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    return mover_en_lista('platillos', $ids, $id, $direccion);
}

// =====================================================================
//  PEDIDOS
// =====================================================================

const ESTADOS_PEDIDO = ['nuevo', 'preparando', 'listo', 'entregado', 'cancelado'];

/*
 * A qué estados se puede pasar desde cada estado.
 * El flujo normal es nuevo -> preparando -> listo -> entregado,
 * y se puede cancelar en cualquier momento antes de entregarlo.
 * 'entregado' y 'cancelado' son finales: ya no cambian.
 */
const SIGUIENTES_ESTADOS = [
    'nuevo'      => ['preparando', 'cancelado'],
    'preparando' => ['listo', 'cancelado'],
    'listo'      => ['entregado', 'cancelado'],
    'entregado'  => [],
    'cancelado'  => [],
];

/*
 * Pedidos de HOY (según la hora de México), opcionalmente de un estado.
 * Se usa "fecha >= hoy 00:00 AND fecha < mañana 00:00" en lugar de
 * DATE(fecha) = CURDATE() porque así MySQL puede usar el índice de fecha.
 */
function listar_pedidos_hoy($estado): array
{
    $sql = 'SELECT id, nombre_cliente, telefono, tipo, total, estado, fecha
            FROM pedidos
            WHERE fecha >= CURDATE() AND fecha < CURDATE() + INTERVAL 1 DAY';

    if ($estado !== '' && in_array($estado, ESTADOS_PEDIDO, true)) {
        $stmt = conectar()->prepare($sql . ' AND estado = ? ORDER BY id DESC');
        $stmt->bind_param('s', $estado);
    } else {
        $stmt = conectar()->prepare($sql . ' ORDER BY id DESC');
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Cuántos pedidos de hoy siguen en estado "nuevo" (para el contador de la barra).
function contar_pedidos_nuevos(): int
{
    $sql = "SELECT COUNT(*) AS n FROM pedidos
            WHERE estado = 'nuevo' AND fecha >= CURDATE() AND fecha < CURDATE() + INTERVAL 1 DAY";
    return (int) conectar()->query($sql)->fetch_assoc()['n'];
}

// Un pedido con sus renglones, o null si no existe.
function obtener_pedido($id): ?array
{
    $id = id_valido($id);
    if (!$id) {
        return null;
    }
    $cn = conectar();
    $stmt = $cn->prepare('SELECT id, nombre_cliente, telefono, tipo, direccion, forma_pago, notas, total, estado, fecha
                          FROM pedidos WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $pedido = $stmt->get_result()->fetch_assoc();
    if (!$pedido) {
        return null;
    }

    $stmt = $cn->prepare('SELECT nombre_platillo, precio_unitario, cantidad
                          FROM pedido_detalle WHERE pedido_id = ? ORDER BY id');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $pedido['renglones'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pedido['siguientes'] = SIGUIENTES_ESTADOS[$pedido['estado']];
    return $pedido;
}

/*
 * Cambia el estado de un pedido respetando el flujo permitido.
 * El UPDATE lleva "AND estado = ?" con el estado que tenía al revisarlo:
 * si otra persona lo cambió justo en ese momento (otra computadora o celular),
 * no se pisa su cambio y se avisa.
 */
function cambiar_estado_pedido($id, $nuevo): array
{
    $pedido = obtener_pedido($id);
    if (!$pedido) {
        return error_op('El pedido no existe.');
    }
    if (!is_string($nuevo) || !in_array($nuevo, $pedido['siguientes'], true)) {
        return error_op('Ese cambio de estado no está permitido.');
    }

    $stmt = conectar()->prepare('UPDATE pedidos SET estado = ? WHERE id = ? AND estado = ?');
    $stmt->bind_param('sis', $nuevo, $pedido['id'], $pedido['estado']);
    $stmt->execute();
    if ($stmt->affected_rows === 0) {
        return error_op('Alguien más cambió este pedido. Revisa su estado actual.');
    }
    return exito('Pedido #' . (int) $pedido['id'] . ' marcado como ' . $nuevo . '.');
}
