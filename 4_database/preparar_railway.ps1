<#
  preparar_railway.ps1
  --------------------
  Prepara la base de datos de Railway en un solo paso:
    1. Crea la base comedor_nonys con sus tablas y datos de ejemplo.
    2. Cambia la contraseña del admin (la de prueba está escrita en el proyecto).

  Uso (PowerShell):
    powershell -ExecutionPolicy Bypass -File C:\xamppp\htdocs\ComedorNuevo\database\preparar_railway.ps1

  Te pregunta el host, el puerto y la contraseña de Railway, y la nueva
  contraseña del admin. ¡OJO! Si la base ya tenía pedidos, los BORRA
  (el script SQL vuelve a crear las tablas). Úsalo solo la primera vez.
#>
param(
    [string]$Servidor,
    [string]$Puerto,
    [string]$Contrasena,
    [string]$NuevaClaveAdmin
)

$ErrorActionPreference = 'Stop'

# --- Programas necesarios: cliente MySQL (el de Laragon es compatible con MySQL 8/9) y PHP ---
$mysql = Get-ChildItem 'C:\laragon\bin\mysql\*\bin\mysql.exe' -ErrorAction SilentlyContinue |
         Select-Object -First 1 -ExpandProperty FullName
if (-not $mysql) { $mysql = 'C:\xamppp\mysql\bin\mysql.exe' }
$php = 'C:\xamppp\php\php.exe'
$sql = (Join-Path $PSScriptRoot 'comedor_nonys.sql') -replace '\\', '/'

# --- Datos (si no se pasaron como parámetros, se preguntan) ---
if (-not $Servidor)   { $Servidor   = Read-Host 'Host público de Railway (ej. xxxx.proxy.rlwy.net)' }
if (-not $Puerto)     { $Puerto     = Read-Host 'Puerto público de Railway (ej. 12345)' }
if (-not $Contrasena) { $Contrasena = Read-Host 'Contraseña de Railway (MYSQLPASSWORD)' }
while (-not $NuevaClaveAdmin -or $NuevaClaveAdmin.Length -lt 8) {
    $NuevaClaveAdmin = Read-Host 'Nueva contraseña del admin del panel (mínimo 8 caracteres, sin comillas)'
}

# La contraseña de MySQL va en una variable de entorno y no en la línea de
# comandos, así no aparece en la lista de procesos de Windows.
$env:MYSQL_PWD = $Contrasena

Write-Host "`n1/2 Creando tablas y datos en Railway..." -ForegroundColor Cyan
& $mysql -h $Servidor -P $Puerto -u root --default-character-set=utf8mb4 -e "source $sql"
if ($LASTEXITCODE -ne 0) {
    Write-Host 'No se pudo conectar o importar. Revisa host, puerto, contraseña y que el TCP Proxy esté activo.' -ForegroundColor Red
    exit 1
}

Write-Host '2/2 Cambiando la contraseña del admin...' -ForegroundColor Cyan
$hash = & $php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' $NuevaClaveAdmin
& $mysql -h $Servidor -P $Puerto -u root comedor_nonys -e "UPDATE admins SET password_hash='$hash' WHERE usuario='admin';"
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Las tablas se crearon, pero no se pudo cambiar la contraseña del admin.' -ForegroundColor Red
    exit 1
}

# Comprobación final
& $mysql -h $Servidor -P $Puerto -u root comedor_nonys -e "SELECT COUNT(*) AS platillos FROM platillos; SELECT usuario FROM admins;"
Remove-Item Env:\MYSQL_PWD
Write-Host "`nListo. Entra al panel con el usuario 'admin' y tu contraseña nueva." -ForegroundColor Green
