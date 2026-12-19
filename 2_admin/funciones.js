/*
 * funciones.js (admin)
 * --------------------
 * Todas las llamadas fetch del panel pasan por la función peticion().
 * El HTML de las listas lo genera PHP (vistas.php) ya escapado; aquí solo
 * se inserta. Los mensajes se ponen con textContent (nunca innerHTML),
 * así un texto con <script> se muestra como texto y no se ejecuta.
 */

// Token CSRF que PHP puso en <meta name="csrf">
const CSRF = document.querySelector('meta[name="csrf"]')?.content || '';

/*
 * Llama a controlador.php?idopc=... y regresa el JSON de respuesta.
 *   datos: objeto {clave: valor} o FormData. Si se manda, la petición es POST
 *          y se le agrega el token CSRF. Sin datos, es GET (solo lectura).
 *   extraUrl: parámetros extra para GET, ej. '&id=5'
 */
async function peticion(idopc, datos = null, extraUrl = '') {
    const opciones = { method: 'GET', headers: { 'Accept': 'application/json' } };

    if (datos !== null) {
        const form = datos instanceof FormData ? datos : new FormData();
        if (!(datos instanceof FormData)) {
            for (const clave in datos) form.append(clave, datos[clave]);
        }
        form.append('csrf', CSRF);
        opciones.method = 'POST';
        opciones.body = form;
    }

    let respuesta;
    try {
        respuesta = await fetch('controlador.php?idopc=' + encodeURIComponent(idopc) + extraUrl, opciones);
    } catch (e) {
        return { ok: false, mensaje: 'Sin conexión con el servidor.' };
    }

    // 401 = la sesión caducó: regresamos al login.
    if (respuesta.status === 401) {
        window.location.href = 'index.php';
        return { ok: false, mensaje: 'Tu sesión terminó.' };
    }

    try {
        return await respuesta.json();
    } catch (e) {
        return { ok: false, mensaje: 'Respuesta inesperada del servidor.' };
    }
}

// Aviso flotante (toast de Bootstrap) abajo a la derecha.
function aviso(mensaje, tipo = 'success') {
    if (!mensaje) return;
    const toast = document.createElement('div');
    toast.className = 'toast align-items-center border-0 text-bg-' + (tipo === 'success' ? 'success' : 'danger');
    toast.setAttribute('role', 'status');
    toast.innerHTML = '<div class="d-flex"><div class="toast-body"></div>'
        + '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button></div>';
    toast.querySelector('.toast-body').textContent = mensaje; // textContent: seguro
    document.getElementById('avisos').appendChild(toast);
    const t = new bootstrap.Toast(toast, { delay: 3000 });
    toast.addEventListener('hidden.bs.toast', () => toast.remove());
    t.show();
}

// Muestra u oculta un mensaje de error dentro de un formulario.
function mostrarError(idElemento, mensaje) {
    const el = document.getElementById(idElemento);
    el.textContent = mensaje || '';
    el.classList.toggle('d-none', !mensaje);
}

// Quita acentos y pasa a minúsculas: "Enchiladas Potosinas" -> "enchiladas potosinas", "Café" -> "cafe"
function normalizar(texto) {
    return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

// =====================================================================
//  LOGIN Y SALIR
// =====================================================================

function iniciarLogin() {
    const form = document.getElementById('form-login');
    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        mostrarError('login-error', '');
        const boton = document.getElementById('btn-entrar');
        boton.disabled = true;

        const r = await peticion('login', new FormData(form));
        if (r.ok) {
            window.location.href = 'index.php'; // recarga: ya entra al panel
        } else {
            mostrarError('login-error', r.mensaje);
            boton.disabled = false;
        }
    });
}

function iniciarSalir() {
    document.getElementById('btn-salir')?.addEventListener('click', async () => {
        await peticion('logout', {});
        window.location.href = 'index.php';
    });
}

// =====================================================================
//  PLATILLOS
// =====================================================================

const Platillos = {
    modal: null,

    iniciar() {
        this.modal = new bootstrap.Modal(document.getElementById('modal-platillo'));
        this.cargar();

        // Filtro en vivo: no consulta al servidor, solo oculta/muestra tarjetas.
        document.getElementById('buscador').addEventListener('input', () => this.filtrar());
        document.getElementById('filtro-categoria').addEventListener('change', () => this.filtrar());

        document.getElementById('btn-agregar-platillo').addEventListener('click', () => this.abrirModal());
        document.getElementById('platillo-imagen').addEventListener('change', (ev) => this.vistaPrevia(ev.target));
        document.getElementById('form-platillo').addEventListener('submit', (ev) => this.guardar(ev));

        // "Delegación de eventos": un solo listener en la lista atiende los
        // botones de todas las tarjetas, incluso las que se crean después.
        const lista = document.getElementById('lista-platillos');
        lista.addEventListener('click', (ev) => this.clicEnTarjeta(ev));
        lista.addEventListener('change', (ev) => this.cambioEnTarjeta(ev));
    },

    async cargar() {
        const r = await peticion('listar_platillos');
        if (!r.ok) return aviso(r.mensaje, 'error');
        document.getElementById('lista-platillos').innerHTML = r.html; // HTML ya escapado por PHP
        this.filtrar();
    },

    filtrar() {
        const texto = normalizar(document.getElementById('buscador').value.trim());
        const categoria = document.getElementById('filtro-categoria').value;
        let visibles = 0;

        document.querySelectorAll('.col-platillo').forEach((col) => {
            const coincideTexto = normalizar(col.dataset.nombre).includes(texto);
            const coincideCategoria = categoria === '' || col.dataset.categoria === categoria;
            const mostrar = coincideTexto && coincideCategoria;
            col.classList.toggle('d-none', !mostrar);
            if (mostrar) visibles++;
        });

        const hayTarjetas = document.querySelectorAll('.col-platillo').length > 0;
        document.getElementById('sin-resultados').classList.toggle('d-none', !hayTarjetas || visibles > 0);
    },

    async clicEnTarjeta(ev) {
        const boton = ev.target.closest('button[data-accion]');
        if (!boton) return;
        const col = boton.closest('.col-platillo');
        const id = col.dataset.id;
        const accion = boton.dataset.accion;

        if (accion === 'editar') return this.abrirModal(id);

        if (accion === 'eliminar') {
            if (!confirm('¿Eliminar "' + col.dataset.nombre + '"? Esta acción no se puede deshacer.')) return;
            const r = await peticion('eliminar_platillo', { id });
            aviso(r.mensaje, r.ok ? 'success' : 'error');
            if (r.ok) this.cargar();
            return;
        }

        if (accion === 'activo') {
            const r = await peticion('estado_platillo', { id, campo: 'activo', valor: boton.dataset.valor });
            aviso(r.mensaje, r.ok ? 'success' : 'error');
            if (r.ok) this.cargar();
            return;
        }

        if (accion === 'arriba' || accion === 'abajo') {
            const r = await peticion('mover_platillo', { id, direccion: accion });
            if (!r.ok) aviso(r.mensaje, 'error');
            else this.cargar();
        }
    },

    // Interruptor rápido "Comida del día" en la tarjeta
    async cambioEnTarjeta(ev) {
        const sw = ev.target;
        if (sw.dataset.accion !== 'comida') return;
        const id = sw.closest('.col-platillo').dataset.id;
        sw.disabled = true;
        const r = await peticion('estado_platillo', { id, campo: 'comida', valor: sw.checked ? '1' : '0' });
        aviso(r.mensaje, r.ok ? 'success' : 'error');
        if (r.ok) this.cargar();              // recarga para mostrar/quitar la etiqueta
        else { sw.checked = !sw.checked; sw.disabled = false; } // regresa el switch como estaba
    },

    // id vacío = agregar; con id = editar (se piden los datos al servidor)
    async abrirModal(id = '') {
        const form = document.getElementById('form-platillo');
        form.reset();
        mostrarError('platillo-error', '');
        document.getElementById('platillo-id').value = '';
        this.ponerVistaPrevia('');
        document.getElementById('titulo-modal-platillo').textContent = id ? 'Editar platillo' : 'Agregar platillo';

        if (id) {
            const r = await peticion('obtener_platillo', null, '&id=' + encodeURIComponent(id));
            if (!r.ok) return aviso(r.mensaje, 'error');
            const p = r.platillo;
            // .value y .checked son seguros: el navegador no interpreta HTML ahí.
            document.getElementById('platillo-id').value = p.id;
            document.getElementById('platillo-nombre').value = p.nombre;
            document.getElementById('platillo-descripcion').value = p.descripcion;
            document.getElementById('platillo-precio').value = p.precio;
            document.getElementById('platillo-categoria').value = p.categoria_id;
            document.getElementById('platillo-comida').checked = Number(p.en_comida_del_dia) === 1;
            if (Number(p.tiene_imagen) === 1) {
                this.ponerVistaPrevia('../imagen.php?id=' + p.id + '&v=' + p.imagen_version);
            }
        }
        this.modal.show();
    },

    ponerVistaPrevia(url) {
        const img = document.getElementById('vista-previa-img');
        img.src = url;
        img.classList.toggle('d-none', !url);
        document.getElementById('vista-previa-texto').classList.toggle('d-none', !!url);
    },

    // Vista previa local de la foto elegida (todavía no se sube).
    // Esta revisión es solo para avisar rápido: la validación real la hace PHP.
    vistaPrevia(input) {
        mostrarError('platillo-error', '');
        const archivo = input.files[0];
        if (!archivo) return this.ponerVistaPrevia('');

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type)) {
            input.value = '';
            return mostrarError('platillo-error', 'Solo se permiten fotos JPG, PNG o WebP.');
        }
        if (archivo.size > 5 * 1024 * 1024) {
            input.value = '';
            return mostrarError('platillo-error', 'La foto pesa más de 5 MB.');
        }
        this.ponerVistaPrevia(URL.createObjectURL(archivo));
    },

    async guardar(ev) {
        ev.preventDefault();
        const form = ev.target;
        mostrarError('platillo-error', '');

        // Validación rápida en el navegador (el servidor vuelve a validar todo).
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const boton = document.getElementById('btn-guardar-platillo');
        boton.disabled = true;
        boton.textContent = 'Guardando…';

        const r = await peticion('guardar_platillo', new FormData(form));

        boton.disabled = false;
        boton.textContent = 'Guardar';
        if (!r.ok) return mostrarError('platillo-error', r.mensaje);

        this.modal.hide();
        aviso(r.mensaje);
        this.cargar();
    },
};

// =====================================================================
//  CATEGORÍAS
// =====================================================================

const Categorias = {
    modal: null,

    iniciar() {
        this.modal = new bootstrap.Modal(document.getElementById('modal-categoria'));
        this.cargar();
        document.getElementById('btn-agregar-categoria').addEventListener('click', () => this.abrirModal());
        document.getElementById('form-categoria').addEventListener('submit', (ev) => this.guardar(ev));

        const lista = document.getElementById('lista-categorias');
        lista.addEventListener('click', (ev) => this.clicEnFila(ev));
        lista.addEventListener('change', (ev) => this.cambioEnFila(ev));
    },

    async cargar() {
        const r = await peticion('listar_categorias');
        if (!r.ok) return aviso(r.mensaje, 'error');
        document.getElementById('lista-categorias').innerHTML = r.html;
    },

    abrirModal(id = '', nombre = '') {
        mostrarError('categoria-error', '');
        document.getElementById('categoria-id').value = id;
        document.getElementById('categoria-nombre').value = nombre;
        document.getElementById('titulo-modal-categoria').textContent = id ? 'Editar categoría' : 'Agregar categoría';
        this.modal.show();
    },

    async guardar(ev) {
        ev.preventDefault();
        const form = ev.target;
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        const r = await peticion('guardar_categoria', new FormData(form));
        if (!r.ok) return mostrarError('categoria-error', r.mensaje);
        this.modal.hide();
        aviso(r.mensaje);
        this.cargar();
    },

    async clicEnFila(ev) {
        const boton = ev.target.closest('button[data-accion]');
        if (!boton) return;
        const fila = boton.closest('tr');
        const id = fila.dataset.id;
        const accion = boton.dataset.accion;

        if (accion === 'editar') return this.abrirModal(id, fila.dataset.nombre);

        if (accion === 'eliminar') {
            if (!confirm('¿Eliminar la categoría "' + fila.dataset.nombre + '"?')) return;
            const r = await peticion('eliminar_categoria', { id });
            aviso(r.mensaje, r.ok ? 'success' : 'error');
            if (r.ok) this.cargar();
            return;
        }

        if (accion === 'arriba' || accion === 'abajo') {
            const r = await peticion('mover_categoria', { id, direccion: accion });
            if (!r.ok) aviso(r.mensaje, 'error');
            else this.cargar();
        }
    },

    async cambioEnFila(ev) {
        const sw = ev.target;
        if (sw.dataset.accion !== 'activar') return;
        const id = sw.closest('tr').dataset.id;
        const r = await peticion('activar_categoria', { id, valor: sw.checked ? '1' : '0' });
        aviso(r.mensaje, r.ok ? 'success' : 'error');
        if (!r.ok) sw.checked = !sw.checked;
    },
};

// =====================================================================
//  PEDIDOS (actualización automática cada 15 segundos)
// =====================================================================

const INTERVALO_PEDIDOS = 15000; // milisegundos
const TITULO_ORIGINAL = document.title;

// Contador rojo junto a "Pedidos" y número en la pestaña del navegador: "(2) Pedidos"
function pintarContador(nuevos) {
    const badge = document.getElementById('contador-nuevos');
    if (!badge) return;
    badge.textContent = nuevos;
    badge.classList.toggle('d-none', nuevos === 0);
    document.title = (nuevos > 0 ? '(' + nuevos + ') ' : '') + TITULO_ORIGINAL;
}

// En Platillos y Categorías solo se actualiza el contador (petición ligera).
function iniciarContador() {
    const actualizar = async () => {
        const r = await peticion('contar_nuevos');
        if (r.ok) pintarContador(r.nuevos);
    };
    actualizar();
    setInterval(actualizar, INTERVALO_PEDIDOS);
}

const Pedidos = {
    modal: null,
    idsConocidos: null,  // ids de la carga anterior, para detectar los que acaban de llegar
    cargando: false,

    iniciar() {
        this.modal = new bootstrap.Modal(document.getElementById('modal-pedido'));

        document.getElementById('filtro-estado').addEventListener('change', () => {
            this.idsConocidos = null; // con otro filtro no se compara contra la lista anterior
            this.cargar();
        });
        document.getElementById('lista-pedidos').addEventListener('click', (ev) => {
            const boton = ev.target.closest('button[data-accion="ver"]');
            if (boton) this.verDetalle(boton.closest('tr').dataset.id);
        });
        document.getElementById('detalle-pedido').addEventListener('click', (ev) => {
            const boton = ev.target.closest('button[data-estado]');
            if (boton) this.cambiarEstado(boton);
        });

        this.cargar();
        // Polling: cada 15 s se vuelve a pedir la lista al servidor.
        setInterval(() => this.cargar(), INTERVALO_PEDIDOS);
    },

    async cargar() {
        if (this.cargando) return; // si la anterior no ha terminado, no se encima otra
        this.cargando = true;
        const estado = document.getElementById('filtro-estado').value;
        const r = await peticion('listar_pedidos', null, '&estado=' + encodeURIComponent(estado));
        this.cargando = false;

        if (!r.ok) {
            document.getElementById('ultima-actualizacion').textContent = 'sin conexión, reintentando…';
            return;
        }

        document.getElementById('lista-pedidos').innerHTML = r.html; // HTML ya escapado por PHP

        // Resalta los que no estaban en la carga anterior (no en la primera carga).
        if (this.idsConocidos) {
            const llegados = r.ids.filter((id) => !this.idsConocidos.has(id));
            llegados.forEach((id) => {
                document.querySelector('.fila-pedido[data-id="' + id + '"]')?.classList.add('recien-llegado');
            });
            if (llegados.length === 1) aviso('¡Llegó un pedido nuevo!');
            if (llegados.length > 1) aviso('¡Llegaron ' + llegados.length + ' pedidos nuevos!');
        }
        this.idsConocidos = new Set(r.ids);

        pintarContador(r.nuevos);
        document.getElementById('ultima-actualizacion').textContent = 'última: ' + r.hora;
    },

    async verDetalle(id) {
        const r = await peticion('detalle_pedido', null, '&id=' + encodeURIComponent(id));
        if (!r.ok) return aviso(r.mensaje, 'error');
        document.getElementById('titulo-modal-pedido').textContent = 'Pedido #' + id;
        document.getElementById('detalle-pedido').innerHTML = r.html; // HTML ya escapado por PHP
        this.modal.show();
    },

    async cambiarEstado(boton) {
        const { id, estado } = boton.dataset;
        if (estado === 'cancelado' && !confirm('¿Cancelar el pedido #' + id + '?')) return;

        document.querySelectorAll('#detalle-pedido button[data-estado]').forEach((b) => (b.disabled = true));
        const r = await peticion('estado_pedido', { id, estado });
        aviso(r.mensaje, r.ok ? 'success' : 'error');

        // Se vuelve a pedir el detalle y la lista para mostrar el estado real.
        await this.verDetalle(id);
        this.cargar();
    },
};

// =====================================================================
//  ARRANQUE: según qué elementos existan en la página
// =====================================================================

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('form-login')) iniciarLogin();
    iniciarSalir();
    if (document.getElementById('lista-platillos')) Platillos.iniciar();
    if (document.getElementById('lista-categorias')) Categorias.iniciar();

    // En la página de pedidos, la lista ya actualiza el contador; en las demás, solo el contador.
    if (document.getElementById('lista-pedidos')) Pedidos.iniciar();
    else if (document.getElementById('contador-nuevos')) iniciarContador();
});
