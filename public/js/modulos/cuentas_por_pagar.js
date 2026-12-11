/**
 * cuentas_por_pagar.js
 * Módulo de Cuentas por Pagar — lógica del cliente
 */

'use strict';

/* ════════════════════════════════════════════════════
   ESTADO GLOBAL
════════════════════════════════════════════════════ */
let CXP_datos         = [];   // filas completas recibidas del servidor
let CXP_filtradoLocal = [];   // filas tras filtro local de texto
let CXP_catalogos     = { puntos: [], conceptos: [], formas: [] };
let CXP_catalogosCargados = false;
let CXP_agrupado      = false;          // vista agrupada por proveedor
let CXP_vista         = 'detalle';      // 'detalle' | 'agrupado' (por proveedor) | 'antiguedad'
// Consolidado por RUC (fase 1, solo lectura): lo confirma el servidor en cada carga.
// Las filas de OTRO establecimiento (r.es_hermana) no se pagan desde aquí.
let CXP_consolidado   = false;

// ¿Ya se consultó el listado al menos una vez? Al entrar al módulo NO se carga nada: el
// usuario elige sus filtros y presiona "Mostrar"; recién ahí se consulta al servidor.
let CXP_cargado       = false;
/* ════════════════════════════════════════════════════
   ORDEN DE LA TABLA
   Columnas ordenables al hacer clic en la cabecera. La clave es la misma que el
   `data-sort` del <th> y la que manda al servidor en `orden_col`: tiene que existir
   igual en CuentasPorPagarRepository::ordenColumnas(), que es quien ordena el Excel
   y el PDF. El orden por defecto (proveedor A-Z) y los desempates también son los
   mismos que allá, para que reordenar aquí y recargar den la misma lista.
════════════════════════════════════════════════════ */
const CXP_ORDEN = {
    numero_documento:  { tipo: 'texto'  },
    tipo_fuente:       { tipo: 'texto'  },
    proveedor_nombre:  { tipo: 'texto'  },
    fecha_emision:     { tipo: 'fecha'  },
    fecha_vencimiento: { tipo: 'fecha'  },
    total:             { tipo: 'numero' },
    total_pagado:      { tipo: 'numero' },
    // Columna "NC/Ret.": notas de crédito + retenciones − notas de débito
    nc_ret:            { tipo: 'numero', valor: r =>
        (parseFloat(r.total_nc) || 0) + (parseFloat(r.total_retenido) || 0) - (parseFloat(r.total_nd) || 0) },
    saldo:             { tipo: 'numero' },
    dias_vencido:      { tipo: 'numero' },
};
const CXP_ORDEN_DEFECTO    = ['proveedor_nombre', 'ASC'];
const CXP_ORDEN_DESEMPATES = { fecha_vencimiento: 'ASC', numero_documento: 'ASC' };

/* El orden vive en los hidden del formulario de filtros: así viaja tal cual en la
   consulta del listado y en las exportaciones. */
function CXP_getOrden() {
    return [
        document.getElementById('cxp-orden-col')?.value || '',
        (document.getElementById('cxp-orden-dir')?.value || 'ASC').toUpperCase()
    ];
}

function CXP_setOrden(col, dir) {
    const inpCol = document.getElementById('cxp-orden-col');
    const inpDir = document.getElementById('cxp-orden-dir');
    if (inpCol) inpCol.value = col;
    if (inpDir) inpDir.value = dir;
}

/* Reordena en el navegador las filas ya cargadas (el listado no es paginado y su
   consulta es cara: no vale la pena volver al servidor solo por reordenar). */
function CXP_aplicarOrden(filas) {
    if (!window.CMG_OrdenTabla) return filas;
    const [col, dir] = CXP_getOrden();
    return window.CMG_OrdenTabla.ordenar(filas, CXP_ORDEN, CXP_ORDEN_DEFECTO, col, dir, CXP_ORDEN_DESEMPATES);
}

/* Alcance elegido en el filtro (el select solo existe cuando la empresa activa es la matriz). */
function CXP_getAlcance() {
    return document.getElementById('cxp-alcance')?.value || 'ESTABLECIMIENTO';
}

// Fase 2 del consolidado: pago de un documento de OTRO establecimiento desde la matriz.
// El egreso se registra en los libros de esa empresa, con SUS series, conceptos y formas.
let CXP_pagoEmpresa = 0;             // empresa dueña del documento en el modal de pago (0 = la activa)
let CXP_catUso      = null;          // catálogo en uso en el modal (propio o de la hermana)
const CXP_catalogosPorEmpresa = {};  // caché de catálogos por establecimiento hermano

/* Catálogos (series, conceptos, formas de pago) de otro establecimiento del grupo RUC. */
async function CXP_cargarCatalogosDe(idEmpresa) {
    if (CXP_catalogosPorEmpresa[idEmpresa]) return CXP_catalogosPorEmpresa[idEmpresa];
    const r = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/getCatalogosPagoAjax?id_empresa=${idEmpresa}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await r.json();
    if (!data.ok) throw new Error(data.error || 'No se pudieron cargar los catálogos del establecimiento.');
    return (CXP_catalogosPorEmpresa[idEmpresa] = {
        puntos:    data.puntos    || [],
        conceptos: data.conceptos || [],
        formas:    data.formas    || [],
    });
}

/* ════════════════════════════════════════════════════
   INICIALIZACIÓN
════════════════════════════════════════════════════ */
document.addEventListener('DOMContentLoaded', () => {
    // Al entrar NO se consulta nada: el listado se carga solo cuando el usuario
    // presiona "Mostrar" (ver CXP_cargado / CXP_recargar).
    CXP_initOrden();
    CXP_aplicarFavoritos();
    CXP_estadoInicial();
    // Con muchas filas, los títulos quedan fijos bajo la tarjeta de control y el TOTAL pegado al pie de la ventana.
    if (window.CMG_cabeceraFija) CMG_cabeceraFija(document.getElementById('tabla-cxp'), { pie: 'tr.cxp-mayor-total' });
    CXP_cargarCatalogos();
    CXP_initBuscadorProveedores();
});

/* Valores favoritos (estrella junto a cada filtro, PreferenciasHelper::renderEstrellaFavorito):
   Estado, Tipo, Vencimiento según, Establecimientos y los tramos de la vista Por antigüedad.
   Se ponen al entrar y al presionar "Limpiar". Solo en los filtros de este módulo: el
   modal de pago tiene sus propios favoritos. */
function CXP_aplicarFavoritos() {
    if (typeof aplicarFavoritosModal !== 'function') return;
    aplicarFavoritosModal('#form-filtros-cxp');
    aplicarFavoritosModal('#cxp-tramos-wrap');
}

/* Cabeceras clicables: alternan la dirección, guardan la preferencia del usuario
   (sin recargar la página, que perdería los filtros) y repintan la tabla. */
function CXP_initOrden() {
    if (!window.CMG_OrdenTabla) return;
    window.CMG_OrdenTabla.engancharCabeceras({
        modulo:     RUTA_MODULO_CXP,
        contenedor: '#cxp-thead',
        getOrden:   CXP_getOrden,
        setOrden:   CXP_setOrden,
        onSort:     () => {
            CXP_datos         = CXP_aplicarOrden(CXP_datos);
            CXP_filtradoLocal = CXP_aplicarOrden(CXP_filtradoLocal);
            CXP_renderTabla(CXP_filtradoLocal);
        }
    });
}

/* ════════════════════════════════════════════════════
   CARGAR DATOS PRINCIPALES
════════════════════════════════════════════════════ */
/* Mensaje de la tabla mientras no se haya aplicado ningún filtro (al entrar al módulo). */
function CXP_estadoInicial() {
    const tbody = document.getElementById('cxp-tbody');
    if (tbody) {
        tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-5 text-muted">
            <i class="bi bi-funnel fs-3 d-block mb-2 text-primary opacity-50"></i>
            Elija los filtros y presione <span class="fw-semibold text-primary">Mostrar</span> para ver las cuentas por pagar.
        </td></tr>`;
    }
    const label = document.getElementById('cxp-count-label');
    if (label) label.textContent = '';
}

/* Recarga el listado SOLO si ya se aplicó una vez. Antes del primer "Mostrar" no se consulta
   nada al servidor: cambiar un filtro no dispara la carga. */
function CXP_recargar() {
    if (CXP_cargado) CXP_cargar();
}

/* Columnas de la tabla según la vista (para el colspan de los mensajes). */
function CXP_nCols() {
    // Por antigüedad: [chevron] Proveedor | Docs | Por vencer | tramos… | Más de N | Total
    if (CXP_vista === 'antiguedad') return 5 + CXP_tramos().length;
    // Detallado: las columnas que la empresa dejó visibles + Acciones. Por proveedor: 9.
    return CXP_agrupado ? 9 : CXP_colsDetalle().length + 1;
}

/* ════════════════════════════════════════════════════
   COLUMNAS DEL DETALLADO (personalización por empresa)
   El administrador decide con el botón «Personalizar» qué columnas muestra la vista
   Detallado. Llegan en window.CXP_COLUMNAS: todas las del catálogo
   (App\Helpers\ColumnasReporte), en orden, con `visible` (lo que eligió la empresa) y
   `defecto` (lo que se ve sin personalizar). Las demás vistas no cambian.
════════════════════════════════════════════════════ */
const CXP_COLS = Array.isArray(window.CXP_COLUMNAS) ? window.CXP_COLUMNAS : [];

function CXP_colsDetalle() {
    return CXP_COLS.filter(c => c.visible);
}

/* ¿La empresa cambió las columnas del Detallado? Sin cambios se usa la cabecera de siempre. */
function CXP_detallePersonalizado() {
    return CXP_COLS.some(c => !!c.visible !== !!c.defecto);
}

/* colgroup, thead y ancho mínimo de la tabla para las columnas visibles del Detallado. */
function CXP_cabeceraDetalle() {
    const cols  = CXP_colsDetalle();
    const extra = { documento: 'ps-2', saldo: 'pe-2 fw-bold' };
    let cg = '', th = '', ancho = 80, flexible = false;
    for (const c of cols) {
        if (c.px) { cg += `<col style="width:${c.px}px;">`; ancho += c.px; }
        else      { cg += '<col>'; flexible = true; }
        const cls = [extra[c.clave] ? (c.clase + ' ' + extra[c.clave]).trim() : c.clase, c.sort ? 'sortable-header' : ''].filter(Boolean).join(' ');
        th += c.sort
            ? `<th class="${cls}" data-sort="${cxpEsc(c.sort)}" role="button" title="${cxpEsc(c.tip || 'Ordenar')}">${cxpEsc(c.titulo)} <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>`
            : `<th${cls ? ` class="${cls}"` : ''}${c.tip ? ` title="${cxpEsc(c.tip)}"` : ''}>${cxpEsc(c.titulo)}</th>`;
    }
    return {
        cg: cg + '<col style="width:80px;">',
        th: `<tr>${th}<th class="text-center">Acciones</th></tr>`,
        minWidth: ancho + (flexible ? 200 : 0),
    };
}

/* Tras guardar en «Personalizar»: se toman las columnas nuevas y se repinta la tabla con los
   datos que ya están en pantalla (no hace falta volver a consultar). */
document.addEventListener('reportePersonalizado', function (e) {
    const vistas  = e.detail && e.detail.vistas;
    const detalle = Array.isArray(vistas) ? vistas.find(v => v.vista === 'DETALLE') : null;
    if (!detalle) return;
    const visibles = {};
    detalle.columnas.forEach(c => { visibles[c.clave] = !!c.pantalla; });
    CXP_COLS.forEach(c => { if (c.clave in visibles) c.visible = visibles[c.clave]; });
    CXP_renderTabla(CXP_filtradoLocal);
});

/* Borra de la pantalla los datos de la consulta anterior: tabla, tarjetas, contador y
   filtro local. Así nunca se ven cifras que no corresponden a los filtros puestos
   (mientras carga la consulta nueva, si falla, o al cambiar un filtro que espera a
   "Mostrar", como las fechas). Gemelo de CXC_limpiarPantalla. */
function CXP_limpiarPantalla() {
    CXP_datos         = [];
    CXP_filtradoLocal = [];
    CXP_proveedoresMarcados.clear();
    CXP_docsMarcados.clear();
    CXP_actualizarSelProveedores();
    CXP_actualizarStats({});
    const estabWrap = document.getElementById('cxp-stat-estab-wrap');
    if (estabWrap) estabWrap.hidden = true;
    const buscador = document.getElementById('cxp-buscador');
    if (buscador) buscador.value = '';
    const label = document.getElementById('cxp-count-label');
    if (label) label.textContent = '';
}

/* Filtro que no consulta solo (fechas): limpia la pantalla y deja el aviso de presionar
   Mostrar, en vez de seguir mostrando la consulta anterior. */
function CXP_filtroCambiado() {
    if (!CXP_cargado) return;
    CXP_cargado = false;
    CXP_limpiarPantalla();
    CXP_renderTabla([]);
}

/* Número de la última consulta: una respuesta que llega después de otra consulta más
   nueva (el usuario cambió otro filtro) se descarta y no pisa a la nueva. */
let CXP_consultaActual = 0;

async function CXP_cargar() {
    CXP_cargado = true;
    const miConsulta = ++CXP_consultaActual;
    CXP_limpiarPantalla();
    const tbody = document.getElementById('cxp-tbody');
    tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Cargando…</td></tr>`;

    const params = new URLSearchParams({
        accion:      'generarAjax',
        estado:      document.getElementById('cxp-estado')?.value       || 'PENDIENTES',
        tipo_fuente: document.getElementById('cxp-tipo')?.value         || '',
        fecha_desde: document.getElementById('cxp-fecha-desde')?.value  || '',
        fecha_hasta: document.getElementById('cxp-fecha-hasta')?.value  || '',
        vencimiento: document.getElementById('cxp-vencimiento')?.value  || 'DOCUMENTO',
        id_proveedor:CXP_getProveedoresSeleccionados(),
        alcance:     CXP_getAlcance(),
        // El servidor devuelve las filas ya ordenadas (mismas reglas que aquí)
        orden_col:   CXP_getOrden()[0],
        orden_dir:   CXP_getOrden()[1],
    });

    try {
        const r = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/generarAjax?${params}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await r.json();
        // Llegó tarde: ya se pidió otra consulta con otros filtros (o se limpió la pantalla).
        if (miConsulta !== CXP_consultaActual || !CXP_cargado) return;

        if (!data.ok) {
            tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-4 text-danger"><i class="bi bi-exclamation-triangle me-2"></i>${cxpEsc(data.error || 'Error al cargar')}</td></tr>`;
            return;
        }

        CXP_datos = data.filas || [];
        CXP_filtradoLocal = [...CXP_datos];

        // El servidor decide si el consolidado procede (solo desde la matriz)
        CXP_consolidado = !!data.consolidado;
        const estabWrap = document.getElementById('cxp-stat-estab-wrap');
        if (estabWrap) {
            estabWrap.hidden = !CXP_consolidado;
            document.getElementById('cxp-stat-estab').textContent = data.establecimientos || 1;
        }

        CXP_actualizarStats(data.stats || {});
        CXP_renderTabla(CXP_filtradoLocal);

    } catch (e) {
        if (miConsulta !== CXP_consultaActual || !CXP_cargado) return;
        tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-4 text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Error de conexión</td></tr>`;
        console.error('[CXP]', e);
    }
}

/* ════════════════════════════════════════════════════
   ESTADÍSTICAS
════════════════════════════════════════════════════ */
function CXP_actualizarStats(s) {
    document.getElementById('cxp-stat-docs').textContent     = s.total_docs     || 0;
    document.getElementById('cxp-stat-saldo').textContent    = CXP_fmt(s.total_saldo   || 0);
    document.getElementById('cxp-stat-vencido').textContent  = CXP_fmt(s.total_vencido || 0);
    document.getElementById('cxp-stat-aldia').textContent    = CXP_fmt(s.total_al_dia  || 0);
    document.getElementById('cxp-stat-dvencidos').textContent= s.docs_vencidos  || 0;
}

/* ════════════════════════════════════════════════════
   RENDER TABLA
════════════════════════════════════════════════════ */
function CXP_renderTabla(filas) {
    const tbody = document.getElementById('cxp-tbody');
    const label = document.getElementById('cxp-count-label');

    // Las columnas dependen de la vista: la de "Por proveedor" muestra otro detalle.
    CXP_renderCabecera();

    // Todavía sin aplicar: la tabla muestra la invitación a filtrar, no "sin resultados".
    if (!CXP_cargado) { CXP_estadoInicial(); return; }

    if (!filas.length) {
        label.textContent = '0 registros';
        tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-5 text-muted">
            <i class="bi bi-credit-card fs-3 d-block mb-2 text-primary opacity-40"></i>
            No se encontraron cuentas por pagar con los filtros aplicados.
        </td></tr>`;
        return;
    }

    if (CXP_vista === 'antiguedad') { CXP_renderAntiguedad(filas); return; }
    if (CXP_agrupado) { CXP_renderAgrupado(filas); return; }

    label.textContent = filas.length + ' registros';
    let html = '';
    for (const r of filas) html += CXP_filaHtml(r);
    html += CXP_filaTotalDetalle(filas);
    tbody.innerHTML = html;
    CXP_actualizarSelProveedores();   // estado del «Todos» de documentos
}

/* Fila TOTAL al final de la vista Detallado: suma de las columnas de importe visibles,
   con los mismos valores que el PDF y el Excel (ver valoresDetalle() del controlador: la
   ND del proveedor resta en NC/Ret. y en Pag./Ret/NC). La etiqueta ocupa las celdas
   anteriores a la primera columna de importe. Clase cxp-mayor-total: CMG_cabeceraFija la
   deja pegada al pie de la ventana, como en las otras vistas. */
function CXP_filaTotalDetalle(filas) {
    const s = { total: 0, abonos: 0, nc: 0, nd: 0, retenciones: 0, nc_ret: 0, descontado: 0, saldo: 0 };
    for (const r of filas) {
        const abonos = parseFloat(r.total_pagado)   || 0;
        const nc     = parseFloat(r.total_nc)       || 0;
        const nd     = parseFloat(r.total_nd)       || 0;
        const ret    = parseFloat(r.total_retenido) || 0;
        s.total       += parseFloat(r.total) || 0;
        s.abonos      += abonos;
        s.nc          += nc;
        s.nd          += nd;
        s.retenciones += ret;
        s.nc_ret      += nc + ret - nd;
        s.descontado  += abonos + nc + ret - nd;
        s.saldo       += parseFloat(r.saldo) || 0;
    }
    const cols = CXP_colsDetalle();
    const n = filas.length;
    let primera = cols.findIndex(c => c.clave in s);
    if (primera < 0) primera = cols.length;   // sin columnas de importe: solo la etiqueta

    const celda = clave => {
        const v = s[clave];
        if (clave === 'saldo') return `<td class="text-end pe-2" style="font-size:.85rem;white-space:nowrap;color:${v > 0.001 ? '#dc3545' : '#198754'};">$${CXP_fmt(v)}</td>`;
        const verde = (clave === 'abonos' || clave === 'descontado') ? ' text-success' : '';
        return `<td class="text-end${verde}" style="font-size:.82rem;white-space:nowrap;">$${CXP_fmt(v)}</td>`;
    };

    let html = primera > 0
        ? `<td colspan="${primera}" class="text-end" style="font-size:.8rem;white-space:nowrap;">TOTAL (${n} documento${n !== 1 ? 's' : ''})</td>`
        : '';
    for (let i = primera; i < cols.length; i++) {
        html += (cols[i].clave in s) ? celda(cols[i].clave) : '<td></td>';
    }
    return `<tr class="cxp-mayor-total" data-anulado="0">${html}<td></td></tr>`;
}

/* Construye una fila <tr> de la vista detallada: una celda por cada columna visible
   (CXP_colsDetalle) y, al final, la de acciones. */
function CXP_filaHtml(r) {
        const dias    = parseInt(r.dias_vencido) || 0;
        const saldo   = parseFloat(r.saldo);
        const nc      = parseFloat(r.total_nc      || 0);
        const nd      = parseFloat(r.total_nd      || 0);
        const ret     = parseFloat(r.total_retenido|| 0);
        const ncRet   = nc + ret - nd;
        const esLiq   = r.tipo_fuente === 'LIQUIDACION';
        const esImp   = r.tipo_fuente === 'IMPORTACION';
        const esSaldo = r.tipo_fuente === 'SALDO_INICIAL';
        const pagada  = saldo <= 0.001;
        // Consolidado: documento de OTRO establecimiento del RUC → solo lectura
        const esHermana  = !!r.es_hermana;
        const estabTxt   = `${r.establecimiento || ''}${r.empresa_nombre ? ' - ' + r.empresa_nombre : ''}`;
        const estabBadge = (CXP_consolidado && r.establecimiento)
            ? `<span class="badge ${esHermana ? 'bg-info bg-opacity-10 text-info border-info' : 'bg-primary bg-opacity-10 text-primary border-primary'} border border-opacity-25 me-1 fw-normal" style="font-size:.65rem;" title="${cxpEsc(estabTxt)}">${cxpEsc(r.establecimiento)}</span>`
            : '';

        // ── Badge de estado y color de fila ──
        // Vencido desde el primer día: amarillo 1-30d, rojo 31d+
        let badgeHtml, rowClass = '';
        if (pagada) {
            badgeHtml = `<span class="badge badge-pagada rounded-pill px-2" style="font-size:.68rem;">Pagada</span>`;
            rowClass  = '';
        } else if (dias > 90) {
            badgeHtml = `<span class="badge badge-vencida rounded-pill px-2" style="font-size:.68rem;">+90d vencida</span>`;
            rowClass  = 'table-danger';
        } else if (dias > 30) {
            badgeHtml = `<span class="badge badge-vencida rounded-pill px-2" style="font-size:.68rem;">Vencida ${dias}d</span>`;
            rowClass  = 'table-danger';
        } else if (dias > 0) {
            badgeHtml = `<span class="badge badge-vencida rounded-pill px-2" style="font-size:.68rem;">Vencida ${dias}d</span>`;
            rowClass  = 'table-warning';
        } else {
            badgeHtml = `<span class="badge badge-vigente rounded-pill px-2" style="font-size:.68rem;">Vigente ${-dias}d</span>`;
            rowClass  = '';
        }

        // ── Badge de origen (columna Origen) ──
        const origenBadge = esSaldo
            ? `<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 small px-2" title="Saldo inicial de apertura">Saldo inicial</span>`
            : esLiq
                ? `<span class="badge badge-liquid rounded-pill px-2">Liquidación</span>`
                : esImp
                    ? `<span class="badge badge-importacion rounded-pill px-2">Importación</span>`
                    : `<span class="badge badge-compra rounded-pill px-2">Factura</span>`;

        // ── Fechas ──
        const fEmision     = CXP_fmtFecha(r.fecha_emision);
        const fVencimiento = CXP_fmtFecha(r.fecha_vencimiento);

        // ── Color saldo ──
        const clsSaldo = pagada ? 'cxp-saldo-pagado' : (dias > 0 ? 'cxp-saldo-vencido' : 'cxp-saldo-vigente');

        // ── NC/Ret clickable ──
        const ncRetHtml = ncRet > 0.001
            ? `<a href="#" class="text-decoration-none text-muted" title="Ver detalle NC/Retenciones"
                 onclick="event.preventDefault();CXP_verAjustes(${r.id},'${r.tipo_fuente}',${nc},${nd},${ret})">
                 <small>$${CXP_fmt(ncRet)}</small>
               </a>`
            : `<small class="text-muted">—</small>`;

        // Importe o raya: las columnas que solo a veces tienen valor.
        const monto = (v, cls = '') => `<td class="text-end ${cls}" style="font-size:.78rem;">${v > 0.001 ? '$' + CXP_fmt(v) : '<span class="text-muted">—</span>'}</td>`;
        const pagado = parseFloat(r.total_pagado) || 0;

        // Una celda por clave de columna (App\Helpers\ColumnasReporte).
        const celdas = {
            documento: `
            <td class="ps-2" title="${cxpEsc(r.numero_documento)}">
                <input class="form-check-input m-0 me-1 cxp-chk" type="checkbox" value="${cxpEsc(CXP_keyDoc(r))}"
                       ${(parseInt(r.id_proveedor) || 0) ? (CXP_docsMarcados.has(CXP_keyDoc(r)) ? 'checked' : '') : 'disabled title="Sin ficha de proveedor vinculada: no se puede filtrar"'}
                       onclick="event.stopPropagation()" onchange="CXP_marcarDoc(this.value, this.checked)">
                ${estabBadge}<span class="fw-semibold" style="font-size:.79rem;">${cxpEsc(r.numero_documento)}</span>
            </td>`,
            origen: `<td class="text-center" style="white-space:nowrap;">${origenBadge}</td>`,
            proveedor: `
            <td title="${cxpEsc(r.proveedor_nombre)}" style="font-size:.8rem;">
                ${cxpEsc(r.proveedor_nombre)}
            </td>`,
            ruc: `<td style="font-size:.78rem;white-space:nowrap;">${cxpEsc(r.proveedor_ruc || '')}</td>`,
            fecha_emision: `<td class="text-center text-muted" style="font-size:.77rem;">${fEmision}</td>`,
            fecha_vencimiento: `<td class="text-center" style="font-size:.77rem;">${fVencimiento || '<span class=text-muted>—</span>'}</td>`,
            dias: `<td class="text-center" style="font-size:.78rem;">${dias > 0 ? dias : 0}</td>`,
            total: `<td class="text-end" style="font-size:.78rem;">$${CXP_fmt(r.total)}</td>`,
            abonos: `
            <td class="text-end text-success" style="font-size:.78rem;">
                ${pagado > 0 ? '$' + CXP_fmt(r.total_pagado) : '<span class="text-muted">—</span>'}
            </td>`,
            nc: monto(nc),
            nd: monto(nd),
            retenciones: monto(ret),
            nc_ret: `<td class="text-end" style="font-size:.78rem;">${ncRetHtml}</td>`,
            descontado: monto(pagado + ncRet, 'text-success'),
            saldo: `<td class="text-end pe-2 fw-bold ${clsSaldo}" style="font-size:.82rem;">$${CXP_fmt(saldo > 0 ? saldo : 0)}</td>`,
            estado: `<td class="text-center">${badgeHtml}</td>`,
        };

        return `
        <tr class="${rowClass}" style="cursor:pointer;" title="Clic para ver el detalle"
            data-id="${r.id}" data-tipo="${cxpEsc(r.tipo_fuente)}" data-hermana="${esHermana ? 1 : 0}"
            data-proveedor="${cxpEsc(r.proveedor_nombre)}" data-doc="${cxpEsc(r.numero_documento)}">
            ${CXP_colsDetalle().map(c => celdas[c.clave] || '<td></td>').join('')}
            <td class="text-center">${CXP_accionesHtml(r)}</td>
        </tr>`;
}

/* Botonera de un documento (pagar, historial). La comparten la fila detallada y la fila del
   detalle por proveedor, para no duplicar las reglas de permisos del consolidado. */
function CXP_accionesHtml(r) {
    const pagada    = (parseFloat(r.saldo) || 0) <= 0.001;
    const esHermana = !!r.es_hermana;
    const idEmpresa = parseInt(r.id_empresa) || 0;
    const estabTxt  = `${r.establecimiento || ''}${r.empresa_nombre ? ' - ' + r.empresa_nombre : ''}`;

    return `
                <div class="d-flex justify-content-center gap-1">
                    ${(!pagada && esHermana && r.puede_operar) ? `
                    <button class="btn btn-primary btn-sm py-0 px-2" style="font-size:.72rem;" title="Registrar pago en el establecimiento ${cxpEsc(estabTxt)}"
                            onclick="CXP_abrirModalPago(${r.id}, '${r.tipo_fuente}', ${idEmpresa})">
                        <i class="bi bi-cash-stack"></i>
                    </button>` : ''}
                    ${(!pagada && esHermana && !r.puede_operar) ? `
                    <button class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.72rem;" disabled
                            title="Sin permiso para registrar pagos en el establecimiento ${cxpEsc(estabTxt)}">
                        <i class="bi bi-cash-stack"></i>
                    </button>` : ''}
                    ${(!pagada && !esHermana) ? `
                    <button class="btn btn-primary btn-sm py-0 px-2" style="font-size:.72rem;" title="Registrar pago"
                            onclick="CXP_abrirModalPago(${r.id}, '${r.tipo_fuente}')">
                        <i class="bi bi-cash-stack"></i>
                    </button>` : ''}
                    <button class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.72rem;" title="Ver historial de pagos"
                            onclick="CXP_abrirHistorial(${r.id}, '${r.tipo_fuente}', '${cxpEsc(r.numero_documento)}', ${idEmpresa})">
                        <i class="bi bi-clock-history"></i>
                    </button>
                </div>`;
}

/* ════════════════════════════════════════════════════
   CABECERA DE LA TABLA SEGÚN LA VISTA
   Detallado usa las columnas de siempre. En "Por proveedor"
   el proveedor ya es la cabecera de la sección, así que su
   detalle muestra lo que hace falta dentro del proveedor:
   fecha, documento, total, NC, abonos, retenciones, saldo
   y días vencidos.
════════════════════════════════════════════════════ */
/* Copia exacta del colgroup/thead de la vista (index.php): anchos y cabeceras ordenables
   (`data-sort` = clave de CXP_ORDEN). Si se cambia allá, cambiar aquí. */
const CXP_COLS_ESTANDAR = `
    <col style="width:195px;"><col style="width:120px;"><col><col style="width:110px;">
    <col style="width:134px;"><col style="width:98px;"><col style="width:96px;">
    <col style="width:96px;"><col style="width:102px;"><col style="width:128px;"><col style="width:80px;">`;
const CXP_TH_ESTANDAR = `
    <tr>
        <th class="ps-2 sortable-header" data-sort="numero_documento" role="button" title="Ordenar por documento">Documento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-center sortable-header" data-sort="tipo_fuente" role="button" title="Ordenar por origen">Origen <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="sortable-header" data-sort="proveedor_nombre" role="button" title="Ordenar por proveedor">Proveedor <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-center sortable-header" data-sort="fecha_emision" role="button" title="Ordenar por fecha de emisión">F.Emisión <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-center sortable-header" data-sort="fecha_vencimiento" role="button" title="Ordenar por fecha de vencimiento">F.Vencimiento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-end sortable-header" data-sort="total" role="button" title="Ordenar por total">Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-end sortable-header" data-sort="total_pagado" role="button" title="Ordenar por pagado">Pagado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-end sortable-header" data-sort="nc_ret" role="button" title="Ordenar por Notas de Crédito / Retenciones">NC/Ret. <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-end pe-2 fw-bold sortable-header" data-sort="saldo" role="button" title="Ordenar por saldo">Saldo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-center sortable-header" data-sort="dias_vencido" role="button" title="Ordenar por días vencidos">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
        <th class="text-center">Acciones</th>
    </tr>`;
const CXP_COLS_MAYOR = `
    <col style="width:100px;"><col><col style="width:105px;"><col style="width:95px;">
    <col style="width:100px;"><col style="width:105px;"><col style="width:110px;">
    <col style="width:70px;"><col style="width:80px;">`;
const CXP_TH_MAYOR = `
    <tr>
        <th class="ps-2"><input class="form-check-input m-0 me-1" type="checkbox" id="cxp-chk-proveedores-all"
            title="Marcar o desmarcar todos los proveedores de la lista" onchange="CXP_marcarTodosProveedores(this.checked)">Fecha</th>
        <th>N. Documento</th>
        <th class="text-end">Total</th>
        <th class="text-end" title="Notas de crédito del proveedor">NC</th>
        <th class="text-end" title="Pagos realizados">Abonos</th>
        <th class="text-end" title="Retenciones practicadas al proveedor">Retenciones</th>
        <th class="text-end pe-2 fw-bold">Saldo</th>
        <th class="text-center" title="Días vencidos">Días</th>
        <th class="text-center">Acciones</th>
    </tr>`;

function CXP_renderCabecera() {
    const cg = document.getElementById('cxp-colgroup');
    const th = document.getElementById('cxp-thead');
    if (!cg || !th) return;
    if (CXP_vista === 'antiguedad') {
        cg.innerHTML = CXP_colsAntiguedad();
        th.innerHTML = CXP_thAntiguedad();
        return;
    }
    // Detallado con columnas personalizadas por la empresa: cabecera y ancho mínimo a medida.
    // Sin personalizar (o en "Por proveedor"), la cabecera y el ancho de siempre.
    const tabla = document.getElementById('tabla-cxp');
    if (tabla && tabla.dataset.minWidth === undefined) tabla.dataset.minWidth = tabla.style.minWidth || '';
    if (!CXP_agrupado && CXP_detallePersonalizado()) {
        const cab = CXP_cabeceraDetalle();
        cg.innerHTML = cab.cg;
        th.innerHTML = cab.th;
        if (tabla) tabla.style.minWidth = cab.minWidth + 'px';
        CXP_initOrden();
        return;
    }
    if (tabla) tabla.style.minWidth = tabla.dataset.minWidth;
    cg.innerHTML = CXP_agrupado ? CXP_COLS_MAYOR : CXP_COLS_ESTANDAR;
    th.innerHTML = CXP_agrupado ? CXP_TH_MAYOR   : CXP_TH_ESTANDAR;
    // Los <th> recién creados no tienen el clic de ordenar: se vuelven a enganchar
    // (engancharCabeceras no duplica en los que ya lo tienen y repinta las flechas).
    CXP_initOrden();
}

/* Fila de un documento dentro de la sección de su proveedor (vista "Por proveedor"):
   fecha, documento, total, NC, abonos, retenciones, saldo y días vencidos. */
function CXP_filaMayorHtml(r) {
    const dias   = parseInt(r.dias_vencido) || 0;
    const saldo  = parseFloat(r.saldo) || 0;
    const total  = parseFloat(r.total) || 0;
    const nc     = parseFloat(r.total_nc) || 0;
    const nd     = parseFloat(r.total_nd) || 0;
    const abonos = parseFloat(r.total_pagado) || 0;
    const ret    = parseFloat(r.total_retenido) || 0;
    const esHermana = !!r.es_hermana;

    let rowClass = '';
    if (saldo > 0.001 && dias > 90)      rowClass = 'table-danger';
    else if (saldo > 0.001 && dias > 30) rowClass = 'table-warning';

    // El tipo de documento no tiene columna propia: una factura de compra no lleva marca y
    // los demás sí, que son los casos que conviene distinguir de un vistazo.
    const estabTxt   = `${r.establecimiento || ''}${r.empresa_nombre ? ' - ' + r.empresa_nombre : ''}`;
    const estabBadge = (CXP_consolidado && r.establecimiento)
        ? `<span class="badge ${esHermana ? 'bg-info bg-opacity-10 text-info border-info' : 'bg-primary bg-opacity-10 text-primary border-primary'} border border-opacity-25 me-1 fw-normal" style="font-size:.65rem;" title="${cxpEsc(estabTxt)}">${cxpEsc(r.establecimiento)}</span>`
        : '';
    const tipos = { LIQUIDACION: ['LIQ', 'badge-liquid', 'Liquidación de compra'],
                    IMPORTACION: ['IMP', 'badge-importacion', 'Importación'],
                    SALDO_INICIAL: ['SI', 'badge-proxima', 'Saldo inicial de apertura'] };
    const t = tipos[r.tipo_fuente];
    const tipoBadge = t ? `<span class="badge ${t[1]} me-1 fw-normal" style="font-size:.65rem;" title="${t[2]}">${t[0]}</span>` : '';

    // La nota de débito suma al documento: se avisa junto al total para que
    // total − NC − abonos − retenciones siga cuadrando con el saldo.
    const ndTxt = nd > 0 ? ` <span class="text-muted" style="font-size:.68rem;" title="Nota de débito sumada al documento">+${CXP_fmt(nd)}</span>` : '';

    const diasTxt = dias > 0
        ? `<span class="fw-bold" style="color:#dc3545;" title="Venció el ${CXP_fmtFecha(r.fecha_vencimiento)}">${dias}</span>`
        : `<span class="text-muted" title="Vence el ${CXP_fmtFecha(r.fecha_vencimiento)}">—</span>`;

    return `
        <tr class="${rowClass}" style="cursor:pointer;" title="Clic para ver el detalle" data-id="${r.id}" data-tipo="${r.tipo_fuente}">
            <td class="ps-2" style="font-size:.78rem;white-space:nowrap;">${CXP_fmtFecha(r.fecha_emision)}</td>
            <td class="fw-semibold text-truncate" title="${cxpEsc(r.numero_documento)}" style="font-size:.8rem;">${estabBadge}${tipoBadge}${cxpEsc(r.numero_documento)}</td>
            <td class="text-end" style="font-size:.78rem;white-space:nowrap;">$${CXP_fmt(total)}${ndTxt}</td>
            <td class="text-end" style="font-size:.78rem;white-space:nowrap;">${nc > 0.001 ? '$' + CXP_fmt(nc) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end text-success" style="font-size:.78rem;white-space:nowrap;">${abonos > 0.001 ? '$' + CXP_fmt(abonos) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end" style="font-size:.78rem;white-space:nowrap;">${ret > 0.001 ? '$' + CXP_fmt(ret) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end fw-bold pe-2" style="font-size:.82rem;white-space:nowrap;color:${saldo > 0.001 ? '#dc3545' : '#198754'};">$${CXP_fmt(saldo > 0 ? saldo : 0)}</td>
            <td class="text-center" style="font-size:.78rem;white-space:nowrap;">${diasTxt}</td>
            <td class="text-center">${CXP_accionesHtml(r)}</td>
        </tr>`;
}

/* ════════════════════════════════════════════════════
   VISTA AGRUPADA POR PROVEEDOR — formato "mayor"
   El listado arranca PLEGADO: una línea por proveedor con sus
   totales. Al desplegar una, se lee como el mayor de una cuenta
   contable: los documentos del proveedor y, cerrando la sección,
   su fila de SUBTOTAL. Al final del listado, el TOTAL GENERAL.
   El PDF y el Excel salen siempre con el detalle desplegado.
════════════════════════════════════════════════════ */
/* Secciones DESPLEGADAS de la vista por proveedor: el listado arranca plegado —una línea
   por proveedor con sus totales— y el set recuerda las que el usuario abre. */
const CXP_proveedoresAbiertos = new Set();

/* Agrupa las filas por proveedor. La clave es la identificación BASE, no el texto del RUC:
   el proveedor registrado dos veces —con la cédula y con el RUC, que es esa cédula + '001'—
   cae en un solo grupo con su saldo sumado. Sin identificación se agrupa por nombre. */
function CXP_agruparPorProveedor(filas) {
    const mapa = new Map();
    for (const r of filas) {
        const key = IdentificacionTercero.claveGrupo(r.proveedor_ruc, r.proveedor_nombre || 'Sin proveedor');
        let g = mapa.get(key);
        if (!g) {
            g = { key, nombre: r.proveedor_nombre || 'Sin proveedor', ruc: r.proveedor_ruc || '', items: [],
                  total: 0, nc: 0, abonos: 0, retenciones: 0, saldo: 0 };
            mapa.set(key, g);
        }
        g.items.push(r);
        g.total       += parseFloat(r.total)          || 0;
        g.nc          += parseFloat(r.total_nc)       || 0;
        g.abonos      += parseFloat(r.total_pagado)   || 0;
        g.retenciones += parseFloat(r.total_retenido) || 0;
        g.saldo       += parseFloat(r.saldo)          || 0;
    }
    // Dentro de cada proveedor los documentos van en orden cronológico (como los movimientos
    // de un mayor); los proveedores salen en orden alfabético (A-Z), igual que el listado
    // detallado y que las exportaciones (CuentasPorPagarController::agruparPorProveedor).
    for (const g of mapa.values()) {
        g.items.sort((a, b) =>
            String(a.fecha_emision || '').localeCompare(String(b.fecha_emision || '')) ||
            String(a.numero_documento || '').localeCompare(String(b.numero_documento || '')));
    }
    const nom = g => window.CMG_OrdenTabla ? window.CMG_OrdenTabla.normalizar(g.nombre) : String(g.nombre || '').toUpperCase();
    return [...mapa.values()].sort((a, b) => (nom(a) < nom(b) ? -1 : (nom(a) > nom(b) ? 1 : 0)));
}

function CXP_renderAgrupado(filas) {
    const tbody  = document.getElementById('cxp-tbody');
    const label  = document.getElementById('cxp-count-label');
    const grupos = CXP_agruparPorProveedor(filas);
    CXP_gruposProveedor = new Map(grupos.map(g => [g.key, g]));

    label.textContent = `${filas.length} docs · ${grupos.length} proveedor${grupos.length !== 1 ? 'es' : ''}`;

    // Columnas de esta vista: Fecha | N. Documento | Total | NC | Abonos | Retenciones |
    // Saldo | Días | Acciones (ver CXP_TH_MAYOR).
    let tTotal = 0, tNc = 0, tAbonos = 0, tRet = 0, tSaldo = 0;
    let html = '';
    for (const g of grupos) {
        tTotal  += g.total;
        tNc     += g.nc;
        tAbonos += g.abonos;
        tRet    += g.retenciones;
        tSaldo  += g.saldo;

        const abierto = CXP_proveedoresAbiertos.has(g.key);
        const chev    = abierto ? 'bi-chevron-down' : 'bi-chevron-right';
        const importes = () => `
            <td class="text-end" style="font-size:.8rem;">$${CXP_fmt(g.total)}</td>
            <td class="text-end" style="font-size:.8rem;">${g.nc > 0.001 ? '$' + CXP_fmt(g.nc) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end text-success" style="font-size:.8rem;">${g.abonos > 0.001 ? '$' + CXP_fmt(g.abonos) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end" style="font-size:.8rem;">${g.retenciones > 0.001 ? '$' + CXP_fmt(g.retenciones) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end pe-2" style="font-size:.82rem;color:${g.saldo > 0.001 ? '#dc3545' : '#198754'};">$${CXP_fmt(g.saldo > 0 ? g.saldo : 0)}</td>`;

        // Cabecera del proveedor: siempre lleva sus totales, así plegada lo resume en una
        // línea. Al desplegarla salen sus documentos y se cierra con la fila de SUBTOTAL.
        html += `
        <tr class="cxp-mayor-grp" data-gkey="${cxpEsc(g.key)}" onclick="CXP_toggleProveedor(this)" style="cursor:pointer;" title="Clic para desplegar o plegar los documentos de este proveedor">
            <!-- Saldo junto al nombre: con la sección plegada se lee de inmediato lo que se le
                 debe al proveedor, sin recorrer la fila hasta la columna Saldo. El nombre se
                 recorta si no cabe, el saldo nunca (flex:0 0 auto), y el RUC pasa a la línea
                 de abajo para no competir por el ancho de la celda. -->
            <td colspan="2" class="ps-2 fw-bold" title="${cxpEsc(g.nombre)}${g.ruc ? ' · ' + cxpEsc(g.ruc) : ''} · Saldo $${CXP_fmt(g.saldo > 0 ? g.saldo : 0)}" style="font-size:.82rem;overflow:hidden;">
                <div class="d-flex align-items-center gap-1" style="min-width:0;">
                    <input class="form-check-input m-0 cxp-chk-proveedor" type="checkbox" style="flex:0 0 auto;"
                           title="Marcar el proveedor para ver solo los seleccionados" ${CXP_proveedoresMarcados.has(g.key) ? 'checked' : ''}
                           onclick="event.stopPropagation()" onchange="CXP_marcarProveedor(this.closest('tr').dataset.gkey, this.checked)">
                    <i class="bi ${chev} text-primary" style="flex:0 0 auto;"></i>
                    <span class="text-truncate">${cxpEsc(g.nombre)}</span>
                    <span class="badge rounded-pill fw-semibold ${g.saldo > 0.001 ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' : 'bg-success bg-opacity-10 text-success border border-success border-opacity-25'}"
                          style="font-size:.7rem;flex:0 0 auto;" title="Saldo pendiente con el proveedor">$${CXP_fmt(g.saldo > 0 ? g.saldo : 0)}</span>
                </div>
                ${g.ruc ? `<div class="text-muted fw-normal text-truncate" style="font-size:.68rem;line-height:1.1;">${cxpEsc(g.ruc)}</div>` : ''}
            </td>
            ${importes()}
            <td class="text-center" style="font-size:.72rem;">
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-normal" title="${g.items.length} documento${g.items.length !== 1 ? 's' : ''}">${g.items.length}</span>
            </td>
            <td></td>
        </tr>`;

        if (abierto) {
            // Sin fila de SUBTOTAL: la cabecera del proveedor ya trae sus totales y el saldo,
            // así que repetirlos al cerrar la sección solo alarga la lista. El separador
            // mantiene la sección visualmente cerrada.
            for (const r of g.items) html += CXP_filaMayorHtml(r);
            html += `<tr class="cxp-mayor-gap"><td colspan="9"></td></tr>`;
        }
    }

    html += `
        <tr class="cxp-mayor-total">
            <td colspan="2" class="text-end" style="font-size:.8rem;">TOTAL GENERAL (${grupos.length} proveedor${grupos.length !== 1 ? 'es' : ''})</td>
            <td class="text-end" style="font-size:.82rem;">$${CXP_fmt(tTotal)}</td>
            <td class="text-end" style="font-size:.82rem;">${tNc > 0.001 ? '$' + CXP_fmt(tNc) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end text-success" style="font-size:.82rem;">${tAbonos > 0.001 ? '$' + CXP_fmt(tAbonos) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end" style="font-size:.82rem;">${tRet > 0.001 ? '$' + CXP_fmt(tRet) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end pe-2" style="font-size:.85rem;color:${tSaldo > 0.001 ? '#dc3545' : '#198754'};">$${CXP_fmt(tSaldo > 0 ? tSaldo : 0)}</td>
            <td colspan="2"></td>
        </tr>`;

    tbody.innerHTML = html;
    CXP_actualizarSelProveedores();
}

/* ════════════════════════════════════════════════════
   SELECCIÓN DE PROVEEDORES (vista "Por proveedor")
   Cada proveedor lleva una casilla. «Ver solo seleccionados» pasa los marcados al filtro
   Proveedor (las mismas etiquetas que el buscador) y vuelve a consultar: la tabla, el PDF
   y el Excel salen solo con ellos. Basta un id por proveedor: el servidor suma la otra
   ficha del mismo tercero (cédula ↔ RUC, expandirProveedoresPorIdentificacion), igual que
   el grupo de la pantalla. Las marcas se borran con cada consulta.
   Mismo mecanismo que Cuentas por Cobrar (CXC_verSoloSeleccionados).
════════════════════════════════════════════════════ */
let CXP_gruposProveedor     = new Map(); // gkey -> grupo pintado en "Por proveedor"
let CXP_proveedoresMarcados = new Map(); // gkey -> { ids:[id_proveedor…], nombre }

function CXP_marcarProveedor(gkey, sel) {
    const g = CXP_gruposProveedor.get(gkey);
    if (sel && g) {
        const ids = [...new Set(g.items.map(r => parseInt(r.id_proveedor) || 0).filter(Boolean))];
        if (ids.length) CXP_proveedoresMarcados.set(gkey, { ids, nombre: g.nombre });
        else {
            // Solo saldos iniciales sin ficha de proveedor: no hay cómo filtrarlo.
            CXP_toast(`${g.nombre} no tiene ficha de proveedor vinculada: no se puede filtrar.`, 'warning');
            const chk = document.querySelector(`#cxp-tbody tr[data-gkey="${CSS.escape(gkey)}"] .cxp-chk-proveedor`);
            if (chk) chk.checked = false;
        }
    } else {
        CXP_proveedoresMarcados.delete(gkey);
    }
    CXP_actualizarSelProveedores();
}

/* Marca o desmarca los proveedores que están en la lista (respeta el texto del buscador). */
function CXP_marcarTodosProveedores(sel) {
    if (sel) {
        for (const k of CXP_gruposProveedor.keys()) CXP_marcarProveedor(k, true);
    } else {
        CXP_proveedoresMarcados.clear();
    }
    document.querySelectorAll('#cxp-tbody .cxp-chk-proveedor').forEach(chk => {
        chk.checked = CXP_proveedoresMarcados.has(chk.closest('tr').dataset.gkey);
    });
    CXP_actualizarSelProveedores();
}

/* ── Detallado: casilla por documento (dentro de la celda Documento, que es fija) ──
   Los proveedores de los documentos marcados son los que pasa «Ver solo seleccionados». */
let CXP_docsMarcados = new Set(); // "TIPO_FUENTE:id"

function CXP_keyDoc(r) {
    return `${r.tipo_fuente}:${r.id}`;
}

function CXP_marcarDoc(key, sel) {
    sel ? CXP_docsMarcados.add(key) : CXP_docsMarcados.delete(key);
    CXP_actualizarSelProveedores();
}

/* «Todos» de la cabecera de la tarjeta: marca los documentos de la lista (respeta el
   texto del buscador). Los que no tienen ficha de proveedor no se pueden filtrar. */
function CXP_marcarTodosDocs(sel) {
    for (const r of CXP_filtradoLocal) {
        if (!(parseInt(r.id_proveedor) || 0)) continue;
        sel ? CXP_docsMarcados.add(CXP_keyDoc(r)) : CXP_docsMarcados.delete(CXP_keyDoc(r));
    }
    document.querySelectorAll('#cxp-tbody .cxp-chk:not([disabled])').forEach(c => c.checked = sel);
    CXP_actualizarSelProveedores();
}

/* Proveedores elegidos según la vista: en "Por proveedor", los marcados con su casilla;
   en "Detallado", los proveedores de los documentos marcados. Clave = grupo del tercero. */
function CXP_proveedoresElegidos() {
    if (CXP_vista === 'agrupado') return CXP_proveedoresMarcados;
    const elegidos = new Map();
    if (CXP_vista !== 'detalle' || !CXP_docsMarcados.size) return elegidos;
    for (const r of CXP_datos) {
        if (!CXP_docsMarcados.has(CXP_keyDoc(r))) continue;
        const id = parseInt(r.id_proveedor) || 0;
        if (!id) continue;
        const k = IdentificacionTercero.claveGrupo(r.proveedor_ruc, r.proveedor_nombre || 'Sin proveedor');
        let p = elegidos.get(k);
        if (!p) { p = { ids: [], nombre: r.proveedor_nombre || '' }; elegidos.set(k, p); }
        if (!p.ids.includes(id)) p.ids.push(id);
    }
    return elegidos;
}

/* Botón «Ver solo seleccionados (N proveedores)» y casillas «todos» de cada vista. */
function CXP_actualizarSelProveedores() {
    const n    = CXP_proveedoresElegidos().size;
    const wrap = document.getElementById('cxp-sel-proveedores-wrap');
    // style.display y no el atributo hidden: una clase d-inline-flex (!important) le ganaría.
    if (wrap) wrap.style.display = n > 0 ? 'inline-flex' : 'none';
    const lbl = document.getElementById('cxp-sel-proveedores-n');
    if (lbl) lbl.textContent = `${n} proveedor${n !== 1 ? 'es' : ''}`;
    const all = document.getElementById('cxp-chk-proveedores-all');
    if (all) {
        const claves   = [...CXP_gruposProveedor.keys()];
        const marcados = claves.filter(k => CXP_proveedoresMarcados.has(k)).length;
        all.checked       = claves.length > 0 && marcados === claves.length;
        all.indeterminate = marcados > 0 && marcados < claves.length;
    }
    const allDocs = document.getElementById('cxp-chk-all');
    if (allDocs) {
        const marcables = CXP_filtradoLocal.filter(r => parseInt(r.id_proveedor) || 0);
        const marcados  = marcables.filter(r => CXP_docsMarcados.has(CXP_keyDoc(r))).length;
        allDocs.checked       = marcables.length > 0 && marcados === marcables.length;
        allDocs.indeterminate = marcados > 0 && marcados < marcables.length;
    }
}

/* La x junto al botón: quita todas las marcas (proveedores y documentos). */
function CXP_quitarMarcas() {
    CXP_proveedoresMarcados.clear();
    CXP_docsMarcados.clear();
    document.querySelectorAll('#cxp-tbody .cxp-chk, #cxp-tbody .cxp-chk-proveedor').forEach(c => c.checked = false);
    CXP_actualizarSelProveedores();
}

function CXP_verSoloSeleccionados() {
    const fuente = CXP_proveedoresElegidos();
    if (!fuente.size) {
        CXP_toast(CXP_vista === 'agrupado'
            ? 'Marque primero la casilla de los proveedores.'
            : 'Marque primero la casilla de los documentos de los proveedores que quiere ver.', 'info');
        return;
    }
    const elegidos = {};
    for (const p of fuente.values()) {
        for (const id of p.ids) elegidos[id] = p.nombre;
    }
    const n = fuente.size;
    // Reemplaza el filtro Proveedor: los elegidos salen del listado actual, que ya
    // respetaba los proveedores que estuvieran elegidos.
    CXP_proveedoresSeleccionados = elegidos;
    CXP_renderChipsProveedores();
    CXP_proveedoresMarcados.clear();
    CXP_docsMarcados.clear();
    CXP_toast(`Listado acotado a ${n} proveedor${n !== 1 ? 'es' : ''}. El PDF y el Excel salen con ellos.`, 'success');
    CXP_cargar();
}

/* Despliega/pliega la sección de un proveedor (el set guarda las abiertas). */
function CXP_toggleProveedor(el) {
    const k = el.getAttribute('data-gkey');
    if (CXP_proveedoresAbiertos.has(k)) CXP_proveedoresAbiertos.delete(k);
    else CXP_proveedoresAbiertos.add(k);
    CXP_renderTabla(CXP_filtradoLocal);
}

/* Cambia entre vista detallada y agrupada (llamado desde los botones de la vista). */
function CXP_setVista(modo) {
    CXP_vista    = ['detalle', 'agrupado', 'antiguedad'].includes(modo) ? modo : 'detalle';
    CXP_agrupado = (CXP_vista === 'agrupado');
    const botones = { detalle: 'cxp-btn-detalle', agrupado: 'cxp-btn-agrupado', antiguedad: 'cxp-btn-antiguedad' };
    for (const [m, id] of Object.entries(botones)) {
        const b = document.getElementById(id);
        if (!b) continue;
        b.classList.toggle('btn-primary',         m === CXP_vista);
        b.classList.toggle('btn-outline-primary', m !== CXP_vista);
    }
    const selTramos = document.getElementById('cxp-tramos-wrap');
    // style.display y no el atributo hidden: una clase d-inline-flex (!important) le ganaría.
    if (selTramos) selTramos.style.display = (CXP_vista === 'antiguedad') ? 'inline-flex' : 'none';
    const chkAllWrap = document.getElementById('cxp-chk-all-wrap');
    if (chkAllWrap) chkAllWrap.style.display = (CXP_vista === 'detalle') ? '' : 'none';
    CXP_actualizarSelProveedores();   // la selección depende de la vista (proveedores o documentos)
    CXP_renderTabla(CXP_filtradoLocal);
}

/* Valor del parámetro `vista` de las exportaciones: salen con la estructura de la vista activa. */
function CXP_vistaExport() {
    return { agrupado: 'PROVEEDOR', antiguedad: 'ANTIGUEDAD' }[CXP_vista] || '';
}

/* ════════════════════════════════════════════════════
   VISTA POR ANTIGÜEDAD
   Una línea por proveedor con su saldo pendiente repartido en
   columnas según los días vencidos (dias_vencido, que sigue el
   selector "Vencimiento según"). Al desplegar un proveedor, cada
   documento aparece en la columna que le toca. Gemelo del
   servidor: App\Helpers\AntiguedadCartera (y CXC_renderAntiguedad).
════════════════════════════════════════════════════ */
const CXP_antiguedadAbiertos = new Set();
function CXP_tramos() {
    const v = document.getElementById('cxp-tramos')?.value || '30,60,90';
    const t = [...new Set(v.split(',').map(n => parseInt(n, 10)).filter(n => n >= 1))].sort((a, b) => a - b);
    return t.length ? t : [30, 60, 90];
}
function CXP_columnasAntiguedad(tramos) {
    const cols = ['Por vencer'];
    let desde = 1;
    for (const t of tramos) { cols.push(`${desde} - ${t} días`); desde = t + 1; }
    cols.push(`Más de ${tramos[tramos.length - 1]} días`);
    return cols;
}
function CXP_columnaAntiguedad(dias, tramos) {
    if (dias <= 0) return 0;
    const i = tramos.findIndex(t => dias <= t);
    return i === -1 ? tramos.length + 1 : i + 1;
}
function CXP_colsAntiguedad() {
    const n = CXP_tramos().length + 2;
    return `<col style="width:36px;"><col><col style="width:70px;">${'<col style="width:120px;">'.repeat(n)}<col style="width:130px;">`;
}
function CXP_thAntiguedad() {
    const cols = CXP_columnasAntiguedad(CXP_tramos());
    return `<tr>
        <th class="text-center p-1"></th>
        <th class="ps-2">Proveedor</th>
        <th class="text-center">Docs.</th>
        ${cols.map((c, i) => `<th class="text-end" title="${i === 0 ? 'Saldo que aún no vence' : 'Saldo con ' + cxpEsc(c) + ' de vencido'}">${cxpEsc(c)}</th>`).join('')}
        <th class="text-end pe-2">Total</th>
    </tr>`;
}
function CXP_toggleAntiguedad(el) {
    const k = el.getAttribute('data-gkey');
    if (CXP_antiguedadAbiertos.has(k)) CXP_antiguedadAbiertos.delete(k);
    else CXP_antiguedadAbiertos.add(k);
    CXP_renderTabla(CXP_filtradoLocal);
}
function CXP_renderAntiguedad(filas) {
    const tbody  = document.getElementById('cxp-tbody');
    const label  = document.getElementById('cxp-count-label');
    const tramos = CXP_tramos();
    const nCol   = tramos.length + 2;
    // Solo lo que tiene saldo: lo pagado no envejece.
    const pendientes = filas.filter(r => (parseFloat(r.saldo) || 0) > 0);
    const grupos = CXP_agruparPorProveedor(pendientes);
    label.textContent = `${pendientes.length} docs · ${grupos.length} proveedor${grupos.length !== 1 ? 'es' : ''}`;
    if (!grupos.length) {
        tbody.innerHTML = `<tr><td colspan="${CXP_nCols()}" class="text-center py-5 text-muted">
            <i class="bi bi-hourglass-split fs-3 d-block mb-2 text-primary opacity-40"></i>
            No hay saldos pendientes con los filtros aplicados.
        </td></tr>`;
        return;
    }
    const celdas = (vals, total, negrita) => vals.map((v, i) => `
        <td class="text-end${negrita ? ' fw-semibold' : ''}" style="font-size:.8rem;${i > 0 && v > 0.004 ? 'color:#dc3545;' : ''}">
            ${v > 0.004 ? '$' + CXP_fmt(v) : '<span class="text-muted">—</span>'}</td>`).join('')
        + `<td class="text-end fw-bold pe-2" style="font-size:.82rem;">$${CXP_fmt(total)}</td>`;
    const tot = new Array(nCol).fill(0);
    let html = '';
    for (const g of grupos) {
        const vals = new Array(nCol).fill(0);
        for (const r of g.items) vals[CXP_columnaAntiguedad(parseInt(r.dias_vencido) || 0, tramos)] += parseFloat(r.saldo) || 0;
        vals.forEach((v, i) => { tot[i] += v; });
        const abierto = CXP_antiguedadAbiertos.has(g.key);
        html += `
        <tr data-gkey="${cxpEsc(g.key)}" onclick="CXP_toggleAntiguedad(this)" style="cursor:pointer;background:#f3f7fd;" title="Clic para ver los documentos del proveedor">
            <td class="text-center p-1"><i class="bi ${abierto ? 'bi-chevron-down' : 'bi-chevron-right'} text-primary"></i></td>
            <td class="fw-bold ps-2 text-truncate" style="font-size:.82rem;" title="${cxpEsc(g.nombre)}${g.ruc ? ' · ' + cxpEsc(g.ruc) : ''}">${cxpEsc(g.nombre)}
                ${g.ruc ? `<div class="text-muted fw-normal text-truncate" style="font-size:.68rem;line-height:1.1;">${cxpEsc(g.ruc)}</div>` : ''}</td>
            <td class="text-center"><span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-normal">${g.items.length}</span></td>
            ${celdas(vals, g.saldo, true)}
        </tr>`;
        if (abierto) {
            for (const r of g.items) {
                const v = new Array(nCol).fill(0);
                v[CXP_columnaAntiguedad(parseInt(r.dias_vencido) || 0, tramos)] = parseFloat(r.saldo) || 0;
                const dias = parseInt(r.dias_vencido) || 0;
                html += `
                <tr>
                    <td></td>
                    <td class="ps-4" style="font-size:.78rem;">${cxpEsc(r.numero_documento)}
                        <span class="text-muted ms-1" style="font-size:.7rem;">emisión ${CXP_fmtFecha(r.fecha_emision)} · vence ${CXP_fmtFecha(r.fecha_vencimiento)}${dias > 0 ? ` · <span style="color:#dc3545;">${dias} días vencido</span>` : ''}</span></td>
                    <td></td>
                    ${celdas(v, parseFloat(r.saldo) || 0, false)}
                </tr>`;
            }
        }
    }
    html += `
        <tr class="cxp-mayor-total">
            <td colspan="3" class="text-end" style="font-size:.8rem;">TOTAL (${grupos.length} proveedor${grupos.length !== 1 ? 'es' : ''})</td>
            ${celdas(tot, tot.reduce((a, b) => a + b, 0), true)}
        </tr>`;
    tbody.innerHTML = html;
}

/* ════════════════════════════════════════════════════
   FILTRO LOCAL
════════════════════════════════════════════════════ */
function CXP_filtrarTabla(q) {
    if (!q) {
        CXP_filtradoLocal = [...CXP_datos];
    } else {
        const l = q.toLowerCase();
        CXP_filtradoLocal = CXP_datos.filter(r =>
            (r.numero_documento  || '').toLowerCase().includes(l) ||
            (r.proveedor_nombre  || '').toLowerCase().includes(l) ||
            (r.proveedor_ruc     || '').toLowerCase().includes(l)
        );
    }
    CXP_renderTabla(CXP_filtradoLocal);
}

/* ════════════════════════════════════════════════════
   CARGAR CATÁLOGOS (puntos, conceptos, formas)
════════════════════════════════════════════════════ */
async function CXP_cargarCatalogos() {
    if (CXP_catalogosCargados) return;
    try {
        const r = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/getCatalogosPagoAjax`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await r.json();
        if (data.ok) {
            CXP_catalogos = {
                puntos:    data.puntos    || [],
                conceptos: data.conceptos || [],
                formas:    data.formas    || [],
            };
            CXP_catalogosCargados = true;
        }
    } catch (e) {
        console.error('[CXP catalogos]', e);
    }
}

/* ════════════════════════════════════════════════════
   MODAL PAGO — abrir
════════════════════════════════════════════════════ */
async function CXP_abrirModalPago(idDoc, tipoFuente, idEmpresa = 0) {
    // Consolidado (fase 2): si el documento es de OTRO establecimiento del RUC, el pago se
    // registra en ESA empresa, con sus series, conceptos, formas de pago y contabilidad.
    const filaDoc = CXP_datos.find(r => r.id == idDoc && r.tipo_fuente === tipoFuente);
    CXP_pagoEmpresa = (filaDoc && filaDoc.es_hermana) ? (parseInt(idEmpresa) || parseInt(filaDoc.id_empresa) || 0) : 0;
    const empQs = CXP_pagoEmpresa ? `&id_empresa=${CXP_pagoEmpresa}` : '';
    let cat = CXP_catalogos;
    if (CXP_pagoEmpresa) {
        try { cat = await CXP_cargarCatalogosDe(CXP_pagoEmpresa); }
        catch (e) { CXP_toast(e.message || 'No se pudieron cargar los catálogos del establecimiento.', 'danger'); return; }
    }
    CXP_catUso = cat;
    let d;
    if (tipoFuente === 'SALDO_INICIAL') {
        // Saldo inicial: tomar datos de la fila ya cargada (no hay endpoint de documento)
        const fila = CXP_datos.find(r => r.id == idDoc && r.tipo_fuente === 'SALDO_INICIAL');
        if (!fila) return;
        d = { numero_documento: fila.numero_documento, proveedor_nombre: fila.proveedor_nombre,
              importe_total: fila.total, total_pagado: fila.total_pagado, tipo_fuente: tipoFuente,
              total_retenido: 0, total_nc: 0, total_nd: 0, saldo: fila.saldo };
    } else {
        // Compra / liquidación: obtener datos en tiempo real del servidor
        try {
            const resp = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/getDocumentoParaPagoInfoAjax?id_doc=${idDoc}&tipo_fuente=${tipoFuente}${empQs}`);
            const data = await resp.json();
            if (!data.ok) { alert(data.error || 'Error al cargar el documento.'); return; }
            d = data.doc;
        } catch(e) {
            const fila = CXP_datos.find(r => r.id == idDoc && r.tipo_fuente == tipoFuente);
            if (!fila) return;
            d = { numero_documento: fila.numero_documento, proveedor_nombre: fila.proveedor_nombre,
                  importe_total: fila.total, total_pagado: fila.total_pagado, tipo_fuente: tipoFuente,
                  total_retenido: fila.total_retenido || 0, total_nc: 0, total_nd: 0, saldo: fila.saldo };
        }
    }

    const saldo  = Math.max(0, parseFloat(d.saldo));
    const pagado = saldo <= 0.001;

    // Campos ocultos
    document.getElementById('pago-id-doc').value      = idDoc;
    document.getElementById('pago-tipo-fuente').value = tipoFuente;

    // Panel de info del documento
    document.getElementById('pago-nro-doc').textContent   = d.numero_documento;
    document.getElementById('pago-proveedor').textContent = d.proveedor_nombre || '';
    document.getElementById('pago-total-doc').textContent = CXP_fmt(d.importe_total);
    document.getElementById('pago-ya-pagado').textContent = CXP_fmt(d.total_pagado);
    document.getElementById('pago-retenido').textContent  = CXP_fmt(d.total_retenido || 0);
    // NC/ND: solo aplica para COMPRA; en LIQUIDACION/IMPORTACION mostrar 0
    const ncNdVal = parseFloat(d.total_nc || 0) - parseFloat(d.total_nd || 0);
    const lblNcNd = document.getElementById('pago-nc-nd-label');
    if (lblNcNd) lblNcNd.textContent = (d.tipo_fuente === 'LIQUIDACION' || d.tipo_fuente === 'IMPORTACION') ? 'NC/ND' : 'NC - ND';
    document.getElementById('pago-nc-nd').textContent    = CXP_fmt(ncNdVal);
    document.getElementById('pago-saldo-pend').textContent = CXP_fmt(saldo);

    // Mostrar formulario o alerta de pagado
    document.getElementById('pago-form-body').classList.toggle('d-none', pagado);
    document.getElementById('pago-alert-pagada').classList.toggle('d-none', !pagado);
    document.getElementById('btn-guardar-pago').classList.toggle('d-none', pagado);

    if (!pagado) {
        // Resetear campos
        const elMonto = document.getElementById('pago-monto');
        elMonto.value = saldo.toFixed(2);
        elMonto.max   = saldo.toFixed(2);
        document.getElementById('pago-fecha').value         = CMG_fechaLocal();
        document.getElementById('pago-observaciones').value = '';
        document.getElementById('pago-secuencial').value    = '';
        document.getElementById('pago-secuencial').classList.remove('border-warning','text-warning');

        // Serie / punto de emisión
        const selPunto = document.getElementById('pago-punto-emision');
        const pts = cat.puntos;
        // El servidor ya manda solo las series activas; si no queda ninguna se dice por qué,
        // en vez de dejar un "— Seleccione —" vacío.
        selPunto.innerHTML = pts.length
            ? '<option value="">— Seleccione —</option>'
              + pts.map(p => `<option value="${p.id_punto}">${p.cod_establecimiento}-${p.codigo_punto}</option>`).join('')
            : '<option value="">Sin series activas</option>';
        if (pts.length === 1) {
            selPunto.selectedIndex = 1;
            CXP_cargarSecuencial(pts[0].id_punto);
        }

        // Concepto de egreso — filtrado y bloqueo por tipo de documento
        const selConc = document.getElementById('pago-concepto');
        const cons = cat.conceptos;

        // tipo_fuente viene como 'COMPRA' o 'LIQUIDACION' desde el servidor
        const compTipoFuente = (tipoFuente || '').toUpperCase();

        // Filtrar: primero los que coinciden exactamente, luego los GENERAL como opciones adicionales
        const consExactos  = cons.filter(c => (c.comportamiento || '').toUpperCase() === compTipoFuente);
        const consGenerales = cons.filter(c => (c.comportamiento || 'GENERAL').toUpperCase() === 'GENERAL');
        const consVisibles  = consExactos.length > 0 ? consExactos : (consGenerales.length > 0 ? consGenerales : cons);

        selConc.innerHTML = consVisibles.map(c => `<option value="${c.id}">${cxpEsc(c.nombre)}</option>`).join('');

        // Si hay exactamente un concepto que corresponde al tipo → bloquearlo
        if (consVisibles.length === 1) {
            selConc.value    = consVisibles[0].id;
            selConc.disabled = true;
            selConc.title    = `Concepto asignado automáticamente para ${compTipoFuente}`;
        } else {
            selConc.disabled = false;
            selConc.title    = '';
            // Preseleccionar el primero con comportamiento exacto si lo hay
            const cDef = consExactos[0] || consGenerales[0] || null;
            if (cDef) selConc.value = cDef.id;
        }

        // Forma de pago
        const selForma = document.getElementById('pago-forma');
        const fps = cat.formas;
        selForma.innerHTML = fps.length
            ? fps.map(f => `<option value="${f.id}" data-tipo="${(f.tipo||'').toUpperCase()}">${cxpEsc(f.nombre)}</option>`).join('')
            : '<option value="">Sin formas de pago configuradas</option>';

        // Reset campos bancarios
        const elTipoOp = document.getElementById('pago-tipo-op');
        const elNumOp  = document.getElementById('pago-num-op');
        const elFC     = document.getElementById('pago-fecha-cobro');
        const divFC    = document.getElementById('pago-div-fecha-cobro');
        if (elTipoOp) elTipoOp.value = 'TRANSFERENCIA';
        if (elNumOp)  elNumOp.value  = '';
        if (elFC)     elFC.value     = '';
        if (divFC)    divFC.classList.add('d-none');
        CXP_toggleBancoDatos(selForma.value);

        const msgErr = document.getElementById('pago-msg-error');
        if (msgErr) msgErr.classList.add('d-none');
    }

    // Aviso: el pago va a los libros de otro establecimiento (consolidado, fase 2)
    const avisoEst = document.getElementById('pago-aviso-establecimiento');
    if (avisoEst) {
        avisoEst.hidden = !CXP_pagoEmpresa;
        if (CXP_pagoEmpresa && filaDoc) {
            avisoEst.innerHTML = `<i class="bi bi-diagram-3 me-1"></i>Este pago se registra en el establecimiento `
                + `<strong>${cxpEsc(filaDoc.establecimiento || '')} - ${cxpEsc(filaDoc.empresa_nombre || '')}</strong>: `
                + `el egreso, su secuencial y su contabilidad pertenecen a esa empresa.`;
        }
    }

    new bootstrap.Modal(document.getElementById('modalPago')).show();
}

/* Carga el siguiente secuencial de egreso para el punto seleccionado */
async function CXP_cargarSecuencial(idPunto) {
    const el = document.getElementById('pago-secuencial');
    if (!el) return;
    if (!idPunto) { el.value = ''; return; }
    el.value = '…';
    // La fecha viaja siempre: si Egresos está configurado para numerar por fecha de emisión
    // (Empresa → Secuenciales), el número depende del periodo al que pertenece esa fecha.
    const fecha = document.getElementById('pago-fecha')?.value || '';
    try {
        const r = await fetch(
            `${BASE_URL}/${RUTA_MODULO_CXP}/getSecuencialAjax?id_punto_emision=${idPunto}&fecha=${encodeURIComponent(fecha)}${CXP_pagoEmpresa ? '&id_empresa=' + CXP_pagoEmpresa : ''}`,
            { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
        );
        const data = await r.json();
        if (data.ok) {
            el.value = data.formateado || String(data.secuencial).padStart(9, '0');
            el.classList.toggle('border-warning', !!data.es_gap);
            el.classList.toggle('text-warning',   !!data.es_gap);
        } else {
            el.value = '—';
        }
    } catch {
        el.value = '—';
    }
}

function CXP_toggleBancoDatos(idForma) {
    const divBanco = document.getElementById('pago-div-banco');
    if (!divBanco) return;
    const fp   = (CXP_catUso || CXP_catalogos).formas.find(f => f.id == idForma);
    const tipo = fp ? (fp.tipo || '').toUpperCase() : '';
    const esBanco = tipo === 'BANCO';
    divBanco.classList.toggle('d-none', !esBanco);
    if (esBanco) {
        const sel = document.getElementById('pago-tipo-op');
        if (sel) CXP_toggleTipoOp(sel.value);
    } else {
        // Limpiar campos bancarios al ocultar
        const elNum = document.getElementById('pago-num-op');
        const elFC  = document.getElementById('pago-fecha-cobro');
        if (elNum) elNum.value = '';
        if (elFC)  elFC.value  = '';
        const divFC = document.getElementById('pago-div-fecha-cobro');
        if (divFC) divFC.classList.add('d-none');
    }
}

/* Muestra/oculta campos según tipo de operación bancaria */
function CXP_toggleTipoOp(tipo) {
    const lblNum = document.getElementById('pago-lbl-num-op');
    const elNum  = document.getElementById('pago-num-op');
    const divFC  = document.getElementById('pago-div-fecha-cobro');
    const elFC   = document.getElementById('pago-fecha-cobro');

    if (tipo === 'CHEQUE') {
        if (lblNum) lblNum.textContent = 'Nº Cheque';
        if (elNum)  elNum.placeholder  = 'Nº cheque';
        if (divFC)  divFC.classList.remove('d-none');
        // Pre-llenar fecha cobro si está vacía
        if (elFC && !elFC.value) {
            elFC.value = CMG_fechaLocal();
        }
    } else {
        if (lblNum) lblNum.textContent = 'Nº Referencia';
        if (elNum)  elNum.placeholder  = 'Nº transf / doc';
        if (divFC)  divFC.classList.add('d-none');
        if (elFC)   elFC.value = '';
    }
}

/* ════════════════════════════════════════════════════
   MODAL PAGO — guardar
════════════════════════════════════════════════════ */
async function CXP_guardarPago() {
    const idDoc      = document.getElementById('pago-id-doc').value;
    const tipoFuente = document.getElementById('pago-tipo-fuente').value;
    const idPunto    = document.getElementById('pago-punto-emision').value;
    const concepto   = document.getElementById('pago-concepto').value;
    const monto      = parseFloat(document.getElementById('pago-monto').value);
    const forma      = document.getElementById('pago-forma').value;
    const fecha      = document.getElementById('pago-fecha').value;
    const obs        = document.getElementById('pago-observaciones').value;

    const msgErr = document.getElementById('pago-msg-error');
    const mostrarError = (txt) => {
        if (msgErr) { msgErr.textContent = txt; msgErr.classList.remove('d-none'); }
        else        { CXP_toast(txt, 'warning'); }
    };

    if (!idPunto)             { mostrarError('Seleccione la serie (punto de emisión).'); return; }
    if (!monto || monto <= 0) { mostrarError('Ingrese un monto válido mayor a $0.'); return; }
    if (!forma)               { mostrarError('Seleccione una forma de pago.'); return; }
    if (!fecha)               { mostrarError('Seleccione la fecha de emisión.'); return; }
    if (fecha > CMG_fechaLocal()) { mostrarError('La fecha de emisión no puede ser posterior a la fecha actual.'); return; }

    const divBancoChk = document.getElementById('pago-div-banco');
    if (divBancoChk && !divBancoChk.classList.contains('d-none') && document.getElementById('pago-tipo-op')?.value === 'CHEQUE') {
        const fechaCobroChk = document.getElementById('pago-fecha-cobro')?.value || '';
        const maxFechaCobro = new Date(); maxFechaCobro.setFullYear(maxFechaCobro.getFullYear() + 1);
        if (fechaCobroChk && new Date(fechaCobroChk + 'T00:00:00') > maxFechaCobro) {
            mostrarError('La fecha de cobro del cheque no puede ser mayor a 1 año desde hoy.');
            return;
        }
    }
    if (msgErr) msgErr.classList.add('d-none');

    const btn = document.getElementById('btn-guardar-pago');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Registrando…';

    try {
        const esSaldo = tipoFuente === 'SALDO_INICIAL';
        const fd = new FormData();
        fd.append(esSaldo ? 'id_saldo' : 'id_doc', idDoc);
        fd.append('tipo_fuente',        tipoFuente);
        fd.append('id_punto_emision',   idPunto);
        fd.append('id_egreso_concepto', concepto);
        fd.append('monto',              monto);
        fd.append('id_forma_pago',      forma);
        fd.append('fecha_pago',         fecha);
        fd.append('observaciones',      obs);
        // Consolidado (fase 2): el servidor registra el egreso en la hermana dueña del documento
        if (CXP_pagoEmpresa) fd.append('id_empresa', CXP_pagoEmpresa);

        const divBanco = document.getElementById('pago-div-banco');
        if (divBanco && !divBanco.classList.contains('d-none')) {
            const tipoOp = document.getElementById('pago-tipo-op')?.value || '';
            fd.append('tipo_operacion_bancaria', tipoOp);
            fd.append('numero_operacion',        document.getElementById('pago-num-op')?.value  || '');
            // Fecha de cobro solo aplica para cheques
            if (tipoOp === 'CHEQUE') {
                fd.append('fecha_cobro', document.getElementById('pago-fecha-cobro')?.value || '');
            }
        }

        const endpoint = esSaldo ? 'registrarPagoSaldoInicialAjax' : 'registrarPagoAjax';
        const r = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/${endpoint}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await r.json();

        if (data.ok) {
            bootstrap.Modal.getInstance(document.getElementById('modalPago')).hide();
            CXP_toast(data.mensaje || 'Pago registrado correctamente.', 'success');
            await CXP_cargar();
        } else {
            mostrarError(data.error || 'Error al registrar el pago.');
        }
    } catch (e) {
        mostrarError('Error de conexión. Intente nuevamente.');
        console.error('[CXP guardarPago]', e);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-2"></i>Registrar Pago y Generar Egreso';
    }
}

/* ════════════════════════════════════════════════════
   MODAL HISTORIAL DE PAGOS
════════════════════════════════════════════════════ */
async function CXP_abrirHistorial(idDoc, tipoFuente, nroDoc, idEmpresa = 0) {
    const esSaldo = tipoFuente === 'SALDO_INICIAL';
    document.getElementById('historial-pago-subtitulo').textContent = (esSaldo ? 'Saldo inicial: ' : 'Documento: ') + nroDoc;
    document.getElementById('historial-pagos-tbody').innerHTML =
        '<tr><td colspan="6" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</td></tr>';
    document.getElementById('historial-pagos-total').textContent = '0.00';

    new bootstrap.Modal(document.getElementById('modalHistorialPagos')).show();

    try {
        // id_empresa: en el consolidado la fila puede ser de otro establecimiento (solo lectura);
        // el servidor solo lo acepta si es una hermana del grupo RUC consolidable.
        const emp = idEmpresa ? `&id_empresa=${parseInt(idEmpresa)}` : '';
        const url = esSaldo
            ? `${BASE_URL}/${RUTA_MODULO_CXP}/historialPagosSaldoInicialAjax?id_saldo=${idDoc}${emp}`
            : `${BASE_URL}/${RUTA_MODULO_CXP}/historialPagosAjax?id_doc=${idDoc}&tipo_fuente=${tipoFuente}${emp}`;
        const r = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await r.json();

        if (!data.ok) {
            document.getElementById('historial-pagos-tbody').innerHTML =
                '<tr><td colspan="6" class="text-center text-danger py-3">Error al cargar el historial.</td></tr>';
            return;
        }

        const h = data.historial || [];
        if (!h.length) {
            document.getElementById('historial-pagos-tbody').innerHTML =
                '<tr><td colspan="6" class="text-center text-muted py-4">No hay pagos registrados para este documento.</td></tr>';
            return;
        }

        let total = 0, html = '';
        for (const p of h) {
            const m = parseFloat(p.monto_pagado);
            total += m;
            html += `<tr>
                <td class="ps-3">${CXP_fmtFecha(p.fecha_emision)}</td>
                <td class="fw-semibold text-primary">${cxpEsc(p.numero_egreso || '—')}</td>
                <td>${cxpEsc(p.forma_pago || '—')}</td>
                <td>${cxpEsc(p.usuario_nombre || '—')}</td>
                <td class="text-end fw-semibold text-success">$${CXP_fmt(m)}</td>
                <td class="text-muted fst-italic" style="font-size:.78rem;">${cxpEsc(p.observaciones || '')}</td>
            </tr>`;
        }
        document.getElementById('historial-pagos-tbody').innerHTML = html;
        document.getElementById('historial-pagos-total').textContent = CXP_fmt(total);

    } catch (e) {
        document.getElementById('historial-pagos-tbody').innerHTML =
            '<tr><td colspan="6" class="text-center text-danger py-3">Error de conexión.</td></tr>';
    }
}

/* ════════════════════════════════════════════════════
   MODAL AJUSTES (NC / ND / Retenciones)
════════════════════════════════════════════════════ */
function CXP_verAjustes(idDoc, tipoFuente, nc, nd, ret) {
    const body = document.getElementById('ajustes-body');
    let html = '<table class="table table-sm mb-0"><tbody>';
    if (nc > 0)  html += `<tr><td>Nota de Crédito recibida</td><td class="text-end text-success fw-bold">− $${CXP_fmt(nc)}</td></tr>`;
    if (nd > 0)  html += `<tr><td>Nota de Débito recibida</td><td class="text-end text-danger fw-bold">+ $${CXP_fmt(nd)}</td></tr>`;
    if (ret > 0) html += `<tr><td>Retenciones emitidas</td><td class="text-end text-success fw-bold">− $${CXP_fmt(ret)}</td></tr>`;
    const total = nc + ret - nd;
    html += `</tbody><tfoot><tr class="fw-bold"><td>Total ajustes</td><td class="text-end">− $${CXP_fmt(total)}</td></tr></tfoot></table>`;
    html += '<p class="text-muted small mt-2 mb-0">Estos montos ya están descontados del saldo pendiente.</p>';
    body.innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalAjustes')).show();
}

/* ════════════════════════════════════════════════════
   BUSCADOR DE PROVEEDORES (chips)
════════════════════════════════════════════════════ */
let CXP_proveedoresSeleccionados = {}; // { id: nombre }

function CXP_initBuscadorProveedores() {
    const inp = document.getElementById('cxp-search-proveedor');
    const dd  = document.getElementById('cxp-dropdown-proveedores');
    if (!inp || !dd) return;

    let timer;
    inp.addEventListener('input', () => {
        clearTimeout(timer);
        const q = inp.value.trim();
        if (q.length < 2) { dd.classList.add('d-none'); return; }
        timer = setTimeout(() => CXP_buscarProveedores(q), 300);
    });
    document.addEventListener('click', e => {
        if (!inp.contains(e.target) && !dd.contains(e.target)) dd.classList.add('d-none');
    });
}

async function CXP_buscarProveedores(q) {
    const dd = document.getElementById('cxp-dropdown-proveedores');
    try {
        const r = await fetch(`${BASE_URL}/${RUTA_MODULO_CXP}/getProveedoresAjax?q=${encodeURIComponent(q)}&alcance=${CXP_getAlcance()}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await r.json();
        if (!data.ok || !data.proveedores.length) { dd.classList.add('d-none'); return; }

        dd.innerHTML = data.proveedores.map(p =>
            `<button class="list-group-item list-group-item-action py-1 px-2" style="font-size:.82rem;"
                     onclick="CXP_seleccionarProveedor(${p.id}, '${cxpEsc(p.nombre)}')">
                 <strong>${cxpEsc(p.nombre)}</strong><br>
                 <small class="text-muted">${cxpEsc(p.identificacion)}</small>
             </button>`
        ).join('');
        dd.classList.remove('d-none');
    } catch {}
}

function CXP_seleccionarProveedor(id, nombre) {
    CXP_proveedoresSeleccionados[id] = nombre;
    CXP_renderChipsProveedores();
    document.getElementById('cxp-search-proveedor').value = '';
    document.getElementById('cxp-dropdown-proveedores').classList.add('d-none');
    CXP_recargar();
}

function CXP_renderChipsProveedores() {
    const cont = document.getElementById('cxp-chips-proveedor');
    cont.innerHTML = Object.entries(CXP_proveedoresSeleccionados).map(([id, nombre]) =>
        `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 py-1 px-2 rounded-pill" style="font-size:.75rem;">
            ${cxpEsc(nombre)}
            <i class="bi bi-x ms-1" style="cursor:pointer;" onclick="CXP_quitarProveedor(${id})"></i>
         </span>`
    ).join('');
}

function CXP_quitarProveedor(id) {
    delete CXP_proveedoresSeleccionados[id];
    CXP_renderChipsProveedores();
    CXP_recargar();
}

function CXP_getProveedoresSeleccionados() {
    return Object.keys(CXP_proveedoresSeleccionados).join(',');
}

/* ════════════════════════════════════════════════════
   LIMPIAR FILTROS
════════════════════════════════════════════════════ */
function CXP_limpiarFiltros() {
    const hoy = new Date();
    const hoyStr = `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;

    document.getElementById('cxp-estado').value      = 'PENDIENTES';
    document.getElementById('cxp-tipo').value        = '';
    document.getElementById('cxp-fecha-desde').value = '';
    document.getElementById('cxp-fecha-hasta').value = hoyStr;
    document.getElementById('cxp-search-proveedor').value = '';
    const selAlc = document.getElementById('cxp-alcance');
    if (selAlc) selAlc.value = 'ESTABLECIMIENTO';

    CXP_proveedoresSeleccionados = {};
    CXP_renderChipsProveedores();

    const buscador = document.getElementById('cxp-buscador');
    if (buscador) buscador.value = '';

    // Los filtros marcados como favoritos vuelven a su valor favorito, no al de fábrica.
    const selVenc = document.getElementById('cxp-vencimiento');
    if (selVenc) selVenc.value = 'DOCUMENTO';
    CXP_aplicarFavoritos();

    // Pantalla en blanco con el aviso de "Mostrar": no se consulta con los filtros por defecto.
    CXP_filtroCambiado();
}

/* ════════════════════════════════════════════════════
   EXPORTACIÓN
════════════════════════════════════════════════════ */
function CXP_exportarExcel() {
    const params = new URLSearchParams({
        estado:       document.getElementById('cxp-estado')?.value       || 'PENDIENTES',
        tipo_fuente:  document.getElementById('cxp-tipo')?.value         || '',
        fecha_desde:  document.getElementById('cxp-fecha-desde')?.value  || '',
        fecha_hasta:  document.getElementById('cxp-fecha-hasta')?.value  || '',
        id_proveedor: CXP_getProveedoresSeleccionados(),
        alcance:      CXP_getAlcance(),
        // Mismo orden que la pantalla: el Excel y el PDF salen como se ve la tabla
        orden_col:    CXP_getOrden()[0],
        orden_dir:    CXP_getOrden()[1],
        // La exportación sale con la misma estructura que la vista activa: por proveedor
        // en formato mayor (sección por proveedor, subtotal y total general).
        vista:        CXP_vistaExport(),
        vencimiento:  document.getElementById('cxp-vencimiento')?.value || 'DOCUMENTO',
        tramos:       CXP_tramos().join(','),
    });
    CMG_descargar(`${BASE_URL}/${RUTA_MODULO_CXP}/exportExcel?${params}`);
}

function CXP_exportarPDF() {
    const params = new URLSearchParams({
        estado:       document.getElementById('cxp-estado')?.value       || 'PENDIENTES',
        tipo_fuente:  document.getElementById('cxp-tipo')?.value         || '',
        fecha_desde:  document.getElementById('cxp-fecha-desde')?.value  || '',
        fecha_hasta:  document.getElementById('cxp-fecha-hasta')?.value  || '',
        id_proveedor: CXP_getProveedoresSeleccionados(),
        alcance:      CXP_getAlcance(),
        // Mismo orden que la pantalla: el Excel y el PDF salen como se ve la tabla
        orden_col:    CXP_getOrden()[0],
        orden_dir:    CXP_getOrden()[1],
        // La exportación sale con la misma estructura que la vista activa: por proveedor
        // en formato mayor (sección por proveedor, subtotal y total general).
        vista:        CXP_vistaExport(),
        vencimiento:  document.getElementById('cxp-vencimiento')?.value || 'DOCUMENTO',
        tramos:       CXP_tramos().join(','),
    });
    CMG_descargar(`${BASE_URL}/${RUTA_MODULO_CXP}/exportPdf?${params}`);
}

/* ════════════════════════════════════════════════════
   UTILIDADES
════════════════════════════════════════════════════ */
function CXP_fmt(v) {
    return parseFloat(v || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function CXP_fmtFecha(str) {
    if (!str) return '—';
    try {
        // Toma solo YYYY-MM-DD para evitar problemas con timezone y formato PostgreSQL "2024-03-15 00:00:00"
        const d = new Date(String(str).substring(0, 10) + 'T00:00:00');
        if (isNaN(d.getTime())) return str;
        return d.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
    } catch { return str; }
}

function CXP_fmtFechaHora(str) {
    if (!str) return '—';
    try {
        // Normaliza "2024-03-15 14:30:00" → "2024-03-15T14:30:00"
        const normalized = String(str).replace(' ', 'T').substring(0, 19);
        const d = new Date(normalized);
        if (isNaN(d.getTime())) return str;
        return d.toLocaleString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    } catch { return str; }
}

function cxpEsc(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function CXP_toast(mensaje, tipo = 'info') {
    if (window.Toast) {
        Toast.fire({ icon: tipo === 'danger' ? 'error' : tipo, title: mensaje });
    } else if (window.Swal) {
        Swal.fire({ toast: true, position: 'top-end', icon: tipo === 'danger' ? 'error' : tipo,
                    title: mensaje, showConfirmButton: false, timer: 3000 });
    }
}

/* ════════════════════════════════════════════════════
   PANEL LATERAL: detalle del documento al hacer clic
   en una fila. Delegado en document para sobrevivir a
   los re-render de la tabla (detallada y agrupada).
════════════════════════════════════════════════════ */
document.addEventListener('click', function (e) {
    const tr = e.target.closest('tr[data-tipo]');
    if (!tr) return;
    // Los controles de la fila (botones de pago/historial/etc.) conservan su acción.
    if (e.target.closest('button, a, input, select, label')) return;
    if (typeof window.CMG_abrirPreviewDoc !== 'function') return;

    const id   = tr.dataset.id;
    const tipo = tr.dataset.tipo;
    const r    = CXP_datos.find(x => String(x.id) === String(id) && x.tipo_fuente === tipo) || {};

    window.CMG_abrirPreviewDoc(id, tipo, {
        numero:      r.numero_documento || tr.dataset.doc || '',
        fecha:       r.fecha_emision    || '',
        sujetoLabel: 'Proveedor',
        sujeto:      r.proveedor_nombre || tr.dataset.proveedor || '',
        total:       r.total,
        // Consolidado: el detalle de un documento de otro establecimiento no se puede
        // consultar desde esta empresa; el panel muestra solo el resumen de la fila.
        soloResumen: !!r.es_hermana,
        aviso:       r.es_hermana
            ? `Documento del establecimiento ${r.establecimiento || ''} - ${r.empresa_nombre || ''}. Cambie a esa empresa para ver el detalle completo; el pago sí puede registrarse desde aquí con el botón de la fila.`
            : ''
    });
});

// Cambiar la fecha del documento puede cambiar su número: con numeración por fecha
// de emisión (Empresa → Secuenciales), cada periodo lleva su propio correlativo.
// Se vuelve a pedir la vista previa disparando el 'change' del selector de serie.
(function _cxpRecalcularSecuencialPorFecha() {
    const enganchar = () => {
        const inputFecha = document.getElementById('pago-fecha');
        const selSerie   = document.getElementById('pago-punto-emision');
        if (!inputFecha || !selSerie) return;
        inputFecha.addEventListener('change', () => {
            if (selSerie.value) selSerie.dispatchEvent(new Event('change'));
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enganchar);
    } else {
        enganchar();
    }
})();

// ─── Comprobación con Contabilidad ──────────────────────────────────────────
// Saldo por pagar de la empresa activa contra sus cuentas por pagar (modal común,
// public/js/comprobacion_contable.js). El período termina en la "Fecha Hasta" del filtro;
// proveedor, tipo de documento y consolidado no aplican: la cuenta contable no los distingue.
function CXP_comprobarContabilidad() {
    CMG_comprobacionContable.abrir({
        url: `${BASE_URL}/${RUTA_MODULO_CXP}/comprobacionContableAjax`,
        modulo: 'Cuentas por Pagar',
        etiquetaLibros: 'Según Cartera',
        etiquetaCuenta: 'cuenta por pagar',
        hasta: document.getElementById('cxp-fecha-hasta')?.value || '',
        desde: document.getElementById('cxp-fecha-desde')?.value || '',
        nota: '"Según Cartera" es la suma de los saldos de todas las compras, liquidaciones, facturas del exterior y saldos iniciales '
            + 'de esta empresa (incluidos los ya pagados), con los pagos, retenciones y notas de crédito hasta cada fecha: lo mismo '
            + 'que muestra el listado con "Estado: Todos". No aplica los filtros de proveedor, tipo ni el consolidado.',
        // Las NC/ND de compra viven en compras_cabecera y su asiento es del módulo Compras.
        tipos: { compra: 'Comprobante de compra' },
    });
}
