-- Mis Finanzas: «Mis cuentas», el dinero que cada persona tiene hoy. Sin números de cuenta ni claves.
-- Lo que ya anotó en «Ahorros» pasa a ser una cuenta de ahorro.
-- Ejecutar DESPUÉS de 2026-12-27_mis_finanzas.sql. Se puede ejecutar más de una vez.
-- Para revertir: DROP TABLE mf_cuentas;
BEGIN;

CREATE TABLE IF NOT EXISTS mf_cuentas (
    id          SERIAL PRIMARY KEY,
    id_usuario  INTEGER NOT NULL REFERENCES usuarios(id),
    nombre      VARCHAR(60) NOT NULL,
    uso         VARCHAR(10) NOT NULL DEFAULT 'diario',   -- diario = para gastar | ahorro = para emergencias
    saldo       NUMERIC(14,2) NOT NULL,
    fecha       DATE NOT NULL,                           -- día en que dijo ese saldo
    ultimo_mov  INTEGER NOT NULL DEFAULT 0,              -- último mf_movimientos de entonces: lo de ese día hasta ahí ya está en el saldo
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP,
    created_by  INTEGER,
    updated_by  INTEGER,
    eliminado   BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at  TIMESTAMP,
    deleted_by  INTEGER,
    CONSTRAINT ck_mf_cuentas_uso   CHECK (uso IN ('diario', 'ahorro')),
    CONSTRAINT ck_mf_cuentas_saldo CHECK (saldo >= 0)
);
CREATE INDEX IF NOT EXISTS idx_mf_cuentas_usuario ON mf_cuentas (id_usuario) WHERE eliminado = false;

INSERT INTO mf_cuentas (id_usuario, nombre, uso, saldo, fecha, created_by)
SELECT p.id_usuario, 'Ahorros', 'ahorro', p.reserva, COALESCE(p.updated_at, p.created_at)::date, p.id_usuario
  FROM mf_perfil p
 WHERE p.reserva IS NOT NULL AND p.eliminado = false
   AND NOT EXISTS (SELECT 1 FROM mf_cuentas c WHERE c.id_usuario = p.id_usuario);

COMMIT;
