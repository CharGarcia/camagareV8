<?php

/** @var string $titulo */
/** @var int $nivel */
/** @var int $idUsuarioSel */
/** @var int $idEmpresaSel */
/** @var array|null $usuarioSel */
/** @var array|null $empresaSel */
/** @var bool $empresaAsignada */
/** @var array $modulos */
/** @var array $opcionesUsuarios */
/** @var array $opcionesEmpresas */
/** @var array $combosActivos */
$base = BASE_URL;
$opcionesUsuarios = $opcionesUsuarios ?? [];
$opcionesEmpresas = $opcionesEmpresas ?? [];
$combosActivos = $combosActivos ?? [];
$msg = $_SESSION['permisos_msg'] ?? null;
unset($_SESSION['permisos_msg']);
$limiteUsuarios = $limiteUsuarios ?? null;
$empresaAsignada = $empresaAsignada ?? true;
$esSuper = ($nivel ?? 1) >= 3;
$limiteLleno = $limiteUsuarios !== null && $limiteUsuarios['actual'] >= $limiteUsuarios['max'];
?>
<style>
/* Contenedor scrollable propio (evita el CSS global de cmg-table-card que recortaba filas) */
.permisos-tabla-wrap {
    max-height: calc(100dvh - 320px);
    overflow-y: auto;
    overflow-x: hidden;
    border: 1px solid #dee2e6;
    border-radius: .375rem;
}
.permisos-tabla-wrap thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #f8f9fa;
    box-shadow: inset 0 -1px 0 #dee2e6;
}
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-0"><i class="bi bi-shield-lock"></i> <?= htmlspecialchars($titulo) ?></h5>
        <p class="text-muted mb-0 small">
            Seleccione usuario, luego empresa, y finalmente Mostrar para asignar permisos.
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($limiteUsuarios !== null): ?>
            <?php $disponibles = max(0, $limiteUsuarios['max'] - $limiteUsuarios['actual']); ?>
            <span class="badge <?= $limiteLleno ? 'bg-danger' : 'bg-success bg-opacity-10 text-success border border-success' ?> px-3 py-2"
                  style="font-size:.8rem;" title="Usuarios de esta empresa">
                <i class="bi bi-people me-1"></i>
                <?= $limiteUsuarios['actual'] ?>/<?= $limiteUsuarios['max'] ?> usuarios &nbsp;·&nbsp;
                <?= $limiteLleno ? '<strong>Sin cupos disponibles</strong>' : "<strong>{$disponibles}</strong> disponible" . ($disponibles !== 1 ? 's' : '') ?>
            </span>
        <?php endif; ?>
        <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver</a>
        <?php // El cupo se valida contra la empresa que se elija dentro del modal, no
              // contra la empresa activa: el administrador puede tener otra con espacio. ?>
        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalCrearUsuario">
            <i class="bi bi-person-plus"></i> Crear usuario
        </button>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-<?= htmlspecialchars($msg[0]) ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($msg[1]) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($limiteLleno): ?>
<div class="alert alert-warning d-flex align-items-center gap-3 py-2 px-3" role="alert">
    <i class="bi bi-whatsapp text-success fs-4 flex-shrink-0"></i>
    <div class="small">
        <strong>Ha alcanzado el límite de usuarios para esta empresa.</strong>
        Para ampliar el número de usuarios, comuníquese con el administrador por WhatsApp:
        <a href="https://wa.me/593958924831" target="_blank" class="fw-bold text-success text-decoration-none ms-1">
            <i class="bi bi-whatsapp"></i> 0958924831
        </a>
    </div>
</div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/config/permisos-modulos" id="form-permisos-buscar">
            <input type="hidden" name="mostrar" value="1">
            <input type="hidden" name="u" id="input-u" value="<?= (int)$idUsuarioSel ?>">
            <?php
            // El usuario que se está mostrando debe figurar en el selector aunque haya
            // quedado fuera de los 500 precargados (si no, el selector se vería vacío).
            if ($idUsuarioSel > 0 && !empty($usuarioSel)) {
                $yaEsta = false;
                foreach ($opcionesUsuarios as $o) {
                    if ((int) ($o['value'] ?? 0) === $idUsuarioSel) { $yaEsta = true; break; }
                }
                if (!$yaEsta) {
                    array_unshift($opcionesUsuarios, [
                        'value' => $idUsuarioSel,
                        'text'  => ($usuarioSel['nombre'] ?? '') . ' (' . ($usuarioSel['cedula'] ?? '') . ')',
                        'mail'  => trim((string) ($usuarioSel['mail'] ?? '')),
                    ]);
                }
            }
            ?>
            <?php // Usuario y empresa en la misma fila: elegir el usuario carga sus empresas
                  // en el segundo selector; Mostrar carga los módulos. ?>
            <div class="d-flex flex-wrap align-items-start gap-2" id="fila-permisos-selectores">
                <div class="flex-grow-1" style="flex-basis:360px;min-width:260px;">
                    <label class="form-label small mb-1 d-block" for="select-usuario"><i class="bi bi-person"></i> Usuario</label>
                    <select id="select-usuario" class="form-select form-select-sm">
                        <option value="">Buscar usuario por nombre, cédula, identificación o correo...</option>
                        <?php foreach ($opcionesUsuarios as $opt): ?>
                            <option value="<?= (int)$opt['value'] ?>" data-mail="<?= htmlspecialchars($opt['mail'] ?? '') ?>" <?= ($opt['value'] ?? 0) == $idUsuarioSel ? 'selected' : '' ?>><?= htmlspecialchars($opt['text'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex-grow-1" style="flex-basis:360px;min-width:260px;">
                    <label class="form-label small mb-1 d-block" for="select-empresa"><i class="bi bi-building"></i> Empresa</label>
                    <select id="select-empresa" name="e" class="form-select form-select-sm">
                        <option value="">Primero elija un usuario...</option>
                        <?php foreach ($opcionesEmpresas as $opt): ?>
                            <option value="<?= (int)$opt['value'] ?>" <?= ($opt['value'] ?? 0) == $idEmpresaSel ? 'selected' : '' ?>><?= htmlspecialchars($opt['text'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div id="empresa-msg" class="text-danger small mt-1 d-none"><i class="bi bi-exclamation-circle"></i> Debe seleccionar una empresa.</div>
                    <?php if ($esSuper): ?>
                    <div id="empresa-no-asignada-aviso" class="small mt-1 d-none text-warning-emphasis">
                        <i class="bi bi-info-circle"></i> Esta empresa <strong>no está asignada</strong> al usuario. Se le asignará al guardar los permisos.
                    </div>
                    <?php endif; ?>
                </div>
                <div>
                    <?php // Etiqueta invisible: iguala la altura de las etiquetas de los selectores
                          // para que los botones arranquen a la misma altura que los controles. ?>
                    <label class="form-label small mb-1 d-block">&nbsp;</label>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap" id="btn-mostrar-modulos"><i class="bi bi-search"></i> Mostrar módulos</button>
                        <button type="button" id="btn-anterior" class="btn btn-outline-secondary btn-sm text-nowrap" title="Limpiar la selección y empezar de nuevo"><i class="bi bi-x-lg"></i> Limpiar</button>
                    </div>
                </div>
            </div>
            <?php if ($esSuper): ?>
            <div class="text-muted small mt-2">
                <i class="bi bi-info-circle"></i>
                Puede buscar <strong>cualquier usuario activo</strong> y <strong>cualquier empresa activa</strong> del sistema.
                En el desplegable, las empresas que el usuario <strong>ya tiene asignadas</strong> van primero y con la marca
                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-circle"></i> Asignada</span>;
                las demás se le asignan al guardar los permisos.
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<script>
// Configuración común de los selectores de empresa (TomSelect) de esta pantalla:
// se busca por nombre comercial (text), razón social y RUC, y cada opción muestra
// la razón social debajo del nombre comercial. Las opciones llegan del servidor
// (opcionEmpresa) con los campos razon_social y ruc.
window.cmgEmpresaTomSelect = function() {
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    // Marca "Asignada" / "No asignada": solo cuando la opción trae el dato (listas
    // del superadministrador). El administrador solo ve empresas asignadas, así
    // que ahí no se pinta nada.
    function marcaAsignada(data) {
        if (data.asignada === true) {
            return ' <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-1" style="font-size:.68rem;"><i class="bi bi-check-circle"></i> Asignada</span>';
        }
        if (data.asignada === false) {
            return ' <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 ms-1" style="font-size:.68rem;">No asignada</span>';
        }
        return '';
    }
    return {
        searchField: ['text', 'razon_social', 'ruc'],
        render: {
            option: function(data, escape) {
                var html = '<div class="d-flex align-items-start gap-1' + (data.asignada === true ? ' fw-semibold' : (data.asignada === false ? ' text-muted' : '')) + '">'
                    + (data.asignada === true ? '<i class="bi bi-check-circle-fill text-success mt-1"></i>' : (data.asignada === false ? '<i class="bi bi-circle text-secondary opacity-50 mt-1"></i>' : ''))
                    + '<div>' + esc(data.text) + marcaAsignada(data);
                if (data.razon_social && data.razon_social !== data.text.replace(/\s*\([^)]*\)\s*$/, '')) {
                    html += '<div class="small text-muted fw-normal">' + esc(data.razon_social) + '</div>';
                }
                return html + '</div></div>';
            },
            item: function(data, escape) {
                return '<div>' + esc(data.text) + marcaAsignada(data) + '</div>';
            }
        }
    };
};

// Selectores de usuario: se busca por nombre, cédula/identificación (van en
// "text") y correo, que se muestra bajo el nombre en el desplegable.
window.cmgUsuarioTomSelect = function() {
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    return {
        searchField: ['text', 'mail'],
        render: {
            option: function(data) {
                var html = '<div>' + esc(data.text);
                if (data.mail) {
                    html += '<div class="small text-muted"><i class="bi bi-envelope me-1"></i>' + esc(data.mail) + '</div>';
                }
                return html + '</div>';
            }
        }
    };
};

(function() {
    var form = document.getElementById('form-permisos-buscar');
    var selectEmpresa = document.getElementById('select-empresa');
    var empresaMsg = document.getElementById('empresa-msg');
    if (!form || !selectEmpresa || !empresaMsg) return;

    form.addEventListener('submit', function(e) {
        var inputU = document.getElementById('input-u');
        if (inputU && !inputU.value) {
            e.preventDefault();
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'info', title: 'Seleccione un usuario', text: 'Primero elija el usuario y luego la empresa.' });
            } else {
                alert('Seleccione un usuario.');
            }
            return;
        }
        if (!selectEmpresa.value) {
            e.preventDefault();
            empresaMsg.classList.remove('d-none');
            selectEmpresa.focus();
        } else {
            empresaMsg.classList.add('d-none');
        }
    });

    selectEmpresa.addEventListener('change', function() {
        empresaMsg.classList.add('d-none');
    });

})();

// Al cambiar el usuario o la empresa, lo que está abajo (lista de módulos,
// vendedores y pestañas que puede ver) corresponde a la selección anterior: se
// oculta hasta que se pulse «Mostrar módulos» y la página recargue con la nueva
// combinación. Lo llaman los eventos de TomSelect de ambos selectores (más abajo).
window.cmgOcultarResultadoPermisos = function() {
    var resultado = document.getElementById('permisos-resultado');
    if (resultado) resultado.classList.add('d-none');
};
</script>

<?php if (!empty($modulos)): ?><div id="permisos-resultado"><?php endif; ?>
<?php if (!empty($modulos) && !$empresaAsignada): ?>
    <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 py-2 px-3" role="alert" id="alerta-empresa-no-asignada">
        <div class="small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Esta empresa no está asignada a este usuario.</strong>
            Puede marcar los permisos igualmente: la empresa se le asignará al guardar el primero.
        </div>
        <button type="button" id="btn-asignar-empresa" class="btn btn-warning btn-sm flex-shrink-0">
            <i class="bi bi-building-add"></i> Asignar empresa ahora
        </button>
    </div>
    <script>
        (function() {
            var base = '<?= $base ?>';
            var btn = document.getElementById('btn-asignar-empresa');
            var alerta = document.getElementById('alerta-empresa-no-asignada');
            if (!btn) return;

            btn.addEventListener('click', function() {
                btn.disabled = true;
                var fd = new FormData();
                fd.append('id_usuario', '<?= (int)$idUsuarioSel ?>');
                fd.append('id_empresa', '<?= (int)$idEmpresaSel ?>');

                fetch(base + '/config/permisos-modulos?action=asignarEmpresa', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (j.ok) {
                            alerta.className = 'alert alert-success py-2 px-3';
                            alerta.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Empresa asignada al usuario.';
                        } else {
                            btn.disabled = false;
                            if (typeof Swal !== 'undefined') {
                                Swal.fire({ icon: 'error', title: 'No se pudo asignar', text: j.error || 'Error al asignar la empresa.' });
                            } else {
                                alert(j.error || 'Error al asignar la empresa.');
                            }
                        }
                    })
                    .catch(function() {
                        btn.disabled = false;
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo asignar la empresa.' });
                        } else {
                            alert('Error de conexión.');
                        }
                    });
            });
        })();
    </script>
<?php endif; ?>

<?php if (!empty($modulos)): ?>
    <?php // Modificar y Eliminar de un administrador solo los cambia el superadministrador
          // (lo exige el servidor; aquí solo se ven bloqueados).
          $bloqueaMod = (new \App\Rules\PermisosModulosRules())->bloqueaModificarEliminar((int)$nivel, (int)($usuarioSel['nivel'] ?? 0));
          $attrBloqueo = $bloqueaMod ? ' disabled title="' . htmlspecialchars(\App\Rules\PermisosModulosRules::MENSAJE_BLOQUEO) . '"' : ''; ?>
    <div class="card" id="card-modulos">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <strong><i class="bi bi-person-fill"></i> <?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?> - <i class="bi bi-building"></i> <?= htmlspecialchars($empresaSel['nombre_comercial'] ?? $empresaSel['ruc'] ?? '') ?></strong>
            <div class="d-flex gap-2 flex-wrap">
                <?php if ((int)($usuarioSel['nivel'] ?? 0) < 3): ?>
                    <?php if ($nivel >= 3 && !empty($combosActivos)): ?>
                    <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalAplicarCombo">
                        <i class="bi bi-box-seam"></i> Aplicar combo
                    </button>
                    <?php endif; ?>
                    <?php if (!$bloqueaMod): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCopiarDesdeEmpresa">
                        <i class="bi bi-building-gear"></i> Copiar desde otra empresa
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCopiarPermisos">
                        <i class="bi bi-files"></i> Copiar permisos a otro usuario
                    </button>
                <?php endif; ?>
                <?php // El PDF también se ofrece para un usuario nivel 3: ahí documenta que tiene acceso total. ?>
                <a href="<?= $base ?>/config/permisos-modulos?action=exportPdf&amp;u=<?= (int)$idUsuarioSel ?>&amp;e=<?= (int)$idEmpresaSel ?>"
                   class="btn btn-outline-danger btn-sm" title="Descargar PDF de los módulos asignados a este usuario en esta empresa">
                    <i class="bi bi-file-earmark-pdf"></i> PDF
                </a>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= $base ?>/config/permisos-modulos" id="form-permisos">
                <input type="hidden" name="action" value="guardar">
                <input type="hidden" name="id_usuario" value="<?= (int)$idUsuarioSel ?>">
                <input type="hidden" name="id_empresa" value="<?= (int)$idEmpresaSel ?>">
                <div class="mb-2 d-flex align-items-center gap-2">
                    <div class="input-group input-group-sm" style="max-width:350px">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" id="buscador-submodulo" class="form-control" placeholder="Buscar módulo o submódulo...">
                        <button type="button" id="btn-limpiar-busqueda" class="btn btn-outline-secondary d-none"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <small id="buscador-conteo" class="text-muted"></small>
                </div>
                <div class="permisos-tabla-wrap">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Módulo</th>
                                <th>Submódulo</th>
                                <th class="text-center" style="width:70px">Ver</th>
                                <th class="text-center" style="width:70px">Crear</th>
                                <th class="text-center" style="width:70px">Actualizar</th>
                                <th class="text-center" style="width:70px">Eliminar</th>
                                <th class="text-center bg-warning bg-opacity-10" style="width:90px" title="Marcar para ver todos los registros del módulo, de lo contrario solo verá los suyos.">Ver Todo <i class="bi bi-info-circle small"></i></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($modulos as $mod): ?>
                                <?php foreach ($mod['submodulos'] as $sub): ?>
                                    <tr class="perm-row" data-sub="<?= (int)$sub['id_submodulo'] ?>">
                                        <td class="align-middle"><span class="text-muted small"><?= htmlspecialchars($mod['nombre_modulo'] ?? '') ?></span></td>
                                        <td class="align-middle"><?= htmlspecialchars($sub['nombre_submodulo'] ?? '') ?><?= (($sub['ver'] ?? 0) || ($sub['crear'] ?? 0) || ($sub['actualizar'] ?? 0) || ($sub['eliminar'] ?? 0)) ? ' <i class="bi bi-check-circle-fill text-success" title="Con permisos"></i>' : '' ?></td>
                                        <td class="text-center align-middle">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][id_modulo]" value="<?= (int)($mod['id_modulo'] ?? 0) ?>">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][ver]" value="0">
                                            <input type="checkbox" class="form-check-input perm-check perm-ver" name="perm[<?= (int)$sub['id_submodulo'] ?>][ver]" value="1" <?= ($sub['ver'] ?? 0) ? 'checked' : '' ?>>
                                        </td>
                                        <td class="text-center align-middle">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][crear]" value="0">
                                            <input type="checkbox" class="form-check-input perm-check perm-crear" name="perm[<?= (int)$sub['id_submodulo'] ?>][crear]" value="1" <?= ($sub['crear'] ?? 0) ? 'checked' : '' ?>>
                                        </td>
                                        <td class="text-center align-middle">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][actualizar]" value="0">
                                            <input type="checkbox" class="form-check-input perm-check perm-actualizar" name="perm[<?= (int)$sub['id_submodulo'] ?>][actualizar]" value="1" <?= ($sub['actualizar'] ?? 0) ? 'checked' : '' ?><?= $attrBloqueo ?>>
                                        </td>
                                        <td class="text-center align-middle">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][eliminar]" value="0">
                                            <input type="checkbox" class="form-check-input perm-check perm-eliminar" name="perm[<?= (int)$sub['id_submodulo'] ?>][eliminar]" value="1" <?= ($sub['eliminar'] ?? 0) ? 'checked' : '' ?><?= $attrBloqueo ?>>
                                        </td>
                                        <td class="text-center align-middle bg-warning bg-opacity-10 border-start border-warning border-opacity-25">
                                            <input type="hidden" name="perm[<?= (int)$sub['id_submodulo'] ?>][t]" value="0">
                                            <input type="checkbox" class="form-check-input perm-check perm-t border-warning" name="perm[<?= (int)$sub['id_submodulo'] ?>][t]" value="1" <?= ($sub['t'] ?? 0) ? 'checked' : '' ?>>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="mt-2 small text-muted">
                    <i class="bi bi-info-circle"></i> Los cambios se guardan automáticamente al marcar cada casilla.
                    <?php if ($bloqueaMod): ?>
                    <span class="d-block"><i class="bi bi-lock-fill"></i> <?= htmlspecialchars(\App\Rules\PermisosModulosRules::MENSAJE_BLOQUEO) ?></span>
                    <?php endif; ?>
                    <span id="perm-status" class="ms-2"></span>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function() {
            var form = document.getElementById('form-permisos');
            if (!form) return;

            // El guardado es inmediato vía AJAX; evitar submit tradicional del form
            form.addEventListener('submit', function(e) { e.preventDefault(); });

            var base       = '<?= $base ?>';
            var idUsuario  = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa  = '<?= (int)$idEmpresaSel ?>';
            var statusEl   = document.getElementById('perm-status');
            var statusTimer = null;

            function setStatus(tipo, texto) {
                if (!statusEl) return;
                clearTimeout(statusTimer);
                var color = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                var icon  = tipo === 'ok' ? 'bi-check-circle-fill' : (tipo === 'err' ? 'bi-x-circle-fill' : 'bi-arrow-repeat');
                statusEl.className = color;
                statusEl.innerHTML = '<i class="bi ' + icon + '"></i> ' + texto;
                if (tipo === 'ok') {
                    statusTimer = setTimeout(function() { statusEl.innerHTML = ''; }, 2000);
                }
            }

            // Guarda la fila (submódulo) completa según el estado actual de sus checks
            function guardarFila(row) {
                var idSub = row.getAttribute('data-sub');
                var idMod = row.querySelector('input[name$="[id_modulo]"]').value;
                var get = function(cls) {
                    var c = row.querySelector('.' + cls);
                    return (c && c.checked) ? '1' : '0';
                };

                var fd = new FormData();
                fd.append('id_usuario', idUsuario);
                fd.append('id_empresa', idEmpresa);
                fd.append('id_modulo', idMod);
                fd.append('id_submodulo', idSub);
                fd.append('ver', get('perm-ver'));
                fd.append('crear', get('perm-crear'));
                fd.append('actualizar', get('perm-actualizar'));
                fd.append('eliminar', get('perm-eliminar'));
                fd.append('t', get('perm-t'));

                setStatus('load', 'Guardando...');
                fetch(base + '/config/permisos-modulos?action=guardarUno', {
                    method: 'POST', body: fd, credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (j.ok) {
                        // Lo que el servidor no dejó cambiar vuelve a su valor guardado
                        if (j.aviso && j.permisos) {
                            row.querySelector('.perm-actualizar').checked = !!j.permisos.actualizar;
                            row.querySelector('.perm-eliminar').checked = !!j.permisos.eliminar;
                        }
                        setStatus(j.aviso ? 'err' : 'ok', j.aviso || 'Guardado');
                        actualizarIndicadorFila(row);
                        // El primer permiso en una empresa sin asignar crea la asignación:
                        // el aviso de arriba deja de tener sentido.
                        if (j.empresa_asignada) marcarEmpresaAsignada();
                    } else {
                        setStatus('err', j.error || 'Error al guardar');
                    }
                })
                .catch(function() { setStatus('err', 'Error de conexión'); });
            }

            // Sustituye el aviso de "empresa no asignada" cuando la asignación ya se creó
            function marcarEmpresaAsignada() {
                var alerta = document.getElementById('alerta-empresa-no-asignada');
                if (!alerta) return;
                alerta.className = 'alert alert-success py-2 px-3';
                alerta.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Empresa asignada al usuario.';
            }

            // Actualiza el ícono de "con permisos" junto al nombre del submódulo
            function actualizarIndicadorFila(row) {
                var tieneAlguno = ['perm-ver','perm-crear','perm-actualizar','perm-eliminar'].some(function(cls) {
                    var c = row.querySelector('.' + cls);
                    return c && c.checked;
                });
                var celdaNombre = row.children[1];
                var icono = celdaNombre.querySelector('.bi-check-circle-fill');
                if (tieneAlguno && !icono) {
                    celdaNombre.insertAdjacentHTML('beforeend', ' <i class="bi bi-check-circle-fill text-success" title="Con permisos"></i>');
                } else if (!tieneAlguno && icono) {
                    icono.remove();
                }
            }

            document.querySelectorAll('.perm-row').forEach(function(row) {
                row.style.cursor = 'pointer';

                // Clic en la fila (fuera de un checkbox): alterna todos y guarda
                row.addEventListener('click', function(e) {
                    if (e.target.type === 'checkbox') return;
                    var checks = this.querySelectorAll('.perm-check:not(:disabled)');
                    var allChecked = Array.from(checks).every(function(c) { return c.checked; });
                    checks.forEach(function(c) { c.checked = !allChecked; });
                    guardarFila(this);
                });

                // Cambio en un checkbox individual: guarda
                row.querySelectorAll('.perm-check').forEach(function(chk) {
                    chk.addEventListener('change', function() {
                        guardarFila(row);
                    });
                });
            });
        })();
    </script>

    <script>
        (function() {
            var buscador  = document.getElementById('buscador-submodulo');
            var btnLimpiar = document.getElementById('btn-limpiar-busqueda');
            var conteo    = document.getElementById('buscador-conteo');
            if (!buscador) return;

            var allRows = Array.from(document.querySelectorAll('.perm-row'));
            var total   = allRows.length;

            function filtrar() {
                var q = buscador.value.toLowerCase().trim();
                var visibles = 0;
                allRows.forEach(function(row) {
                    var modulo    = (row.children[0].textContent || '').toLowerCase();
                    var submodulo = (row.children[1].textContent || '').toLowerCase();
                    var visible   = !q || modulo.indexOf(q) !== -1 || submodulo.indexOf(q) !== -1;
                    row.style.display = visible ? '' : 'none';
                    if (visible) visibles++;
                });
                btnLimpiar.classList.toggle('d-none', !q);
                conteo.textContent = q ? ('Mostrando ' + visibles + ' de ' + total) : '';
            }

            buscador.addEventListener('input', filtrar);
            btnLimpiar.addEventListener('click', function() {
                buscador.value = '';
                filtrar();
                buscador.focus();
            });
        })();
    </script>

    <?php // Vendedores que puede ver en el Reporte de Ventas por Vendedor. Solo aplica a
          // usuarios de nivel 1: los niveles 2 y 3 ya ven a todos los vendedores. La
          // pantalla completa ya exige nivel 2 o 3, así que solo ellos ven esta tarjeta. ?>
    <?php if ((int)($usuarioSel['nivel'] ?? 0) === 1): ?>
    <div class="card mt-3" id="card-vendedores-visibles">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <strong><i class="bi bi-person-badge"></i> Vendedores que puede ver</strong>
                <span class="text-secondary"><i class="bi bi-person-fill"></i> <?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></span>
                <span class="text-secondary">en el módulo de</span>
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-semibold" style="font-size:.85rem;">Reporte de Ventas por Vendedor</span>
            </div>
            <small id="vv-conteo" class="text-muted"></small>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-2">
                <i class="bi bi-info-circle"></i>
                Por defecto el usuario ve solo las ventas de <strong>su propio vendedor</strong>. Marque los demás vendedores
                cuyas ventas también podrá consultar. Si en el submódulo <em>Reporte de Ventas por Vendedor</em> tiene
                <strong>Ver Todo</strong>, verá a todos los vendedores sin importar esta lista.
            </p>
            <div class="mb-2 d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width:350px">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" id="vv-buscador" class="form-control" placeholder="Buscar vendedor...">
                </div>
                <span id="vv-status" class="small"></span>
            </div>
            <div class="permisos-tabla-wrap" style="max-height:320px;">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center text-nowrap" style="width:110px">Puede ver</th>
                            <th>Vendedor</th>
                            <th style="width:160px">Identificación</th>
                        </tr>
                    </thead>
                    <tbody id="vv-tbody">
                        <tr><td colspan="3" class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span> Cargando vendedores...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        (function() {
            var base      = '<?= $base ?>';
            var idUsuario = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa = '<?= (int)$idEmpresaSel ?>';
            var tbody     = document.getElementById('vv-tbody');
            var buscador  = document.getElementById('vv-buscador');
            var statusEl  = document.getElementById('vv-status');
            var conteoEl  = document.getElementById('vv-conteo');
            var statusTimer = null;
            if (!tbody) return;

            function setStatus(tipo, texto) {
                clearTimeout(statusTimer);
                var color = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                var icon  = tipo === 'ok' ? 'bi-check-circle-fill' : (tipo === 'err' ? 'bi-x-circle-fill' : 'bi-arrow-repeat');
                statusEl.className = 'small ' + color;
                statusEl.innerHTML = '<i class="bi ' + icon + '"></i> ';
                statusEl.appendChild(document.createTextNode(texto));
                if (tipo === 'ok') statusTimer = setTimeout(function() { statusEl.innerHTML = ''; }, 2000);
            }

            function mensaje(texto) {
                tbody.innerHTML = '';
                var tr = document.createElement('tr');
                var td = document.createElement('td');
                td.colSpan = 3;
                td.className = 'text-center text-muted py-3';
                td.textContent = texto;
                tr.appendChild(td);
                tbody.appendChild(tr);
            }

            function actualizarConteo() {
                var n = tbody.querySelectorAll('.vv-check:checked:not(:disabled)').length;
                conteoEl.textContent = n === 0 ? 'Solo su propio vendedor' : ('Su vendedor + ' + n + ' más');
            }

            function guardar(chk) {
                var fd = new FormData();
                fd.append('id_usuario', idUsuario);
                fd.append('id_empresa', idEmpresa);
                fd.append('id_vendedor', chk.value);
                fd.append('visible', chk.checked ? '1' : '0');
                setStatus('load', 'Guardando...');
                fetch(base + '/config/permisos-modulos?action=guardarVendedorVisible', {
                    method: 'POST', body: fd, credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (j.ok) {
                        setStatus('ok', 'Guardado');
                        actualizarConteo();
                    } else {
                        chk.checked = !chk.checked;
                        setStatus('err', j.error || 'Error al guardar');
                    }
                })
                .catch(function() {
                    chk.checked = !chk.checked;
                    setStatus('err', 'Error de conexión');
                });
            }

            function pintar(vendedores, idPropio) {
                tbody.innerHTML = '';
                if (!vendedores.length) { mensaje('La empresa no tiene vendedores registrados.'); return; }
                vendedores.forEach(function(v) {
                    var esPropio = v.id === idPropio;
                    var tr = document.createElement('tr');
                    tr.className = 'vv-row';
                    tr.style.cursor = esPropio ? 'default' : 'pointer';

                    var tdChk = document.createElement('td');
                    tdChk.className = 'text-center align-middle';
                    var chk = document.createElement('input');
                    chk.type = 'checkbox';
                    chk.className = 'form-check-input vv-check';
                    chk.value = v.id;
                    chk.checked = esPropio || v.visible;
                    chk.disabled = esPropio;
                    chk.addEventListener('change', function() { guardar(chk); });
                    tdChk.appendChild(chk);

                    var tdNom = document.createElement('td');
                    tdNom.className = 'align-middle';
                    tdNom.appendChild(document.createTextNode(v.nombre || ''));
                    if (esPropio) {
                        tdNom.insertAdjacentHTML('beforeend', ' <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Su vendedor</span>');
                    }
                    if (!v.activo) {
                        tdNom.insertAdjacentHTML('beforeend', ' <span class="badge bg-secondary bg-opacity-10 text-secondary">Inactivo</span>');
                    }

                    var tdId = document.createElement('td');
                    tdId.className = 'align-middle small text-muted';
                    tdId.textContent = v.identificacion || '';

                    tr.appendChild(tdChk);
                    tr.appendChild(tdNom);
                    tr.appendChild(tdId);
                    tr.addEventListener('click', function(e) {
                        if (e.target === chk || chk.disabled) return;
                        chk.checked = !chk.checked;
                        guardar(chk);
                    });
                    tbody.appendChild(tr);
                });
                actualizarConteo();
            }

            fetch(base + '/config/permisos-modulos?action=vendedoresVisiblesJson&u=' + encodeURIComponent(idUsuario) + '&e=' + encodeURIComponent(idEmpresa), {
                credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(j) {
                if (!j.ok) { mensaje(j.error || 'No se pudieron cargar los vendedores.'); return; }
                if (!j.tabla_existe) {
                    mensaje('Falta ejecutar database/usuarios_vendedores_visibles.sql para usar esta configuración.');
                    return;
                }
                pintar(j.vendedores || [], parseInt(j.id_propio, 10) || 0);
            })
            .catch(function() { mensaje('Error de conexión al cargar los vendedores.'); });

            buscador.addEventListener('input', function() {
                var q = buscador.value.toLowerCase().trim();
                tbody.querySelectorAll('.vv-row').forEach(function(row) {
                    row.style.display = !q || row.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                });
            });
        })();
    </script>

    <?php // Pestañas que puede ver: una tarjeta por cada módulo del catálogo
          // App\Helpers\PestanasModulo (hoy, Reporte de Inventarios). Sin configuración
          // el usuario ve todas; desmarcar una la oculta. Solo nivel 1, como vendedores. ?>
    <?php foreach (\App\Helpers\PestanasModulo::catalogo() as $pmModulo => $pmDef): $pmSlug = preg_replace('/[^a-z0-9]+/i', '-', $pmModulo); ?>
    <div class="card mt-3 pm-card" id="card-pestanas-<?= htmlspecialchars($pmSlug) ?>" data-modulo="<?= htmlspecialchars($pmModulo) ?>">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <strong><i class="bi <?= htmlspecialchars($pmDef['icono']) ?>"></i> Pestañas que puede ver</strong>
                <span class="text-secondary"><i class="bi bi-person-fill"></i> <?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></span>
                <span class="text-secondary">en el módulo de</span>
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-semibold" style="font-size:.85rem;"><?= htmlspecialchars($pmDef['titulo']) ?></span>
            </div>
            <small class="text-muted pm-conteo"></small>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-2">
                <i class="bi bi-info-circle"></i>
                Por defecto el usuario ve <strong>todas las pestañas</strong> de <em><?= htmlspecialchars($pmDef['titulo']) ?></em>.
                Desmarque las que no debe ver; cada casilla se guarda al instante. Necesita además permiso de <strong>Ver</strong>
                sobre ese submódulo para entrar al reporte.
            </p>
            <div class="mb-2 d-flex align-items-center gap-2">
                <span class="small pm-status"></span>
            </div>
            <div class="permisos-tabla-wrap" style="max-height:320px;">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center text-nowrap" style="width:110px">Puede ver</th>
                            <th>Pestaña</th>
                        </tr>
                    </thead>
                    <tbody class="pm-tbody">
                        <tr><td colspan="2" class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span> Cargando pestañas...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <script>
        (function() {
            var base      = '<?= $base ?>';
            var idUsuario = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa = '<?= (int)$idEmpresaSel ?>';

            document.querySelectorAll('.pm-card').forEach(function(card) {
                var modulo   = card.getAttribute('data-modulo') || '';
                var tbody    = card.querySelector('.pm-tbody');
                var statusEl = card.querySelector('.pm-status');
                var conteoEl = card.querySelector('.pm-conteo');
                var statusTimer = null;
                var total = 0;

                function setStatus(tipo, texto) {
                    clearTimeout(statusTimer);
                    var color = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                    var icon  = tipo === 'ok' ? 'bi-check-circle-fill' : (tipo === 'err' ? 'bi-x-circle-fill' : 'bi-arrow-repeat');
                    statusEl.className = 'small pm-status ' + color;
                    statusEl.innerHTML = '<i class="bi ' + icon + '"></i> ';
                    statusEl.appendChild(document.createTextNode(texto));
                    if (tipo === 'ok') statusTimer = setTimeout(function() { statusEl.innerHTML = ''; }, 2000);
                }

                function mensaje(texto) {
                    tbody.innerHTML = '';
                    var tr = document.createElement('tr');
                    var td = document.createElement('td');
                    td.colSpan = 2;
                    td.className = 'text-center text-muted py-3';
                    td.textContent = texto;
                    tr.appendChild(td);
                    tbody.appendChild(tr);
                }

                function actualizarConteo() {
                    var n = tbody.querySelectorAll('.pm-check:checked').length;
                    conteoEl.textContent = n === total ? 'Ve todas las pestañas' : (n === 0 ? 'Ninguna pestaña' : (n + ' de ' + total + ' pestañas'));
                }

                function guardar(chk) {
                    var fd = new FormData();
                    fd.append('id_usuario', idUsuario);
                    fd.append('id_empresa', idEmpresa);
                    fd.append('modulo', modulo);
                    fd.append('pestana', chk.value);
                    fd.append('visible', chk.checked ? '1' : '0');
                    setStatus('load', 'Guardando...');
                    fetch(base + '/config/permisos-modulos?action=guardarPestanaModulo', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (j.ok) {
                            setStatus('ok', 'Guardado');
                            actualizarConteo();
                        } else {
                            chk.checked = !chk.checked;
                            setStatus('err', j.error || 'Error al guardar');
                        }
                    })
                    .catch(function() {
                        chk.checked = !chk.checked;
                        setStatus('err', 'Error de conexión');
                    });
                }

                function pintar(pestanas) {
                    tbody.innerHTML = '';
                    total = pestanas.length;
                    if (!total) { mensaje('Este módulo no tiene pestañas configurables.'); return; }
                    pestanas.forEach(function(p) {
                        var tr = document.createElement('tr');
                        tr.style.cursor = 'pointer';

                        var tdChk = document.createElement('td');
                        tdChk.className = 'text-center align-middle';
                        var chk = document.createElement('input');
                        chk.type = 'checkbox';
                        chk.className = 'form-check-input pm-check';
                        chk.value = p.clave;
                        chk.checked = !!p.visible;
                        chk.addEventListener('change', function() { guardar(chk); });
                        tdChk.appendChild(chk);

                        var tdNom = document.createElement('td');
                        tdNom.className = 'align-middle';
                        var ico = document.createElement('i');
                        ico.className = 'bi ' + (p.icono || 'bi-folder2') + ' me-2 text-muted';
                        tdNom.appendChild(ico);
                        tdNom.appendChild(document.createTextNode(p.titulo || p.clave));

                        tr.appendChild(tdChk);
                        tr.appendChild(tdNom);
                        tr.addEventListener('click', function(e) {
                            if (e.target === chk) return;
                            chk.checked = !chk.checked;
                            guardar(chk);
                        });
                        tbody.appendChild(tr);
                    });
                    actualizarConteo();
                }

                fetch(base + '/config/permisos-modulos?action=pestanasModuloJson&u=' + encodeURIComponent(idUsuario) + '&e=' + encodeURIComponent(idEmpresa) + '&m=' + encodeURIComponent(modulo), {
                    credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (!j.ok) { mensaje(j.error || 'No se pudieron cargar las pestañas.'); return; }
                    if (!j.tabla_existe) {
                        mensaje('Falta ejecutar database/2026-10-06_usuarios_pestanas_ocultas.sql para usar esta configuración.');
                        return;
                    }
                    pintar(j.pestanas || []);
                })
                .catch(function() { mensaje('Error de conexión al cargar las pestañas.'); });
            });
        })();
    </script>

    <?php endif; // nivel 1 ?>

    <?php // Acciones especiales: una tarjeta por cada módulo del catálogo App\Helpers\AccionesModulo
          // (hoy, «Anular en el SRI» de Factura de venta). Al revés que las pestañas: por
          // defecto el usuario de nivel 1 NO puede; marcar la casilla se lo habilita. El
          // administrador (nivel 2) sí puede por defecto y solo el superadministrador ve esta
          // tarjeta para quitárselo (lo exige también AccionesModuloRules).
          $amNivelSel = (int)($usuarioSel['nivel'] ?? 0);
          $amEsAdmin  = $amNivelSel === 2; ?>
    <?php if ($amNivelSel === 1 || ($amEsAdmin && $esSuper)): ?>
    <?php foreach (\App\Helpers\AccionesModulo::catalogo() as $amModulo => $amDef): $amSlug = preg_replace('/[^a-z0-9]+/i', '-', $amModulo); ?>
    <div class="card mt-3 am-card" id="card-acciones-<?= htmlspecialchars($amSlug) ?>" data-modulo="<?= htmlspecialchars($amModulo) ?>">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <strong><i class="bi bi-shield-exclamation"></i> Acciones especiales</strong>
                <span class="text-secondary"><i class="bi bi-person-fill"></i> <?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></span>
                <span class="text-secondary">en el módulo de</span>
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-semibold" style="font-size:.85rem;"><?= htmlspecialchars($amDef['titulo']) ?></span>
            </div>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-2">
                <i class="bi bi-info-circle"></i>
                <?php $amNota = isset($amDef['nota']) ? htmlspecialchars($amDef['nota']) : 'Son acciones que <strong>no se pueden revertir</strong>.'; ?>
                <?php if ($amEsAdmin): ?>
                <?= $amNota ?> Por defecto un administrador <strong>sí</strong> puede hacerlas;
                desmarque las que le quiera quitar en esta empresa. Cada casilla se guarda al instante. Solo un superadministrador
                puede cambiarlas: otro administrador no puede quitárselas ni devolvérselas.
                <?php else: ?>
                <?= $amNota ?> Por defecto un usuario <strong>no</strong> puede hacerlas;
                marque las que le quiera permitir en esta empresa. Cada casilla se guarda al instante. Necesita además el permiso
                de <strong><?= htmlspecialchars($amDef['requiere'] ?? 'Modificar') ?></strong> sobre el submódulo. Los administradores las pueden hacer, salvo
                que un superadministrador se las quite.
                <?php endif; ?>
            </p>
            <div class="mb-2 d-flex align-items-center gap-2">
                <span class="small am-status"></span>
            </div>
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center text-nowrap" style="width:110px">Puede hacerla</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody class="am-tbody">
                    <tr><td colspan="2" class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span> Cargando acciones...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>

    <script>
        (function() {
            var base      = '<?= $base ?>';
            var idUsuario = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa = '<?= (int)$idEmpresaSel ?>';

            document.querySelectorAll('.am-card').forEach(function(card) {
                var modulo   = card.getAttribute('data-modulo') || '';
                var tbody    = card.querySelector('.am-tbody');
                var statusEl = card.querySelector('.am-status');
                var statusTimer = null;

                function setStatus(tipo, texto) {
                    clearTimeout(statusTimer);
                    var color = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                    var icon  = tipo === 'ok' ? 'bi-check-circle-fill' : (tipo === 'err' ? 'bi-x-circle-fill' : 'bi-arrow-repeat');
                    statusEl.className = 'small am-status ' + color;
                    statusEl.innerHTML = '<i class="bi ' + icon + '"></i> ';
                    statusEl.appendChild(document.createTextNode(texto));
                    if (tipo === 'ok') statusTimer = setTimeout(function() { statusEl.innerHTML = ''; }, 2000);
                }

                function mensaje(texto) {
                    tbody.innerHTML = '';
                    var tr = document.createElement('tr');
                    var td = document.createElement('td');
                    td.colSpan = 2;
                    td.className = 'text-center text-muted py-3';
                    td.textContent = texto;
                    tr.appendChild(td);
                    tbody.appendChild(tr);
                }

                function guardar(chk) {
                    var fd = new FormData();
                    fd.append('id_usuario', idUsuario);
                    fd.append('id_empresa', idEmpresa);
                    fd.append('modulo', modulo);
                    fd.append('accion', chk.value);
                    fd.append('habilitada', chk.checked ? '1' : '0');
                    chk.disabled = true;
                    setStatus('load', 'Guardando...');
                    fetch(base + '/config/permisos-modulos?action=guardarAccionModulo', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (j.ok) {
                            setStatus('ok', 'Guardado');
                        } else {
                            chk.checked = !chk.checked;
                            setStatus('err', j.error || 'Error al guardar');
                        }
                    })
                    .catch(function() {
                        chk.checked = !chk.checked;
                        setStatus('err', 'Error de conexión');
                    })
                    .finally(function() { chk.disabled = false; });
                }

                function pintar(acciones) {
                    tbody.innerHTML = '';
                    if (!acciones.length) { mensaje('Este módulo no tiene acciones especiales.'); return; }
                    acciones.forEach(function(a) {
                        var tr = document.createElement('tr');
                        tr.style.cursor = 'pointer';

                        var tdChk = document.createElement('td');
                        tdChk.className = 'text-center align-middle';
                        var chk = document.createElement('input');
                        chk.type = 'checkbox';
                        chk.className = 'form-check-input am-check';
                        chk.value = a.clave;
                        chk.checked = !!a.habilitada;
                        chk.addEventListener('change', function() { guardar(chk); });
                        tdChk.appendChild(chk);

                        var tdNom = document.createElement('td');
                        tdNom.className = 'align-middle';
                        var ico = document.createElement('i');
                        ico.className = 'bi ' + (a.icono || 'bi-lightning') + ' me-2 text-danger';
                        tdNom.appendChild(ico);
                        var tit = document.createElement('strong');
                        tit.textContent = a.titulo || a.clave;
                        tdNom.appendChild(tit);
                        if (a.descripcion) {
                            var desc = document.createElement('div');
                            desc.className = 'small text-muted';
                            desc.textContent = a.descripcion;
                            tdNom.appendChild(desc);
                        }

                        tr.appendChild(tdChk);
                        tr.appendChild(tdNom);
                        tr.addEventListener('click', function(e) {
                            if (e.target === chk || chk.disabled) return;
                            chk.checked = !chk.checked;
                            guardar(chk);
                        });
                        tbody.appendChild(tr);
                    });
                }

                fetch(base + '/config/permisos-modulos?action=accionesModuloJson&u=' + encodeURIComponent(idUsuario) + '&e=' + encodeURIComponent(idEmpresa) + '&m=' + encodeURIComponent(modulo), {
                    credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (!j.ok) { mensaje(j.error || 'No se pudieron cargar las acciones.'); return; }
                    if (!j.tabla_existe) {
                        mensaje('Falta ejecutar database/2026-12-21_usuarios_acciones_permitidas.sql para usar esta configuración.');
                        return;
                    }
                    pintar(j.acciones || []);
                })
                .catch(function() { mensaje('Error de conexión al cargar las acciones.'); });
            });
        })();
    </script>

    <?php endif; // acciones especiales ?>

    <?php if ((int)($usuarioSel['nivel'] ?? 0) === 1): ?>
    <?php // Vendedores que puede ver por módulo: una tarjeta por cada módulo del catálogo
          // App\Helpers\VendedoresModulo (hoy, Reporte de Ventas). Por defecto ve a todos;
          // desmarcar un vendedor oculta sus ventas. Solo nivel 1. ?>
    <?php foreach (\App\Helpers\VendedoresModulo::catalogo() as $vmModulo => $vmDef): $vmSlug = preg_replace('/[^a-z0-9]+/i', '-', $vmModulo); ?>
    <div class="card mt-3 vm-card" id="card-vendedores-<?= htmlspecialchars($vmSlug) ?>" data-modulo="<?= htmlspecialchars($vmModulo) ?>">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <strong><i class="bi <?= htmlspecialchars($vmDef['icono']) ?>"></i> Vendedores que puede ver</strong>
                <span class="text-secondary"><i class="bi bi-person-fill"></i> <?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></span>
                <span class="text-secondary">en el módulo de</span>
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-semibold" style="font-size:.85rem;"><?= htmlspecialchars($vmDef['titulo']) ?></span>
            </div>
            <small class="text-muted vm-conteo"></small>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-2">
                <i class="bi bi-info-circle"></i>
                Por defecto el usuario ve la información de <strong>todos los vendedores</strong> en <em><?= htmlspecialchars($vmDef['titulo']) ?></em>.
                Desmarque los que no debe ver: sus documentos desaparecen del módulo y el selector <em>Vendedor</em> solo ofrece los marcados.
                Aplica al usuario con <strong>Ver Todo</strong> en ese submódulo; sin él, ya ve solo lo de su propio vendedor.
            </p>
            <div class="mb-2 d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width:350px">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control vm-buscador" placeholder="Buscar vendedor...">
                </div>
                <span class="small vm-status"></span>
            </div>
            <div class="permisos-tabla-wrap" style="max-height:320px;">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center text-nowrap" style="width:110px">Puede ver</th>
                            <th>Vendedor</th>
                            <th style="width:160px">Identificación</th>
                        </tr>
                    </thead>
                    <tbody class="vm-tbody">
                        <tr><td colspan="3" class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span> Cargando vendedores...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <script>
        (function() {
            var base      = '<?= $base ?>';
            var idUsuario = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa = '<?= (int)$idEmpresaSel ?>';

            document.querySelectorAll('.vm-card').forEach(function(card) {
                var modulo   = card.getAttribute('data-modulo') || '';
                var tbody    = card.querySelector('.vm-tbody');
                var buscador = card.querySelector('.vm-buscador');
                var statusEl = card.querySelector('.vm-status');
                var conteoEl = card.querySelector('.vm-conteo');
                var statusTimer = null;
                var total = 0;

                function setStatus(tipo, texto) {
                    clearTimeout(statusTimer);
                    var color = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                    var icon  = tipo === 'ok' ? 'bi-check-circle-fill' : (tipo === 'err' ? 'bi-x-circle-fill' : 'bi-arrow-repeat');
                    statusEl.className = 'small vm-status ' + color;
                    statusEl.innerHTML = '<i class="bi ' + icon + '"></i> ';
                    statusEl.appendChild(document.createTextNode(texto));
                    if (tipo === 'ok') statusTimer = setTimeout(function() { statusEl.innerHTML = ''; }, 2000);
                }

                function mensaje(texto) {
                    tbody.innerHTML = '';
                    var tr = document.createElement('tr');
                    var td = document.createElement('td');
                    td.colSpan = 3;
                    td.className = 'text-center text-muted py-3';
                    td.textContent = texto;
                    tr.appendChild(td);
                    tbody.appendChild(tr);
                }

                function actualizarConteo() {
                    var n = tbody.querySelectorAll('.vm-check:checked').length;
                    conteoEl.textContent = n === total ? 'Ve a todos los vendedores' : (n + ' de ' + total + ' vendedores');
                }

                function guardar(chk) {
                    var fd = new FormData();
                    fd.append('id_usuario', idUsuario);
                    fd.append('id_empresa', idEmpresa);
                    fd.append('modulo', modulo);
                    fd.append('id_vendedor', chk.value);
                    fd.append('visible', chk.checked ? '1' : '0');
                    setStatus('load', 'Guardando...');
                    fetch(base + '/config/permisos-modulos?action=guardarVendedorModulo', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (j.ok) {
                            setStatus('ok', 'Guardado');
                        } else {
                            chk.checked = !chk.checked;
                            setStatus('err', j.error || 'Error al guardar');
                        }
                        actualizarConteo();
                    })
                    .catch(function() {
                        chk.checked = !chk.checked;
                        setStatus('err', 'Error de conexión');
                        actualizarConteo();
                    });
                }

                function pintar(vendedores) {
                    tbody.innerHTML = '';
                    total = vendedores.length;
                    if (!total) { mensaje('La empresa no tiene vendedores registrados.'); return; }
                    vendedores.forEach(function(v) {
                        var tr = document.createElement('tr');
                        tr.className = 'vm-row';
                        tr.style.cursor = 'pointer';

                        var tdChk = document.createElement('td');
                        tdChk.className = 'text-center align-middle';
                        var chk = document.createElement('input');
                        chk.type = 'checkbox';
                        chk.className = 'form-check-input vm-check';
                        chk.value = v.id;
                        chk.checked = !!v.visible;
                        chk.addEventListener('change', function() { guardar(chk); });
                        tdChk.appendChild(chk);

                        var tdNom = document.createElement('td');
                        tdNom.className = 'align-middle';
                        tdNom.appendChild(document.createTextNode(v.nombre || ''));
                        if (!v.activo) {
                            tdNom.insertAdjacentHTML('beforeend', ' <span class="badge bg-secondary bg-opacity-10 text-secondary">Inactivo</span>');
                        }

                        var tdId = document.createElement('td');
                        tdId.className = 'align-middle small text-muted';
                        tdId.textContent = v.identificacion || '';

                        tr.appendChild(tdChk);
                        tr.appendChild(tdNom);
                        tr.appendChild(tdId);
                        tr.addEventListener('click', function(e) {
                            if (e.target === chk) return;
                            chk.checked = !chk.checked;
                            guardar(chk);
                        });
                        tbody.appendChild(tr);
                    });
                    actualizarConteo();
                }

                fetch(base + '/config/permisos-modulos?action=vendedoresModuloJson&u=' + encodeURIComponent(idUsuario) + '&e=' + encodeURIComponent(idEmpresa) + '&m=' + encodeURIComponent(modulo), {
                    credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (!j.ok) { mensaje(j.error || 'No se pudieron cargar los vendedores.'); return; }
                    if (!j.tabla_existe) {
                        mensaje('Falta ejecutar database/2026-10-06_usuarios_vendedores_ocultos.sql para usar esta configuración.');
                        return;
                    }
                    pintar(j.vendedores || []);
                })
                .catch(function() { mensaje('Error de conexión al cargar los vendedores.'); });

                buscador.addEventListener('input', function() {
                    var q = buscador.value.toLowerCase().trim();
                    tbody.querySelectorAll('.vm-row').forEach(function(row) {
                        row.style.display = !q || row.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                    });
                });
            });
        })();
    </script>
    <?php endif; ?>

    </div><?php // fin #permisos-resultado ?>

    <!-- Modal Aplicar combo -->
    <?php if ($nivel >= 3 && !empty($combosActivos)): ?>
    <div class="modal fade" id="modalAplicarCombo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-box-seam"></i> Aplicar combo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <i class="bi bi-info-circle"></i> Se agregarán con acceso total los submódulos del combo a
                        <strong><?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></strong>
                        en <strong><?= htmlspecialchars($empresaSel['nombre_comercial'] ?? $empresaSel['ruc'] ?? '') ?></strong>.
                        Los permisos que ya tenía <strong>no se eliminan</strong>.
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Combo</label>
                        <select id="combo-select" class="form-select">
                            <option value="">Seleccione un combo...</option>
                            <?php foreach ($combosActivos as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= htmlspecialchars($c['nombre']) ?> (<?= (int) $c['total_submodulos'] ?> submódulos<?= $c['precio'] !== null ? ', $' . number_format((float) $c['precio'], 2) : '' ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="combo-aplicar-msg" class="small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" id="btn-aplicar-combo" class="btn btn-success"><i class="bi bi-box-seam"></i> Aplicar combo</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function() {
            var modalEl = document.getElementById('modalAplicarCombo');
            if (!modalEl) return;

            var base = '<?= $base ?>';
            var idUsuario = '<?= (int)$idUsuarioSel ?>';
            var idEmpresa = '<?= (int)$idEmpresaSel ?>';
            var selCombo = document.getElementById('combo-select');
            var btnAplicar = document.getElementById('btn-aplicar-combo');
            var msgEl = document.getElementById('combo-aplicar-msg');

            function setMsg(tipo, texto) {
                var c = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                msgEl.className = c + ' small mt-2';
                msgEl.innerHTML = texto;
            }

            btnAplicar.addEventListener('click', function() {
                var idCombo = selCombo.value;
                if (!idCombo) { setMsg('err', 'Seleccione un combo.'); return; }

                btnAplicar.disabled = true;
                setMsg('load', '<i class="bi bi-arrow-repeat"></i> Aplicando...');

                var fd = new FormData();
                fd.append('id_combo', idCombo);
                fd.append('id_usuario', idUsuario);
                fd.append('id_empresa', idEmpresa);

                fetch(base + '/config/combos-submodulos?action=aplicar', {
                    method: 'POST', body: fd, credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json(); })
                .then(function(j) {
                    if (j.ok) {
                        setMsg('ok', '<i class="bi bi-check-circle-fill"></i> Combo "' + j.combo + '" aplicado (' + j.aplicados + ' submódulos). Actualizando lista...');
                        setTimeout(function() {
                            window.location.href = base + '/config/permisos-modulos?u=' + idUsuario + '&e=' + idEmpresa + '&mostrar=1';
                        }, 900);
                    } else {
                        btnAplicar.disabled = false;
                        setMsg('err', '<i class="bi bi-x-circle-fill"></i> ' + (j.error || 'Error al aplicar el combo.'));
                    }
                })
                .catch(function() {
                    btnAplicar.disabled = false;
                    setMsg('err', 'Error de conexión.');
                });
            });

            modalEl.addEventListener('hidden.bs.modal', function() {
                selCombo.value = '';
                btnAplicar.disabled = false;
                setMsg('', '');
            });
        })();
    </script>
    <?php endif; ?>

    <!-- Modal Copiar permisos a otro usuario -->
    <div class="modal fade" id="modalCopiarPermisos" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-files"></i> Copiar permisos a otro usuario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <i class="bi bi-info-circle"></i> Se copiarán los permisos de
                        <strong><?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></strong>
                        (empresa <strong><?= htmlspecialchars($empresaSel['nombre_comercial'] ?? $empresaSel['ruc'] ?? '') ?></strong>)
                        al usuario y empresa que seleccione. <strong>Se reemplazarán</strong> los permisos actuales del destino.
                    </div>
                    <?php
                    // Nivel del usuario origen. Solo se permite copiar a usuarios de nivel <= origen,
                    // y nunca a superadministradores (nivel 3).
                    $nivelOrigen = (int)($usuarioSel['nivel'] ?? 0);
                    ?>
                    <div class="mb-3">
                        <label class="form-label small">Usuario destino</label>
                        <select id="copia-usuario" class="form-select">
                            <option value="">Seleccione usuario...</option>
                            <?php foreach ($opcionesUsuarios as $opt): ?>
                                <?php
                                $valOpt   = (int)($opt['value'] ?? 0);
                                $nivelOpt = (int)($opt['nivel'] ?? 0);
                                if ($valOpt === (int)$idUsuarioSel) continue;          // no a sí mismo
                                if ($nivelOpt >= 3) continue;                          // nunca a superadmin
                                if ($nivelOpt > $nivelOrigen) continue;                // usuario(1) no puede a admin(2)
                                if ($nivelOpt >= 2 && !$esSuper) continue;             // hacia un admin, solo el superadmin
                                ?>
                                <option value="<?= $valOpt ?>" data-mail="<?= htmlspecialchars($opt['mail'] ?? '') ?>"><?= htmlspecialchars($opt['text'] ?? '') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Empresa destino</label>
                        <select id="copia-empresa" class="form-select" disabled>
                            <option value="">Seleccione primero el usuario...</option>
                        </select>
                    </div>
                    <div id="copia-msg" class="small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" id="btn-copiar-permisos" class="btn btn-primary"><i class="bi bi-files"></i> Copiar permisos</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Espera al DOM completo: TomSelect y Swal se cargan al final de la página
        // (partials/scripts.php); sin esto el selector quedaba sin buscador.
        document.addEventListener('DOMContentLoaded', function() {
            var modalEl = document.getElementById('modalCopiarPermisos');
            if (!modalEl) return;

            var base       = '<?= $base ?>';
            var idUsuOrig  = '<?= (int)$idUsuarioSel ?>';
            var idEmpOrig  = '<?= (int)$idEmpresaSel ?>';
            var selUsuario = document.getElementById('copia-usuario');
            var selEmpresa = document.getElementById('copia-empresa');
            var btnCopiar  = document.getElementById('btn-copiar-permisos');
            var msgEl      = document.getElementById('copia-msg');

            var tsUsu = null, tsEmp = null;
            if (typeof TomSelect !== 'undefined') {
                tsUsu = new TomSelect('#copia-usuario', Object.assign(window.cmgUsuarioTomSelect(), { create: false, placeholder: 'Buscar usuario por nombre, cédula o correo...', maxOptions: 500 }));

                var configEmpDestino = Object.assign({ create: false, placeholder: 'Buscar empresa por nombre, razón social o RUC...', maxOptions: 500 }, window.cmgEmpresaTomSelect());
                <?php if ($esSuper): ?>
                // El superadministrador puede copiar hacia cualquier empresa activa; si
                // el usuario destino no la tiene, se le asigna al copiar los permisos.
                configEmpDestino.optgroups = [
                    { value: 'asignadas', label: 'Empresas asignadas al usuario destino' },
                    { value: 'otras', label: 'Otras empresas del sistema (se asignarán al copiar)' }
                ];
                configEmpDestino.optgroupField = 'grupo';
                configEmpDestino.lockOptgroupOrder = true;
                <?php endif; ?>
                tsEmp = new TomSelect('#copia-empresa', configEmpDestino);
                tsEmp.disable();
            }

            function setMsg(tipo, texto) {
                var c = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                msgEl.className = c + ' small mt-2';
                msgEl.innerHTML = texto;
            }

            function getUsuDestino() { return tsUsu ? tsUsu.getValue() : selUsuario.value; }
            function getEmpDestino() { return tsEmp ? tsEmp.getValue() : selEmpresa.value; }

            function cargarEmpresas(idU) {
                if (tsEmp) { tsEmp.clear(); tsEmp.clearOptions(); tsEmp.disable(); }
                else { selEmpresa.innerHTML = '<option value="">...</option>'; selEmpresa.disabled = true; }
                if (!idU) return;
                fetch(base + '/config/permisos-modulos?action=empresasJson&u=' + encodeURIComponent(idU) + '&q=', { credentials: 'same-origin' })
                    .then(function(r) { return r.ok ? r.json() : []; })
                    .then(function(data) {
                        if (Array.isArray(data) && data.length > 0) {
                            if (tsEmp) { tsEmp.addOptions(data); tsEmp.refreshOptions(false); tsEmp.enable(); }
                            else {
                                selEmpresa.innerHTML = '<option value="">Seleccione empresa...</option>';
                                data.forEach(function(o) {
                                    var op = document.createElement('option');
                                    op.value = o.value; op.textContent = o.text;
                                    selEmpresa.appendChild(op);
                                });
                                selEmpresa.disabled = false;
                            }
                        } else {
                            setMsg('err', 'El usuario destino no tiene empresas asignadas.');
                        }
                    })
                    .catch(function() { setMsg('err', 'Error al cargar empresas.'); });
            }

            var onChangeUsu = function() {
                setMsg('', '');
                cargarEmpresas(getUsuDestino());
            };
            if (tsUsu) tsUsu.on('change', onChangeUsu);
            else selUsuario.addEventListener('change', onChangeUsu);

            // Limpiar la selección al cerrar: si no se resetea, reabrir el modal más
            // adelante (para otro origen) puede dejar precargado un destino de una
            // consulta anterior y aplicarse por error sobre el usuario equivocado.
            modalEl.addEventListener('hidden.bs.modal', function() {
                if (tsUsu) { tsUsu.clear(); }
                else { selUsuario.value = ''; }
                if (tsEmp) { tsEmp.clear(); tsEmp.clearOptions(); tsEmp.disable(); }
                else { selEmpresa.innerHTML = '<option value="">Seleccione primero el usuario...</option>'; selEmpresa.disabled = true; }
                btnCopiar.disabled = false;
                setMsg('', '');
            });

            btnCopiar.addEventListener('click', function() {
                var idUd = getUsuDestino();
                var idEd = getEmpDestino();
                if (!idUd) { setMsg('err', 'Seleccione el usuario destino.'); return; }
                if (!idEd) { setMsg('err', 'Seleccione la empresa destino.'); return; }

                var textoDestino = (tsUsu && tsUsu.options[idUd] && tsUsu.options[idUd].text) ? tsUsu.options[idUd].text : ('usuario #' + idUd);

                function ejecutarCopia() {
                    btnCopiar.disabled = true;
                    setMsg('load', '<i class="bi bi-arrow-repeat"></i> Copiando...');

                    var fd = new FormData();
                    fd.append('id_usuario_origen', idUsuOrig);
                    fd.append('id_empresa_origen', idEmpOrig);
                    fd.append('id_usuario_destino', idUd);
                    fd.append('id_empresa_destino', idEd);

                    fetch(base + '/config/permisos-modulos?action=copiarPermisos', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        btnCopiar.disabled = false;
                        if (j.ok) {
                            setMsg('ok', '<i class="bi bi-check-circle-fill"></i> Permisos copiados correctamente.');
                        } else {
                            setMsg('err', '<i class="bi bi-x-circle-fill"></i> ' + (j.error || 'Error al copiar.'));
                        }
                    })
                    .catch(function() {
                        btnCopiar.disabled = false;
                        setMsg('err', 'Error de conexión.');
                    });
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        titleText: '¿Reemplazar permisos de ' + textoDestino + '?',
                        html: 'Esto <strong>borra todos los permisos actuales</strong> de ese usuario en la empresa seleccionada y los reemplaza por los de este usuario. No se suman, se reemplazan.',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, reemplazar',
                        cancelButtonText: 'Cancelar',
                        confirmButtonColor: '#d33',
                    }).then(function(r) { if (r.isConfirmed) ejecutarCopia(); });
                } else if (window.confirm('Esto borra todos los permisos actuales de ' + textoDestino + ' y los reemplaza por los de este usuario. ¿Continuar?')) {
                    ejecutarCopia();
                }
            });
        });
    </script>

    <!-- Modal Copiar permisos desde otra empresa (mismo usuario, empresa diferente) -->
    <?php if ((int)($usuarioSel['nivel'] ?? 0) < 3): ?>
    <div class="modal fade" id="modalCopiarDesdeEmpresa" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-building-gear"></i> Copiar permisos desde otra empresa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <i class="bi bi-info-circle"></i> Se copiarán los permisos que tiene
                        <strong><?= htmlspecialchars($usuarioSel['nombre'] ?? '') ?></strong>
                        en la empresa seleccionada hacia
                        <strong><?= htmlspecialchars($empresaSel['nombre_comercial'] ?? $empresaSel['ruc'] ?? '') ?></strong>.
                        <strong>Se reemplazarán</strong> los permisos actuales de esta empresa para dicho usuario.
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Empresa de origen (de donde se copian los permisos)</label>
                        <select id="copiaEmp-empresa-origen" class="form-select">
                            <option value="">Cargando...</option>
                        </select>
                    </div>
                    <div id="copiaEmp-msg" class="small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" id="btn-copiar-desde-empresa" class="btn btn-primary" disabled>
                        <i class="bi bi-building-gear"></i> Copiar permisos
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Espera al DOM completo: TomSelect y Swal se cargan al final de la página
        // (partials/scripts.php); sin esto el selector quedaba sin buscador.
        document.addEventListener('DOMContentLoaded', function() {
            var modalEl       = document.getElementById('modalCopiarDesdeEmpresa');
            if (!modalEl) return;

            var base          = '<?= $base ?>';
            var idUsuario     = '<?= (int)$idUsuarioSel ?>';
            var idEmpresaActual = '<?= (int)$idEmpresaSel ?>';
            var empresaActualTexto = <?= json_encode($empresaSel['nombre_comercial'] ?? $empresaSel['ruc'] ?? ('Empresa #' . (int)$idEmpresaSel), JSON_UNESCAPED_UNICODE) ?>;
            var selOrigen     = document.getElementById('copiaEmp-empresa-origen');
            var btnCopiar     = document.getElementById('btn-copiar-desde-empresa');
            var msgEl         = document.getElementById('copiaEmp-msg');
            var tsOrigen      = null;

            function escHtml(t) {
                var d = document.createElement('div');
                d.textContent = t;
                return d.innerHTML;
            }

            function setMsg(tipo, texto) {
                var c = tipo === 'ok' ? 'text-success' : (tipo === 'err' ? 'text-danger' : 'text-secondary');
                msgEl.className = c + ' small mt-2';
                msgEl.innerHTML = texto;
            }

            if (typeof TomSelect !== 'undefined') {
                tsOrigen = new TomSelect('#copiaEmp-empresa-origen', Object.assign({
                    create: false,
                    placeholder: 'Seleccione empresa origen...',
                    maxOptions: 500
                }, window.cmgEmpresaTomSelect()));
                tsOrigen.disable();
                tsOrigen.on('change', function(val) {
                    btnCopiar.disabled = !val;
                    setMsg('', '');
                });
            } else {
                selOrigen.addEventListener('change', function() {
                    btnCopiar.disabled = !this.value;
                    setMsg('', '');
                });
            }

            modalEl.addEventListener('show.bs.modal', function() {
                setMsg('', '');
                btnCopiar.disabled = true;
                if (tsOrigen) { tsOrigen.clear(); tsOrigen.clearOptions(); tsOrigen.disable(); }
                else { selOrigen.innerHTML = '<option value="">Cargando...</option>'; }

                fetch(base + '/config/permisos-modulos?action=empresasJson&u=' + encodeURIComponent(idUsuario) + '&q=', {
                    credentials: 'same-origin'
                })
                .then(function(r) { return r.ok ? r.json() : []; })
                .then(function(data) {
                    // Solo empresas que el usuario ya tiene: en una empresa sin asignar
                    // no hay permisos que copiar y el resultado sería borrar los actuales.
                    var filtered = data.filter(function(o) {
                        if (String(o.value) === String(idEmpresaActual)) return false;
                        return o.asignada !== false;
                    });

                    if (filtered.length === 0) {
                        if (tsOrigen) tsOrigen.disable();
                        else selOrigen.innerHTML = '<option value="">Sin otras empresas disponibles</option>';
                        setMsg('err', 'El usuario no tiene otras empresas asignadas.');
                        return;
                    }

                    if (tsOrigen) {
                        tsOrigen.addOptions(filtered);
                        tsOrigen.refreshOptions(false);
                        tsOrigen.enable();
                    } else {
                        selOrigen.innerHTML = '<option value="">Seleccione empresa origen...</option>';
                        filtered.forEach(function(o) {
                            var op = document.createElement('option');
                            op.value = o.value;
                            op.textContent = o.text;
                            selOrigen.appendChild(op);
                        });
                    }
                })
                .catch(function() { setMsg('err', 'Error al cargar empresas.'); });
            });

            btnCopiar.addEventListener('click', function() {
                var idOrigen = tsOrigen ? tsOrigen.getValue() : selOrigen.value;
                if (!idOrigen) { setMsg('err', 'Seleccione la empresa origen.'); return; }

                var textoOrigen = (tsOrigen && tsOrigen.options[idOrigen] && tsOrigen.options[idOrigen].text) ? tsOrigen.options[idOrigen].text : ('empresa #' + idOrigen);

                function ejecutarCopia() {
                    btnCopiar.disabled = true;
                    setMsg('load', '<i class="bi bi-arrow-repeat"></i> Copiando...');

                    var fd = new FormData();
                    fd.append('id_usuario_origen',  idUsuario);
                    fd.append('id_empresa_origen',   idOrigen);
                    fd.append('id_usuario_destino',  idUsuario);
                    fd.append('id_empresa_destino',  idEmpresaActual);

                    fetch(base + '/config/permisos-modulos?action=copiarPermisos', {
                        method: 'POST', body: fd, credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (j.ok) {
                            setMsg('ok', '<i class="bi bi-check-circle-fill"></i> Permisos copiados correctamente. Actualizando lista...');
                            setTimeout(function() {
                                window.location.href = base + '/config/permisos-modulos?u=' + idUsuario + '&e=' + idEmpresaActual + '&mostrar=1';
                            }, 900);
                        } else {
                            btnCopiar.disabled = false;
                            setMsg('err', '<i class="bi bi-x-circle-fill"></i> ' + (j.error || 'Error al copiar.'));
                        }
                    })
                    .catch(function() {
                        btnCopiar.disabled = false;
                        setMsg('err', 'Error de conexión.');
                    });
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: '¿Reemplazar permisos en esta empresa?',
                        html: 'Esto <strong>borra todos los permisos actuales</strong> de este usuario en <strong>' + escHtml(empresaActualTexto) + '</strong> y los reemplaza por los que tiene en <strong>' + escHtml(textoOrigen) + '</strong>. No se suman, se reemplazan.',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, reemplazar',
                        cancelButtonText: 'Cancelar',
                        confirmButtonColor: '#d33',
                    }).then(function(r) { if (r.isConfirmed) ejecutarCopia(); });
                } else if (window.confirm('Esto borra todos los permisos actuales de este usuario en esta empresa y los reemplaza por los de ' + textoOrigen + '. ¿Continuar?')) {
                    ejecutarCopia();
                }
            });
        });
    </script>
    <?php endif; ?>
<?php endif; ?>

<!-- Modal Crear Usuario -->
<div class="modal fade" id="modalCrearUsuario" tabindex="-1" aria-labelledby="modalCrearUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?= $base ?>/config/crear-usuario" id="form-crear-usuario">
                <input type="hidden" name="redirect" value="permisos-modulos">
                <!-- Si el correo ya está registrado no se crea otro usuario ni se reenvía
                     la invitación: solo se le asigna la empresa elegida. -->
                <input type="hidden" name="asignar_si_existe" value="1">
                <input type="hidden" name="empresa_requerida" value="1">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCrearUsuarioLabel"><i class="bi bi-person-plus"></i> Crear usuario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Se enviará un correo al nuevo usuario para que complete su registro y defina su contraseña.
                        Si el correo ya está registrado, solo se le asignará la empresa.
                    </p>
                    <div class="mb-3">
                        <label for="crear-correo" class="form-label">Correo electrónico</label>
                        <input type="email" id="crear-correo" name="correo" class="form-control" required placeholder="correo@ejemplo.com">
                    </div>
                    <div class="mb-3">
                        <label for="crear-empresa" class="form-label"><i class="bi bi-search"></i> Buscar empresa</label>
                        <select id="crear-empresa" name="empresas[]" class="form-select">
                            <option value="">Buscar empresa por nombre o RUC...</option>
                        </select>
                        <small class="text-muted">
                            <?= $esSuper
                                ? 'Puede asignar cualquier empresa activa del sistema.'
                                : 'Solo se listan las empresas que usted tiene asignadas.' ?>
                        </small>
                    </div>
                    <div id="crear-usuario-msg" class="small"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-person-plus"></i> Crear usuario</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Crear usuario: correo + empresa. El alta y la asignación se resuelven en el
    // servidor; al terminar se entra directo a los permisos de ese usuario/empresa.
    window.addEventListener('load', function() {
        var base = '<?= $base ?>';
        var formCrear = document.getElementById('form-crear-usuario');
        if (formCrear) {
            var selEmpresaCrear = document.getElementById('crear-empresa');
            var msgCrear = document.getElementById('crear-usuario-msg');
            var tsEmpresaCrear = null;

            function setMsgCrear(tipo, texto) {
                if (!msgCrear) return;
                msgCrear.className = 'small mt-1 ' + (tipo === 'err' ? 'text-danger' : (tipo === 'ok' ? 'text-success' : 'text-secondary'));
                msgCrear.innerHTML = texto;
            }

            function cargarEmpresasCrear(query, callback) {
                fetch(base + '/config/permisos-modulos?action=empresasAsignablesJson&q=' + encodeURIComponent(query || ''), {
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.ok ? r.json() : []; })
                    .then(function(data) { callback(Array.isArray(data) ? data : []); })
                    .catch(function() { callback([]); });
            }

            if (typeof TomSelect !== 'undefined') {
                tsEmpresaCrear = new TomSelect('#crear-empresa', Object.assign({
                    create: false,
                    placeholder: 'Escriba el nombre, la razón social o el RUC de la empresa...',
                    maxOptions: 200,
                    loadThrottle: 300,
                    load: function(query, callback) { cargarEmpresasCrear(query, callback); }
                }, window.cmgEmpresaTomSelect()));
            }

            // Lista inicial: así el administrador ve de una sus empresas sin escribir.
            var modalCrear = document.getElementById('modalCrearUsuario');
            if (modalCrear) modalCrear.addEventListener('show.bs.modal', function() {
                setMsgCrear('', '');
                cargarEmpresasCrear('', function(data) {
                    if (!data.length) {
                        setMsgCrear('err', 'No tiene empresas asignadas para asociar al usuario.');
                        return;
                    }
                    if (tsEmpresaCrear) {
                        tsEmpresaCrear.addOptions(data);
                        tsEmpresaCrear.refreshOptions(false);
                        if (data.length === 1) tsEmpresaCrear.setValue(data[0].value, true);
                    } else {
                        data.forEach(function(o) {
                            var op = document.createElement('option');
                            op.value = o.value; op.textContent = o.text;
                            selEmpresaCrear.appendChild(op);
                        });
                    }
                });
            });

            formCrear.addEventListener('submit', function(e) {
                e.preventDefault();
                var idEmp = tsEmpresaCrear ? tsEmpresaCrear.getValue() : selEmpresaCrear.value;
                if (!idEmp) {
                    setMsgCrear('err', '<i class="bi bi-exclamation-circle"></i> Seleccione la empresa que se le asignará.');
                    return;
                }

                var btnSubmit = formCrear.querySelector('button[type="submit"]');
                if (btnSubmit) btnSubmit.disabled = true;
                setMsgCrear('', '<i class="bi bi-arrow-repeat"></i> Procesando...');

                fetch(formCrear.action, {
                        method: 'POST',
                        body: new FormData(formCrear),
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (!res.ok) {
                            if (btnSubmit) btnSubmit.disabled = false;
                            setMsgCrear('err', '<i class="bi bi-x-circle-fill"></i> ' + (res.msg || 'No se pudo crear el usuario.'));
                            return;
                        }
                        // Con usuario y empresa resueltos se entra directo a sus permisos.
                        var irAPermisos = function() {
                            if (res.id_usuario && res.id_empresa) {
                                window.location.href = base + '/config/permisos-modulos?u=' + res.id_usuario + '&e=' + res.id_empresa + '&mostrar=1';
                            } else {
                                window.location.reload();
                            }
                        };
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: res.ya_existia ? 'info' : 'success',
                                title: res.ya_existia ? 'El usuario ya existe' : 'Usuario creado',
                                text: res.msg
                            }).then(irAPermisos);
                        } else {
                            alert(res.msg);
                            irAPermisos();
                        }
                    })
                    .catch(function() {
                        if (btnSubmit) btnSubmit.disabled = false;
                        setMsgCrear('err', 'Error de conexión.');
                    });
            });
        }

        if (window.location.search.indexOf('v=1') !== -1) {
            history.replaceState({}, '', base + '/config/permisos-modulos');
        }
        var selectUsuario = document.getElementById('select-usuario');
        var selectEmpresa = document.getElementById('select-empresa');
        var inputU = document.getElementById('input-u');
        var btnAnterior = document.getElementById('btn-anterior');
        if (!selectUsuario || typeof TomSelect === 'undefined') return;

        var tsUsuario = new TomSelect('#select-usuario', Object.assign(window.cmgUsuarioTomSelect(), {
            create: false,
            placeholder: 'Escriba el nombre, la cédula/identificación o el correo del usuario...',
            maxOptions: 500,
            loadThrottle: 300,
            // Además de los usuarios precargados, se consulta al servidor para
            // encontrar a los que quedaron fuera del listado inicial.
            shouldLoad: function(q) { return (q || '').length >= 2; },
            load: function(query, callback) {
                fetch(base + '/config/permisos-modulos?action=usuariosJson&q=' + encodeURIComponent(query), {
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.ok ? r.json() : []; })
                    .then(function(data) { callback(Array.isArray(data) ? data : []); })
                    .catch(function() { callback(); });
            }
        }));

        var esSuper = <?= $esSuper ? 'true' : 'false' ?>;
        var avisoNoAsignada = document.getElementById('empresa-no-asignada-aviso');

        var configEmpresa = Object.assign(window.cmgEmpresaTomSelect(), {
            create: false,
            placeholder: 'Buscar empresa por nombre, razón social o RUC...',
            maxOptions: 500,
            loadThrottle: 300,
            shouldLoad: function(q) { return (q || '').length >= 2; },
            load: function(query, callback) {
                var idU = inputU.value || (tsUsuario ? tsUsuario.getValue() : '');
                if (!idU) { callback(); return; }
                fetch(base + '/config/permisos-modulos?action=empresasJson&u=' + encodeURIComponent(idU) + '&q=' + encodeURIComponent(query), {
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.ok ? r.json() : []; })
                    .then(function(data) { callback(Array.isArray(data) ? data : []); })
                    .catch(function() { callback(); });
            }
        });

        // El superadministrador ve todas las empresas activas del sistema: se separan
        // en el desplegable las que el usuario ya tiene de las que todavía no.
        if (esSuper) {
            configEmpresa.optgroups = [
                { value: 'asignadas', label: 'Empresas asignadas al usuario' },
                { value: 'otras', label: 'Otras empresas del sistema (se asignarán al guardar)' }
            ];
            configEmpresa.optgroupField = 'grupo';
            configEmpresa.lockOptgroupOrder = true;
        }

        var tsEmpresa = new TomSelect('#select-empresa', configEmpresa);

        // Las opciones que vienen escritas en el HTML solo traen valor y texto. Se
        // completan con la razón social y el RUC (buscador) y, para el superadmin,
        // con el grupo y la marca de asignada, para que el desplegable se vea igual
        // que cuando la lista llega por AJAX.
        var empresasIniciales = <?= json_encode($opcionesEmpresas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?: '[]' ?>;
        if (Array.isArray(empresasIniciales) && empresasIniciales.length) {
            empresasIniciales.forEach(function(o) {
                if (tsEmpresa.options[o.value]) {
                    tsEmpresa.updateOption(o.value, o);
                } else {
                    tsEmpresa.addOption(o);
                }
            });
            tsEmpresa.refreshOptions(false);
        }

        tsEmpresa.on('change', function(valor) {
            // Otra empresa (o ninguna): la lista de módulos de abajo ya no corresponde.
            window.cmgOcultarResultadoPermisos();
            if (!avisoNoAsignada) return;
            var opt = tsEmpresa.options[valor] || tsEmpresa.options[String(valor)];
            if (opt && opt.asignada === false) {
                avisoNoAsignada.classList.remove('d-none');
            } else {
                avisoNoAsignada.classList.add('d-none');
            }
        });

        // Sin usuario no hay empresas que elegir: el selector de empresa espera.
        function habilitarEmpresa(si) {
            if (si) tsEmpresa.enable(); else tsEmpresa.disable();
        }
        habilitarEmpresa(!!(inputU.value || tsUsuario.getValue()));

        function cargarEmpresas(idU) {
            tsEmpresa.clear();
            tsEmpresa.clearOptions();
            habilitarEmpresa(!!idU);
            if (!idU) return;
            fetch(base + '/config/permisos-modulos?action=empresasJson&u=' + encodeURIComponent(idU) + '&q=', {
                    credentials: 'same-origin'
                })
                .then(function(r) {
                    return r.ok ? r.json() : [];
                })
                .then(function(data) {
                    if (!Array.isArray(data) || data.length === 0) return;
                    tsEmpresa.addOptions(data);
                    tsEmpresa.refreshOptions(false);

                    // Se preselecciona la primera empresa ASIGNADA al usuario (el
                    // servidor las manda primero; el superadministrador recibe además
                    // las no asignadas, marcadas con asignada=false, que no cuentan).
                    // Solo se rellena el selector: los módulos se muestran únicamente
                    // al pulsar «Mostrar módulos».
                    var asignada = data.find(function(o) { return o.asignada !== false; });
                    if (asignada) {
                        tsEmpresa.setValue(asignada.value, true);
                        if (avisoNoAsignada) avisoNoAsignada.classList.add('d-none');
                        var empresaMsgEl = document.getElementById('empresa-msg');
                        if (empresaMsgEl) empresaMsgEl.classList.add('d-none');
                    }
                })
                .catch(function() {});
        }

        // Elegir (o cambiar) el usuario vacía la empresa, carga las empresas de ese
        // usuario en el selector de al lado y oculta la lista de módulos anterior.
        tsUsuario.on('change', function(valor) {
            var idU = valor || '';
            inputU.value = idU;
            window.cmgOcultarResultadoPermisos();
            cargarEmpresas(idU);
        });

        if (btnAnterior) {
            btnAnterior.addEventListener('click', function() {
                window.location = base + '/config/permisos-modulos?limpiar=1';
            });
        }
    });
</script>