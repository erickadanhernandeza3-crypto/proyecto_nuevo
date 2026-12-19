<?php
/*
 * conexion.php
 * ------------
 * Único lugar donde se configura la base de datos. Todos los demás
 * archivos hacen:   require_once __DIR__ . '/../config/conexion.php';
 * y luego:          $cn = conectar();
 *
 * Las credenciales se leen de VARIABLES DE ENTORNO (las que se configuran
 * en el panel de Render). Si no existen, se usan los valores por defecto
 * de Laragon (root sin contraseña), así en local funciona sin configurar nada.
 */

// Lee una variable de entorno; si no existe o está vacía, regresa el valor por defecto.
function env(string $nombre, string $porDefecto): string
{
    $valor = getenv($nombre);
    return ($valor === false || $valor === '') ? $porDefecto : $valor;
}

// ---------------------------------------------------------------------
// Entorno: 'local' (tu computadora) o 'produccion' (Render).
// En producción NO se muestran errores al usuario: se mandan al log del
// servidor (los ves en Render > Logs). Así nadie ve rutas, consultas SQL
// ni contraseñas en un mensaje de error.
// ---------------------------------------------------------------------
define('APP_ENV', env('APP_ENV', 'local'));

error_reporting(E_ALL);
if (APP_ENV === 'produccion') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
} else {
    ini_set('display_errors', '1');
}

// Zona horaria del comedor (San Luis Potosí usa la hora del centro, UTC-6
// todo el año desde que se quitó el horario de verano en 2022).
// Importa para "pedidos de hoy" y para "Abierto ahora / Cerrado ahora".
date_default_timezone_set('America/Mexico_City');

// Datos de conexión
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env('DB_PORT', '3306'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_NAME', env('DB_NAME', 'comedor_nonys'));

// Hace que mysqli lance excepciones en lugar de regresar false en silencio.
// Así ningún error de SQL pasa desapercibido y lo podemos atrapar con try/catch.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
 * Regresa la conexión a MySQL.
 * "static" hace que la conexión se cree una sola vez por petición:
 * si conectar() se llama 5 veces, se reutiliza la misma conexión.
 */
function conectar(): mysqli
{
    static $cn = null;
    if ($cn !== null) {
        return $cn;
    }

    try {
        $cn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $cn->set_charset('utf8mb4');            // acentos y ñ correctos
        $cn->query("SET time_zone = '-06:00'"); // NOW() en hora de México (Railway usa UTC)
    } catch (mysqli_sql_exception $e) {
        // El detalle real va al log; al usuario solo un mensaje genérico.
        error_log('Error de conexión a MySQL: ' . $e->getMessage());
        http_response_code(500);
        exit('El servicio no está disponible en este momento. Intenta más tarde.');
    }

    return $cn;
}
