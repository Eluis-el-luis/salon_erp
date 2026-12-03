# Inventario est?tico de 83 migraciones ? LAB-01

No ejecutado. Categor?a describe `up()`, no autoriza aplicaci?n. `down()` se inventar?a por separado en JSON y puede destruir evidencia. N?meros son posiciones del listado, no IDs de la tabla migrations. Referencias literales son auxiliares: para ejecutar se requiere DDL final revisado y dependencias completas, incluidos helpers/arrays/SQL.

| N? | Archivo | Clasificaci?n up | DML / seeder | Creaciones up | Padres FK literales |
| ---: | --- | --- | --- | --- | --- |
| 1 | 0000_01_01_000000_create_roles_table.php | DDL_ESTRUCTURAL | ? | roles | ? / ver fuente |
| 2 | 0001_01_01_000000_create_users_table.php | DDL_ESTRUCTURAL | ? | users, password_reset_tokens, sessions | roles |
| 3 | 0001_01_01_000001_create_cache_table.php | DDL_ESTRUCTURAL | ? | cache, cache_locks | ? / ver fuente |
| 4 | 0001_01_01_000002_create_jobs_table.php | DDL_ESTRUCTURAL | ? | jobs, job_batches, failed_jobs | ? / ver fuente |
| 5 | 2026_07_29_032124_create_items_table.php | DDL_ESTRUCTURAL | ? | items | ? / ver fuente |
| 6 | 2026_07_29_032133_create_sales_table.php | DDL_ESTRUCTURAL | ? | sales | users |
| 7 | 2026_07_29_032141_create_sale_details_table.php | DDL_ESTRUCTURAL | ? | sale_details | sales, items, users |
| 8 | 2026_07_29_032153_create_expenses_table.php | DDL_ESTRUCTURAL | ? | expenses | users |
| 9 | 2026_07_29_032202_create_payrolls_table.php | DDL_ESTRUCTURAL | ? | payrolls | users |
| 10 | 2026_07_30_040518_create_clients_table.php | DDL_ESTRUCTURAL | ? | clients | ? / ver fuente |
| 11 | 2026_07_30_040530_create_appointments_table.php | DDL_ESTRUCTURAL | ? | appointments | clients, users, items |
| 12 | 2026_07_30_044546_create_personal_access_tokens_table.php | DDL_ESTRUCTURAL | ? | personal_access_tokens | ? / ver fuente |
| 13 | 2026_07_30_213534_add_employee_fields_to_users_table.php | DDL_ESTRUCTURAL | ? | ? | ? / ver fuente |
| 14 | 2026_07_31_012913_create_attendances_table.php | DDL_ESTRUCTURAL | ? | attendances | users |
| 15 | 2026_07_31_014553_create_advances_table.php | DDL_ESTRUCTURAL | ? | advances | users |
| 16 | 2026_07_31_021548_transform_advances_to_cxc.php | DDL_ESTRUCTURAL | ? | ? | clients |
| 17 | 2026_07_31_023857_create_services_table.php | DDL_ESTRUCTURAL | ? | services | ? / ver fuente |
| 18 | 2026_07_31_061430_fix_sales_and_details_schema.php | DDL_DESTRUCTIVO | ? | sales, sale_details | users, clients, sales, items, services |
| 19 | 2026_07_31_110749_create_providers_table.php | DDL_ESTRUCTURAL | ? | providers | ? / ver fuente |
| 20 | 2026_07_31_110807_add_volume_fields_to_items_table.php | DDL_ESTRUCTURAL | ? | ? | providers |
| 21 | 2026_07_31_110832_create_service_formulas_table.php | DDL_ESTRUCTURAL | ? | service_formulas | services, items |
| 22 | 2026_07_31_112723_add_unit_measure_to_items_table.php | DDL_ESTRUCTURAL | ? | ? | ? / ver fuente |
| 23 | 2026_08_04_041555_create_monedas_table.php | DDL_ESTRUCTURAL | ? | monedas | ? / ver fuente |
| 24 | 2026_08_04_041558_create_tipos_cambio_table.php | DDL_ESTRUCTURAL | ? | tipos_cambio | monedas |
| 25 | 2026_08_04_041601_create_centros_costo_table.php | DDL_ESTRUCTURAL | ? | centros_costo | ? / ver fuente |
| 26 | 2026_08_04_041604_create_periodos_contables_table.php | DDL_ESTRUCTURAL | ? | periodos_contables | ? / ver fuente |
| 27 | 2026_08_04_041607_create_cuentas_contables_table.php | DDL_ESTRUCTURAL | ? | cuentas_contables | cuentas_contables |
| 28 | 2026_08_04_041610_create_asientos_contables_table.php | DDL_ESTRUCTURAL | ? | asientos_contables | periodos_contables, users |
| 29 | 2026_08_04_041613_create_detalle_asientos_table.php | DDL_ESTRUCTURAL | ? | detalle_asientos | asientos_contables, cuentas_contables, centros_costo, monedas, tipos_cambio |
| 30 | 2026_08_04_041830_create_auditoria_asientos_table.php | DDL_ESTRUCTURAL | ? | auditoria_asientos | asientos_contables, users |
| 31 | 2026_08_04_073238_create_cash_sessions_table.php | DDL_ESTRUCTURAL | ? | cash_sessions | users |
| 32 | 2026_08_05_002418_create_cuentas_por_pagar_table.php | DDL_ESTRUCTURAL | ? | cuentas_por_pagar | providers |
| 33 | 2026_08_05_002420_create_pagos_proveedor_table.php | DDL_ESTRUCTURAL | ? | pagos_proveedor | cuentas_por_pagar, users |
| 34 | 2026_08_05_132022_create_tipos_gasto_table.php | DDL_ESTRUCTURAL | ? | tipos_gasto | cuentas_contables |
| 35 | 2026_08_05_132024_create_cajas_chicas_table.php | DDL_ESTRUCTURAL | ? | cajas_chicas | users |
| 36 | 2026_08_05_132026_create_movimientos_caja_chica_table.php | DDL_ESTRUCTURAL | ? | movimientos_caja_chica | cajas_chicas, tipos_gasto |
| 37 | 2026_08_05_134621_create_bancos_table.php | DDL_ESTRUCTURAL | ? | bancos | ? / ver fuente |
| 38 | 2026_08_05_134622_create_cuentas_bancarias_table.php | DDL_ESTRUCTURAL | ? | cuentas_bancarias | bancos, monedas |
| 39 | 2026_08_05_134623_create_transferencias_table.php | DDL_ESTRUCTURAL | ? | transferencias | users |
| 40 | 2026_08_05_134627_create_movimientos_bancarios_table.php | DDL_ESTRUCTURAL | ? | movimientos_bancarios | cuentas_bancarias |
| 41 | 2026_08_05_205540_create_esquemas_comision_table.php | DDL_ESTRUCTURAL | ? | esquemas_comision | users |
| 42 | 2026_08_05_205542_create_comisiones_generadas_table.php | DDL_ESTRUCTURAL | ? | comisiones_generadas | users, sales |
| 43 | 2026_08_05_225833_create_saldos_moneda_table.php | DDL_ESTRUCTURAL | ? | saldos_moneda | monedas |
| 44 | 2026_08_05_225834_create_operaciones_cambio_table.php | DDL_ESTRUCTURAL | ? | operaciones_cambio | monedas, clients, users |
| 45 | 2026_08_05_225836_create_cierres_mesa_cambio_table.php | DDL_ESTRUCTURAL | ? | cierres_mesa_cambio | monedas, users |
| 46 | 2026_08_05_225838_create_diferencial_cambiario_table.php | DDL_ESTRUCTURAL | ? | diferencial_cambiario | saldos_moneda |
| 47 | 2026_08_06_000720_create_appointment_user_table.php | DDL_ESTRUCTURAL | ? | appointment_user | appointments, users |
| 48 | 2026_08_06_002355_remove_stylist_id_from_appointments_table.php | DDL_DESTRUCTIVO | ? | ? | ? / ver fuente |
| 49 | 2026_09_03_192403_add_cuentas_faltantes_fase1.php | DDL_MAS_DATOS | DML  | ? | ? / ver fuente |
| 50 | 2026_09_17_000000_add_retiros_propietario.php | DDL_MAS_DATOS | DML  | retiros_propietario | users |
| 51 | 2026_09_17_000001_add_soft_deletes_to_catalogs.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 52 | 2026_09_17_000002_add_soft_deletes_to_items_formulas.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 53 | 2026_09_17_000003_create_mermas_table.php | DDL_MAS_DATOS | DML  | mermas | items, users |
| 54 | 2026_09_17_000004_create_pagos_table.php | DDL_CON_PREFLIGHT | ? | pagos | sales |
| 55 | 2026_09_17_000005_create_lotes_table.php | DDL_CON_PREFLIGHT | ? | lotes | items |
| 56 | 2026_09_17_000006_add_payroll_deductions.php | DDL_MAS_DATOS | DML  | ? | ? / ver fuente |
| 57 | 2026_09_17_000007_fase5_avanzada.php | DDL_MAS_DATOS | DML  | esquema_rangos, adelanto_cuotas, portal_colaborador_config, portal_colaborador_tokens | esquemas_comision, advances, users |
| 58 | 2026_09_22_000001_add_is_system_account_to_cuentas_contables.php | DDL_MAS_DATOS | DML  | ? | ? / ver fuente |
| 59 | 2026_09_22_000002_add_centro_costo_to_detalle_asientos.php | DDL_CON_PREFLIGHT | ? | ? | centros_costo |
| 60 | 2026_09_25_000001_add_generado_automaticamente_to_periodos_contables.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 61 | 2026_09_25_000002_add_contador_role_to_users.php | DDL_MAS_DATOS | DML  | ? | ? / ver fuente |
| 62 | 2026_10_07_000001_ciclo_vida_ventas.php | DDL_MAS_DATOS | DML  | ? | appointments, users |
| 63 | 2026_10_11_000001_bancario_mesa_cambio_corporativo.php | DDL_MAS_DATOS | DML seeder | conciliaciones_bancarias | cuentas_bancarias, users |
| 64 | 2026_10_13_000001_hr_nucleo_rrhh.php | DDL_ESTRUCTURAL | ? | salary_structures, salary_structure_details, employees, shifts, employee_shifts, leave_types, leave_applications, tips | salary_structures, users, employees, shifts, leave_types |
| 65 | 2026_10_13_000002_payroll_runs_colillas_corporativo.php | DDL_MAS_DATOS | DML seeder | payroll_runs, salary_slips, salary_slip_details | users, payroll_runs, employees, salary_slips, shifts |
| 66 | 2026_10_13_110001_admin_catalogos_base.php | DDL_MAS_DATOS | seeder | customer_groups, service_categories, tax_templates | ? / ver fuente |
| 67 | 2026_10_13_110002_admin_clientes_ar.php | DDL_ESTRUCTURAL | ? | ? | customer_groups |
| 68 | 2026_10_13_110003_admin_servicios_pricing.php | DDL_ESTRUCTURAL | ? | service_variants | service_categories, tax_templates, services, service_variants |
| 69 | 2026_10_13_110004_admin_bom_consumo_real.php | DDL_ESTRUCTURAL | ? | sale_detail_consumptions | sale_details, items |
| 70 | 2026_10_14_000001_scm_ap_corporativo.php | DDL_MAS_DATOS | seeder | purchase_invoices, purchase_invoice_lines, stock_ledger_entries | providers, users, purchase_invoices, items, purchase_invoice_lines |
| 71 | 2026_10_15_000001_create_company_targets_table.php | DDL_ESTRUCTURAL | ? | company_targets | users |
| 72 | 2026_10_26_000001_seguridad_rbac_aprobaciones.php | DDL_MAS_DATOS | DML  | ? | users |
| 73 | 2026_11_06_191459_create_notifications_table.php | DDL_ESTRUCTURAL | ? | notifications | users |
| 74 | 2026_11_13_000001_point_appointments_to_services.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 75 | 2026_11_14_000001_add_fractional_inventory_representation.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 76 | 2026_11_14_000002_create_stock_ledger_lot_allocations.php | DDL_CON_PREFLIGHT | ? | stock_ledger_lot_allocations | sale_details, stock_ledger_entries, lotes, stock_ledger_lot_allocations |
| 77 | 2026_11_14_000003_add_consumption_composition_evidence.php | DDL_CON_PREFLIGHT | ? | ? | sale_details |
| 78 | 2026_11_14_000004_add_sale_annulment_evidence.php | DDL_CON_PREFLIGHT | ? | ? | ? / ver fuente |
| 79 | 2026_11_14_000005_create_inventory_opening_documents.php | DDL_CON_PREFLIGHT | ? | inventory_openings, inventory_opening_lines | users, cuentas_contables, asientos_contables, inventory_openings, items, lotes, stock_ledger_entries |
| 80 | 2026_11_16_000001_create_versioned_accounting_policies.php | DDL_CON_PREFLIGHT | ? | accounting_policy_versions, accounting_account_bindings, accounting_policy_audits | users, accounting_policy_versions, items, cuentas_bancarias, cuentas_contables |
| 81 | 2026_11_16_000002_add_accounting_event_documentation.php | DDL_CON_PREFLIGHT | ? | accounting_policy_authorizations, accounting_event_operations, accounting_entry_line_resolutions | cuentas_bancarias, users, accounting_policy_versions, accounting_policy_authorizations, movimientos_bancarios, asientos_contables, accounting_event_operations, detalle_asientos, accounting_account_bindings |
| 82 | 2026_11_16_000003_create_bank_charge_refunds.php | DDL_CON_PREFLIGHT | ? | bank_charge_reversals, bank_charge_reversal_lines | cuentas_bancarias, users, accounting_event_operations, movimientos_bancarios, asientos_contables, monedas, bank_charge_reversals, detalle_asientos |
| 83 | 2026_11_21_000001_prepare_shared_service_contract.php | DDL_CON_PREFLIGHT | ? | service_participations | appointments, users, sale_details, service_participations |

Detalle de SHA-256, l?neas de declaraciones de FK/?ndices/CHECK/DECIMAL, lecturas, helpers, dependencias previas y restricciones de down: [migrations-inventory.json](migrations-inventory.json).

La migraci?n 72 se inventar?a por metadatos pero se excluye de transferencia por identificadores empresariales. La 82 fija identidad hist?rica y versi?n de motor; la 83 es H06-P1 preparado. Ninguna se ha ejecutado en LAB-01.
