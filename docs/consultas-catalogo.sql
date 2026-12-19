-- =====================================================================
-- consultas-catalogo.sql
-- Diagnóstico de datos afectados por la alineación al catálogo oficial.
--
-- SOLO LECTURA: todas las sentencias son SELECT. No contienen INSERT,
-- UPDATE, DELETE, DDL ni SET. Correr UNA VEZ en cada base y pegar el
-- resultado de cada bloque (con su número) en la conversación:
--
--     1) salon_erp            (desarrollo, datos de prueba)
--     2) salon_demo_202612    (demo instalada en el salón)
--
-- Si una consulta falla por tabla inexistente, anotar el error y seguir
-- con la siguiente (la base puede estar en una migración anterior).
-- Las consultas devuelven agregados; no incluyen nombres de personas.
-- =====================================================================


-- ---------------------------------------------------------------------
-- Q0. ¿Qué base es y cuántas migraciones tiene aplicadas?
-- ---------------------------------------------------------------------
SELECT DATABASE() AS base,
       (SELECT COUNT(*) FROM migrations) AS migraciones_aplicadas,
       (SELECT MAX(migration) FROM migrations) AS ultima_migracion;


-- ---------------------------------------------------------------------
-- Q1. Catálogo actual completo.
--     Sirve para comparar contra el oficial y detectar cuentas propias.
-- ---------------------------------------------------------------------
SELECT c.id, c.codigo, c.nombre, c.tipo, c.naturaleza, c.nivel,
       c.permite_movimiento, c.activa, c.is_system_account,
       p.codigo AS codigo_padre
FROM cuentas_contables c
LEFT JOIN cuentas_contables p ON p.id = c.cuenta_padre_id
ORDER BY c.codigo;


-- ---------------------------------------------------------------------
-- Q2. Movimiento por cuenta (líneas, sumas y rango de fechas).
--     Las cuentas con líneas > 0 son las que su renombrado afecta.
-- ---------------------------------------------------------------------
SELECT c.id, c.codigo, c.nombre,
       COUNT(d.id)              AS lineas,
       ROUND(SUM(d.debe), 2)    AS total_debe,
       ROUND(SUM(d.haber), 2)   AS total_haber,
       MIN(a.fecha)             AS primera_fecha,
       MAX(a.fecha)             AS ultima_fecha
FROM cuentas_contables c
LEFT JOIN detalle_asientos d    ON d.cuenta_id = c.id
LEFT JOIN asientos_contables a  ON a.id = d.asiento_id
GROUP BY c.id, c.codigo, c.nombre
ORDER BY c.codigo;


-- ---------------------------------------------------------------------
-- Q3. Asientos por módulo de origen y estado.
-- ---------------------------------------------------------------------
SELECT modulo_origen, tipo_asiento, estado,
       COUNT(*)  AS asientos,
       MIN(fecha) AS desde,
       MAX(fecha) AS hasta
FROM asientos_contables
GROUP BY modulo_origen, tipo_asiento, estado
ORDER BY modulo_origen, tipo_asiento, estado;


-- ---------------------------------------------------------------------
-- Q4. Períodos contables y cierres fiscales.
-- ---------------------------------------------------------------------
SELECT p.id, p.nombre, p.estado, p.fecha_inicio, p.fecha_fin,
       (SELECT COUNT(*) FROM asientos_contables a
         WHERE a.periodo_id = p.id) AS asientos,
       (SELECT COUNT(*) FROM asientos_contables a
         WHERE a.periodo_id = p.id AND a.modulo_origen = 'cierre_fiscal') AS asientos_cierre
FROM periodos_contables p
ORDER BY p.fecha_inicio;


-- ---------------------------------------------------------------------
-- Q5. Cuentas que NO son del sistema (las que importó o creó el contador).
--     Si devuelve filas, hay que decidir si se conservan.
-- ---------------------------------------------------------------------
SELECT c.id, c.codigo, c.nombre, c.tipo, c.naturaleza, c.activa,
       (SELECT COUNT(*) FROM detalle_asientos d WHERE d.cuenta_id = c.id) AS lineas
FROM cuentas_contables c
WHERE c.is_system_account = 0
ORDER BY c.codigo;


-- ---------------------------------------------------------------------
-- Q6. Dependencias por id hacia cuentas contables.
--     (El renombrado por id no las rompe; sirve para ver qué cuenta usa cada una.)
-- ---------------------------------------------------------------------
-- 6a. Cuentas bancarias -> su subcuenta del mayor
SELECT cb.id AS cuenta_bancaria_id, cb.moneda_id, c.codigo AS codigo_mayor, c.nombre AS nombre_mayor
FROM cuentas_bancarias cb
LEFT JOIN cuentas_contables c ON c.id = cb.cuenta_contable_id
ORDER BY cb.id;

-- 6b. Tipos de gasto de caja chica -> su cuenta de gasto
SELECT tg.id, tg.codigo AS codigo_tipo_gasto, tg.nombre, c.codigo AS codigo_cuenta, c.nombre AS nombre_cuenta
FROM tipos_gasto tg
LEFT JOIN cuentas_contables c ON c.id = tg.cuenta_contable_id
ORDER BY tg.id;

-- 6c. Conceptos de estructuras salariales con cuenta asignada
SELECT sd.id, sd.codigo, c.codigo AS codigo_cuenta, c.nombre AS nombre_cuenta
FROM salary_structure_details sd
JOIN cuentas_contables c ON c.id = sd.cuenta_contable_id
ORDER BY sd.id;

-- 6d. Aperturas de inventario con contrapartida
SELECT io.id, io.status, c.codigo AS codigo_contrapartida, io.total_value_nio
FROM inventory_openings io
JOIN cuentas_contables c ON c.id = io.counterpart_account_id
ORDER BY io.id;


-- ---------------------------------------------------------------------
-- Q7. Políticas contables versionadas (guardan una foto de cada cuenta,
--     incluido su código, protegida por hash; renombrar cuentas las invalida).
-- ---------------------------------------------------------------------
SELECT status, kind, COUNT(*) AS versiones, MIN(valid_from) AS desde, MAX(valid_until) AS hasta
FROM accounting_policy_versions
GROUP BY status, kind;

SELECT pv.status, COUNT(b.id) AS asociaciones
FROM accounting_account_bindings b
JOIN accounting_policy_versions pv ON pv.id = b.policy_version_id
GROUP BY pv.status;


-- ---------------------------------------------------------------------
-- Q8. Líneas contabilizadas en cuentas que NO permiten movimiento
--     (confirma el hallazgo del débito a 1.1.2, ContabilidadService.php:281).
-- ---------------------------------------------------------------------
SELECT c.codigo, c.nombre, a.modulo_origen,
       COUNT(*) AS lineas, ROUND(SUM(d.debe), 2) AS debe, ROUND(SUM(d.haber), 2) AS haber
FROM detalle_asientos d
JOIN cuentas_contables c   ON c.id = d.cuenta_id
JOIN asientos_contables a  ON a.id = d.asiento_id
WHERE c.permite_movimiento = 0
GROUP BY c.codigo, c.nombre, a.modulo_origen
ORDER BY c.codigo;


-- ---------------------------------------------------------------------
-- Q9. Cuentas inactivas o desactivadas que aún tienen movimiento.
-- ---------------------------------------------------------------------
SELECT c.codigo, c.nombre, c.activa, c.permite_movimiento,
       COUNT(d.id) AS lineas
FROM cuentas_contables c
JOIN detalle_asientos d ON d.cuenta_id = c.id
WHERE c.activa = 0
GROUP BY c.codigo, c.nombre, c.activa, c.permite_movimiento;


-- ---------------------------------------------------------------------
-- Q10. ¿Datos de prueba o reales? (solo recuentos y fechas, sin personas)
-- ---------------------------------------------------------------------
SELECT 'ventas'        AS tabla, COUNT(*) AS filas, MIN(created_at) AS desde, MAX(created_at) AS hasta FROM sales
UNION ALL
SELECT 'pagos',          COUNT(*), MIN(created_at), MAX(created_at) FROM pagos
UNION ALL
SELECT 'asientos',       COUNT(*), MIN(created_at), MAX(created_at) FROM asientos_contables
UNION ALL
SELECT 'usuarios',       COUNT(*), MIN(created_at), MAX(created_at) FROM users
UNION ALL
SELECT 'cuentas_por_pagar', COUNT(*), MIN(created_at), MAX(created_at) FROM cuentas_por_pagar;

SELECT status, COUNT(*) AS ventas, ROUND(SUM(total), 2) AS total
FROM sales
GROUP BY status
ORDER BY status;


-- ---------------------------------------------------------------------
-- Q11. Cuadre global del libro (control: ambas sumas deben ser iguales).
-- ---------------------------------------------------------------------
SELECT ROUND(SUM(debe), 2) AS total_debe,
       ROUND(SUM(haber), 2) AS total_haber,
       ROUND(SUM(debe) - SUM(haber), 2) AS diferencia
FROM detalle_asientos;


-- ---------------------------------------------------------------------
-- Q12. Totales por clase (referencia "antes" para comparar tras un cambio).
--      Se clasifica por el primer carácter del código, igual que el sistema hoy.
-- ---------------------------------------------------------------------
SELECT LEFT(c.codigo, 1) AS clase,
       ROUND(SUM(d.debe), 2)  AS debe,
       ROUND(SUM(d.haber), 2) AS haber,
       ROUND(SUM(d.debe) - SUM(d.haber), 2) AS saldo_deudor
FROM detalle_asientos d
JOIN cuentas_contables c ON c.id = d.cuenta_id
GROUP BY LEFT(c.codigo, 1)
ORDER BY clase;
