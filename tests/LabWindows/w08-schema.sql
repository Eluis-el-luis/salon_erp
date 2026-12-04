-- LAB-W08 technical declarations only, no migrations or historical data.
CREATE TABLE advances (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL,
 client_id BIGINT UNSIGNED NULL, date DATE NOT NULL, amount DECIMAL(10,2) NOT NULL,
 type ENUM('debe','haber') NOT NULL DEFAULT 'debe', description VARCHAR(255) NOT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE adelanto_cuotas (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, adelanto_id BIGINT UNSIGNED NOT NULL,
 numero_cuota INT NOT NULL, fecha_vencimiento DATE NOT NULL, monto DECIMAL(15,2) NOT NULL,
 estado ENUM('pendiente','pagada','parcial') NOT NULL DEFAULT 'pendiente', monto_pagado DECIMAL(15,2) NOT NULL DEFAULT 0,
 fecha_pago DATE NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (adelanto_id) REFERENCES advances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
