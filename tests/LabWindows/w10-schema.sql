-- LAB-W10 additive only: real supervisor PIN and mandatory commission guard.
ALTER TABLE users ADD COLUMN pin_seguridad VARCHAR(255) NULL;
CREATE TABLE comisiones_generadas (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, empleado_id BIGINT UNSIGNED NOT NULL,
 venta_id BIGINT UNSIGNED NOT NULL, monto_venta DECIMAL(10,2) NOT NULL,
 porcentaje_aplicado DECIMAL(5,2) NOT NULL, monto_comision DECIMAL(10,2) NOT NULL, fecha DATE NOT NULL,
 periodo_nomina_id BIGINT UNSIGNED NULL, salary_slip_id BIGINT UNSIGNED NULL,
 estado ENUM('pendiente','pagada','anulada') NOT NULL DEFAULT 'pendiente',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (empleado_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY (venta_id) REFERENCES sales(id) ON DELETE CASCADE
) ENGINE=InnoDB;
