<?php
/*
 * seguridad.php
 * -------------
 * Funciones de seguridad que usan el panel de admin (y luego la página pública):
 *   - e()                    escapar texto antes de imprimirlo en HTML (evita XSS)
 *   - iniciar_sesion()       sesión con cookie segura (httponly + samesite)
 *   - token_csrf()           token contra CSRF para formularios y fetch
 *   - verificar_csrf()       comprueba ese token en cada POST
 *   - admin_logueado()       ¿hay un admin con sesión válida?
 *   - cerrar_sesion()
 */

// Minutos sin actividad antes de que la sesión del admin caduque.
define('MINUTOS_INACTIVIDAD', 120);

/*
 * Escapa texto para imprimirlo en HTML. Convierte < > " ' & en entidades,
 * así un nombre como <script>alert(1)</script> se ve como texto y no se ejecuta.
 * Se usa en TODA salida que venga de la base de datos o del usuario.
 */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*
 * Limpia un texto que llegó del navegador: quita espacios al inicio y al final.
 * Regresa null si no es texto o si pasa del máximo de caracteres.
 * mb_strlen cuenta letras reales ("á" es 1, no 2 como en strlen).
 */
function texto($valor, int $maximo): ?string
{
    if (!is_string($valor)) {
        return null;
    }
    $valor = trim($valor);
    return mb_strlen($valor) <= $maximo ? $valor : null;
}

// Entero positivo o null (para ids que llegan del navegador).
function id_valido($valor): ?int
{
    $n = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $n === false ? null : $n;
}

/*
 * Inicia la sesión con una cookie bien configurada:
 *   httponly  -> JavaScript no puede leer la cookie (si hubiera XSS, no la roban)
 *   samesite  -> el navegador no manda la cookie en peticiones desde otros sitios
 *   secure    -> solo viaja por HTTPS (se activa sola en Render; en local es http)
 */
function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // En Render, Apache está detrás de un proxy: la conexión HTTPS termina en el
    // proxy y este avisa con la cabecera X-Forwarded-Proto.
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');   // rechaza IDs de sesión inventados
    ini_set('session.use_only_cookies', '1');  // el ID nunca viaja en la URL
    session_name('NONYS_ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,          // la cookie muere al cerrar el navegador
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

/*
 * Regresa el token CSRF de la sesión (lo crea si no existe).
 * Se pone en un <meta> de la página y funciones.js lo manda en cada POST.
 * Un sitio malicioso no puede leerlo, así que no puede falsificar peticiones.
 */
function token_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32)); // 64 caracteres aleatorios
    }
    return $_SESSION['csrf'];
}

// true si el token recibido coincide con el de la sesión.
// hash_equals compara en tiempo constante (no da pistas por cuánto tarda).
function verificar_csrf(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

/*
 * ¿Hay un admin con sesión válida? También revisa la inactividad:
 * si pasaron más de MINUTOS_INACTIVIDAD sin usar el panel, cierra la sesión.
 */
function admin_logueado(): bool
{
    if (empty($_SESSION['admin_id'])) {
        return false;
    }
    if (time() - ($_SESSION['ultimo_acceso'] ?? 0) > MINUTOS_INACTIVIDAD * 60) {
        cerrar_sesion();
        return false;
    }
    $_SESSION['ultimo_acceso'] = time();
    return true;
}

// Borra los datos de la sesión, la cookie del navegador y la sesión del servidor.
function cerrar_sesion(): void
{
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $p['path'],
        'secure'   => $p['secure'],
        'httponly' => true,
        'samesite' => $p['samesite'],
    ]);
    session_destroy();
}

/*
 * Cabeceras para las páginas del panel:
 *   no-store         -> el navegador no guarda copias del panel (botón "atrás" tras salir)
 *   X-Frame-Options  -> nadie puede meter el panel en un <iframe> (clickjacking)
 *   nosniff          -> el navegador respeta el Content-Type que mandamos
 */
function cabeceras_admin(): void
{
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
