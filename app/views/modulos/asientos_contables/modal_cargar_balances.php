<?php
/**
 * Ventana «Cargar balances»: saldos de otro sistema desde Excel → asiento de apertura y asiento
 * de movimiento; al crear pregunta si se contabilizan o quedan en borrador. JS: public/js/modulos/asientos_carga_balances.js.
 *
 * @var string $urlBaseModulo
 */
?>
<style>
    #modalCargarBalances .cb-tabla td, #modalCargarBalances .cb-tabla th { font-size: .78rem; white-space: nowrap; }
    #modalCargarBalances .cb-tabla thead th { position: sticky; top: 0; background: #f8f9fa; z-index: 1; }
    #modalCargarBalances .cb-cuentas { max-height: 42vh; overflow: auto; }
</style>
<div class="modal fade" id="modalCargarBalances" tabindex="-1" aria-labelledby="modalCargarBalancesTitulo" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="modalCargarBalancesTitulo"><i class="bi bi-file-earmark-arrow-up me-2 text-primary"></i>Cargar balances de otro sistema</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                <p class="text-muted mb-2">Con el saldo inicial y el saldo final de cada cuenta se crean el asiento de
                    apertura y el de movimiento, que incluye los ingresos, costos y gastos acumulados. Al crearlos puede
                    contabilizarlos de una vez o dejarlos en borrador.</p>
                <form id="formCargarBalances" class="d-flex flex-wrap align-items-start gap-3 border rounded-3 p-2 mb-2">
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block">1. Plantilla</label>
                        <button type="button" class="btn btn-sm btn-outline-success" id="cb-plantilla" data-url="<?= htmlspecialchars($urlBaseModulo) ?>/plantillaBalances">
                            <i class="bi bi-download me-1"></i>Descargar
                        </button>
                    </div>
                    <div style="width:320px;">
                        <label class="form-label small fw-bold mb-1 d-block" for="cb-archivo">2. Archivo lleno</label>
                        <input type="file" class="form-control form-control-sm" id="cb-archivo" name="archivo" accept=".xlsx,.xls">
                    </div>
                    <div style="width:170px;">
                        <label class="form-label small fw-bold mb-1 d-block" for="cb-corte">3. Fecha del saldo final</label>
                        <input type="date" class="form-control form-control-sm" id="cb-corte" name="fecha_corte" max="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="pt-4">
                        <div class="form-check mb-0" title="Desmárquelo si la apertura ya está registrada, por ejemplo al cargar mes a mes">
                            <input class="form-check-input" type="checkbox" id="cb-apertura" name="con_apertura" value="1" checked>
                            <label class="form-check-label" for="cb-apertura">Crear el asiento de apertura al 01-01</label>
                        </div>
                    </div>
                    <div class="pt-4 ms-auto">
                        <button type="submit" class="btn btn-sm btn-primary" id="cb-revisar"><i class="bi bi-search me-1"></i>Revisar</button>
                    </div>
                </form>
                <div id="cb-resultado"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-sm btn-success" id="cb-crear" disabled><i class="bi bi-check-lg me-1"></i>Crear asientos</button>
            </div>
        </div>
    </div>
</div>
