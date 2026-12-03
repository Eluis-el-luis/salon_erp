-- LAB-W02 additive only. Technical dependencies copied from declarations, not migrations executed.
CREATE TABLE cuentas_contables (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(255) NOT NULL UNIQUE,
 nombre VARCHAR(255) NOT NULL, tipo ENUM('activo','pasivo','patrimonio','ingreso','gasto','costo') NOT NULL,
 naturaleza ENUM('deudora','acreedora') NOT NULL, cuenta_padre_id BIGINT UNSIGNED NULL,
 nivel INT NOT NULL DEFAULT 1, permite_movimiento TINYINT(1) NOT NULL DEFAULT 1,
 activa TINYINT(1) NOT NULL DEFAULT 1, is_system_account TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (cuenta_padre_id) REFERENCES cuentas_contables(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE monedas (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(3) NOT NULL UNIQUE,
 nombre VARCHAR(255) NOT NULL, es_base TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE centros_costo (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(255) NOT NULL UNIQUE,
 nombre VARCHAR(255) NOT NULL, activo TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE tipos_cambio (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, fecha DATE NOT NULL,
 moneda_origen_id BIGINT UNSIGNED NOT NULL, moneda_destino_id BIGINT UNSIGNED NOT NULL,
 tasa_compra DECIMAL(15,6) NOT NULL, tasa_venta DECIMAL(15,6) NOT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (moneda_origen_id) REFERENCES monedas(id),
 FOREIGN KEY (moneda_destino_id) REFERENCES monedas(id)
) ENGINE=InnoDB;
CREATE TABLE detalle_asientos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, asiento_id BIGINT UNSIGNED NOT NULL,
 cuenta_id BIGINT UNSIGNED NOT NULL, centro_costo_id BIGINT UNSIGNED NULL,
 moneda_id BIGINT UNSIGNED NOT NULL, tasa_cambio_id BIGINT UNSIGNED NULL,
 debe DECIMAL(15,2) NOT NULL DEFAULT 0, haber DECIMAL(15,2) NOT NULL DEFAULT 0,
 descripcion VARCHAR(255) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (asiento_id) REFERENCES asientos_contables(id) ON DELETE CASCADE,
 FOREIGN KEY (cuenta_id) REFERENCES cuentas_contables(id),
 FOREIGN KEY (centro_costo_id) REFERENCES centros_costo(id),
 FOREIGN KEY (moneda_id) REFERENCES monedas(id),
 FOREIGN KEY (tasa_cambio_id) REFERENCES tipos_cambio(id)
) ENGINE=InnoDB;
CREATE TABLE cuentas_por_pagar (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, provider_id BIGINT UNSIGNED NOT NULL,
 gasto_id BIGINT UNSIGNED NULL, purchase_invoice_id BIGINT UNSIGNED NULL,
 numero_documento VARCHAR(60) NULL, fecha_emision DATE NOT NULL, fecha_vencimiento DATE NOT NULL,
 monto_original DECIMAL(15,2) NOT NULL, saldo_pendiente DECIMAL(15,2) NOT NULL,
 estado ENUM('pendiente','parcial','pagada','anulada') NOT NULL DEFAULT 'pendiente',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE,
 FOREIGN KEY (purchase_invoice_id) REFERENCES purchase_invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE mermas (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NOT NULL,
 fecha DATE NOT NULL, tipo ENUM('unidad','volumen') NOT NULL DEFAULT 'unidad',
 cantidad DECIMAL(12,4) NOT NULL, valor DECIMAL(15,2) NOT NULL DEFAULT 0, motivo VARCHAR(255) NOT NULL,
 user_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (item_id) REFERENCES items(id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE purchase_invoices
 ADD COLUMN aprobada_at TIMESTAMP NULL,
 ADD COLUMN aprobada_por BIGINT UNSIGNED NULL,
 ADD CONSTRAINT lab_w02_purchase_approver_fk FOREIGN KEY (aprobada_por) REFERENCES users(id);
ALTER TABLE periodos_contables ADD COLUMN generado_automaticamente TINYINT(1) NOT NULL DEFAULT 0;
