-- LAB-W01 only. No USE, DROP, migrations or seeders. All objects are InnoDB.
-- users is a technical FK anchor only; no HR/auth case runs in this laboratory.
CREATE TABLE users (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE providers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(255) NOT NULL, contact_name VARCHAR(255) NULL, phone VARCHAR(255) NULL,
 email VARCHAR(255) NULL, address VARCHAR(255) NULL, notes TEXT NULL,
 tax_id VARCHAR(30) NULL, credit_days INT UNSIGNED NOT NULL DEFAULT 30,
 is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 codigo VARCHAR(255) NULL UNIQUE, ubicacion VARCHAR(255) NULL, producto VARCHAR(255) NOT NULL,
 categoria VARCHAR(255) NULL, marca VARCHAR(255) NULL,
 type ENUM('servicio','producto_venta','producto_interno') NOT NULL,
 precio_c DECIMAL(10,2) NOT NULL DEFAULT 0, precio_usd DECIMAL(10,2) NOT NULL DEFAULT 0,
 costo_promedio DECIMAL(15,6) NOT NULL DEFAULT 0,
 existencia_actual INT NOT NULL DEFAULT 0, stock_min INT NOT NULL DEFAULT 5,
 provider_id BIGINT UNSIGNED NULL,
 is_fractionable TINYINT(1) NOT NULL DEFAULT 0, unit_measure VARCHAR(10) NOT NULL DEFAULT 'ml',
 total_volume DECIMAL(8,2) NOT NULL DEFAULT 0, current_volume DECIMAL(8,2) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, deleted_at TIMESTAMP NULL,
 FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE periodos_contables (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(255) NOT NULL, fecha_inicio DATE NOT NULL, fecha_fin DATE NOT NULL,
 estado ENUM('abierto','cerrado') NOT NULL DEFAULT 'abierto',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE asientos_contables (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 numero_asiento VARCHAR(255) NOT NULL UNIQUE, fecha DATE NOT NULL, concepto VARCHAR(255) NOT NULL,
 modulo_origen VARCHAR(255) NULL, referencia_id BIGINT UNSIGNED NULL,
 tipo_asiento VARCHAR(255) NOT NULL DEFAULT 'diario', periodo_id BIGINT UNSIGNED NOT NULL,
 usuario_id BIGINT UNSIGNED NOT NULL,
 estado ENUM('borrador','contabilizado','anulado') NOT NULL DEFAULT 'contabilizado',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (periodo_id) REFERENCES periodos_contables(id),
 FOREIGN KEY (usuario_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE purchase_invoices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, provider_id BIGINT UNSIGNED NOT NULL,
 cuenta_por_pagar_id BIGINT UNSIGNED NULL, numero_documento VARCHAR(60) NULL, fecha_factura DATE NOT NULL,
 condicion_pago ENUM('credito','contado') NOT NULL DEFAULT 'credito', metodo_pago_contado VARCHAR(20) NULL,
 subtotal DECIMAL(15,2) NOT NULL DEFAULT 0, descuento DECIMAL(15,2) NOT NULL DEFAULT 0,
 gastos_envio DECIMAL(15,2) NOT NULL DEFAULT 0, impuestos DECIMAL(15,2) NOT NULL DEFAULT 0,
 total DECIMAL(15,2) NOT NULL DEFAULT 0,
 estado ENUM('pendiente_aprobacion','registrada','anulada') NOT NULL DEFAULT 'registrada',
 asiento_contable_id BIGINT UNSIGNED NULL, notas TEXT NULL, usuario_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 INDEX (cuenta_por_pagar_id), INDEX (provider_id,fecha_factura),
 FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT,
 FOREIGN KEY (usuario_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE purchase_invoice_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 purchase_invoice_id BIGINT UNSIGNED NOT NULL, item_id BIGINT UNSIGNED NULL,
 descripcion VARCHAR(255) NOT NULL, cantidad DECIMAL(12,4) NOT NULL,
 costo_unitario DECIMAL(15,6) NOT NULL, costo_unitario_final DECIMAL(15,6) NOT NULL,
 impuesto_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 0, impuesto_monto DECIMAL(15,2) NOT NULL DEFAULT 0,
 valor_neto DECIMAL(15,2) NOT NULL DEFAULT 0, total_linea DECIMAL(15,2) NOT NULL DEFAULT 0,
 lote VARCHAR(100) NULL, fecha_vencimiento DATE NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (purchase_invoice_id) REFERENCES purchase_invoices(id) ON DELETE CASCADE,
 FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE lotes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NOT NULL,
 purchase_invoice_line_id BIGINT UNSIGNED NULL, lote VARCHAR(100) NOT NULL,
 fecha_entrada DATE NOT NULL, fecha_vencimiento DATE NULL,
 cantidad_entrada DECIMAL(12,4) NOT NULL, cantidad_disponible DECIMAL(12,4) NOT NULL,
 costo_unitario DECIMAL(15,6) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (item_id) REFERENCES items(id),
 FOREIGN KEY (purchase_invoice_line_id) REFERENCES purchase_invoice_lines(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE stock_ledger_entries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NULL,
 fecha DATETIME NOT NULL, movimiento ENUM('entrada','salida','ajuste') NOT NULL,
 origen VARCHAR(40) NOT NULL, referencia_tipo VARCHAR(40) NULL, referencia_id BIGINT UNSIGNED NULL,
 cantidad DECIMAL(15,4) NOT NULL, volumen DECIMAL(15,4) NULL,
 costo_unitario DECIMAL(15,6) NOT NULL DEFAULT 0, valor DECIMAL(15,2) NOT NULL DEFAULT 0,
 saldo_cantidad DECIMAL(15,4) NOT NULL DEFAULT 0, saldo_volumen DECIMAL(15,4) NULL,
 saldo_valor DECIMAL(15,2) NOT NULL DEFAULT 0, costo_promedio DECIMAL(15,6) NOT NULL DEFAULT 0,
 usuario_id BIGINT UNSIGNED NULL, notas VARCHAR(255) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 INDEX (item_id,fecha), INDEX (item_id,id), INDEX (referencia_tipo,referencia_id),
 FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL,
 FOREIGN KEY (usuario_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
