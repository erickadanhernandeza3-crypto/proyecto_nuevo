<?php
/*
 * prueba_conexion.php  —  SOLO PARA LA FASE 1
 * Comprueba que la conexión, las tablas y el admin de prueba funcionan.
 * BÓRRALO antes de desplegar (además, en producción no hace nada).
 */
require_once __DIR__ . '/config/conexion.php';

if (APP_ENV === 'produccion') {
    http_response_code(404);
    exit;
}

$cn = conectar();
header('Content-Type: text/html; charset=utf-8');

echo '<h2>Conexión correcta a "' . htmlspecialchars(DB_NAME) . '" en ' . htmlspecialchars(DB_HOST) . '</h2>';

// Cuántos registros tiene cada tabla. Los nombres de tabla vienen de este
// arreglo fijo (no del usuario), por eso se pueden poner en la consulta.
$tablas = ['admins', 'categorias', 'platillos', 'pedidos', 'pedido_detalle'];
echo '<ul>';
foreach ($tablas as $t) {
    $total = $cn->query("SELECT COUNT(*) AS n FROM $t")->fetch_assoc()['n'];
    echo '<li>' . $t . ': ' . (int) $total . ' registros</li>';
}
echo '</ul>';

// Hora de PHP vs hora de MySQL: deben coincidir.
$horaMysql = $cn->query('SELECT NOW() AS h')->fetch_assoc()['h'];
echo '<p>Hora PHP: ' . date('Y-m-d H:i:s') . ' | Hora MySQL: ' . htmlspecialchars($horaMysql) . '</p>';

// Verifica la contraseña del admin de prueba con una consulta PREPARADA.
$usuario = 'admin';
$stmt = $cn->prepare('SELECT password_hash FROM admins WHERE usuario = ?');
$stmt->bind_param('s', $usuario);
$stmt->execute();
$fila = $stmt->get_result()->fetch_assoc();
$ok = $fila && password_verify('Nonys2026!', $fila['password_hash']);
echo '<p>password_verify del admin de prueba: <strong>' . ($ok ? 'OK' : 'FALLÓ') . '</strong></p>';

// Platillos de la comida del día
$res = $cn->query('SELECT nombre, precio FROM platillos WHERE en_comida_del_dia = 1 AND activo = 1 ORDER BY categoria_id, orden');
echo '<h3>Comida del día</h3><ul>';
while ($p = $res->fetch_assoc()) {
    echo '<li>' . htmlspecialchars($p['nombre']) . ' — $' . number_format((float) $p['precio'], 2) . '</li>';
}
echo '</ul>';
