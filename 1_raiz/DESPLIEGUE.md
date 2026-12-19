# Publicar Comedor Nony's en internet (Railway + GitHub + Render)

Cuando termines, la página funciona **sin tu laptop**, las 24 horas:

```
Cliente (celular) ──► Render (PHP + Apache, usa el Dockerfile) ──► Railway (MySQL)
                           ▲
                    GitHub (tu código)
```

- **Railway** guarda la base de datos: platillos, fotos y pedidos.
- **Render** ejecuta el PHP. Lee el `Dockerfile` y el `render.yaml`.
- **GitHub** guarda el código. Cada `git push` vuelve a publicar la página solo.

Tiempo aproximado: **20 minutos**. Con tu cuenta de GitHub puedes entrar a Railway y a Render.

---

## Paso 1. Base de datos en Railway (5 min)

1. Entra a [railway.com](https://railway.com) y pulsa **New Project → Database → MySQL**.
2. Abre el servicio **MySQL**, ve a **Settings → Networking** y pulsa **TCP Proxy** (escribe el puerto `3306` si lo pide). Esto activa la conexión desde fuera de Railway.
3. Anota estos 3 datos:
   - **Host público** (en Networking, algo como `xxxx.proxy.rlwy.net`)
   - **Puerto público** (al lado, un número como `12345`)
   - **Contraseña** (en **Variables → `MYSQLPASSWORD`**, botón del ojo)
4. En PowerShell, ejecuta el script que crea las tablas y cambia la contraseña del admin:

```powershell
powershell -ExecutionPolicy Bypass -File C:\xamppp\htdocs\ComedorNuevo\database\preparar_railway.ps1
```

Te pide los 3 datos y una **contraseña nueva para el panel**. Al terminar debe decir `platillos 15` y `Listo`.

## Paso 2. Código en GitHub (3 min)

El repositorio local ya está creado y con su primer commit.

1. En [github.com/new](https://github.com/new) crea un repositorio:
   - **Nombre**: `comedor-nonys`
   - **Private**
   - **No** marques README, .gitignore ni licencia.
2. En PowerShell (cambia TU_USUARIO):

```powershell
cd C:\xamppp\htdocs\ComedorNuevo
git remote add origin https://github.com/TU_USUARIO/comedor-nonys.git
git push -u origin main
```

La primera vez se abre una ventana para iniciar sesión en GitHub.

## Paso 3. Página en Render (5 min + construcción)

1. Entra a [dashboard.render.com](https://dashboard.render.com) y pulsa **New → Blueprint**.
2. Conecta GitHub y elige `comedor-nonys`. Render lee `render.yaml` y te muestra el servicio **comedor-nonys** ya configurado: Docker, plan Free y variables.
3. Te pide 3 valores, que son los de Railway:
   - `DB_HOST`: el host público
   - `DB_PORT`: el puerto público
   - `DB_PASS`: la contraseña
4. Pulsa **Apply**. La primera construcción tarda unos minutos y la ves en **Logs**. Al terminar te da la dirección, por ejemplo `https://comedor-nonys.onrender.com`.

## Paso 4. Probar

- [ ] Abre la dirección: debe verse el menú.
- [ ] Entra a `/admin/` con `admin` y la contraseña nueva del Paso 1.
- [ ] Sube la foto de un platillo.
- [ ] Desde tu celular **con datos móviles**, no con WiFi, haz un pedido: debe aparecer en Pedidos.
- [ ] `/config/conexion.php` debe dar **403 Forbidden**.
- [ ] Fuera de horario (7:00 a 18:00) el botón dice "Cerrado por ahora". Es lo correcto en producción.

Comparte la dirección en Facebook. 🎉

---

## Actualizar la página después

```powershell
cd C:\xamppp\htdocs\ComedorNuevo
git add .
git commit -m "Describe aquí el cambio"
git push
```

Render vuelve a publicar solo, en unos minutos. Las fotos y los pedidos **no se pierden**, porque viven en Railway.

## Si algo falla

| Síntoma | Qué revisar |
|---|---|
| "El servicio no está disponible en este momento" | `DB_HOST`, `DB_PORT` o `DB_PASS` mal escritos en Render (**Environment**), o el TCP Proxy de Railway apagado. El error real sale en **Render → Logs**. |
| El build falla en Render | Copia el error de **Logs**. |
| El script dice "No se pudo conectar" | El host y el puerto deben ser los **públicos** (TCP Proxy), no `mysql.railway.internal` ni el 3306. |
| La primera visita tarda cerca de 1 minuto | Es normal en Render Free: se duerme tras 15 minutos sin visitas. |

## Costos (revísalos antes de contratar; cambian)

- **Render Free**: $0. Se duerme tras 15 minutos sin visitas. Los planes de pago no se duermen; cambia `plan: free` en `render.yaml`.
- **Railway**: prueba de 30 días con $5 USD. Después, el plan **Hobby** cuesta $5 USD al mes. Págalo, porque ahí viven tus pedidos.
