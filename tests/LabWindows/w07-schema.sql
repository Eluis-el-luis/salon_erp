-- LAB-W07 only: additive technical subset of versioned HR/payroll declarations.
CREATE TABLE salary_structures (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE,
 descripcion TEXT NULL, activa TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE salary_structure_details (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, salary_structure_id BIGINT UNSIGNED NOT NULL,
 codigo VARCHAR(50) NOT NULL, nombre VARCHAR(150) NOT NULL, tipo ENUM('ingreso','deduccion') NOT NULL,
 calculadora VARCHAR(40) NOT NULL, valor DECIMAL(10,4) NOT NULL DEFAULT 0, orden INT NOT NULL DEFAULT 0,
 cuenta_contable_id BIGINT UNSIGNED NULL, activo TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (salary_structure_id) REFERENCES salary_structures(id) ON DELETE CASCADE,
 UNIQUE KEY uq_estructura_codigo(salary_structure_id,codigo)
) ENGINE=InnoDB;
CREATE TABLE employees (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL UNIQUE,
 codigo_empleado VARCHAR(20) NOT NULL UNIQUE, salary_structure_id BIGINT UNSIGNED NULL,
 tipo_contrato ENUM('indefinido','plazo_fijo','obra_labor','servicios_profesionales') NOT NULL DEFAULT 'indefinido',
 fecha_ingreso DATE NULL, fecha_salida DATE NULL,
 estado_laboral ENUM('activo','vacaciones','licencia','suspendido','retirado') NOT NULL DEFAULT 'activo',
 cargo VARCHAR(120) NULL, salario_base DECIMAL(10,2) NOT NULL DEFAULT 0,
 periodicidad_pago ENUM('semanal','quincenal','mensual') NOT NULL DEFAULT 'quincenal',
 documento_identidad VARCHAR(50) NULL, nss VARCHAR(50) NULL, banco_deposito VARCHAR(120) NULL,
 cuenta_bancaria_deposito VARCHAR(60) NULL, direccion VARCHAR(255) NULL, notas TEXT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 FOREIGN KEY (salary_structure_id) REFERENCES salary_structures(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE shifts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE,
 hora_entrada TIME NOT NULL, hora_salida TIME NOT NULL, tolerancia_minutos INT NOT NULL DEFAULT 10,
 activo TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE attendances (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 shift_id BIGINT UNSIGNED NULL, date DATE NOT NULL, time_in TIME NOT NULL, time_out TIME NULL,
 minutos_tardanza INT NOT NULL DEFAULT 0, horas_trabajadas DECIMAL(5,2) NULL, horas_extras DECIMAL(5,2) NOT NULL DEFAULT 0,
 estado ENUM('asistio','tardanza','ausente','justificado') NOT NULL DEFAULT 'asistio',
 aseo TINYINT(1) NOT NULL DEFAULT 1, uniforme TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE SET NULL,
 UNIQUE KEY attendances_user_id_date_unique(user_id,date)
) ENGINE=InnoDB;
CREATE TABLE leave_types (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(20) NOT NULL UNIQUE,
 nombre VARCHAR(120) NOT NULL UNIQUE, pagado TINYINT(1) NOT NULL DEFAULT 1,
 requiere_documento TINYINT(1) NOT NULL DEFAULT 0, activo TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE leave_applications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, employee_id BIGINT UNSIGNED NOT NULL,
 leave_type_id BIGINT UNSIGNED NOT NULL, fecha_inicio DATE NOT NULL, fecha_fin DATE NOT NULL,
 dias DECIMAL(5,2) NOT NULL DEFAULT 1, motivo TEXT NULL,
 estado ENUM('pendiente','aprobada','rechazada','cancelada') NOT NULL DEFAULT 'pendiente',
 revisado_por BIGINT UNSIGNED NULL, fecha_revision TIMESTAMP NULL, observaciones TEXT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
 FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE RESTRICT,
 FOREIGN KEY (revisado_por) REFERENCES users(id) ON DELETE SET NULL,
 INDEX(employee_id,estado), INDEX(fecha_inicio,fecha_fin)
) ENGINE=InnoDB;
CREATE TABLE payrolls (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 start_date DATE NOT NULL, end_date DATE NOT NULL,
 active_salary DECIMAL(10,2) NOT NULL DEFAULT 0, services_commission DECIMAL(10,2) NOT NULL DEFAULT 0,
 products_commission DECIMAL(10,2) NOT NULL DEFAULT 0, extra_bonus DECIMAL(10,2) NOT NULL DEFAULT 0,
 sunday_bonus DECIMAL(10,2) NOT NULL DEFAULT 0, salary_advances DECIMAL(10,2) NOT NULL DEFAULT 0,
 loan_payments DECIMAL(10,2) NOT NULL DEFAULT 0, inss_empleado DECIMAL(10,2) NOT NULL DEFAULT 0,
 impuesto_renta DECIMAL(10,2) NOT NULL DEFAULT 0, retenciones_totales DECIMAL(10,2) NOT NULL DEFAULT 0,
 total_to_pay DECIMAL(10,2) NOT NULL, status ENUM('borrador','pagado') NOT NULL DEFAULT 'borrador',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE payroll_runs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, periodo_inicio DATE NOT NULL, periodo_fin DATE NOT NULL,
 metodo_pago ENUM('efectivo','banco') NOT NULL DEFAULT 'banco',
 estado ENUM('borrador','contabilizada','anulada') NOT NULL DEFAULT 'borrador',
 total_ingresos DECIMAL(12,2) NOT NULL DEFAULT 0, total_deducciones DECIMAL(12,2) NOT NULL DEFAULT 0,
 total_neto DECIMAL(12,2) NOT NULL DEFAULT 0, motivo_anulacion TEXT NULL, creado_por BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (creado_por) REFERENCES users(id) ON DELETE SET NULL, INDEX(estado,periodo_inicio)
) ENGINE=InnoDB;
CREATE TABLE salary_slips (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, payroll_run_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, periodo_inicio DATE NOT NULL, periodo_fin DATE NOT NULL,
 salario_base DECIMAL(10,2) NOT NULL DEFAULT 0, total_ingresos DECIMAL(12,2) NOT NULL DEFAULT 0,
 total_deducciones DECIMAL(12,2) NOT NULL DEFAULT 0, neto_pagar DECIMAL(12,2) NOT NULL DEFAULT 0,
 estado ENUM('borrador','pagada','anulada') NOT NULL DEFAULT 'borrador', fecha_pago DATE NULL, asiento_contable_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (payroll_run_id) REFERENCES payroll_runs(id) ON DELETE CASCADE,
 FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL, INDEX(payroll_run_id)
) ENGINE=InnoDB;
CREATE TABLE salary_slip_details (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, salary_slip_id BIGINT UNSIGNED NOT NULL,
 tipo ENUM('ingreso','deduccion') NOT NULL, codigo VARCHAR(50) NOT NULL, concepto VARCHAR(200) NOT NULL,
 fuente VARCHAR(50) NOT NULL DEFAULT 'estructura', monto DECIMAL(10,2) NOT NULL DEFAULT 0,
 orden INT NOT NULL DEFAULT 0, referencia_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY (salary_slip_id) REFERENCES salary_slips(id) ON DELETE CASCADE, INDEX(salary_slip_id,tipo)
) ENGINE=InnoDB;
