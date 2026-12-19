<?php
/*
 * imagen.php?id=X&v=Y
 * -------------------
 * Manda al navegador la foto de un platillo guardada en la base de datos.
 * Las fotos viven en la BD (MEDIUMBLOB) porque en Render los archivos
 * subidos se borran en cada despliegue.
 *
 * "v" no se usa aquí: solo sirve para que la URL cambie cuando cambia la
 * foto (imagen_version), y así el navegador no use la foto vieja de su caché.
 */
require_once __DIR__ . '/config/conexion.php';

// El id debe ser un entero positivo; cualquier otra cosa es 404.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    exit;
}

$cn = conectar();
$stmt = $cn->prepare('SELECT imagen, imagen_tipo FROM platillos WHERE id = ? AND imagen IS NOT NULL');
$stmt->bind_param('i', $id);
$stmt->execute();
$foto = $stmt->get_result()->fetch_assoc();

// Solo se mandan los 3 tipos permitidos (doble seguridad: ya se validó al subir).
$tiposPermitidos = ['image/jpeg', 'image/png', 'image/webp'];
if (!$foto || !in_array($foto['imagen_tipo'], $tiposPermitidos, true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $foto['imagen_tipo']);
header('Content-Length: ' . strlen($foto['imagen']));
header('X-Content-Type-Options: nosniff');
// El navegador la guarda 7 días: no vuelve a pedirla a la BD en cada visita.
header('Cache-Control: public, max-age=604800');
echo $foto['imagen'];
