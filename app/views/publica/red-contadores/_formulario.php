<?php
/**
 * Formulario de postulación a la Red (página pública y «Unirme a la Red» del panel).
 *
 * @var array       $form          lo enviado (para no perderlo si hay un error)
 * @var string      $accion        URL del POST
 * @var array|null  $cuentaFija    usuario del sistema: nombre y correo salen de su cuenta; el RUC debe ser el de su cédula
 * @var string|null $campoTrampa   nombre del campo trampa (solo en la página pública)
 * @var string      $textoBoton
 */
use App\Helpers\Csrf;
use App\Helpers\RedContadores;

$cuentaFija  = $cuentaFija ?? null;
$campoTrampa = $campoTrampa ?? null;
$v = static fn (string $k): string => htmlspecialchars((string) ($form[$k] ?? ''), ENT_QUOTES);
$espSel = (array) ($form['especialidades'] ?? []);
// RUC sugerido para el usuario del sistema: su cédula + 001.
$cedCuenta = $cuentaFija !== null ? substr(preg_replace('/\D/', '', (string) ($cuentaFija['cedula'] ?? '')), 0, 10) : '';
$rucValor = ($form['ruc'] ?? '') !== '' ? $v('ruc') : (strlen($cedCuenta) === 10 ? $cedCuenta . '001' : '');
$campoRuc = static function (string $col) use ($rucValor): void { ?>
            <div class="<?= $col ?>">
                <label class="form-label d-block" for="ruc">RUC <span class="text-danger">*</span></label>
                <div class="input-group">
                    <input type="text" class="form-control" id="ruc" name="ruc" value="<?= $rucValor ?>" inputmode="numeric" pattern="[0-9]{13}" maxlength="13" autocomplete="off" required>
                    <span class="input-group-text bg-white d-none" id="rucEstado"></span>
                </div>
                <div class="form-text" id="rucAyuda"></div>
            </div>
<?php };
?>
<form method="post" action="<?= htmlspecialchars($accion, ENT_QUOTES) ?>" id="formRed" class="card border-0 shadow-sm p-3 p-sm-4" novalidate>
    <?= Csrf::campoOculto() ?>
    <input type="hidden" name="acuerdo_version" value="<?= RedContadores::ACUERDO_VERSION ?>">
    <?php if ($campoTrampa !== null): ?>
        <div class="red-trampa" aria-hidden="true">
            <label for="<?= $campoTrampa ?>">No llenes este campo</label>
            <input type="text" id="<?= $campoTrampa ?>" name="<?= $campoTrampa ?>" tabindex="-1" autocomplete="off">
        </div>
    <?php endif; ?>

    <h6 class="fw-bold mb-3"><i class="bi bi-person me-1 text-primary"></i>Tus datos</h6>
    <div class="row g-3">
        <?php if ($cuentaFija !== null): ?>
            <div class="col-12">
                <div class="alert alert-light border small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Postulas con tu usuario del sistema: <strong><?= htmlspecialchars((string) $cuentaFija['nombre']) ?></strong>
                    · cédula <?= htmlspecialchars((string) $cuentaFija['cedula']) ?> · <?= htmlspecialchars((string) $cuentaFija['mail']) ?>.
                </div>
            </div>
        <?php endif; ?>
        <?php /* RUC, teléfono y ciudad en la misma fila; el RUC va primero porque llena nombres y ciudad. */ ?>
        <?php $campoRuc('col-12 col-sm-4'); ?>
        <div class="col-12 col-sm-4">
            <label class="form-label d-block" for="telefono">Teléfono <span class="text-danger">*</span></label>
            <input type="tel" class="form-control" id="telefono" name="telefono" value="<?= $v('telefono') ?>" maxlength="20" autocomplete="tel" inputmode="tel" required>
        </div>
        <div class="col-12 col-sm-4">
            <label class="form-label d-block" for="ciudad">Ciudad <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="ciudad" name="ciudad" value="<?= $v('ciudad') ?>" maxlength="80" autocomplete="address-level2" required>
        </div>
        <?php if ($cuentaFija === null): ?>
            <div class="col-12 col-sm-7">
                <label class="form-label d-block" for="nombres">Nombres y apellidos <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="nombres" name="nombres" value="<?= $v('nombres') ?>" maxlength="150" autocomplete="name" required>
                <div class="form-text">Se llena con el nombre registrado en el SRI.</div>
            </div>
            <div class="col-12 col-sm-5">
                <label class="form-label d-block" for="correo">Correo electrónico <span class="text-danger">*</span></label>
                <input type="email" class="form-control" id="correo" name="correo" value="<?= $v('correo') ?>" maxlength="150" autocomplete="email" inputmode="email" required>
                <div class="form-text">Te enviaremos un enlace para confirmarlo.</div>
            </div>
        <?php endif; ?>
    </div>

    <h6 class="fw-bold mt-4 mb-3"><i class="bi bi-mortarboard me-1 text-primary"></i>Tu experiencia</h6>
    <div class="row g-3">
        <div class="col-12 col-sm-6">
            <label class="form-label d-block" for="titulo">Título profesional</label>
            <input type="text" class="form-control" id="titulo" name="titulo" value="<?= $v('titulo') ?>" maxlength="150" placeholder="Ej.: Ingeniera en Contabilidad y Auditoría, CPA">
        </div>
        <div class="col-12 col-sm-3">
            <label class="form-label d-block" for="registro_profesional">Registro profesional</label>
            <input type="text" class="form-control" id="registro_profesional" name="registro_profesional" value="<?= $v('registro_profesional') ?>" maxlength="50">
        </div>
        <div class="col-12 col-sm-3">
            <label class="form-label d-block" for="anios_experiencia">Años de experiencia <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="anios_experiencia" name="anios_experiencia" value="<?= $v('anios_experiencia') ?>" min="0" max="60" required>
        </div>
        <div class="col-12">
            <label class="form-label d-block">Nivel al que postulas <span class="text-danger">*</span></label>
            <div class="row g-2">
                <?php foreach (RedContadores::NIVELES as $k => $etq): ?>
                    <div class="col-12 col-md-4">
                        <label class="border rounded-3 p-2 h-100 d-flex gap-2 red-nivel" for="nivel-<?= $k ?>">
                            <input class="form-check-input flex-shrink-0 mt-1" type="radio" name="nivel_solicitado" value="<?= $k ?>" id="nivel-<?= $k ?>" <?= ($form['nivel_solicitado'] ?? '') === $k ? 'checked' : '' ?> required>
                            <span>
                                <span class="fw-semibold small d-block"><?= htmlspecialchars($etq) ?></span>
                                <span class="text-secondary" style="font-size:.78rem;"><?= htmlspecialchars(RedContadores::NIVELES_DESCRIPCION[$k]) ?></span>
                            </span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="form-text">CMG revisa tu postulación y confirma el nivel con el que entras.</div>
        </div>
        <div class="col-12">
            <label class="form-label d-block">Áreas en las que tienes experiencia <span class="text-danger">*</span></label>
            <div class="row g-1">
                <?php foreach (RedContadores::ESPECIALIDADES as $k => $etq): ?>
                    <div class="col-6 col-sm-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="especialidades[]" value="<?= $k ?>" id="esp-<?= $k ?>" <?= in_array($k, $espSel, true) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="esp-<?= $k ?>"><?= htmlspecialchars($etq) ?></label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-12">
            <label class="form-label d-block" for="experiencia">Cuéntanos tu experiencia <span class="text-danger">*</span></label>
            <textarea class="form-control" id="experiencia" name="experiencia" rows="5" maxlength="4000" required
                      placeholder="Qué tipo de empresas atiendes o atendiste, qué sistemas contables usas, qué trabajos haces (cobros, pagos, declaraciones…)."><?= $v('experiencia') ?></textarea>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="conoce_camagare" value="1" id="conoce_camagare" <?= !empty($form['conoce_camagare']) || $cuentaFija !== null ? 'checked' : '' ?>>
                <label class="form-check-label small" for="conoce_camagare">Ya uso el sistema CaMaGaRe</label>
            </div>
        </div>
    </div>

    <h6 class="fw-bold mt-4 mb-2"><i class="bi bi-shield-lock me-1 text-primary"></i>Acuerdo de confidencialidad</h6>
    <div class="border rounded-3 p-3 bg-light small mb-2" style="max-height:220px;overflow:auto;">
        <ul class="mb-0 ps-3 red-acuerdo">
            <?php foreach (RedContadores::ACUERDO_CONTADOR as $t): ?>
                <li><?= htmlspecialchars($t) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="form-check">
        <input class="form-check-input" type="checkbox" name="acepta_acuerdo" value="1" id="acepta_acuerdo" required>
        <label class="form-check-label small" for="acepta_acuerdo">Leí y acepto el acuerdo de confidencialidad (versión <?= RedContadores::ACUERDO_VERSION ?>).</label>
    </div>

    <button type="submit" class="btn btn-primary btn-lg w-100 mt-4" id="btnEnviarRed">
        <i class="bi bi-send me-1"></i><?= htmlspecialchars($textoBoton) ?>
    </button>
</form>
<script>
(function () {
    'use strict';
    // Un solo envío: el botón se desactiva al enviar (el servidor tampoco duplica: una persona por cédula).
    const f = document.getElementById('formRed');

    // RUC → datos del SRI (nombres y ciudad). Solo llena: lo que el SRI diga se vuelve a
    // comprobar en el servidor al enviar.
    const ruc = document.getElementById('ruc');
    const estado = document.getElementById('rucEstado');
    const ayuda = document.getElementById('rucAyuda');
    const ayudaBase = ayuda ? ayuda.textContent : '';
    let consultado = '', enCurso = false;
    const marcar = (html, texto, clase) => {
        estado.classList.toggle('d-none', html === '');
        estado.innerHTML = html;
        ayuda.textContent = texto || ayudaBase;
        ayuda.className = 'form-text ' + (clase || '');
    };
    async function consultarRuc() {
        const n = ruc.value.replace(/\D/g, '');
        if (ruc.value !== n) ruc.value = n;
        if (n.length !== 13 || n === consultado || enCurso) return;
        enCurso = true; consultado = n;
        marcar('<span class="spinner-border spinner-border-sm text-secondary"></span>', 'Consultando el SRI…');
        try {
            const fd = new FormData(); fd.append('ruc', n);
            const r = await fetch(<?= json_encode(rtrim(BASE_URL, '/') . '/red-contadores/consultar-ruc') ?>, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json();
            if (d.ok) {
                const nom = document.getElementById('nombres');
                if (nom && d.nombres) nom.value = d.nombres;
                const ciu = document.getElementById('ciudad');
                if (ciu && d.ciudad && !ciu.value.trim()) ciu.value = d.ciudad;
                marcar('<i class="bi bi-check-circle-fill text-success"></i>', 'RUC encontrado en el SRI.', 'text-success');
            } else {
                marcar('<i class="bi bi-exclamation-triangle-fill text-warning"></i>', d.error || 'No se pudo consultar el SRI.', 'text-danger');
                if (/No pudimos/.test(d.error || '')) consultado = '';   // el SRI no respondió: se puede reintentar
            }
        } catch (e) {
            consultado = '';
            marcar('<i class="bi bi-exclamation-triangle-fill text-warning"></i>', 'No se pudo consultar el SRI. Escribe tus datos a mano.', 'text-danger');
        } finally { enCurso = false; }
    }
    if (ruc) {
        // Solo números: se descarta al instante cualquier otro carácter (también al pegar).
        ruc.addEventListener('input', () => {
            const n = ruc.value.replace(/\D/g, '').slice(0, 13);
            if (ruc.value !== n) ruc.value = n;
            if (n.length === 13) consultarRuc(); else marcar('', '');
        });
        ruc.addEventListener('blur', consultarRuc);
        if (ruc.value.replace(/\D/g, '').length === 13 && !document.getElementById('nombres')?.value) consultarRuc();
    }

    f.addEventListener('submit', function (e) {
        if (f.dataset.enviando === '1') { e.preventDefault(); return; }
        if (!document.getElementById('acepta_acuerdo').checked) {
            e.preventDefault();
            alert('Debes leer y aceptar el acuerdo de confidencialidad.');
            return;
        }
        f.dataset.enviando = '1';
        const b = document.getElementById('btnEnviarRed');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enviando…';
    });
})();
</script>
