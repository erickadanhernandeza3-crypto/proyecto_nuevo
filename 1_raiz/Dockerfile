# =====================================================================
#  Comedor Nony's - Imagen para Render
#  PHP 8.2 + Apache + extensiones mysqli (MySQL) y gd (fotos).
#  Render lee este archivo, construye la "caja" con todo instalado y la
#  ejecuta en su servidor. Tu laptop ya no es necesaria.
# =====================================================================

# Imagen oficial de PHP que ya trae Apache. mbstring y fileinfo vienen incluidas.
FROM php:8.2-apache

# 1. Librerías del sistema para que GD abra JPG, PNG y WebP,
#    y luego se compilan las extensiones gd y mysqli.
#    Al final se borra la caché de apt para que la imagen pese menos.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd mysqli \
 && rm -rf /var/lib/apt/lists/*

# 2. Configuración de PHP para producción (no muestra errores al usuario)
#    más nuestros ajustes (tamaño de subida de fotos, etc.).
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-produccion.ini "$PHP_INI_DIR/conf.d/zz-nonys.ini"

# 3. Apache: activa los .htaccess (bloquean la carpeta config/) y
#    oculta la versión del servidor.
COPY docker/apache-nonys.conf /etc/apache2/conf-available/nonys.conf
RUN a2enconf nonys

# 4. Puerto: Render le dice al contenedor en qué puerto escuchar con la
#    variable PORT. Apache la lee con ${PORT}. Si no existe, usa el 80.
ENV PORT=80
RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

# 5. Modo producción para conexion.php (oculta errores, horario real de pedidos).
#    Las credenciales de la base NO van aquí: se ponen en el panel de Render.
ENV APP_ENV=produccion

# 6. Copia el código (menos lo que dice .dockerignore) a la carpeta de Apache.
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html
