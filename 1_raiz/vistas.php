<?php
/*
 * vistas.php (página pública)
 * ---------------------------
 * Genera el HTML de la página de clientes. Recibe los datos ya listos
 * (operaciones.php) y escapa TODO con e() antes de imprimirlo.
 */

// Fecha en español sin depender de extensiones: "jueves 17 de diciembre"
function fecha_hoy(): string
{
    $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
              'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return $dias[(int) date('w')] . ' ' . date('j') . ' de ' . $meses[(int) date('n') - 1];
}

// "18:00" -> "6:00 p.m."
function hora_12(string $hora24): string
{
    [$h, $m] = array_map('intval', explode(':', $hora24));
    $sufijo = $h < 12 ? 'a.m.' : 'p.m.';
    $h12 = $h % 12 === 0 ? 12 : $h % 12;
    return sprintf('%d:%02d %s', $h12, $m, $sufijo);
}

/*
 * Página completa.
 *   $menu: resultado de obtener_menu()
 *   $abierto: ¿está en horario?
 *   $aceptaPedidos: ¿se puede confirmar un pedido ahora?
 */
function vista_pagina(array $menu, bool $abierto, bool $aceptaPedidos): string
{
    $horario  = hora_12(HORA_APERTURA) . ' a ' . hora_12(HORA_CIERRE);
    $telefono = substr(TELEFONO_WHATSAPP, 2);                       // 4831142390
    $telVisible = substr($telefono, 0, 3) . ' ' . substr($telefono, 3, 3) . ' ' . substr($telefono, 6); // 483 114 2390
    $estadoClase = $abierto ? 'abierto' : 'cerrado';
    $estadoTexto = $abierto ? 'Abierto ahora' : 'Cerrado ahora';
    $acepta = $aceptaPedidos ? '1' : '0';

    // --- Barra de categorías ---
    $enlaces = '';
    if ($menu['hoy']) {
        // "Hoy" y no "Comida del día": así no se confunde con la categoría del mismo nombre.
        $enlaces .= '<a class="nav-link" href="#hoy"><i class="bi bi-star-fill"></i> Hoy</a>';
    }
    foreach ($menu['categorias'] as $c) {
        $enlaces .= '<a class="nav-link" href="#cat-' . (int) $c['id'] . '">' . e($c['nombre']) . '</a>';
    }

    // --- Comida del día: solo si el admin marcó al menos un platillo ---
    $seccionHoy = '';
    if ($menu['hoy']) {
        $tarjetas = '';
        foreach ($menu['hoy'] as $p) {
            $tarjetas .= vista_platillo($p, true);
        }
        $fecha = e(fecha_hoy());
        $seccionHoy = <<<HTML
<section id="hoy" class="seccion seccion-hoy" aria-labelledby="titulo-hoy">
  <div class="container">
    <p class="sobretitulo">Hoy, $fecha</p>
    <h2 id="titulo-hoy" class="titulo-seccion">Comida del día</h2>
    <div class="carrusel-hoy">$tarjetas</div>
  </div>
</section>
HTML;
    }

    // --- Menú completo por categorías ---
    $secciones = '';
    foreach ($menu['categorias'] as $c) {
        $items = '';
        foreach ($c['platillos'] as $p) {
            $items .= vista_platillo($p, false);
        }
        $idCat = (int) $c['id'];
        $nombreCat = e($c['nombre']);
        $secciones .= <<<HTML
<section id="cat-$idCat" class="seccion" aria-labelledby="titulo-cat-$idCat">
  <h2 id="titulo-cat-$idCat" class="titulo-seccion">$nombreCat</h2>
  <div class="lista-platillos">$items</div>
</section>
HTML;
    }
    if (!$secciones) {
        $secciones = '<p class="text-center py-5">Estamos actualizando el menú. Vuelve en un momento.</p>';
    }

    $avisoCerrado = $aceptaPedidos ? '' :
        '<div class="aviso-cerrado" role="status"><i class="bi bi-moon-stars"></i> Estamos cerrados. Recibimos pedidos de ' . e($horario) . '.</div>';

    return <<<HTML
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Comedor Nony's · Comida tradicional mexicana y huasteca</title>
  <meta name="description" content="Comida del día, antojitos y platillos de la Huasteca Potosina. Haz tu pedido en línea: a domicilio, para recoger o para comer aquí.">
  <meta name="theme-color" content="#ffffff">
  <meta property="og:title" content="Comedor Nony's">
  <meta property="og:description" content="Comida tradicional mexicana y de la Huasteca Potosina. Mira la comida del día y haz tu pedido.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,500;12..96,700;12..96,800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="estilos.css" rel="stylesheet">
</head>
<body data-acepta-pedidos="$acepta" data-bs-spy="scroll" data-bs-target="#barra-categorias" data-bs-root-margin="-120px 0px -60%">

<header class="hero">
  <!-- Manchas de color difuminadas detrás del título (solo decoración) -->
  <div class="hero-luces" aria-hidden="true"><span></span><span></span><span></span></div>
  <div class="container hero-contenido">
    <span class="estado $estadoClase"><span class="punto"></span>$estadoTexto</span>
    <h1 class="titulo-marca">Comedor <span class="degradado">Nony's</span></h1>
    <p class="lema">Cocina tradicional mexicana y de la Huasteca Potosina, hecha como en casa.</p>
    <div class="chips">
      <span class="chip"><i class="bi bi-geo-alt-fill"></i> Boulevard ISSSTE</span>
      <span class="chip"><i class="bi bi-clock-fill"></i> $horario</span>
    </div>
    <div class="acciones-hero">
      <a class="btn btn-oscuro" href="#menu"><i class="bi bi-journal-text"></i> Ver menú</a>
      <a class="btn btn-claro" href="tel:+52$telefono"><i class="bi bi-telephone-fill"></i> $telVisible</a>
    </div>
  </div>
</header>

<nav class="barra-categorias" id="barra-categorias" aria-label="Categorías del menú">
  <div class="container">
    <div class="nav nav-pills flex-nowrap">$enlaces</div>
  </div>
</nav>

<main>
  $seccionHoy
  <div class="container" id="menu">$secciones</div>
</main>

<footer class="pie">
  <div class="container py-5 text-center">
    <p class="pie-marca mb-1">Comedor <span class="degradado">Nony's</span></p>
    <p class="mb-0 small">Boulevard ISSSTE · $horario · <a href="tel:+52$telefono">$telVisible</a></p>
  </div>
</footer>

<!-- Barra fija inferior del carrito (oculta mientras está vacío) -->
<button type="button" class="barra-carrito d-none" id="barra-carrito" data-bs-toggle="offcanvas" data-bs-target="#hoja-pedido" aria-controls="hoja-pedido">
  <span><i class="bi bi-bag-fill"></i> <span id="barra-piezas">0</span> <span id="barra-piezas-texto">piezas</span></span>
  <span>Ver pedido <i class="bi bi-arrow-right"></i></span>
</button>

<!-- Hoja inferior: resumen + datos del pedido + confirmación -->
<div class="offcanvas offcanvas-bottom hoja" tabindex="-1" id="hoja-pedido" aria-labelledby="titulo-hoja">
  <div class="hoja-asa" aria-hidden="true"></div>
  <div class="offcanvas-header">
    <h2 class="offcanvas-title titulo-seccion fs-4" id="titulo-hoja">Tu pedido</h2>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
  </div>
  <div class="offcanvas-body">

    <div id="paso-pedido">
      $avisoCerrado
      <ul class="resumen list-unstyled" id="resumen"></ul>
      <p class="nota-total"><i class="bi bi-whatsapp"></i> Al confirmar verás el total de tu pedido en el mensaje de WhatsApp.</p>

      <form id="form-pedido" novalidate>
        <!-- Trampa para robots: oculto para personas. Si llega lleno, se rechaza. -->
        <div class="trampa" aria-hidden="true">
          <label for="sitio_web">No llenes este campo</label>
          <input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
        </div>

        <div class="mb-3">
          <label for="nombre" class="form-label">Nombre *</label>
          <input type="text" class="form-control" id="nombre" name="nombre" maxlength="80" autocomplete="name" required>
        </div>
        <div class="mb-3">
          <label for="telefono" class="form-label">Teléfono (10 dígitos) *</label>
          <input type="tel" class="form-control" id="telefono" name="telefono" inputmode="numeric"
                 pattern="[0-9]{10}" maxlength="10" autocomplete="tel-national" placeholder="4831234567" required>
        </div>

        <fieldset class="mb-3">
          <legend class="form-label fs-6">¿Cómo lo quieres? *</legend>
          <div class="opciones">
            <input type="radio" class="btn-check" name="tipo" id="tipo-domicilio" value="domicilio" required>
            <label class="btn btn-opcion" for="tipo-domicilio"><i class="bi bi-scooter"></i> A domicilio</label>
            <input type="radio" class="btn-check" name="tipo" id="tipo-recoger" value="recoger">
            <label class="btn btn-opcion" for="tipo-recoger"><i class="bi bi-bag"></i> Recoger</label>
            <input type="radio" class="btn-check" name="tipo" id="tipo-local" value="local">
            <label class="btn btn-opcion" for="tipo-local"><i class="bi bi-shop"></i> Comer aquí</label>
          </div>
        </fieldset>

        <div class="mb-3 d-none" id="grupo-direccion">
          <label for="direccion" class="form-label">Dirección de entrega *</label>
          <input type="text" class="form-control" id="direccion" name="direccion" maxlength="255"
                 autocomplete="street-address" placeholder="Calle, número, colonia y referencias">
        </div>

        <fieldset class="mb-3">
          <legend class="form-label fs-6">Forma de pago *</legend>
          <div class="opciones">
            <input type="radio" class="btn-check" name="forma_pago" id="pago-efectivo" value="efectivo" required>
            <label class="btn btn-opcion" for="pago-efectivo"><i class="bi bi-cash"></i> Efectivo</label>
            <input type="radio" class="btn-check" name="forma_pago" id="pago-tarjeta" value="tarjeta">
            <label class="btn btn-opcion" for="pago-tarjeta"><i class="bi bi-credit-card"></i> Tarjeta</label>
            <input type="radio" class="btn-check" name="forma_pago" id="pago-transferencia" value="transferencia">
            <label class="btn btn-opcion" for="pago-transferencia"><i class="bi bi-bank"></i> Transferencia</label>
          </div>
        </fieldset>

        <div class="mb-3">
          <label for="notas" class="form-label">Notas (opcional)</label>
          <textarea class="form-control" id="notas" name="notas" rows="2" maxlength="500"
                    placeholder="Ej. sin cebolla, salsa aparte, billete de \$500"></textarea>
        </div>

        <div class="alert alert-danger d-none" id="error-pedido" role="alert"></div>
        <button type="submit" class="btn btn-confirmar w-100" id="btn-confirmar">Confirmar pedido</button>
        <button type="button" class="btn btn-cancelar w-100 mt-2" id="btn-cancelar-pedido"><i class="bi bi-x-lg"></i> Cancelar pedido</button>
      </form>
    </div>

    <!-- Se muestra después de guardar el pedido -->
    <div id="paso-confirmado" class="d-none text-center py-3">
      <div class="icono-ok"><i class="bi bi-check-lg"></i></div>
      <h3 class="titulo-seccion">Pedido recibido</h3>
      <p class="numero-pedido">Número <strong id="conf-numero"></strong></p>
      <p class="text-secondary">Ya lo estamos viendo en la cocina. Avísanos por WhatsApp: ahí verás el detalle y el total de tu pedido.</p>
      <a href="#" class="btn btn-whatsapp w-100 mb-2" id="conf-whatsapp" target="_blank" rel="noopener">
        <i class="bi bi-whatsapp"></i> Avisar por WhatsApp
      </a>
      <button type="button" class="btn btn-outline-dark w-100" id="btn-otro-pedido">Hacer otro pedido</button>
    </div>

  </div>
</div>

<div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3" id="avisos"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="funciones.js"></script>
</body>
</html>
HTML;
}

/*
 * Un platillo. $destacado = true para las tarjetas grandes de "Comida del día".
 * data-id y data-nombre los usa el carrito de funciones.js.
 * El PRECIO NO se imprime en la página (ni visible ni en atributos ocultos):
 * el cliente lo ve solo en el mensaje de WhatsApp que arma el servidor al
 * guardar el pedido, con los precios de la base de datos.
 */
function vista_platillo(array $p, bool $destacado): string
{
    $id     = (int) $p['id'];
    $nombre = e($p['nombre']);
    $desc   = e($p['descripcion']);

    if ($p['tiene_imagen']) {
        $foto = '<img src="imagen.php?id=' . $id . '&amp;v=' . (int) $p['imagen_version'] . '" alt="' . $nombre
              . '" loading="lazy" width="800" height="600">';
    } else {
        $foto = '<div class="sin-foto" aria-hidden="true"><i class="bi bi-flower1"></i></div>';
    }

    $clase = $destacado ? 'platillo platillo-destacado' : 'platillo';
    $etiqueta = $destacado ? '<span class="etiqueta-hoy"><i class="bi bi-star-fill"></i> Comida del día</span>' : '';

    return <<<HTML
<article class="$clase" data-id="$id" data-nombre="$nombre">
  <div class="platillo-foto">$foto$etiqueta</div>
  <div class="platillo-info">
    <h3 class="platillo-nombre">$nombre</h3>
    <p class="platillo-desc">$desc</p>
    <div class="platillo-pie">
      <div class="control">
        <button type="button" class="btn-agregar" data-accion="agregar" aria-label="Agregar $nombre"><i class="bi bi-plus-lg"></i> Agregar</button>
        <div class="contador d-none" role="group" aria-label="Cantidad de $nombre">
          <button type="button" data-accion="menos" aria-label="Quitar uno"><i class="bi bi-dash-lg"></i></button>
          <span class="cantidad" aria-live="polite">0</span>
          <button type="button" data-accion="mas" aria-label="Agregar uno"><i class="bi bi-plus-lg"></i></button>
        </div>
      </div>
    </div>
  </div>
</article>
HTML;
}
