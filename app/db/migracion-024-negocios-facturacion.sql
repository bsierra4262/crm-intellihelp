-- ============================================================
--  Migracion 024 — Clave de API para Facturación.
--
--  Es idempotente: se puede correr varias veces sin romper nada.
--    python bin/deploy.py migrar app/db/migracion-024-negocios-facturacion.sql --pruebas
--    python bin/deploy.py migrar app/db/migracion-024-negocios-facturacion.sql --produccion
--
--  Agrega el permiso 'facturacion' a las claves de la API: sirve sólo para
--  leer los negocios ganados (api/v1/negocios-ganados). Las claves que ya
--  existen quedan como estaban.
-- ============================================================

SET NAMES utf8mb4;

ALTER TABLE `api_tokens`
  MODIFY COLUMN `scope` ENUM('lectura','root','escritura','facturacion') NOT NULL DEFAULT 'lectura';
