# DEMO-05 — Instalación estructural parcial, detenida

Fecha de ejecución: 8 de diciembre de 2026 (UTC). **78 de 82 pasos confirmados; cuatro pendientes. NO-GO para datos sintéticos o HTTP.**

## Identidad y contrato

Preflight SQL fresco aprobado: MySQL **8.4.3**, `127.0.0.1:3306`, UUID `3204181f-8af1-11f1-91c3-0250ee2ea75b`, datadir `E:\laragon\data\mysql-8.4\`, esquema `salon_demo_202612`, charset/collation `utf8mb4/utf8mb4_unicode_ci`, InnoDB y modo estricto. Cuenta efectiva `salon_demo_schema@127.0.0.1`, roles `NONE`, exactamente SELECT/INSERT/CREATE/ALTER/INDEX/REFERENCES sobre la base demo; sin GRANT OPTION ni privilegios globales adicionales a USAGE.

Hash lógico recalculado y utilizado: `a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c`. Coinciden las 85 fuentes en original/copia y los 82 preparados. Instalador y guardas conservaron sus hashes. Perfil y `.env.schema` privados preparados únicamente en la copia; ninguna contraseña se incluyó en evidencia.

## Ejecución y fallo confirmado

Se ejecutó una sola vez el mecanismo `--execute`, sin migrador general, métodos down, seeders o datos comerciales. El diario registra 78 confirmaciones y después STOPPED en la **posición original 82**:

`2026_11_16_000003_create_bank_charge_refunds.php::guard()`.

La guarda exige `salon_erp_test`, `salon_erp_tester@localhost` y entorno `testing`; rechazó correctamente el destino demo antes del DDL de ese paso. **Fallo de preparación/portabilidad del paquete**, no rechazo SQL ni corrupción acreditada. La validación offline anterior no había demostrado compatibilidad de esa guarda con el destino demo. No se cambió ni evitó la guarda. Excepción RuntimeException, código 0; sin SQLSTATE de error MySQL para este rechazo.

Permanecen sin ejecutar las posiciones 82–85: reversión de cargos bancarios, contrato de servicios compartidos, F1b y F1c. No se repitió ningún paso ni se eliminó objeto alguno.

## Estado real observado

Un proceso observador con PDO independiente realizó solo SELECT/SHOW después de detenerse:

| Objeto | Cantidad |
| --- | ---: |
| Tablas InnoDB vacías | 86 |
| Columnas | 957 |
| Índices totales | 279 |
| PK / UNIQUE | 86 / 50 |
| FK / columnas referenciantes | 136 / 181 |
| CHECK exigibles | 21 |

**2.508 comprobaciones aprobadas** sobre el prefijo: tablas vacías, columnas/tipos/orden, índices, identidades FK y CHECK enforced. Las definiciones frescas de las 86 tablas coinciden exactamente con el último prefijo confirmado. Se conservaron nulabilidad/defaults, expresiones generadas, reglas FK y detalles de índices en la evidencia; no se certifica un esquema final completo por coincidir cantidades. Cero transacciones propias al terminar.

Faltan siete tablas finales: `bank_charge_reversals`, `bank_charge_reversal_lines`, `service_participations`, `stock_unit_movements`, `stock_unit_lot_allocations`, `cash_refunds`, `cash_refund_payments`.

Evidencia resumida: [outcome.json](demo-05/outcome.json). Evidencia íntegra en la copia: `storage/app/private/demo05-live-preflight.json`, `demo-schema-installation.jsonl`, `demo05-schema-observer.json`. Los marcadores y el prefijo se conservan.

## Cierre y siguiente autorización

**Pendiente de cierre administrativo:** ejecutar ahora en HeidiSQL [03-close-schema-account.sql](demo-05/03-close-schema-account.sql). Bloquea la cuenta estructural, revoca sus seis privilegios y consulta grants/estado final y grants runtime. Hasta recibir esos resultados no se declara restaurado el cierre de permisos. Codex ya cerró sus conexiones; no dispone de conexión administrativa para ejecutar ese cierre.

No se modificaron módulos, reglas económicas, fuentes financieras, migraciones originales ni puertas F1c/H03/H04-B/H06. No se accedió a las bases protegidas ni se usaron credenciales originales. La conexión runtime y el launcher siguen sin habilitarse; no hubo HTTP, datos sintéticos ni operaciones comerciales.

**Recuperación mínima a autorizar separadamente:** conservar las 86 tablas y adaptar explícitamente el contrato de destino de la guarda estructural bancaria, con protección equivalente para la base demo; después verificar el prefijo y ejecutar solamente las cuatro posiciones pendientes. No reejecutar los 82 pasos ni reconstruir la base. Esta recuperación no se inicia en DEMO-05.
