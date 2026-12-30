<?php
/**
 * Ventana «Actualice sus datos»: se incluye en layouts/main.php y solo se dibuja si al usuario
 * le faltan datos de contacto o hace más de 6 meses que no los confirma (DatosUsuarioService).
 * No sale en las pantallas de atención (punto de venta, mesas, comandas, cocina) para no
 * interrumpir una venta: la verá en la siguiente página que abra.
 */
use App\Rules\DatosUsuarioRules;
use App\Services\DatosUsuarioService;

if (empty($_SESSION['id_usuario']) || preg_match('#/modulos/(caja|mesas|comandas|kds|puntos-servicio)#i', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    return;
}
try {
    $duPide = DatosUsuarioService::crear()->pedir((int) $_SESSION['id_usuario']);
} catch (\Throwable $e) {
    \App\Services\ErrorLogService::registrar($e, ['accion' => 'datos_usuario:pedir']);
    return;   // un problema aquí nunca debe dejar sin página al usuario
}
if ($duPide === null) {
    return;
}
$duU = $duPide['usuario'];
$duConfirmar = $duPide['motivo'] === 'confirmar';
$duH = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$duBase = rtrim(BASE_URL, '/');
?>
<div class="modal fade" id="modalDatosUsuario" tabindex="-1" aria-labelledby="du-titulo" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow-lg" id="du-form" novalidate>
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold" id="du-titulo"><i class="bi bi-shield-check text-primary me-2"></i><?= $duConfirmar ? 'Confirme sus datos' : 'Actualice sus datos' ?></h6>
            </div>
            <div class="modal-body">
                <p class="small mb-3">Por motivos de seguridad estamos actualizando los datos de los usuarios. Así podemos confirmar que es usted si pierde el acceso y avisarle de algo importante en su cuenta.
                    <?= $duConfirmar ? 'Revise si siguen iguales y pulse <b>Confirmar</b>.' : '' ?></p>
                <div class="alert alert-danger small py-2 d-none" id="du-error" role="alert"></div>
                <div class="row g-2">
                    <div class="col-sm-6"><label class="form-label small mb-1 d-block" for="du-telefono">Celular</label>
                        <input type="tel" class="form-control form-control-sm" id="du-telefono" name="telefono" maxlength="20" autocomplete="tel" placeholder="0991234567" value="<?= $duH($duU['telefono']) ?>"></div>
                    <div class="col-sm-6"><label class="form-label small mb-1 d-block" for="du-mail">Correo</label>
                        <input type="email" class="form-control form-control-sm" id="du-mail" name="mail" maxlength="100" autocomplete="email" value="<?= $duH($duU['mail']) ?>"></div>
                    <div class="col-sm-6"><label class="form-label small mb-1 d-block" for="du-nombre">Nombre completo</label>
                        <input type="text" class="form-control form-control-sm" id="du-nombre" name="nombre" maxlength="100" autocomplete="name" value="<?= $duH($duU['nombre']) ?>"></div>
                    <div class="col-sm-6"><label class="form-label small mb-1 d-block" for="du-cargo">Cargo</label>
                        <select class="form-select form-select-sm" id="du-cargo" name="cargo">
                            <option value="">Elija su cargo</option>
                            <?php foreach (DatosUsuarioRules::CARGOS as $duK => $duT): ?>
                                <option value="<?= $duK ?>" <?= $duU['cargo'] === $duK ? 'selected' : '' ?>><?= $duH($duT) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="du-acepta" name="acepta_contacto" value="1" <?= $duU['acepta_contacto'] ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="du-acepta">Acepto que me contacten por llamada o WhatsApp para soporte y para saber cómo me va con el sistema.</label>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 justify-content-between">
                <a class="small text-muted" href="<?= $duBase ?>/auth/logout">Cerrar sesión</a>
                <div class="d-flex gap-2">
                    <?php if ($duPide['posponer'] > 0): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="du-despues" title="Puede dejarlo para después <?= $duPide['posponer'] ?> <?= $duPide['posponer'] === 1 ? 'vez' : 'veces' ?> más">Más tarde</button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-sm btn-primary" id="du-guardar"><?= $duConfirmar ? 'Confirmar' : 'Guardar' ?></button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const modal = new bootstrap.Modal($('modalDatosUsuario'));
    let ocupado = false;
    const aviso = (t) => { $('du-error').textContent = t; $('du-error').classList.toggle('d-none', !t); };

    async function enviar(accion, cuerpo) {
        if (ocupado) return;
        ocupado = true;
        aviso('');
        let recargando = false;
        const botones = [$('du-guardar'), $('du-despues')].filter(Boolean);
        botones.forEach(b => { b.disabled = true; });
        try {
            const j = await (await fetch(<?= json_encode($duBase . '/perfil/', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?> + accion, { method: 'POST', body: cuerpo, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
            if (j.ok) {
                // Al guardar se recarga para que el nombre y los demás datos se vean ya actualizados en la pantalla.
                if (accion === 'datos-guardar') { recargando = true; window.location.reload(); } else modal.hide();
                return;
            }
            aviso(j.mensaje || 'No se pudo guardar.');
        } catch (e) {
            aviso('No se pudo conectar. Revise su internet e intente otra vez.');
        } finally {
            if (recargando) return;   // los botones siguen desactivados hasta que cargue la página
            ocupado = false;
            botones.forEach(b => { b.disabled = false; });
        }
    }

    $('du-form').addEventListener('submit', (e) => { e.preventDefault(); enviar('datos-guardar', new FormData(e.target)); });
    $('du-despues')?.addEventListener('click', () => enviar('datos-posponer', new FormData()));
    modal.show();
});
</script>
