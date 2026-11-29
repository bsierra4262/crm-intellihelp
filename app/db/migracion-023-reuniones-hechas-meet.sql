-- ============================================================
--  Migracion 023 — Reuniones hechas, solas (Google Meet).
--
--  Es idempotente: se puede correr varias veces sin romper nada.
--    python bin/deploy.py migrar app/db/migracion-023-reuniones-hechas-meet.sql --pruebas
--    python bin/deploy.py migrar app/db/migracion-023-reuniones-hechas-meet.sql --produccion
--
--  `meet_revisado_en`: la ultima vez que el cron le pregunto a Google Meet
--  quien entro a la reunion (meet.php). Si entro alguien del equipo, la
--  actividad de la reunion se marca como completada.
-- ============================================================

SET NAMES utf8mb4;

ALTER TABLE `agenda_reservas`
  ADD COLUMN IF NOT EXISTS `meet_revisado_en` DATETIME DEFAULT NULL AFTER `recordatorio_enviado_en`;
