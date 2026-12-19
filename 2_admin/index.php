<?php
/*
 * index.php (admin)
 * -----------------
 * Única página del panel. Si no hay sesión muestra el login;
 * si hay sesión muestra la sección pedida en ?s= (platillos por defecto).
 * Los datos de cada sección se cargan después con fetch a controlador.php.
 */
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';
require_once __DIR__ . '/operaciones.php';
require_once __DIR__ . '/vistas.php';

iniciar_sesion();
cabeceras_admin();

if (!admin_logueado()) {
    echo vista_login();
    exit;
}

// Solo se aceptan estas tres secciones; cualquier otro valor -> platillos.
$secciones = ['platillos', 'categorias', 'pedidos'];
$seccion = in_array($_GET['s'] ?? '', $secciones, true) ? $_GET['s'] : 'platillos';

$categorias = $seccion === 'platillos' ? listar_categorias() : [];

echo vista_panel($seccion, $categorias, $_SESSION['admin_usuario']);
