-- LAB-W06: current technical declarations for the selected anonymous product flow.
-- Historical users had only id. NULL additions leave all previous actors inert.
ALTER TABLE users ADD COLUMN role ENUM('alvaro','admin','estilista','recepcion','contador') NULL,
 ADD COLUMN is_active TINYINT(1) NULL;
CREATE TABLE clients (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL,
 phone VARCHAR(255) NULL, email VARCHAR(255) NULL, address VARCHAR(255) NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL,
 price DECIMAL(10,2) NOT NULL, duration INT NOT NULL DEFAULT 30, description VARCHAR(255) NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE service_variants (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, service_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, price DECIMAL(10,2) NOT NULL, duration INT UNSIGNED NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE, INDEX(service_id,sort_order)
) ENGINE=InnoDB;
CREATE TABLE appointments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL,
 service_id BIGINT UNSIGNED NOT NULL, appointment_date DATETIME NOT NULL,
 duration_minutes INT NOT NULL DEFAULT 30,
 status ENUM('pendiente','completada','cancelada','no_asistio') NOT NULL DEFAULT 'pendiente', notes TEXT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (client_id) REFERENCES clients(id), FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB;
CREATE TABLE sales (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, cashier_id BIGINT UNSIGNED NULL,
 client_id BIGINT UNSIGNED NULL, appointment_id BIGINT UNSIGNED NULL,
 subtotal DECIMAL(10,2) NOT NULL DEFAULT 0, discount DECIMAL(10,2) NOT NULL DEFAULT 0,
 total DECIMAL(10,2) NOT NULL DEFAULT 0, currency VARCHAR(255) NOT NULL DEFAULT 'cordoba',
 exchange_rate DECIMAL(10,2) NOT NULL DEFAULT 36.80, payment_method VARCHAR(255) NOT NULL DEFAULT 'efectivo',
 observations TEXT NULL, status VARCHAR(255) NOT NULL DEFAULT 'completada',
 anulada_at TIMESTAMP NULL, anulada_por BIGINT UNSIGNED NULL, motivo_anulacion VARCHAR(255) NULL,
 aprobada_at TIMESTAMP NULL, aprobada_por BIGINT UNSIGNED NULL, payload_aprobacion JSON NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (cashier_id) REFERENCES users(id), FOREIGN KEY (client_id) REFERENCES clients(id),
 FOREIGN KEY (appointment_id) REFERENCES appointments(id), FOREIGN KEY (anulada_por) REFERENCES users(id),
 FOREIGN KEY (aprobada_por) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE sale_details (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, sale_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NULL, service_id BIGINT UNSIGNED NULL, service_variant_id BIGINT UNSIGNED NULL,
 stylist_id BIGINT UNSIGNED NULL, quantity INT NOT NULL DEFAULT 1, unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE, FOREIGN KEY (item_id) REFERENCES items(id),
 FOREIGN KEY (service_id) REFERENCES services(id), FOREIGN KEY (stylist_id) REFERENCES users(id),
 FOREIGN KEY (service_variant_id) REFERENCES service_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE cash_sessions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 fecha_apertura TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_cierre TIMESTAMP NULL,
 monto_apertura DECIMAL(10,2) NOT NULL DEFAULT 0, monto_teorico DECIMAL(10,2) NULL,
 monto_fisico DECIMAL(10,2) NULL, diferencia DECIMAL(10,2) NULL,
 estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta', created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE pagos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, venta_id BIGINT UNSIGNED NOT NULL,
 metodo ENUM('efectivo','bac','lafise') NOT NULL, moneda ENUM('nio','usd') NOT NULL DEFAULT 'nio',
 monto DECIMAL(15,2) NOT NULL, tasa DECIMAL(15,6) NOT NULL DEFAULT 1, valor_nio DECIMAL(15,2) NOT NULL,
 tipo ENUM('pago','vuelto') NOT NULL DEFAULT 'pago', created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (venta_id) REFERENCES sales(id)
) ENGINE=InnoDB;
CREATE TABLE notifications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 type VARCHAR(255) NOT NULL, title VARCHAR(255) NOT NULL, message TEXT NULL, data JSON NULL,
 priority VARCHAR(20) NOT NULL DEFAULT 'normal', `read` TINYINT(1) NOT NULL DEFAULT 0, read_at TIMESTAMP NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX(user_id,`read`,created_at), INDEX(type,`read`)
) ENGINE=InnoDB;
