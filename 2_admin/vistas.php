<?php
/*
 * vistas.php (admin)
 * ------------------
 * Funciones que REGRESAN HTML como texto. No consultan la base de datos:
 * reciben los datos ya listos (de operaciones.php) y los pintan.
 * Regla de oro: todo dato que se imprime pasa por e() (htmlspecialchars).
 */

// Cabecera común de todas las páginas del panel.
function vista_inicio_html(string $titulo): string
{
    // El token CSRF va en un <meta>: funciones.js lo lee y lo manda en cada POST.
    $csrf = e(token_csrf());
    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf" content="$csrf">
  <meta name="robots" content="noindex, nofollow">
  <title>{$titulo} · Panel Nony's</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="estilos.css" rel="stylesheet">
</head>
<body>
HTML;
}

// Cierre común: Bootstrap JS, nuestro funciones.js y el contenedor de avisos.
function vista_fin_html(): string
{
    return <<<HTML
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="avisos"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="funciones.js"></script>
</body>
</html>
HTML;
}

// =====================================================================
//  LOGIN
// =====================================================================

function vista_login(): string
{
    $html = vista_inicio_html('Entrar');
    $html .= <<<HTML
<main class="login-fondo d-flex align-items-center justify-content-center min-vh-100 p-3">
  <div class="card shadow-sm login-tarjeta">
    <div class="card-body p-4">
      <div class="text-center mb-4">
        <div class="marca fs-3">Nony's</div>
        <p class="text-muted mb-0">Panel de administración</p>
      </div>
      <form id="form-login" novalidate>
        <div class="mb-3">
          <label for="usuario" class="form-label">Usuario</label>
          <input type="text" class="form-control" id="usuario" name="usuario"
                 maxlength="50" autocomplete="username" required autofocus>
        </div>
        <div class="mb-3">
          <label for="password" class="form-label">Contraseña</label>
          <input type="password" class="form-control" id="password" name="password"
                 maxlength="200" autocomplete="current-password" required>
        </div>
        <div class="alert alert-danger d-none py-2" id="login-error" role="alert"></div>
        <button type="submit" class="btn btn-nonys w-100" id="btn-entrar">Entrar</button>
      </form>
    </div>
  </div>
</main>
HTML;
    return $html . vista_fin_html();
}

// =====================================================================
//  PANEL (marco general + sección elegida)
// =====================================================================

/*
 * $seccion: 'platillos', 'categorias' o 'pedidos' (ya validada en index.php)
 * $categorias: para el filtro y el <select> del modal de platillos.
 */
function vista_panel(string $seccion, array $categorias, string $usuario): string
{
    $titulos = ['platillos' => 'Platillos', 'categorias' => 'Categorías', 'pedidos' => 'Pedidos'];
    $html = vista_inicio_html($titulos[$seccion]);

    // Clase "active" en el enlace de la sección actual
    $activo = fn(string $s) => $s === $seccion ? 'active" aria-current="page' : '';
    $usuario = e($usuario);

    $html .= <<<HTML
<nav class="navbar navbar-expand-md bg-white border-bottom sticky-top">
  <div class="container-xl">
    <a class="navbar-brand marca" href="index.php">Nony's</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu"
            aria-controls="menu" aria-expanded="false" aria-label="Abrir menú">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="menu">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link {$activo('platillos')}" href="index.php?s=platillos"><i class="bi bi-egg-fried"></i> Platillos</a></li>
        <li class="nav-item"><a class="nav-link {$activo('categorias')}" href="index.php?s=categorias"><i class="bi bi-tags"></i> Categorías</a></li>
        <li class="nav-item"><a class="nav-link {$activo('pedidos')}" href="index.php?s=pedidos"><i class="bi bi-receipt"></i> Pedidos
          <span class="badge rounded-pill text-bg-danger d-none" id="contador-nuevos" title="Pedidos nuevos de hoy">0</span></a></li>
      </ul>
      <div class="d-flex align-items-center gap-3">
        <a class="small" href="../" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Ver página</a>
        <span class="text-muted small"><i class="bi bi-person-circle"></i> $usuario</span>
        <button class="btn btn-outline-secondary btn-sm" id="btn-salir"><i class="bi bi-box-arrow-right"></i> Salir</button>
      </div>
    </div>
  </div>
</nav>
<main class="container-xl py-4">
HTML;

    $html .= match ($seccion) {
        'platillos'  => vista_seccion_platillos($categorias),
        'categorias' => vista_seccion_categorias(),
        'pedidos'    => vista_seccion_pedidos(),
    };

    return $html . '</main>' . vista_fin_html();
}

// <option> de cada categoría. $conTodas agrega "Todas las categorías" al inicio.
function vista_opciones_categorias(array $categorias, bool $conTodas): string
{
    $html = $conTodas ? '<option value="">Todas las categorías</option>' : '<option value="">Elige una categoría…</option>';
    foreach ($categorias as $c) {
        $extra = $c['activo'] ? '' : ' (inactiva)';
        $html .= '<option value="' . (int) $c['id'] . '">' . e($c['nombre'] . $extra) . '</option>';
    }
    return $html;
}

// =====================================================================
//  SECCIÓN PLATILLOS
// =====================================================================

function vista_seccion_platillos(array $categorias): string
{
    $filtro = vista_opciones_categorias($categorias, true);
    $selectModal = vista_opciones_categorias($categorias, false);

    return <<<HTML
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Platillos</h1>
    <p class="text-muted small mb-0">Administra el menú y la comida del día.</p>
  </div>
  <button class="btn btn-nonys" id="btn-agregar-platillo"><i class="bi bi-plus-lg"></i> Agregar platillo</button>
</div>

<div class="row g-2 mb-4">
  <div class="col-md-8">
    <div class="input-group">
      <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
      <input type="search" class="form-control" id="buscador" placeholder="Buscar platillo por nombre…" aria-label="Buscar platillo">
    </div>
  </div>
  <div class="col-md-4">
    <select class="form-select" id="filtro-categoria" aria-label="Filtrar por categoría">$filtro</select>
  </div>
</div>

<div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4" id="lista-platillos">
  <div class="col-12 text-center text-muted py-5"><div class="spinner-border"></div></div>
</div>
<p class="text-muted text-center d-none py-4" id="sin-resultados">Ningún platillo coincide con la búsqueda.</p>

<!-- Modal Agregar / Editar platillo -->
<div class="modal fade" id="modal-platillo" tabindex="-1" aria-labelledby="titulo-modal-platillo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="form-platillo" novalidate>
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="titulo-modal-platillo">Agregar platillo</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="platillo-id">
        <div class="row g-3">
          <div class="col-md-7">
            <div class="mb-3">
              <label for="platillo-nombre" class="form-label">Nombre *</label>
              <input type="text" class="form-control" name="nombre" id="platillo-nombre" maxlength="100" required>
            </div>
            <div class="mb-3">
              <label for="platillo-descripcion" class="form-label">Descripción</label>
              <textarea class="form-control" name="descripcion" id="platillo-descripcion" rows="3" maxlength="500"></textarea>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-5">
                <label for="platillo-precio" class="form-label">Precio *</label>
                <div class="input-group">
                  <span class="input-group-text">$</span>
                  <input type="number" class="form-control" name="precio" id="platillo-precio" min="0.01" max="999999.99" step="0.01" required>
                </div>
              </div>
              <div class="col-7">
                <label for="platillo-categoria" class="form-label">Categoría *</label>
                <select class="form-select" name="categoria_id" id="platillo-categoria" required>$selectModal</select>
              </div>
            </div>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" name="en_comida_del_dia" value="1" id="platillo-comida">
              <label class="form-check-label" for="platillo-comida">Comida del día</label>
            </div>
          </div>
          <div class="col-md-5">
            <label for="platillo-imagen" class="form-label">Foto</label>
            <div class="vista-previa mb-2" id="vista-previa">
              <img src="" alt="Vista previa de la foto" id="vista-previa-img" class="d-none">
              <span class="text-muted small" id="vista-previa-texto"><i class="bi bi-image fs-1 d-block"></i>Sin foto</span>
            </div>
            <input type="file" class="form-control" name="imagen" id="platillo-imagen" accept="image/jpeg,image/png,image/webp">
            <div class="form-text">JPG, PNG o WebP. Máximo 5 MB. Se ajusta a 800 px de ancho.</div>
          </div>
        </div>
        <div class="alert alert-danger d-none py-2 mt-3 mb-0" id="platillo-error" role="alert"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-nonys" id="btn-guardar-platillo">Guardar</button>
      </div>
    </form>
  </div>
</div>
HTML;
}

/*
 * Tarjetas de platillos (se regresa por fetch con idopc=listar_platillos).
 * Los atributos data-* sirven para el filtro en vivo de funciones.js
 * y para saber qué platillo se tocó en cada botón.
 */
function vista_tarjetas_platillos(array $platillos): string
{
    if (!$platillos) {
        return '<div class="col-12"><p class="text-muted text-center py-5">Todavía no hay platillos. Usa “Agregar platillo”.</p></div>';
    }

    $html = '';
    foreach ($platillos as $p) {
        $id     = (int) $p['id'];
        $nombre = e($p['nombre']);
        $desc   = e($p['descripcion']);
        $cat    = e($p['categoria']);
        $catId  = (int) $p['categoria_id'];
        $precio = number_format((float) $p['precio'], 2);
        $activo = (int) $p['activo'];
        $comida = (int) $p['en_comida_del_dia'];

        // Foto o un recuadro vacío si no tiene
        if ($p['tiene_imagen']) {
            $foto = '<img src="../imagen.php?id=' . $id . '&amp;v=' . (int) $p['imagen_version']
                  . '" class="card-img-top foto-platillo" alt="' . $nombre . '" loading="lazy">';
        } else {
            $foto = '<div class="card-img-top foto-platillo sin-foto"><i class="bi bi-image"></i></div>';
        }

        $claseInactivo = $activo ? '' : ' inactivo';
        $chkComida     = $comida ? 'checked' : '';
        $btnActivo     = $activo
            ? '<button class="btn btn-sm btn-success" data-accion="activo" data-valor="0" title="Clic para desactivar"><i class="bi bi-eye"></i> Activo</button>'
            : '<button class="btn btn-sm btn-outline-secondary" data-accion="activo" data-valor="1" title="Clic para activar"><i class="bi bi-eye-slash"></i> Inactivo</button>';
        $etiquetaComida = $comida ? '<span class="badge etiqueta-comida position-absolute top-0 start-0 m-2"><i class="bi bi-star-fill"></i> Comida del día</span>' : '';

        $html .= <<<HTML
<div class="col col-platillo" data-id="$id" data-nombre="$nombre" data-categoria="$catId">
  <div class="card h-100 shadow-sm tarjeta-platillo$claseInactivo">
    <div class="position-relative">$foto$etiquetaComida</div>
    <div class="card-body d-flex flex-column">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <h2 class="h6 card-title mb-1">$nombre</h2>
        <span class="precio">\$$precio</span>
      </div>
      <span class="badge text-bg-light align-self-start mb-2">$cat</span>
      <p class="card-text small text-muted flex-grow-1">$desc</p>
      <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" role="switch" id="comida-$id" data-accion="comida" $chkComida>
        <label class="form-check-label small" for="comida-$id">Comida del día</label>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <button class="btn btn-sm btn-outline-primary" data-accion="editar"><i class="bi bi-pencil"></i> Editar</button>
        <button class="btn btn-sm btn-outline-danger" data-accion="eliminar"><i class="bi bi-trash"></i> Eliminar</button>
        $btnActivo
        <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Ordenar">
          <button class="btn btn-outline-secondary" data-accion="arriba" title="Subir"><i class="bi bi-arrow-up"></i></button>
          <button class="btn btn-outline-secondary" data-accion="abajo" title="Bajar"><i class="bi bi-arrow-down"></i></button>
        </div>
      </div>
    </div>
  </div>
</div>
HTML;
    }
    return $html;
}

// =====================================================================
//  SECCIÓN CATEGORÍAS
// =====================================================================

function vista_seccion_categorias(): string
{
    return <<<HTML
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Categorías</h1>
    <p class="text-muted small mb-0">El orden de esta lista es el orden del menú público.</p>
  </div>
  <button class="btn btn-nonys" id="btn-agregar-categoria"><i class="bi bi-plus-lg"></i> Agregar categoría</button>
</div>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead class="table-light">
        <tr><th>Orden</th><th>Nombre</th><th class="text-center">Platillos</th><th>Activa</th><th class="text-end">Acciones</th></tr>
      </thead>
      <tbody id="lista-categorias">
        <tr><td colspan="5" class="text-center py-4"><div class="spinner-border"></div></td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Agregar / Editar categoría -->
<div class="modal fade" id="modal-categoria" tabindex="-1" aria-labelledby="titulo-modal-categoria" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="form-categoria" novalidate>
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="titulo-modal-categoria">Agregar categoría</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="categoria-id">
        <label for="categoria-nombre" class="form-label">Nombre *</label>
        <input type="text" class="form-control" name="nombre" id="categoria-nombre" maxlength="60" required>
        <div class="alert alert-danger d-none py-2 mt-3 mb-0" id="categoria-error" role="alert"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-nonys">Guardar</button>
      </div>
    </form>
  </div>
</div>
HTML;
}

// Filas de la tabla de categorías (se regresa por fetch con idopc=listar_categorias).
function vista_filas_categorias(array $categorias): string
{
    if (!$categorias) {
        return '<tr><td colspan="5" class="text-center text-muted py-4">No hay categorías.</td></tr>';
    }

    $html = '';
    foreach ($categorias as $c) {
        $id     = (int) $c['id'];
        $nombre = e($c['nombre']);
        $total  = (int) $c['total_platillos'];
        $chk    = $c['activo'] ? 'checked' : '';
        // Si tiene platillos, el botón eliminar sale deshabilitado (el servidor también lo impide).
        $deshab = $total > 0 ? 'disabled title="Tiene platillos: no se puede eliminar"' : 'title="Eliminar"';

        $html .= <<<HTML
<tr data-id="$id" data-nombre="$nombre">
  <td>
    <div class="btn-group btn-group-sm" role="group" aria-label="Ordenar">
      <button class="btn btn-outline-secondary" data-accion="arriba" title="Subir"><i class="bi bi-arrow-up"></i></button>
      <button class="btn btn-outline-secondary" data-accion="abajo" title="Bajar"><i class="bi bi-arrow-down"></i></button>
    </div>
  </td>
  <td class="fw-semibold">$nombre</td>
  <td class="text-center"><span class="badge text-bg-light">$total</span></td>
  <td>
    <div class="form-check form-switch mb-0">
      <input class="form-check-input" type="checkbox" role="switch" data-accion="activar" aria-label="Activar $nombre" $chk>
    </div>
  </td>
  <td class="text-end text-nowrap">
    <button class="btn btn-sm btn-outline-primary" data-accion="editar"><i class="bi bi-pencil"></i> Editar</button>
    <button class="btn btn-sm btn-outline-danger" data-accion="eliminar" $deshab><i class="bi bi-trash"></i></button>
  </td>
</tr>
HTML;
    }
    return $html;
}

// =====================================================================
//  SECCIÓN PEDIDOS
// =====================================================================

// Textos y colores de cada estado, tipo y forma de pago
const ETIQUETAS_ESTADO = [
    'nuevo'      => ['Nuevo', 'text-bg-danger'],
    'preparando' => ['Preparando', 'text-bg-warning'],
    'listo'      => ['Listo', 'text-bg-info'],
    'entregado'  => ['Entregado', 'text-bg-success'],
    'cancelado'  => ['Cancelado', 'text-bg-secondary'],
];
const ETIQUETAS_TIPO = ['domicilio' => 'A domicilio', 'recoger' => 'Para recoger', 'local' => 'En el local'];
const ETIQUETAS_PAGO = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'];

// Texto de los botones para pasar a cada estado
const BOTONES_ESTADO = [
    'preparando' => ['Empezar a preparar', 'btn-warning', 'bi-fire'],
    'listo'      => ['Marcar como listo', 'btn-info', 'bi-bell'],
    'entregado'  => ['Marcar como entregado', 'btn-success', 'bi-check2-circle'],
    'cancelado'  => ['Cancelar pedido', 'btn-outline-danger', 'bi-x-circle'],
];

function vista_badge_estado(string $estado): string
{
    [$texto, $clase] = ETIQUETAS_ESTADO[$estado] ?? [$estado, 'text-bg-light'];
    return '<span class="badge ' . $clase . '">' . e($texto) . '</span>';
}

function vista_seccion_pedidos(): string
{
    $opciones = '<option value="">Todos los estados</option>';
    foreach (ETIQUETAS_ESTADO as $valor => [$texto]) {
        $opciones .= '<option value="' . e($valor) . '">' . e($texto) . '</option>';
    }

    return <<<HTML
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Pedidos de hoy</h1>
    <p class="text-muted small mb-0"><i class="bi bi-arrow-repeat"></i> Se actualiza solo cada 15 segundos · <span id="ultima-actualizacion">cargando…</span></p>
  </div>
  <select class="form-select w-auto" id="filtro-estado" aria-label="Filtrar por estado">$opciones</select>
</div>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr><th>#</th><th>Hora</th><th>Cliente</th><th>Teléfono</th><th>Tipo</th><th class="text-end">Total</th><th>Estado</th><th></th></tr>
      </thead>
      <tbody id="lista-pedidos">
        <tr><td colspan="8" class="text-center py-4"><div class="spinner-border"></div></td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Detalle del pedido -->
<div class="modal fade" id="modal-pedido" tabindex="-1" aria-labelledby="titulo-modal-pedido" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="titulo-modal-pedido">Pedido</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body" id="detalle-pedido"></div>
    </div>
  </div>
</div>
HTML;
}

// Filas de la tabla (se regresa por fetch con idopc=listar_pedidos).
function vista_filas_pedidos(array $pedidos): string
{
    if (!$pedidos) {
        return '<tr><td colspan="8" class="text-center text-muted py-5">No hay pedidos hoy con este filtro.</td></tr>';
    }

    $html = '';
    foreach ($pedidos as $p) {
        $id     = (int) $p['id'];
        $hora   = e(date('g:i a', strtotime($p['fecha'])));
        $nombre = e($p['nombre_cliente']);
        $tel    = e($p['telefono']);
        $tipo   = e(ETIQUETAS_TIPO[$p['tipo']] ?? $p['tipo']);
        $total  = number_format((float) $p['total'], 2);
        $estado = vista_badge_estado($p['estado']);
        $claseNuevo = $p['estado'] === 'nuevo' ? 'pedido-nuevo' : '';

        $html .= <<<HTML
<tr class="fila-pedido $claseNuevo" data-id="$id">
  <td class="fw-bold">#$id</td>
  <td class="text-nowrap">$hora</td>
  <td>$nombre</td>
  <td class="text-nowrap"><a href="tel:$tel">$tel</a></td>
  <td class="text-nowrap">$tipo</td>
  <td class="text-end fw-semibold">\$$total</td>
  <td>$estado</td>
  <td class="text-end"><button class="btn btn-sm btn-outline-primary" data-accion="ver"><i class="bi bi-eye"></i> Ver</button></td>
</tr>
HTML;
    }
    return $html;
}

// Contenido del modal de detalle (se regresa por fetch con idopc=detalle_pedido).
function vista_detalle_pedido(array $p): string
{
    $id     = (int) $p['id'];
    $fecha  = e(date('d/m/Y g:i a', strtotime($p['fecha'])));
    $nombre = e($p['nombre_cliente']);
    $tel    = e($p['telefono']);
    $tipo   = e(ETIQUETAS_TIPO[$p['tipo']] ?? $p['tipo']);
    $pago   = e(ETIQUETAS_PAGO[$p['forma_pago']] ?? $p['forma_pago']);
    $estado = vista_badge_estado($p['estado']);
    $total  = number_format((float) $p['total'], 2);

    $direccion = $p['direccion'] ? '<dt class="col-4">Dirección</dt><dd class="col-8">' . e($p['direccion']) . '</dd>' : '';
    $notas     = $p['notas'] ? '<div class="alert alert-warning py-2 small"><i class="bi bi-sticky"></i> ' . nl2br(e($p['notas'])) . '</div>' : '';

    $renglones = '';
    foreach ($p['renglones'] as $r) {
        $subtotal = number_format((float) $r['precio_unitario'] * (int) $r['cantidad'], 2);
        $renglones .= '<tr><td class="fw-bold">' . (int) $r['cantidad'] . '×</td><td>' . e($r['nombre_platillo'])
                    . '<div class="small text-muted">$' . number_format((float) $r['precio_unitario'], 2) . ' c/u</div></td>'
                    . '<td class="text-end">$' . $subtotal . '</td></tr>';
    }

    // Botones solo para los cambios de estado permitidos desde el estado actual
    $botones = '';
    foreach ($p['siguientes'] as $siguiente) {
        [$texto, $clase, $icono] = BOTONES_ESTADO[$siguiente];
        $botones .= '<button class="btn ' . $clase . '" data-estado="' . e($siguiente) . '" data-id="' . $id . '">'
                  . '<i class="bi ' . $icono . '"></i> ' . e($texto) . '</button>';
    }
    if (!$botones) {
        $botones = '<p class="text-muted small mb-0">Este pedido ya está cerrado.</p>';
    }

    // Enlace para escribirle al cliente por WhatsApp (52 + sus 10 dígitos)
    $wa = 'https://wa.me/52' . $tel;

    return <<<HTML
<div class="d-flex justify-content-between align-items-center mb-3">
  <span class="fs-4 fw-bold">#$id</span>$estado
</div>
<dl class="row small mb-2">
  <dt class="col-4">Fecha</dt><dd class="col-8">$fecha</dd>
  <dt class="col-4">Cliente</dt><dd class="col-8">$nombre</dd>
  <dt class="col-4">Teléfono</dt><dd class="col-8"><a href="tel:$tel">$tel</a> · <a href="$wa" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a></dd>
  <dt class="col-4">Entrega</dt><dd class="col-8">$tipo</dd>
  $direccion
  <dt class="col-4">Pago</dt><dd class="col-8">$pago</dd>
</dl>
$notas
<table class="table table-sm align-middle">
  <tbody>$renglones</tbody>
  <tfoot><tr><th colspan="2">Total</th><th class="text-end fs-5">\$$total</th></tr></tfoot>
</table>
<div class="d-grid gap-2">$botones</div>
HTML;
}
