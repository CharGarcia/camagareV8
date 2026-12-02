-- ============================================================================
-- Conciliación de Tarjetas: cruce PARCIAL de un cobro
--
-- Caso: el cliente pagó con dos tarjetas (p. ej. $60 Diners + $40 Visa) y el
-- usuario registró UN solo cobro de $100 en tarjeta. El estado de cuenta trae
-- dos líneas —a veces en estados de cuenta de procesadoras distintas— y el cobro
-- debe poder repartirse entre ellas.
--
-- Antes: un cobro (ingresos_pagos.id) admitía un único cruce vigente
-- (uk_ctcru_ingreso_pago). Ahora admite varios, uno por línea del estado de
-- cuenta, y lo que limita es su SALDO: monto del cobro − Σ monto_cruzado de sus
-- cruces vigentes. Ese tope lo valida ConciliacionTarjetasService::cruzar() bajo
-- candado (pg_advisory_xact_lock por empresa); este índice solo impide repetir
-- el mismo cobro en la misma línea.
--
-- No modifica datos: los cruces existentes ya cumplen el índice nuevo (uno por
-- cobro). Idempotente. Ejecutar ANTES de desplegar el código.
-- ============================================================================

DROP INDEX IF EXISTS uk_ctcru_ingreso_pago;

CREATE UNIQUE INDEX IF NOT EXISTS uk_ctcru_linea_ingreso_pago
    ON conciliacion_tarjetas_cruces (id_linea, id_ingreso_pago)
    WHERE eliminado = false;

-- Búsqueda de los cruces vigentes de un cobro (saldo por conciliar).
CREATE INDEX IF NOT EXISTS idx_ctcru_ingreso_pago
    ON conciliacion_tarjetas_cruces (id_ingreso_pago)
    WHERE eliminado = false;

COMMENT ON TABLE conciliacion_tarjetas_cruces IS 'Emparejamiento entre una línea del estado de cuenta y el cobro (ingresos_pagos) que le corresponde. N a N: un depósito consolidado cubre varios cobros y un cobro pagado con varias tarjetas se reparte entre varias líneas (monto_cruzado = la parte cruzada).';
