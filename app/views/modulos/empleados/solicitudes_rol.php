<?php
/**
 * Usuarios que piden enlazar su rol de pagos en Mis Finanzas porque no pueden usar el correo de su ficha.
 * La empresa solo confirma que esa persona es el empleado; no ve sus finanzas.
 *
 * @var array $solicitudesRol
 * @var string $urlBaseEmp
 */
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<div class="modal fade" id="modalSolicitudesRol" tabindex="-1" aria-labelledby="solicitudesRolTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="solicitudesRolTitulo"><i class="bi bi-person-check me-2 text-primary"></i>Solicitudes para ver el rol de pagos</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Apruebe solo si está seguro de que el usuario es ese empleado: podrá ver los pagos que la empresa le hace.</p>
                <?php foreach ($solicitudesRol as $s): ?>
                <div class="border rounded p-2 mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2 small">
                    <div>
                        <div><strong>Usuario:</strong> <?= $h($s['usuario']) ?> · <?= $h($s['cedula']) ?> · <?= $h($s['mail']) ?></div>
                        <div><strong>Empleado:</strong> <?= $h($s['empleado']) ?></div>
                        <div class="text-muted">Pedido el <?= $h($s['fecha']) ?></div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger btn-sm" data-solicitud-rol="<?= (int) $s['id'] ?>" data-aprobar="0">Rechazar</button>
                        <button type="button" class="btn btn-success btn-sm" data-solicitud-rol="<?= (int) $s['id'] ?>" data-aprobar="1">Aprobar</button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer bg-light border-top p-2"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button></div>
        </div>
    </div>
</div>
<script>
    (function () {
        'use strict';
        const modal = document.getElementById('modalSolicitudesRol');
        let enCurso = false;
        modal.addEventListener('click', async ev => {
            const b = ev.target.closest('[data-solicitud-rol]');
            if (!b || enCurso) return;
            enCurso = true;
            b.disabled = true;
            try {
                const r = await fetch(<?= json_encode($urlBaseEmp . '/resolver-solicitud-rol-ajax', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>, {
                    method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams({ id: b.dataset.solicitudRol, aprobar: b.dataset.aprobar })
                });
                const j = await r.json();
                if (!j.ok) throw new Error(j.error || 'No se pudo completar la acción.');
                location.reload();
            } catch (e) {
                Swal.fire({ icon: 'warning', title: 'Revise', text: e.message, target: modal });
                b.disabled = false;
                enCurso = false;
            }
        });
    })();
</script>
