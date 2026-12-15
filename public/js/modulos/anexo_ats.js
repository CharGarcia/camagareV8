/* Anexo Transaccional Simplificado (ATS) */
(function () {
  'use strict';

  const base   = window.BASE_URL || '';
  const modulo = window.R_MODULO || 'modulos/anexo-ats';

  const form       = document.getElementById('form-ats');
  const mesSel      = document.getElementById('ats-mes');
  const semestWrap  = document.getElementById('ats-semestral-wrap');
  const semestChk   = document.getElementById('ats-semestral');
  const ventasChk   = document.getElementById('ats-ventas');
  const btn         = document.getElementById('ats-generar');
  const resultado   = document.getElementById('ats-resultado');

  // El semestre RIMPE solo aplica a junio (06) y diciembre (12)
  function toggleSemestral() {
    const m = mesSel.value;
    const aplica = (m === '06' || m === '12');
    semestWrap.style.display = aplica ? '' : 'none';
    if (!aplica) semestChk.checked = false;
  }
  mesSel.addEventListener('change', toggleSemestral);
  toggleSemestral();

  const anioSel = document.getElementById('ats-anio');

  // Resumen del pie de la tarjeta de control (último periodo revisado/generado)
  function pintarResumen(j, nErrores) {
    const set = function (id, v) { const el = document.getElementById(id); if (el) el.textContent = v; };
    set('ats-stat-periodo', mesSel.value + '/' + anioSel.value);
    set('ats-stat-compras', String(j.registros || 0));
    set('ats-stat-ventas', j.incluye_ventas === false ? 'No incluidas' : String(j.ventas || 0));
    set('ats-stat-errores', String(nErrores));
  }

  // Limpiar: vuelve al periodo sugerido (el mes pasado) y a las opciones por defecto
  document.getElementById('ats-limpiar').addEventListener('click', function () {
    if (enCurso) return;
    mesSel.value  = form.dataset.mesSugerido || mesSel.value;
    anioSel.value = form.dataset.anioSugerido || anioSel.value;
    ventasChk.checked = false;
    semestChk.checked = false;
    toggleSemestral();
  });

  function alerta(tipo, html) {
    resultado.innerHTML =
      '<div class="alert alert-' + tipo + ' mb-0">' + html + '</div>';
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // Lista colapsable de errores/advertencias (máx. 50 visibles, salvo 'todos')
  function listaValidacion(titulo, items, color, abierta, todos) {
    if (!items || items.length === 0) return '';
    const visibles = todos ? items : items.slice(0, 50);
    let h = '<details class="mt-2"' + (abierta ? ' open' : '') + '><summary class="text-' + color + ' fw-semibold">' +
            titulo + ' (' + items.length + ')</summary>' +
            '<ul class="small mb-0 mt-1">';
    visibles.forEach(function (it) { h += '<li class="text-' + color + '">' + esc(it) + '</li>'; });
    if (items.length > visibles.length) {
      h += '<li class="text-muted">… y ' + (items.length - visibles.length) + ' más</li>';
    }
    h += '</ul></details>';
    return h;
  }

  let enCurso = false;
  // Sacar del XML las compras con retención anterior al documento (el DIMM las
  // rechaza) para ingresarlas a mano. Solo se activa con el botón de la revisión.
  let excluirRetAnterior = false;

  function datosForm(revisar) {
    const fd = new FormData();
    fd.append('mes', mesSel.value);
    fd.append('anio', document.getElementById('ats-anio').value);
    fd.append('semestral', semestChk.checked ? '1' : '0');
    fd.append('ventas', ventasChk.checked ? '1' : '0');
    if (excluirRetAnterior) fd.append('excluir_ret_anterior', '1');
    if (revisar) fd.append('revisar', '1');
    return fd;
  }

  function pedir(fd) {
    return fetch(base + '/' + modulo + '/generarAjax', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: fd
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
  }

  function ocupado(texto) {
    enCurso = true;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> ' + texto;
  }

  function libre() {
    enCurso = false;
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-gear me-1"></i>Generar';
  }

  // ── Aviso del periodo: ya generado / descargado / presentado en el SRI ──────
  // Para que nadie cargue dos veces el mismo anexo en el SRI. Lo generado y lo
  // descargado sale de la auditoría; lo presentado, de la marca manual.
  const aviso = document.getElementById('ats-aviso-periodo');
  const perm  = window.ATS_PERM || {};
  let estado  = null;      // último estado consultado del periodo elegido
  let consultaN = 0;       // descarta respuestas de un periodo que ya no está elegido

  function consultarEstado() {
    const n = ++consultaN;
    const url = base + '/' + modulo + '/estadoPeriodoAjax?mes=' + encodeURIComponent(mesSel.value) +
                '&anio=' + encodeURIComponent(anioSel.value);
    return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (n !== consultaN) return estado;
        estado = (j && j.ok) ? j : null;
        pintarAviso();
        return estado;
      })
      .catch(function () { if (n === consultaN) { estado = null; pintarAviso(); } return null; });
  }

  function pintarAviso() {
    const e = estado;
    const gen = e ? (e.generaciones || []) : [];
    const des = e ? (e.descargas || []) : [];
    const pre = e ? (e.presentaciones || []) : [];
    if (!e || (gen.length === 0 && des.length === 0 && pre.length === 0)) {
      aviso.hidden = true;
      aviso.innerHTML = '';
      return;
    }

    let h;
    if (pre.length > 0) {
      h = '<div class="alert alert-danger mb-0 py-2 px-3 small">' +
          '<div class="fw-bold mb-1"><i class="bi bi-shield-check me-1"></i>El ATS ' + esc(e.periodo) +
          ' YA FUE PRESENTADO en el SRI. No lo vuelva a cargar; si lo corrige, preséntelo como sustitutivo.</div><ul class="mb-1 ps-3">';
      pre.forEach(function (p) {
        h += '<li><strong>' + (p.tipo === 'sustitutiva' ? 'Sustitutiva' : 'Original') + '</strong> presentada el ' +
             esc(p.fecha_presentacion) + (p.semestral ? ' (semestral)' : '') +
             (p.numero_comprobante ? ' · comprobante SRI ' + esc(p.numero_comprobante) : '') +
             (p.observacion ? ' · ' + esc(p.observacion) : '') +
             ' <span class="text-muted">— marcado por ' + esc(p.usuario || '¿?') + ' el ' + esc(p.marcado_el) + '</span>';
        if (perm.eliminar) {
          h += ' <a href="#" class="link-danger ms-1" data-quitar-presentado="' + p.id + '" title="Quitar esta marca">Quitar</a>';
        }
        h += '</li>';
      });
      h += '</ul>';
    } else {
      h = '<div class="alert alert-warning mb-0 py-2 px-3 small">' +
          '<div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>El ATS ' + esc(e.periodo) +
          ' ya fue generado. Si ya lo cargó en el SRI, no lo vuelva a cargar y márquelo como presentado.</div>';
    }

    if (gen.length > 0) {
      const g = gen[0];
      h += '<div>Generado <strong>' + gen.length + '</strong> vez(ces); la última el ' + esc(g.fecha) +
           (g.usuario ? ' por ' + esc(g.usuario) : '') + ' (' + g.registros + ' registro(s) de compras, ' + esc(g.ambiente) + ').</div>';
    }
    if (des.length > 0) {
      const d = des[0];
      h += '<div>Descargado <strong>' + des.length + '</strong> vez(ces); la última el ' + esc(d.fecha) +
           (d.usuario ? ' por ' + esc(d.usuario) : '') + (d.archivo ? ' (' + esc(d.archivo) + ')' : '') + '.</div>';
    }

    if (perm.crear && e.puede_marcar) {
      h += '<div class="mt-2"><button type="button" class="btn btn-sm ' + (pre.length ? 'btn-outline-danger' : 'btn-warning') +
           '" id="ats-marcar-presentado"><i class="bi bi-check2-square me-1"></i>' +
           (pre.length ? 'Marcar una sustitutiva como presentada' : 'Marcar como presentado en el SRI') + '</button></div>';
    }
    h += '</div>';

    aviso.innerHTML = h;
    aviso.hidden = false;
  }

  function hoyIso() {
    const d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  function postForm(accion, datos) {
    const fd = new FormData();
    Object.keys(datos).forEach(function (k) { fd.append(k, datos[k]); });
    return fetch(base + '/' + modulo + '/' + accion, {
      method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd
    }).then(function (r) { return r.json(); });
  }

  function marcarPresentado() {
    const periodo = mesSel.value + '/' + anioSel.value;
    Swal.fire({
      title: 'ATS ' + periodo + ' presentado en el SRI',
      html:
        '<div class="text-start small">' +
        '<label class="form-label fw-semibold mb-1" for="ats-p-fecha">Fecha de presentación</label>' +
        '<input type="date" id="ats-p-fecha" class="form-control form-control-sm mb-2" value="' + hoyIso() + '" max="' + hoyIso() + '">' +
        '<label class="form-label fw-semibold mb-1" for="ats-p-numero">N° de comprobante del SRI (opcional)</label>' +
        '<input type="text" id="ats-p-numero" class="form-control form-control-sm mb-2" maxlength="50">' +
        '<label class="form-label fw-semibold mb-1" for="ats-p-obs">Observación (opcional)</label>' +
        '<input type="text" id="ats-p-obs" class="form-control form-control-sm" maxlength="300">' +
        '</div>',
      showCancelButton: true,
      confirmButtonText: 'Marcar como presentado',
      cancelButtonText: 'Cancelar',
      focusConfirm: false,
      showLoaderOnConfirm: true,
      preConfirm: function () {
        const fecha = document.getElementById('ats-p-fecha').value;
        if (!fecha) { Swal.showValidationMessage('Indique la fecha de presentación.'); return false; }
        return postForm('marcarPresentadoAjax', {
          mes: mesSel.value, anio: anioSel.value, semestral: semestChk.checked ? '1' : '0',
          fecha_presentacion: fecha,
          numero_comprobante: document.getElementById('ats-p-numero').value,
          observacion: document.getElementById('ats-p-obs').value
        }).then(function (j) {
          if (!j || !j.ok) { Swal.showValidationMessage((j && j.mensaje) || 'No se pudo guardar.'); return false; }
          return j;
        }).catch(function () { Swal.showValidationMessage('Error de conexión.'); return false; });
      },
      allowOutsideClick: function () { return !Swal.isLoading(); }
    }).then(function (r) {
      if (r.isConfirmed) {
        consultarEstado();
        Swal.fire({ icon: 'success', title: 'Marcado como presentado', timer: 1500, showConfirmButton: false });
      }
    });
  }

  function quitarPresentado(id) {
    Swal.fire({
      icon: 'warning',
      title: '¿Quitar la marca de presentado?',
      text: 'Solo se quita la marca en el sistema; no cambia nada en el SRI.',
      showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar'
    }).then(function (r) {
      if (!r.isConfirmed) return;
      postForm('quitarPresentadoAjax', { id: id }).then(function (j) {
        if (!j || !j.ok) { Swal.fire('Error', (j && j.mensaje) || 'No se pudo quitar la marca.', 'error'); return; }
        consultarEstado();
      });
    });
  }

  aviso.addEventListener('click', function (ev) {
    const q = ev.target.closest('[data-quitar-presentado]');
    if (q) { ev.preventDefault(); quitarPresentado(q.getAttribute('data-quitar-presentado')); return; }
    if (ev.target.closest('#ats-marcar-presentado')) marcarPresentado();
  });

  mesSel.addEventListener('change', consultarEstado);
  anioSel.addEventListener('change', consultarEstado);
  document.getElementById('ats-limpiar').addEventListener('click', function () { if (!enCurso) consultarEstado(); });
  consultarEstado();

  // Antes de generar: si el periodo ya se presentó (o ya se descargó), pedir
  // confirmación. Siempre con el estado recién consultado, no el de la pantalla.
  function confirmarPeriodo() {
    return consultarEstado().then(function (e) {
      if (!e) return true;
      const pre = e.presentaciones || [];
      const des = e.descargas || [];
      if (pre.length > 0) {
        const ult = pre[pre.length - 1];
        return Swal.fire({
          icon: 'warning',
          title: 'El ATS ' + e.periodo + ' ya fue presentado',
          html: 'Se presentó en el SRI el <strong>' + esc(ult.fecha_presentacion) + '</strong>' +
                (ult.numero_comprobante ? ' (comprobante ' + esc(ult.numero_comprobante) + ')' : '') + '.<br>' +
                'Generarlo otra vez solo tiene sentido para una <strong>declaración sustitutiva</strong>. ¿Continuar?',
          showCancelButton: true, confirmButtonText: 'Sí, es sustitutiva', cancelButtonText: 'Cancelar',
          confirmButtonColor: '#dc3545'
        }).then(function (r) { return r.isConfirmed; });
      }
      if (des.length > 0) {
        return Swal.fire({
          icon: 'question',
          title: 'El ATS ' + e.periodo + ' ya se descargó',
          html: 'Se descargó el ' + esc(des[0].fecha) + (des[0].usuario ? ' por ' + esc(des[0].usuario) : '') + '.<br>' +
                'Si ya lo cargó en el SRI, no vuelva a cargarlo. ¿Generarlo de nuevo?',
          showCancelButton: true, confirmButtonText: 'Generar de nuevo', cancelButtonText: 'Cancelar'
        }).then(function (r) { return r.isConfirmed; });
      }
      return true;
    });
  }

  // Paso 1: revisar el periodo. Si hay errores se muestran y NO se genera,
  // salvo que el usuario lo pida expresamente; sin errores, se genera directo.
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (enCurso) return;
    excluirRetAnterior = false;
    enCurso = true; // bloquea un segundo clic mientras se consulta/confirma
    confirmarPeriodo().then(function (seguir) {
      enCurso = false;
      if (seguir) revisar();
    });
  });

  function revisar() {
    if (enCurso) return;
    ocupado('Revisando...');
    alerta('info', 'Revisando los documentos del periodo antes de generar el anexo...');

    pedir(datosForm(true))
      .then(function (res) {
        const j = res.j || {};
        if (!res.ok || !j.ok) {
          alerta('danger', '<strong>Error:</strong> ' + (j.mensaje || 'No se pudo revisar el periodo.'));
          libre();
          return;
        }
        const errores = j.errores || [];
        pintarResumen(j, errores.length);
        if (errores.length === 0) {
          generar();
          return;
        }
        let html = '<div><i class="fas fa-exclamation-triangle text-danger me-1"></i> La revisión encontró <strong>' +
                   errores.length + '</strong> error(es) que el SRI rechazaría. Corríjalos en los documentos o fichas ' +
                   'indicados y vuelva a pulsar <strong>Generar</strong>. El anexo todavía no se generó.</div>';
        html += listaValidacion('Errores', errores, 'danger', true, true);
        html += listaValidacion('Advertencias', j.advertencias || [], 'warning', false, true);
        const nRetAnt = parseInt(j.ret_anterior || 0, 10);
        html += '<div class="mt-3 d-flex gap-2 flex-wrap">';
        if (nRetAnt > 0) {
          html += '<button type="button" class="btn btn-warning btn-sm" id="ats-generar-excluyendo" ' +
                  'title="Las compras cuya retención es anterior al documento no van al XML; se listan en la hoja ' +
                  '«Ingresar en DIMM» del Excel para ingresarlas a mano en el programa del SRI.">' +
                  '<i class="fas fa-filter me-1"></i> Generar sin ' + nRetAnt + ' documento(s) con retención anterior ' +
                  '(ingresarlos a mano en el DIMM)</button>';
        }
        html += '<button type="button" class="btn btn-outline-danger btn-sm" id="ats-generar-igual">' +
                '<i class="fas fa-cogs me-1"></i> Generar de todas formas</button></div>';
        resultado.innerHTML = html;
        document.getElementById('ats-generar-igual').addEventListener('click', function () {
          if (enCurso) return;
          excluirRetAnterior = false;
          generar();
        });
        const btnExcluir = document.getElementById('ats-generar-excluyendo');
        if (btnExcluir) {
          btnExcluir.addEventListener('click', function () {
            if (enCurso) return;
            excluirRetAnterior = true;
            generar();
          });
        }
        libre();
      })
      .catch(function () {
        alerta('danger', 'Error de comunicación al revisar el periodo.');
        libre();
      });
  }

  // Paso 2: generar el XML/ZIP.
  function generar() {
    ocupado('Generando...');
    alerta('info', 'Generando Anexo ATS, espere por favor...');

    pedir(datosForm(false))
      .then(function (res) {
        const j = res.j || {};
        if (!res.ok || !j.ok) {
          alerta('danger', '<strong>Error:</strong> ' + (j.mensaje || 'No se pudo generar el anexo.'));
          return;
        }
        const errores = j.errores || [];
        const advert  = j.advertencias || [];
        pintarResumen(j, errores.length);

        let html = '<div class="d-flex flex-column gap-2">';
        var ambienteBadge = j.ambiente
          ? ' <span class="badge ' + (j.ambiente === 'Producción' ? 'bg-danger' : 'bg-secondary') +
            '">Ambiente: ' + j.ambiente + '</span>'
          : '';
        // Qué módulos entraron: el de ventas es opcional y conviene que quede a la
        // vista, para que nadie presente sin ventas sin darse cuenta (ni al revés).
        var detalleVentas = j.incluye_ventas === false
          ? ' <span class="badge bg-warning text-dark">Sin módulo de ventas</span>'
          : ' y <strong>' + (j.ventas || 0) + '</strong> de ventas';

        if (errores.length === 0) {
          html += '<div><i class="fas fa-check-circle text-success me-1"></i> Anexo generado con <strong>' +
                  (j.registros || 0) + '</strong> registro(s) de compras' + detalleVentas + '.' + ambienteBadge +
                  ' <span class="text-success">Validación sin errores.</span></div>';
        } else {
          html += '<div><i class="fas fa-exclamation-triangle text-danger me-1"></i> Anexo generado con <strong>' +
                  (j.registros || 0) + '</strong> registro(s) de compras' + detalleVentas + '.' + ambienteBadge +
                  ' La validación encontró <strong>' + errores.length + '</strong> error(es). Corrija antes de cargar al SRI.</div>';
        }
        const nExcl = parseInt(j.excluidos || 0, 10);
        if (nExcl > 0) {
          html += '<div class="text-warning-emphasis"><i class="fas fa-filter me-1"></i> Se excluyeron <strong>' + nExcl +
                  '</strong> documento(s) con retención anterior al documento. Ingréselos a mano en el DIMM con los ' +
                  'datos de la hoja <strong>«Ingresar en DIMM»</strong> del Excel.</div>';
        }
        html += '<div class="d-flex gap-2 flex-wrap">';
        if (j.url_zip) {
          html += '<a class="btn btn-success btn-sm" href="' + j.url_zip +
                  '"><i class="fas fa-file-archive me-1"></i> Descargar ' + j.zip + ' (para el SRI)</a>';
        }
        html += '<a class="btn btn-outline-secondary btn-sm" href="' + j.url_xml +
                '"><i class="fas fa-file-code me-1"></i> Descargar ' + j.xml + '</a>';
        if (j.url_excel) {
          html += '<a class="btn btn-outline-success btn-sm" href="' + j.url_excel +
                  '"><i class="fas fa-file-excel me-1"></i> Descargar detalle (Excel)</a>';
        }
        html += '</div>';
        html += listaValidacion('Errores', errores, 'danger');
        html += listaValidacion('Advertencias', advert, 'warning');
        html += '</div>';
        resultado.innerHTML = html;
      })
      .catch(function () {
        alerta('danger', 'Error de comunicación al generar el anexo.');
      })
      .finally(function () { libre(); consultarEstado(); });
  }

  // Al descargar el XML o el ZIP, el servidor lo deja en la auditoría: se
  // refresca el aviso para que muestre la descarga y el botón de presentado.
  resultado.addEventListener('click', function (ev) {
    const a = ev.target.closest('a[href*="/descargar?archivo="]');
    if (a) setTimeout(consultarEstado, 1500);
  });
})();
