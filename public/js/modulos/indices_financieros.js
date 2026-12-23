(function () {
    'use strict';

    const URL_BASE = window.IF_URL_BASE;
    let ifgCuentasSeleccionadas = []; // [{id, codigo, nombre}]
    let ifgBuscarTimeout = null;

    function postForm(url, data) {
        const body = new URLSearchParams();
        Object.keys(data).forEach((k) => body.append(k, data[k]));
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })
            .then((r) => r.json());
    }

    function mostrarError(mensaje) {
        Swal.fire({ icon: 'error', title: 'Atención', text: mensaje || 'Ocurrió un error.' });
    }

    // ════════════════════════════════════════════════════════════════
    // TABLERO
    // ════════════════════════════════════════════════════════════════

    const CATEGORIAS = {
        liquidez: { titulo: 'Liquidez', pregunta: '¿Puede pagar lo que debe a corto plazo?', icono: 'bi-droplet-half', color: 'primary' },
        endeudamiento: { titulo: 'Endeudamiento', pregunta: '¿Cuánto de lo que tiene es deuda?', icono: 'bi-bar-chart-steps', color: 'warning' },
        rentabilidad: { titulo: 'Rentabilidad', pregunta: '¿Cuánto gana?', icono: 'bi-graph-up-arrow', color: 'success' },
        actividad: { titulo: 'Actividad', pregunta: '¿Qué tan rápido vende, cobra y paga?', icono: 'bi-arrow-repeat', color: 'info' },
    };
    const COLOR_ESTADO = { bien: 'success', vigilar: 'warning', alerta: 'danger' };
    const COLOR_TENDENCIA = { mejora: 'text-success', empeora: 'text-danger' };

    let turnoCalculo = 0;           // descarta la respuesta de una consulta que ya no es la última
    let tableroMostrado = false;    // ya se presionó Mostrar
    let tableroDesactualizado = false; // cambió la clasificación o los índices activos

    const contenedor = () => document.getElementById('if-tablero-contenido');

    function parametros() {
        return new URLSearchParams({
            fecha_inicio: document.getElementById('fecha_inicio').value,
            fecha_fin: document.getElementById('fecha_fin').value,
            comparar: document.getElementById('if-comparar').value,
        }).toString();
    }

    function mensajeTablero(icono, texto) {
        contenedor().innerHTML = '<p class="text-muted text-center py-5 small"><i class="bi ' + icono + ' me-1"></i>' + escapeHtml(texto) + '</p>';
    }

    function pintarResumen(resumen) {
        ['bien', 'vigilar', 'alerta'].forEach((k) => {
            document.getElementById('if-n-' + k).textContent = resumen ? resumen[k] : '—';
        });
    }

    window.IF_mostrar = function () {
        const turno = ++turnoCalculo;
        const boton = document.getElementById('if-btn-mostrar');
        boton.disabled = true;
        tableroMostrado = true;
        tableroDesactualizado = false;
        pintarResumen(null);
        mensajeTablero('bi-hourglass-split', 'Calculando los índices…');

        return fetch(URL_BASE + '/calcularAjax?' + parametros())
            .then((r) => r.json())
            .then((res) => {
                if (turno !== turnoCalculo) return;
                if (!res.ok) { mensajeTablero('bi-exclamation-circle', res.mensaje || 'No se pudieron calcular los índices.'); return; }
                pintarResumen(res.data.resumen);
                renderTablero(res.data);
            })
            .catch(() => {
                if (turno === turnoCalculo) mensajeTablero('bi-wifi-off', 'Error de conexión. Presione Mostrar para intentar de nuevo.');
            })
            .finally(() => { if (turno === turnoCalculo) boton.disabled = false; });
    };

    window.IF_limpiar = function () {
        turnoCalculo++; // si había un cálculo en curso, ya no se pinta
        tableroMostrado = false;
        document.getElementById('formFiltrosIF').reset();
        document.getElementById('if-btn-mostrar').disabled = false;
        pintarResumen(null);
        mensajeTablero('bi-info-circle', 'Seleccione el período y presione Mostrar.');
    };

    window.IF_exportar = function (tipo) {
        if (!document.getElementById('formFiltrosIF').reportValidity()) return;
        CMG_descargar(URL_BASE + '/' + tipo + '?' + parametros());
    };

    window.IF_verFormula = function (fila) {
        const detalle = fila.nextElementSibling;
        const oculto = detalle.classList.toggle('d-none');
        fila.setAttribute('aria-expanded', oculto ? 'false' : 'true');
        fila.querySelector('.if-flecha').className = 'bi if-flecha text-muted small me-1 ' + (oculto ? 'bi-chevron-right' : 'bi-chevron-down');
    };

    window.IF_irAClasificar = function () {
        bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-bs-target="#if-tab-clasificacion"]')).show();
    };

    const fechaCorta = (f) => f.split('-').reverse().join('-');
    const rangoTexto = (r) => fechaCorta(r.inicio) + ' al ' + fechaCorta(r.fin);

    function filaIndice(i, comparado) {
        const color = COLOR_ESTADO[i.estado];
        const estado = color
            ? '<span class="badge bg-' + color + ' bg-opacity-10 text-' + (color === 'warning' ? 'warning-emphasis' : color) + ' border border-' + color + ' border-opacity-25">' + escapeHtml(i.estado_texto) + '</span>'
            : '<span class="text-muted small">' + escapeHtml(i.estado_texto) + '</span>';
        return '<tr class="if-indice" role="button" tabindex="0" aria-expanded="false" title="Ver de dónde sale" onclick="window.IF_verFormula(this)"'
            + ' onkeydown="if (event.key === \'Enter\' || event.key === \' \') { event.preventDefault(); window.IF_verFormula(this); }">'
            + '<td class="ps-3"><i class="bi bi-chevron-right if-flecha text-muted small me-1"></i><span class="fw-semibold">' + escapeHtml(i.nombre) + '</span>'
            + (i.explicacion ? '<div class="text-muted small ps-3">' + escapeHtml(i.explicacion) + '</div>' : '') + '</td>'
            + '<td class="if-num fw-bold">' + escapeHtml(i.valor_texto) + '</td>'
            + (comparado
                ? '<td class="if-num text-muted">' + escapeHtml(i.anterior_texto) + '</td>'
                  + '<td class="if-num ' + (COLOR_TENDENCIA[i.tendencia] || 'text-muted') + '">' + escapeHtml(i.cambio_texto) + '</td>'
                : '')
            + '<td>' + estado + '</td></tr>'
            + '<tr class="if-formula d-none"><td class="ps-4 small" colspan="' + (comparado ? 5 : 3) + '"><strong>¿De dónde sale?</strong> '
            + escapeHtml(i.desarrollo)
            + (i.descripcion ? '<div class="text-muted">' + escapeHtml(i.descripcion) + '</div>' : '') + '</td></tr>';
    }

    function renderTablero(data) {
        const comp = data.comparacion;
        let html = '<div class="text-muted small mb-2">Período: <strong>' + rangoTexto(data.periodo) + '</strong> (' + data.periodo.dias + ' días)'
            + (comp ? ' · Comparado con: <strong>' + rangoTexto(comp) + '</strong>' + (comp.hay_datos ? '' : ' (sin datos)') : '')
            + ' · Haga clic en un índice para ver de dónde sale.</div>';

        const n = data.sin_clasificar;
        if (n > 0) {
            html += '<div class="alert alert-warning py-2 px-3 small d-flex flex-wrap align-items-center gap-2"><i class="bi bi-exclamation-triangle"></i><span>'
                + (n === 1 ? 'Hay <strong>1 cuenta</strong> de activo o pasivo con saldo sin clasificar.' : 'Hay <strong>' + n + ' cuentas</strong> de activo y pasivo con saldo sin clasificar.')
                + ' Los índices de liquidez no ' + (n === 1 ? 'la' : 'las') + ' incluyen.</span>'
                + '<button type="button" class="btn btn-sm btn-outline-dark ms-auto py-0" onclick="window.IF_irAClasificar()">Clasificar</button></div>';
        }

        Object.keys(CATEGORIAS).forEach((clave) => {
            const cat = CATEGORIAS[clave];
            const items = data.categorias[clave] || [];
            html += '<div class="card border-0 shadow-sm rounded-3 mb-3"><div class="card-header bg-white py-2 px-3 border-bottom">'
                + '<strong><i class="bi ' + cat.icono + ' me-1 text-' + cat.color + '"></i>' + cat.titulo + '</strong>'
                + '<span class="text-muted small ms-2">' + cat.pregunta + '</span></div>';
            if (!items.length) {
                html += '<div class="card-body text-muted small py-3">No hay índices activos en esta categoría.</div></div>';
                return;
            }
            html += '<div class="if-tablero-scroll"><table class="table table-sm table-hover mb-0 if-tabla" data-sin-cabecera-fija><thead><tr>'
                + '<th class="ps-3">Índice</th><th class="if-num" style="width:14%">Actual</th>'
                + (comp ? '<th class="if-num" style="width:14%">Anterior</th><th class="if-num" style="width:14%">Cambio</th>' : '')
                + '<th style="width:13%">Estado</th></tr></thead><tbody>'
                + items.map((i) => filaIndice(i, !!comp)).join('') + '</tbody></table></div></div>';
        });
        contenedor().innerHTML = html;
    }

    document.addEventListener('shown.bs.tab', (e) => {
        if (e.target.dataset.bsTarget === '#if-tab-tablero' && tableroMostrado && tableroDesactualizado) window.IF_mostrar();
    });

    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML.replace(/"/g, '&quot;');
    }

    // ════════════════════════════════════════════════════════════════
    // NIVEL 1 — Clasificación de cuentas
    // ════════════════════════════════════════════════════════════════

    const NOMBRES_GRUPO_NIVEL1 = {
        ACTIVO_CORRIENTE: 'Activo Corriente',
        ACTIVO_NO_CORRIENTE: 'Activo No Corriente',
        PASIVO_CORRIENTE: 'Pasivo Corriente',
        PASIVO_NO_CORRIENTE: 'Pasivo No Corriente',
    };

    function selectClasificacionHtml(idCuenta, grupoSeleccionado) {
        let html = '<select class="form-select form-select-sm" onchange="window.IF_guardarClasificacion(' + idCuenta + ', this)">';
        Object.keys(NOMBRES_GRUPO_NIVEL1).forEach((g) => {
            html += '<option value="' + g + '"' + (g === grupoSeleccionado ? ' selected' : '') + '>' + NOMBRES_GRUPO_NIVEL1[g] + '</option>';
        });
        html += '</select>';
        return html;
    }

    window.IF_guardarClasificacion = function (idCuenta, selectEl) {
        const grupo = selectEl.value;
        if (!grupo) return;

        const fila = selectEl.closest('tr');
        const vieneDeSinClasificar = fila && fila.closest('#if-tbody-sin-clasificar') !== null;

        postForm(URL_BASE + '/guardarClasificacionAjax', { id_cuenta: idCuenta, grupo: grupo })
            .then((res) => {
                if (!res.ok) { mostrarError(res.mensaje); return; }
                tableroDesactualizado = true;
                if (vieneDeSinClasificar) {
                    moverFilaAClasificadas(fila, idCuenta, grupo);
                }
                // Si ya estaba en "clasificadas", el <select> ya refleja el nuevo valor: no hay más que actualizar.
            })
            .catch(() => mostrarError('Error de conexión al guardar la clasificación.'));
    };

    function moverFilaAClasificadas(fila, idCuenta, grupo) {
        const codigo = fila.children[0].innerText.trim();
        const nombre = fila.children[1].innerText.trim();
        fila.remove();

        const tbodySinClasificar = document.getElementById('if-tbody-sin-clasificar');
        const pendientes = tbodySinClasificar.querySelectorAll('.if-fila-cuenta').length;
        if (pendientes === 0) {
            tbodySinClasificar.innerHTML = '<tr class="if-fila-vacia"><td colspan="3" class="text-center py-4 text-muted">Todas las cuentas de Activo/Pasivo están clasificadas.</td></tr>';
        }

        const badge = document.getElementById('if-badge-sin-clasificar');
        if (badge) {
            if (pendientes === 0) { badge.classList.add('d-none'); }
            badge.innerText = pendientes;
        }

        const tbodyClasificadas = document.getElementById('if-tbody-clasificadas');
        const filaVacia = tbodyClasificadas.querySelector('.if-fila-vacia');
        if (filaVacia) filaVacia.remove();

        const nuevaFila = document.createElement('tr');
        nuevaFila.className = 'if-fila-cuenta';
        nuevaFila.dataset.idCuenta = idCuenta;
        nuevaFila.innerHTML = '<td class="ps-3">' + escapeHtml(codigo) + '</td><td>' + escapeHtml(nombre) + '</td><td>' + selectClasificacionHtml(idCuenta, grupo) + '</td>';
        tbodyClasificadas.appendChild(nuevaFila);
    }

    // ════════════════════════════════════════════════════════════════
    // NIVEL 2 — Grupos personalizados
    // ════════════════════════════════════════════════════════════════

    window.IF_abrirModalGrupo = function (id) {
        ifgCuentasSeleccionadas = [];
        document.getElementById('ifg-id').value = id || '';
        document.getElementById('ifg-codigo').value = '';
        document.getElementById('ifg-nombre').value = '';
        document.getElementById('ifg-descripcion').value = '';
        document.getElementById('ifg-buscar-cuenta').value = '';
        document.getElementById('ifg-btn-eliminar').classList.toggle('d-none', !id);
        document.getElementById('ifGrupoModalTitulo').innerText = id ? 'Editar Grupo' : 'Nuevo Grupo';

        const modal = new bootstrap.Modal(document.getElementById('modalIFGrupo'));

        if (id) {
            fetch(URL_BASE + '/getGrupoAjax?id=' + id)
                .then((r) => r.json())
                .then((res) => {
                    if (res.ok) {
                        ifgCuentasSeleccionadas = res.data.map((c) => ({ id: c.id_cuenta, codigo: c.codigo, nombre: c.nombre }));
                        renderChipsGrupo();
                    }
                });
            // Datos del grupo (código/nombre/descripción) vienen de la fila clickeada en la tabla.
            const fila = document.querySelector('#if-tbody-grupos tr[data-id-grupo="' + id + '"]');
            if (fila) {
                const celdas = fila.querySelectorAll('td');
                document.getElementById('ifg-codigo').value = celdas[0].innerText.trim();
                document.getElementById('ifg-nombre').value = celdas[1].innerText.trim();
                document.getElementById('ifg-descripcion').value = celdas[3].innerText.trim();
            }
        } else {
            renderChipsGrupo();
        }

        modal.show();
    };

    document.addEventListener('input', function (e) {
        if (e.target && e.target.id === 'ifg-buscar-cuenta') {
            clearTimeout(ifgBuscarTimeout);
            const q = e.target.value.trim();
            const dropdown = document.getElementById('ifg-dropdown-cuentas');
            if (q.length < 2) { dropdown.style.display = 'none'; return; }
            ifgBuscarTimeout = setTimeout(() => {
                fetch(URL_BASE + '/buscarCuentasAjax?q=' + encodeURIComponent(q))
                    .then((r) => r.json())
                    .then((res) => {
                        if (!res.ok) return;
                        dropdown.innerHTML = '';
                        res.data.forEach((c) => {
                            const item = document.createElement('button');
                            item.type = 'button';
                            item.className = 'list-group-item list-group-item-action';
                            item.innerText = c.codigo + ' - ' + c.nombre;
                            item.onclick = () => {
                                if (!ifgCuentasSeleccionadas.some((s) => s.id === c.id)) {
                                    ifgCuentasSeleccionadas.push({ id: c.id, codigo: c.codigo, nombre: c.nombre });
                                    renderChipsGrupo();
                                }
                                dropdown.style.display = 'none';
                                document.getElementById('ifg-buscar-cuenta').value = '';
                            };
                            dropdown.appendChild(item);
                        });
                        dropdown.style.display = res.data.length ? 'block' : 'none';
                    });
            }, 250);
        }
    });

    function renderChipsGrupo() {
        const cont = document.getElementById('ifg-chips-cuentas');
        cont.innerHTML = '';
        ifgCuentasSeleccionadas.forEach((c) => {
            const chip = document.createElement('span');
            chip.className = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 d-flex align-items-center gap-1';
            chip.innerText = c.codigo + ' - ' + c.nombre;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close btn-close-sm ms-1';
            btn.style.fontSize = '0.6rem';
            btn.onclick = () => {
                ifgCuentasSeleccionadas = ifgCuentasSeleccionadas.filter((s) => s.id !== c.id);
                renderChipsGrupo();
            };
            chip.appendChild(btn);
            cont.appendChild(chip);
        });
    }

    window.IF_guardarGrupo = function () {
        const data = {
            id: document.getElementById('ifg-id').value,
            codigo: document.getElementById('ifg-codigo').value.trim(),
            nombre: document.getElementById('ifg-nombre').value.trim(),
            descripcion: document.getElementById('ifg-descripcion').value.trim(),
            id_cuentas: JSON.stringify(ifgCuentasSeleccionadas.map((c) => c.id)),
        };
        postForm(URL_BASE + '/guardarGrupoAjax', data).then((res) => {
            if (!res.ok) { mostrarError(res.mensaje); return; }
            location.reload();
        }).catch(() => mostrarError('Error de conexión al guardar el grupo.'));
    };

    window.IF_eliminarGrupo = function () {
        const id = document.getElementById('ifg-id').value;
        if (!id || !confirm('¿Eliminar este grupo?')) return;
        postForm(URL_BASE + '/eliminarGrupoAjax', { id: id }).then((res) => {
            if (!res.ok) { mostrarError(res.mensaje); return; }
            location.reload();
        }).catch(() => mostrarError('Error de conexión al eliminar el grupo.'));
    };

    // ════════════════════════════════════════════════════════════════
    // ÍNDICES PERSONALIZADOS — constructor de fórmula
    // ════════════════════════════════════════════════════════════════

    function opcionesTermino() {
        let html = '<option value="">-- elegir --</option>';
        html += '<optgroup label="Grupos estándar">';
        (window.IF_GRUPOS_ESTANDAR || []).forEach((g) => { html += '<option value="grupo:' + g.codigo + '">' + g.nombre + '</option>'; });
        html += '</optgroup>';
        if ((window.IF_GRUPOS_PERSONALIZADOS || []).length) {
            html += '<optgroup label="Grupos personalizados">';
            window.IF_GRUPOS_PERSONALIZADOS.forEach((g) => { html += '<option value="grupo:' + g.codigo + '">' + g.nombre + '</option>'; });
            html += '</optgroup>';
        }
        html += '<optgroup label="Datos del sistema">';
        (window.IF_FUENTES || []).forEach((f) => { html += '<option value="fuente:' + f.codigo + '">' + f.nombre + '</option>'; });
        html += '</optgroup>';
        html += '<option value="constante:">Valor constante...</option>';
        return html;
    }

    function crearFilaTermino(destino, esPrimero, valorInicial) {
        const fila = document.createElement('div');
        fila.className = 'd-flex align-items-center gap-2 if-termino-row';

        let signoHtml = '';
        if (!esPrimero) {
            signoHtml = '<select class="form-select form-select-sm if-termino-signo" style="width:70px;">'
                + '<option value="+"' + (valorInicial && valorInicial.sign === '-' ? '' : ' selected') + '>+</option>'
                + '<option value="-"' + (valorInicial && valorInicial.sign === '-' ? ' selected' : '') + '>-</option>'
                + '</select>';
        } else {
            signoHtml = '<span class="text-muted" style="width:70px; display:inline-block;">&nbsp;</span>';
        }

        const selectHtml = '<select class="form-select form-select-sm if-termino-tipo">' + opcionesTermino() + '</select>';
        const constInputHtml = '<input type="number" step="any" class="form-control form-control-sm if-termino-const d-none" placeholder="Valor">';
        const btnQuitarHtml = '<button type="button" class="btn btn-outline-danger btn-sm if-termino-quitar"><i class="bi bi-x-lg"></i></button>';

        fila.innerHTML = signoHtml + selectHtml + constInputHtml + btnQuitarHtml;

        const selectTipo = fila.querySelector('.if-termino-tipo');
        const inputConst = fila.querySelector('.if-termino-const');

        selectTipo.addEventListener('change', function () {
            inputConst.classList.toggle('d-none', this.value !== 'constante:');
        });

        fila.querySelector('.if-termino-quitar').addEventListener('click', function () {
            fila.remove();
        });

        if (valorInicial) {
            if (valorInicial.tipo === 'constante') {
                selectTipo.value = 'constante:';
                inputConst.classList.remove('d-none');
                inputConst.value = valorInicial.valor;
            } else {
                selectTipo.value = valorInicial.tipo + ':' + valorInicial.valor;
            }
        }

        return fila;
    }

    window.IF_agregarTermino = function (destino, valorInicial) {
        const cont = document.getElementById(destino === 'numerador' ? 'ifi-numerador-terminos' : 'ifi-denominador-terminos');
        const esPrimero = cont.children.length === 0;
        cont.appendChild(crearFilaTermino(destino, esPrimero, valorInicial));
    };

    window.IF_toggleDenominador = function (activo) {
        document.getElementById('ifi-bloque-denominador').classList.toggle('d-none', !activo);
        if (activo && document.getElementById('ifi-denominador-terminos').children.length === 0) {
            window.IF_agregarTermino('denominador');
        }
    };

    function leerTerminos(destino) {
        const cont = document.getElementById(destino === 'numerador' ? 'ifi-numerador-terminos' : 'ifi-denominador-terminos');
        const terminos = [];
        Array.from(cont.children).forEach((fila) => {
            const signoEl = fila.querySelector('.if-termino-signo');
            const sign = signoEl ? signoEl.value : '+';
            const tipoValor = fila.querySelector('.if-termino-tipo').value;
            if (!tipoValor) return;
            if (tipoValor === 'constante:') {
                const val = parseFloat(fila.querySelector('.if-termino-const').value || '0');
                terminos.push({ sign: sign, tipo: 'const', valor: val });
            } else {
                const [tipo, valor] = tipoValor.split(':');
                terminos.push({ sign: sign, tipo: tipo, valor: valor });
            }
        });
        return terminos;
    }

    function construirNodo(termino) {
        if (termino.tipo === 'const') return { const: termino.valor };
        if (termino.tipo === 'grupo') return { grupo: termino.valor };
        return { fuente: termino.valor };
    }

    function construirCadena(terminos) {
        if (terminos.length === 0) return null;
        let acc = construirNodo(terminos[0]);
        for (let i = 1; i < terminos.length; i++) {
            acc = { op: terminos[i].sign, left: acc, right: construirNodo(terminos[i]) };
        }
        return acc;
    }

    function aplanarCadena(nodo, destinoTerminos, signo) {
        if (nodo.op === '+' || nodo.op === '-') {
            aplanarCadena(nodo.left, destinoTerminos, '+');
            aplanarCadena(nodo.right, destinoTerminos, nodo.op);
            return;
        }
        let tipo = 'fuente', valor = null;
        if ('const' in nodo) { tipo = 'constante'; valor = nodo.const; }
        else if ('grupo' in nodo) { tipo = 'grupo'; valor = nodo.grupo; }
        else if ('fuente' in nodo) { tipo = 'fuente'; valor = nodo.fuente; }
        destinoTerminos.push({ sign: signo, tipo: tipo, valor: valor });
    }

    window.IF_abrirModalIndice = function (id) {
        document.getElementById('ifi-id').value = id || '';
        document.getElementById('ifi-codigo').value = '';
        document.getElementById('ifi-nombre').value = '';
        document.getElementById('ifi-categoria').value = 'liquidez';
        document.getElementById('ifi-unidad').value = 'razon';
        document.getElementById('ifi-descripcion').value = '';
        document.getElementById('ifi-numerador-terminos').innerHTML = '';
        document.getElementById('ifi-denominador-terminos').innerHTML = '';
        document.getElementById('ifi-tiene-denominador').checked = false;
        document.getElementById('ifi-bloque-denominador').classList.add('d-none');
        document.getElementById('ifi-btn-eliminar').classList.toggle('d-none', !id);
        document.getElementById('ifIndiceModalTitulo').innerText = id ? 'Editar Índice' : 'Nuevo Índice Personalizado';

        if (id) {
            const ind = (window.IF_INDICES_DATA || []).find((i) => i.id === id);
            if (ind) {
                document.getElementById('ifi-codigo').value = ind.codigo;
                document.getElementById('ifi-nombre').value = ind.nombre;
                document.getElementById('ifi-categoria').value = ind.categoria;
                document.getElementById('ifi-unidad').value = ind.unidad;
                document.getElementById('ifi-descripcion').value = ind.descripcion || '';

                const formula = typeof ind.formula === 'string' ? JSON.parse(ind.formula) : ind.formula;
                let numeradorNodo = formula, denominadorNodo = null;
                if (formula.op === '/') {
                    numeradorNodo = formula.left;
                    denominadorNodo = formula.right;
                }
                const numeradorTerminos = [];
                aplanarCadena(numeradorNodo, numeradorTerminos, '+');
                numeradorTerminos.forEach((t) => window.IF_agregarTermino('numerador', t));

                if (denominadorNodo) {
                    document.getElementById('ifi-tiene-denominador').checked = true;
                    document.getElementById('ifi-bloque-denominador').classList.remove('d-none');
                    const denominadorTerminos = [];
                    aplanarCadena(denominadorNodo, denominadorTerminos, '+');
                    denominadorTerminos.forEach((t) => window.IF_agregarTermino('denominador', t));
                }
            }
        } else {
            window.IF_agregarTermino('numerador');
        }

        new bootstrap.Modal(document.getElementById('modalIFIndice')).show();
    };

    window.IF_guardarIndice = function () {
        const numeradorTerminos = leerTerminos('numerador');
        if (numeradorTerminos.length === 0) { mostrarError('Agregue al menos un término al numerador.'); return; }

        let formula = construirCadena(numeradorTerminos);
        if (document.getElementById('ifi-tiene-denominador').checked) {
            const denominadorTerminos = leerTerminos('denominador');
            if (denominadorTerminos.length === 0) { mostrarError('Agregue al menos un término al denominador.'); return; }
            formula = { op: '/', left: formula, right: construirCadena(denominadorTerminos) };
        }

        const data = {
            id: document.getElementById('ifi-id').value,
            codigo: document.getElementById('ifi-codigo').value.trim(),
            nombre: document.getElementById('ifi-nombre').value.trim(),
            categoria: document.getElementById('ifi-categoria').value,
            unidad: document.getElementById('ifi-unidad').value,
            descripcion: document.getElementById('ifi-descripcion').value.trim(),
            activo: 'true',
            formula: JSON.stringify(formula),
        };

        postForm(URL_BASE + '/guardarIndiceAjax', data).then((res) => {
            if (!res.ok) { mostrarError(res.mensaje); return; }
            location.reload();
        }).catch(() => mostrarError('Error de conexión al guardar el índice.'));
    };

    window.IF_eliminarIndice = function () {
        const id = document.getElementById('ifi-id').value;
        if (!id || !confirm('¿Eliminar este índice?')) return;
        postForm(URL_BASE + '/eliminarIndiceAjax', { id: id }).then((res) => {
            if (!res.ok) { mostrarError(res.mensaje); return; }
            location.reload();
        }).catch(() => mostrarError('Error de conexión al eliminar el índice.'));
    };

    window.IF_cambiarActivoIndice = function (id, activo) {
        postForm(URL_BASE + '/cambiarActivoIndiceAjax', { id: id, activo: activo ? 'true' : 'false' }).then((res) => {
            if (!res.ok) { mostrarError(res.mensaje); return; }
            tableroDesactualizado = true;
        }).catch(() => mostrarError('Error de conexión al cambiar el estado.'));
    };
})();
