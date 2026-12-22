-- Consultas de SOLO LECTURA para el arqueo por sesión (2026-12-22).
-- Correr en salon_erp (o en la demo) ANTES y DESPUÉS de aplicar con --path las migraciones
-- 2026_12_22_000002, 000003 y 000004. Ninguna modifica datos.

-- C1. Cajas abiertas por usuario. Debe dar 0 filas: la migración 000002 aborta y lista los turnos si un usuario
--     tiene más de una abierta (cerrar los sobrantes desde /caja/arqueo antes de migrar).
SELECT user_id, COUNT(*) AS abiertas, GROUP_CONCAT(id ORDER BY id) AS sesiones
FROM cash_sessions
WHERE estado = 'abierta'
GROUP BY user_id
HAVING COUNT(*) > 1;

-- C2. Filas repetidas de saldos_moneda por ubicación y moneda (CashSession y SesionCaja son la misma ubicación).
--     Debe dar 0 filas: la migración 000003 aborta y las lista si las hay.
SELECT moneda_id,
       REPLACE(ubicacion_tipo, 'App\\Models\\CashSession', 'App\\Models\\SesionCaja') AS ubicacion,
       ubicacion_id, COUNT(*) AS filas, GROUP_CONCAT(id ORDER BY id) AS ids
FROM saldos_moneda
GROUP BY moneda_id, ubicacion, ubicacion_id
HAVING COUNT(*) > 1;

-- C3. Cajas abiertas hoy, con su apertura y sus dólares. Las que sigan abiertas al migrar quedan con el cálculo
--     anterior (calculo_version = 1) y no pueden mover fondos hasta cerrarse: conviene cerrarlas antes.
SELECT s.id, s.user_id, u.name, s.fecha_apertura, s.monto_apertura,
       (SELECT SUM(m.saldo_actual) FROM saldos_moneda m
         JOIN monedas mo ON mo.id = m.moneda_id AND mo.codigo = 'USD'
        WHERE m.ubicacion_id = s.id AND m.ubicacion_tipo IN ('App\\Models\\SesionCaja', 'App\\Models\\CashSession')) AS usd
FROM cash_sessions s
JOIN users u ON u.id = s.user_id
WHERE s.estado = 'abierta'
ORDER BY s.id;

-- C4. Ventas pendientes de aprobación. Las creadas antes de la migración 000004 no tienen caja ligada y conservan el
--     comportamiento anterior al aprobarse o rechazarse (la columna sesion_caja_id existe solo después de migrar:
--     antes de migrar, quitar esa columna de la consulta).
SELECT id, cashier_id, total, created_at, sesion_caja_id
FROM sales
WHERE status = 'pendiente_aprobacion'
ORDER BY id;

-- C5. Después de migrar: último cierre ordinario que recibirá la próxima apertura y si ya fue heredado.
SELECT c.id, c.user_id, c.fecha_cierre, c.monto_fisico, c.monto_fisico_usd,
       (SELECT n.id FROM cash_sessions n WHERE n.hereda_de_sesion_id = c.id) AS heredado_por
FROM cash_sessions c
WHERE c.estado = 'cerrada' AND c.cash_refund_version IS NULL
ORDER BY c.fecha_cierre DESC, c.id DESC
LIMIT 1;
