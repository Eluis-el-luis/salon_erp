-- H09 technical table, equivalent to the original declaration. No idempotency key.
CREATE TABLE pagos_proveedor (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 cuenta_por_pagar_id BIGINT UNSIGNED NOT NULL, fecha DATE NOT NULL,
 monto DECIMAL(15,2) NOT NULL, forma_pago VARCHAR(255) NOT NULL,
 origen_pago_id BIGINT UNSIGNED NULL, usuario_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (cuenta_por_pagar_id) REFERENCES cuentas_por_pagar(id) ON DELETE CASCADE,
 FOREIGN KEY (usuario_id) REFERENCES users(id)
) ENGINE=InnoDB;
