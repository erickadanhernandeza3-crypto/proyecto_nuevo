<?php
/*
 * index.php (página pública)
 * --------------------------
 * Página que ven los clientes. El menú se pinta aquí en el servidor
 * (carga rápida en celular y se ve aunque falle JavaScript);
 * el carrito y el envío del pedido los maneja funciones.js.
 */
require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/seguridad.php';
require_once __DIR__ . '/operaciones.php';
require_once __DIR__ . '/vistas.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
// El menú cambia durante el día (comida del día): que no se quede en caché.
header('Cache-Control: no-cache');

echo vista_pagina(obtener_menu(), comedor_abierto(), acepta_pedidos());
