-- =====================================================================
--  Comedor Nony's - Script de base de datos
--  MySQL 8 / MariaDB 10.4+   |   Codificación: utf8mb4 (acentos y emojis)
--
--  Se puede ejecutar varias veces: borra las tablas y las vuelve a crear.
--  ¡OJO! Eso también borra los pedidos. No lo corras en producción
--  después de tener pedidos reales.
-- =====================================================================

-- Le dice al servidor que este archivo está en UTF-8. Sin esto, la consola
-- de MySQL/MariaDB en Windows lo lee con otra codificación y los acentos se
-- guardan dañados ("Café" queda como "Caf├®").
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS comedor_nonys
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE comedor_nonys;

-- Se borran en orden inverso a las dependencias (primero las "hijas")
DROP TABLE IF EXISTS pedido_detalle;
DROP TABLE IF EXISTS pedidos;
DROP TABLE IF EXISTS platillos;
DROP TABLE IF EXISTS categorias;
DROP TABLE IF EXISTS admins;

-- ---------------------------------------------------------------------
-- admins: usuarios del panel. La contraseña NUNCA se guarda en texto
-- plano, solo el resultado de password_hash() (60 caracteres con bcrypt,
-- se deja 255 por si PHP cambia de algoritmo en el futuro).
-- ---------------------------------------------------------------------
CREATE TABLE admins (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  usuario        VARCHAR(50)   NOT NULL,
  password_hash  VARCHAR(255)  NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_usuario (usuario)        -- no puede haber dos usuarios iguales
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- categorias: secciones del menú. "orden" define en qué posición salen.
-- ---------------------------------------------------------------------
CREATE TABLE categorias (
  id      INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  nombre  VARCHAR(60)       NOT NULL,
  orden   INT               NOT NULL DEFAULT 0,
  activo  TINYINT(1)        NOT NULL DEFAULT 1,  -- 1 = se muestra, 0 = oculta
  PRIMARY KEY (id),
  UNIQUE KEY uq_categorias_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- platillos: la imagen se guarda DENTRO de la base (MEDIUMBLOB, hasta
-- 16 MB) porque en Render el disco se borra en cada despliegue.
-- imagen_tipo guarda el MIME (image/jpeg, image/png, image/webp) para
-- mandar la cabecera Content-Type correcta en imagen.php.
-- ---------------------------------------------------------------------
CREATE TABLE platillos (
  id                 INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  categoria_id       INT UNSIGNED   NOT NULL,
  nombre             VARCHAR(100)   NOT NULL,
  descripcion        VARCHAR(500)   NOT NULL DEFAULT '',
  precio             DECIMAL(8,2)   NOT NULL,     -- DECIMAL y no FLOAT: el dinero no debe tener errores de redondeo
  imagen             MEDIUMBLOB     NULL,
  imagen_tipo        VARCHAR(20)    NULL,
  -- Sube de 1 en 1 cada vez que cambia la foto. Se pone en la URL
  -- (imagen.php?id=5&v=2) para que el navegador no muestre la foto vieja
  -- guardada en caché.
  imagen_version     INT UNSIGNED   NOT NULL DEFAULT 0,
  activo             TINYINT(1)     NOT NULL DEFAULT 1,
  en_comida_del_dia  TINYINT(1)     NOT NULL DEFAULT 0,
  orden              INT            NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_platillos_categoria (categoria_id),
  -- RESTRICT: MySQL impide borrar una categoría que todavía tenga platillos.
  -- Es una segunda protección además de la validación que haremos en PHP.
  CONSTRAINT fk_platillos_categoria
    FOREIGN KEY (categoria_id) REFERENCES categorias (id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- pedidos: encabezado del pedido. No hay tabla de clientes porque el
-- cliente compra sin registrarse.
-- ip: columna extra (no venía en la lista original) que necesitamos para
-- el límite anti-spam de "máximo 5 pedidos por IP por hora".
-- ---------------------------------------------------------------------
CREATE TABLE pedidos (
  id              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  nombre_cliente  VARCHAR(80)    NOT NULL,
  telefono        CHAR(10)       NOT NULL,
  tipo            ENUM('domicilio','recoger','local')             NOT NULL,
  direccion       VARCHAR(255)   NULL,           -- solo se llena si tipo = 'domicilio'
  forma_pago      ENUM('efectivo','tarjeta','transferencia')      NOT NULL,
  notas           VARCHAR(500)   NULL,
  total           DECIMAL(10,2)  NOT NULL,       -- lo calcula el SERVIDOR, nunca el navegador
  estado          ENUM('nuevo','preparando','listo','entregado','cancelado') NOT NULL DEFAULT 'nuevo',
  fecha           DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip              VARCHAR(45)    NULL,           -- 45 caracteres alcanza para IPv6
  PRIMARY KEY (id),
  KEY idx_pedidos_fecha (fecha),                 -- para "pedidos de hoy"
  KEY idx_pedidos_estado (estado),               -- para el filtro y el contador de nuevos
  KEY idx_pedidos_ip_fecha (ip, fecha)           -- para el límite anti-spam
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- pedido_detalle: los platillos de cada pedido.
-- Se copia nombre_platillo y precio_unitario del momento de la compra,
-- así si mañana sube el precio o se renombra el platillo, los pedidos
-- viejos siguen mostrando lo que realmente se cobró.
-- platillo_id permite NULL: si se borra un platillo, el detalle se queda
-- (ON DELETE SET NULL) y conserva su nombre y precio copiados.
-- ---------------------------------------------------------------------
CREATE TABLE pedido_detalle (
  id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  pedido_id        INT UNSIGNED      NOT NULL,
  platillo_id      INT UNSIGNED      NULL,
  nombre_platillo  VARCHAR(100)      NOT NULL,
  precio_unitario  DECIMAL(8,2)      NOT NULL,
  cantidad         TINYINT UNSIGNED  NOT NULL,   -- 1 a 20, se valida en PHP
  PRIMARY KEY (id),
  KEY idx_detalle_pedido (pedido_id),
  KEY idx_detalle_platillo (platillo_id),
  CONSTRAINT fk_detalle_pedido
    FOREIGN KEY (pedido_id) REFERENCES pedidos (id)
    ON DELETE CASCADE,                           -- si se borra el pedido, se borran sus renglones
  CONSTRAINT fk_detalle_platillo
    FOREIGN KEY (platillo_id) REFERENCES platillos (id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
--  DATOS DE EJEMPLO
-- =====================================================================

-- Admin de prueba
--   usuario:    admin
--   contraseña: Nonys2026!
-- El hash se generó con: php -r "echo password_hash('Nonys2026!', PASSWORD_DEFAULT);"
-- CAMBIA esta contraseña antes de publicar el sitio.
INSERT INTO admins (usuario, password_hash) VALUES
('admin', '$2y$10$dxkBu68xVPyPQ66ThVSBW.vsPdIeZTQApiJA3KtFou/Nv4uMFVIgO');

-- Categorías (los id se ponen fijos para poder referenciarlos abajo)
INSERT INTO categorias (id, nombre, orden, activo) VALUES
(1, 'Comida del día', 1, 1),
(2, 'Huasteco',       2, 1),
(3, 'Antojitos',      3, 1),
(4, 'Desayunos',      4, 1),
(5, 'Bebidas',        5, 1),
(6, 'Postres',        6, 1);

-- 15 platillos. Todavía sin foto (imagen NULL): se suben desde el panel.
-- en_comida_del_dia = 1 -> aparece en la sección "Comida del día" de la página pública.
INSERT INTO platillos (categoria_id, nombre, descripcion, precio, activo, en_comida_del_dia, orden) VALUES
-- Comida del día (guisados que cambian a diario)
(1, 'Pollo en mole rojo',            'Pieza de pollo bañada en mole rojo casero, con arroz, frijoles y tortillas hechas a mano.',            95.00, 1, 1, 1),
(1, 'Puerco en salsa verde',         'Carne de cerdo guisada en salsa de tomate verde y chile serrano, con arroz y frijoles.',                 95.00, 1, 1, 2),
(1, 'Caldo de res',                  'Caldo con chambarete, elote, chayote, zanahoria y calabaza. Incluye arroz, limón y tortillas.',         90.00, 1, 1, 3),
-- Huasteco
(2, 'Zacahuil',                      'Porción del gran tamal huasteco de masa martajada y cerdo, cocido en horno de leña en hoja de plátano.', 75.00, 1, 0, 1),
(2, 'Enchiladas huastecas con cecina','Enchiladas en salsa de chile seco con queso fresco, acompañadas de cecina asada y frijoles.',            120.00, 1, 1, 2),
(2, 'Cecina huasteca',               'Cecina de res asada con nopales, cebollitas, guacamole, frijoles y tortillas.',                          140.00, 1, 0, 3),
-- Antojitos
(3, 'Bocoles (3 pzas)',              'Gorditas de masa con manteca rellenas de frijol, chicharrón o huevo con chorizo.',                         60.00, 1, 0, 1),
(3, 'Enchiladas potosinas (5 pzas)', 'Masa roja de chile ancho rellena de queso, con crema, lechuga y papas con zanahoria.',                     80.00, 1, 0, 2),
(3, 'Tamal huasteco de puerco',      'Tamal en hoja de plátano relleno de carne de cerdo en salsa de chile.',                                     25.00, 1, 0, 3),
-- Desayunos
(4, 'Huevos a la mexicana',          'Huevos revueltos con jitomate, cebolla y chile serrano. Con frijoles y tortillas.',                       70.00, 1, 0, 1),
(4, 'Chilaquiles rojos con pollo',   'Totopos en salsa roja con pollo deshebrado, crema, queso fresco y cebolla.',                               85.00, 1, 0, 2),
-- Bebidas
(5, 'Café de olla',                  'Café de olla con canela y piloncillo.',                                                                    25.00, 1, 0, 1),
(5, 'Agua de jamaica (1 L)',         'Agua fresca de flor de jamaica natural.',                                                                  25.00, 1, 0, 2),
-- Postres
(6, 'Arroz con leche',               'Arroz con leche con canela y pasas.',                                                                      35.00, 1, 0, 1),
(6, 'Pemoles (3 pzas)',              'Galletas huastecas de maíz y piloncillo, horneadas en forma de rosca.',                                    30.00, 1, 0, 2);
