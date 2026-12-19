/*
 * funciones.js (página pública)
 * -----------------------------
 * Carrito y envío del pedido.
 *  - El carrito se guarda en localStorage como { idPlatillo: cantidad }, así
 *    no se pierde si el cliente recarga o cambia de app (ej. regresa de Facebook).
 *  - El nombre de cada platillo se lee del data-nombre que PHP puso en su tarjeta.
 *  - La página NO conoce los precios: el cliente los ve solo en el mensaje de
 *    WhatsApp. Al confirmar se mandan únicamente ids y cantidades, y el
 *    servidor calcula el total con los precios de la base de datos.
 *  - Todo texto se inserta con textContent (nunca innerHTML con datos).
 */

const MAX_POR_PLATILLO = 20;
const CLAVE_CARRITO = 'nonys_carrito';
const CLAVE_CLIENTE = 'nonys_cliente';

let carrito = {};

// ---------- Utilidades ----------

// Datos de un platillo leídos del HTML (la primera tarjeta con ese id)
function datosPlatillo(id) {
    const el = document.querySelector('.platillo[data-id="' + id + '"]');
    if (!el) return null;
    return { nombre: el.dataset.nombre };
}

function guardarCarrito() {
    localStorage.setItem(CLAVE_CARRITO, JSON.stringify(carrito));
}

/*
 * Carga el carrito guardado y quita lo que ya no está en el menú
 * (si el admin desactivó un platillo desde la última visita).
 */
function cargarCarrito() {
    try {
        carrito = JSON.parse(localStorage.getItem(CLAVE_CARRITO)) || {};
    } catch (e) {
        carrito = {};
    }
    for (const id in carrito) {
        const cantidad = parseInt(carrito[id], 10);
        if (!datosPlatillo(id) || !(cantidad >= 1)) delete carrito[id];
        else carrito[id] = Math.min(cantidad, MAX_POR_PLATILLO);
    }
    guardarCarrito();
}

function aviso(mensaje) {
    const toast = document.createElement('div');
    toast.className = 'toast text-bg-dark border-0';
    toast.setAttribute('role', 'status');
    const cuerpo = document.createElement('div');
    cuerpo.className = 'toast-body';
    cuerpo.textContent = mensaje;
    toast.appendChild(cuerpo);
    document.getElementById('avisos').appendChild(toast);
    const t = new bootstrap.Toast(toast, { delay: 2500 });
    toast.addEventListener('hidden.bs.toast', () => toast.remove());
    t.show();
}

// ---------- Cambiar cantidades ----------

function cambiarCantidad(id, diferencia) {
    const actual = carrito[id] || 0;
    const nueva = Math.max(0, Math.min(MAX_POR_PLATILLO, actual + diferencia));
    if (actual + diferencia > MAX_POR_PLATILLO) {
        aviso('Máximo ' + MAX_POR_PLATILLO + ' piezas por platillo.');
    }
    if (nueva === 0) delete carrito[id];
    else carrito[id] = nueva;
    guardarCarrito();
    pintarTodo();
}

// ---------- Pintar ----------

// Actualiza los botones Agregar / contador de TODAS las tarjetas.
// (Un platillo puede salir dos veces: en "Comida del día" y en su categoría.)
function pintarControles() {
    document.querySelectorAll('.platillo').forEach((tarjeta) => {
        const cantidad = carrito[tarjeta.dataset.id] || 0;
        tarjeta.querySelector('.btn-agregar').classList.toggle('d-none', cantidad > 0);
        tarjeta.querySelector('.contador').classList.toggle('d-none', cantidad === 0);
        tarjeta.querySelector('.cantidad').textContent = cantidad;
    });
}

// Total de piezas en el carrito (solo cantidades; aquí no se manejan precios).
function contarPiezas() {
    let piezas = 0;
    for (const id in carrito) {
        if (datosPlatillo(id)) piezas += carrito[id];
    }
    return piezas;
}

function pintarBarra() {
    const piezas = contarPiezas();
    document.getElementById('barra-carrito').classList.toggle('d-none', piezas === 0);
    document.getElementById('barra-piezas').textContent = piezas;
    document.getElementById('barra-piezas-texto').textContent = piezas === 1 ? 'pieza' : 'piezas';
}

// Lista del resumen dentro de la hoja: nombre y contador +/- (sin precios).
function pintarResumen() {
    const lista = document.getElementById('resumen');
    lista.textContent = ''; // vacía la lista
    for (const id in carrito) {
        const p = datosPlatillo(id);
        if (!p) continue;

        const li = document.createElement('li');
        li.dataset.id = id;

        const nombre = document.createElement('span');
        nombre.className = 'r-nombre';
        nombre.textContent = p.nombre;

        const contador = document.createElement('div');
        contador.className = 'contador';
        contador.innerHTML = '<button type="button" data-accion="menos" aria-label="Quitar uno"><i class="bi bi-dash-lg"></i></button>'
            + '<span class="cantidad"></span>'
            + '<button type="button" data-accion="mas" aria-label="Agregar uno"><i class="bi bi-plus-lg"></i></button>';
        contador.querySelector('.cantidad').textContent = carrito[id];

        li.append(nombre, contador);
        lista.appendChild(li);
    }
}

function pintarTodo() {
    pintarControles();
    pintarBarra();
    pintarResumen();

    // Si se vació el carrito con la hoja abierta (y no estamos en la confirmación), se cierra.
    const enConfirmacion = !document.getElementById('paso-confirmado').classList.contains('d-none');
    if (contarPiezas() === 0 && !enConfirmacion) {
        bootstrap.Offcanvas.getInstance(document.getElementById('hoja-pedido'))?.hide();
    }
}

// ---------- Formulario del pedido ----------

// Muestra la dirección solo si es a domicilio (y solo entonces es obligatoria).
function actualizarDireccion() {
    const domicilio = document.getElementById('tipo-domicilio').checked;
    document.getElementById('grupo-direccion').classList.toggle('d-none', !domicilio);
    document.getElementById('direccion').required = domicilio;
}

function mostrarError(mensaje) {
    const el = document.getElementById('error-pedido');
    el.textContent = mensaje || '';
    el.classList.toggle('d-none', !mensaje);
}

// Recuerda nombre, teléfono y dirección en ESTE celular para el próximo pedido.
function recordarCliente(form) {
    const datos = { nombre: form.nombre.value, telefono: form.telefono.value, direccion: form.direccion.value };
    localStorage.setItem(CLAVE_CLIENTE, JSON.stringify(datos));
}

function rellenarCliente(form) {
    try {
        const datos = JSON.parse(localStorage.getItem(CLAVE_CLIENTE)) || {};
        form.nombre.value = datos.nombre || '';
        form.telefono.value = datos.telefono || '';
        form.direccion.value = datos.direccion || '';
    } catch (e) { /* datos dañados: se ignoran */ }
}

async function enviarPedido(ev) {
    ev.preventDefault();
    const form = ev.target;
    mostrarError('');

    // El teléfono se limpia de espacios y guiones antes de validar
    form.telefono.value = form.telefono.value.replace(/\D/g, '');

    if (contarPiezas() === 0) return mostrarError('Tu carrito está vacío.');
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    // Solo ids y cantidades: el servidor pone los precios.
    const datos = new FormData(form);
    const items = Object.keys(carrito).map((id) => ({ id: Number(id), cantidad: carrito[id] }));
    datos.append('carrito', JSON.stringify(items));

    const boton = document.getElementById('btn-confirmar');
    boton.disabled = true;
    boton.textContent = 'Enviando…';

    let r;
    try {
        const resp = await fetch('controlador.php?idopc=guardar_pedido', { method: 'POST', body: datos });
        r = await resp.json();
    } catch (e) {
        r = { ok: false, mensaje: 'No hay conexión. Revisa tu internet e intenta de nuevo.' };
    }

    boton.disabled = false;
    boton.textContent = 'Confirmar pedido';

    if (!r.ok) {
        // Si el servidor dice que algún platillo ya no existe, se quita del carrito.
        if (Array.isArray(r.no_disponibles)) {
            r.no_disponibles.forEach((id) => delete carrito[id]);
            guardarCarrito();
            pintarTodo();
        }
        return mostrarError(r.mensaje);
    }

    // Pedido guardado: limpiar carrito y mostrar confirmación
    recordarCliente(form);
    carrito = {};
    guardarCarrito();

    document.getElementById('conf-numero').textContent = '#' + r.numero;
    document.getElementById('conf-whatsapp').href = r.whatsapp;
    document.getElementById('paso-pedido').classList.add('d-none');
    document.getElementById('paso-confirmado').classList.remove('d-none');
    document.getElementById('titulo-hoja').textContent = '¡Gracias!';
    pintarTodo();
}

/*
 * Botón "Cancelar pedido": vacía el carrito y cierra la hoja, SIN recargar
 * la página. No manda nada al servidor porque el pedido todavía no existe
 * allá: solo vive en el navegador hasta que se confirma.
 */
function cancelarPedido() {
    if (!confirm('¿Cancelar tu pedido? Se quitarán todos los platillos del carrito.')) return;
    carrito = {};
    guardarCarrito();
    document.getElementById('form-pedido').notas.value = '';
    mostrarError('');
    pintarTodo(); // al quedar vacío, pintarTodo() también cierra la hoja
    aviso('Pedido cancelado. Tu carrito está vacío.');
}

// Regresa la hoja a su estado inicial (después de un pedido confirmado).
function reiniciarHoja() {
    document.getElementById('paso-pedido').classList.remove('d-none');
    document.getElementById('paso-confirmado').classList.add('d-none');
    document.getElementById('titulo-hoja').textContent = 'Tu pedido';
    const form = document.getElementById('form-pedido');
    form.notas.value = '';
    mostrarError('');
}

// ---------- Arranque ----------

document.addEventListener('DOMContentLoaded', () => {
    cargarCarrito();
    pintarTodo();

    // Un solo listener para todos los botones Agregar / + / - de la página
    // (tarjetas del menú y renglones del resumen).
    document.addEventListener('click', (ev) => {
        const boton = ev.target.closest('[data-accion]');
        if (!boton) return;
        const contenedor = boton.closest('.platillo, #resumen li');
        if (!contenedor) return;
        const id = contenedor.dataset.id;
        const accion = boton.dataset.accion;
        if (accion === 'agregar' || accion === 'mas') cambiarCantidad(id, 1);
        if (accion === 'menos') cambiarCantidad(id, -1);
    });

    const form = document.getElementById('form-pedido');
    rellenarCliente(form);
    form.addEventListener('submit', enviarPedido);
    document.getElementById('btn-cancelar-pedido').addEventListener('click', cancelarPedido);
    document.querySelectorAll('input[name="tipo"]').forEach((r) => r.addEventListener('change', actualizarDireccion));

    // Si el comedor está cerrado (y no se aceptan pedidos), se desactiva el botón.
    if (document.body.dataset.aceptaPedidos !== '1') {
        const boton = document.getElementById('btn-confirmar');
        boton.disabled = true;
        boton.textContent = 'Cerrado por ahora';
    }

    const hoja = document.getElementById('hoja-pedido');
    hoja.addEventListener('hidden.bs.offcanvas', () => {
        if (!document.getElementById('paso-confirmado').classList.contains('d-none')) reiniciarHoja();
    });
    document.getElementById('btn-otro-pedido').addEventListener('click', () => {
        bootstrap.Offcanvas.getInstance(hoja)?.hide();
    });

    // La barra de categorías se desliza para que siempre se vea la categoría activa.
    window.addEventListener('activate.bs.scrollspy', () => {
        document.querySelector('#barra-categorias .nav-link.active')
            ?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
    });
});
