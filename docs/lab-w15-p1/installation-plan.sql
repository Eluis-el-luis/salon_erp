-- REVIEW ONLY. No runner/authorization supplied. Preserve technical table.
-- 1 BASE_CREATE a817eb80e59c3cfbf0db4fbfa384d0e4b1fda8ca99ad192f74ab6ed7896355ac
create table `roles` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 2 BASE_CREATE ff21471d227abd891dc7cf8fecc228a4daabcb40dc4c646de4f63a8e8de197d4
create table `users` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `email` varchar(255) null, `password` varchar(255) not null, `pin_seguridad` varchar(255) null, `role_id` bigint unsigned not null, `pin_code` varchar(4) null, `base_salary` decimal(10, 2) not null default '0', `remember_token` varchar(100) null, `created_at` timestamp null, `updated_at` timestamp null, `role` ENUM('alvaro','admin','estilista','recepcion','contador') NOT NULL DEFAULT 'estilista', `salario_fijo` decimal(10, 2) not null default '0', `comision_servicio` decimal(5, 2) not null default '0', `comision_producto` decimal(5, 2) not null default '0', `phone` varchar(255) null, `is_active` tinyint(1) not null default '1') engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 3 BASE_CREATE 6b79edad919a9e0403f52b1078abeb138595704ad254c66fed1ee1ca687ea664
create table `items` (`id` bigint unsigned not null auto_increment primary key, `codigo` varchar(255) null, `ubicacion` varchar(255) null, `producto` varchar(255) not null, `categoria` varchar(255) null, `marca` varchar(255) null, `type` enum('servicio', 'producto_venta', 'producto_interno') not null, `precio_c` decimal(10, 2) not null default '0', `precio_usd` decimal(10, 2) not null default '0', `costo_promedio` decimal(15, 6) not null default '0', `existencia_actual` int not null default '0', `stock_min` int not null default '5', `created_at` timestamp null, `updated_at` timestamp null, `provider_id` bigint unsigned null, `is_fractionable` tinyint(1) not null default '0', `unit_measure` varchar(10) not null default 'ml', `total_volume` decimal(8, 2) not null default '0', `current_volume` decimal(8, 2) not null default '0', `deleted_at` timestamp null, `inventory_representation_version` tinyint unsigned null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 4 BASE_CREATE cc59fabda5e6e68a51d5880c860b60a096dac3c0ad8d1338f6caa3d7b630cf9d
create table `clients` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `phone` varchar(255) null, `email` varchar(255) null, `address` varchar(255) null, `created_at` timestamp null, `updated_at` timestamp null, `deleted_at` timestamp null, `customer_group_id` bigint unsigned null, `credit_limit` decimal(12, 2) null, `credit_days` int unsigned not null default '0', `birthday` date null, `notes` text null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 5 BASE_CREATE 780879b0f7eea2f6cb75770a3953480dfa21c0d08b985941e4bb446e53d97d81
create table `appointments` (`id` bigint unsigned not null auto_increment primary key, `client_id` bigint unsigned not null, `service_id` bigint unsigned not null, `appointment_date` datetime not null, `duration_minutes` int not null default '30', `status` enum('pendiente', 'completada', 'cancelada', 'no_asistio') not null default 'pendiente', `notes` text null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 6 BASE_CREATE 584710190b766dd4fce7dcbec738727f3b63e5527dcf376068d1313fe2b88591
create table `services` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `price` decimal(10, 2) not null, `duration` int not null default '30', `description` varchar(255) null, `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null, `service_category_id` bigint unsigned null, `tax_template_id` bigint unsigned null, `cleanup_minutes` int unsigned not null default '0') engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 7 BASE_CREATE d553dbc1f2d951146c9ebe929594ca9132544eef07e0c67437e92c35767585b0
create table `sales` (`id` bigint unsigned not null auto_increment primary key, `cashier_id` bigint unsigned null, `client_id` bigint unsigned null, `appointment_id` bigint unsigned null, `subtotal` decimal(10, 2) not null default '0', `discount` decimal(10, 2) not null default '0', `total` decimal(10, 2) not null default '0', `currency` varchar(255) not null default 'cordoba', `exchange_rate` decimal(10, 2) not null default '36.8', `payment_method` varchar(255) not null default 'efectivo', `observations` text null, `status` varchar(255) not null default 'completada', `anulada_at` timestamp null, `anulada_por` bigint unsigned null, `motivo_anulacion` varchar(255) null, `aprobada_at` timestamp null, `aprobada_por` bigint unsigned null, `payload_aprobacion` json null, `created_at` timestamp null, `updated_at` timestamp null, `annulment_evidence` json null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 8 BASE_CREATE fb8a518d6faf563e500a565cc1dae23498672ba8a43230c0b57d0ee76e87fd14
create table `sale_details` (`id` bigint unsigned not null auto_increment primary key, `sale_id` bigint unsigned not null, `item_id` bigint unsigned null, `service_id` bigint unsigned null, `stylist_id` bigint unsigned null, `quantity` int not null default '1', `unit_price` decimal(10, 2) not null default '0', `created_at` timestamp null, `updated_at` timestamp null, `service_variant_id` bigint unsigned null, `consumption_snapshot` json null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 9 BASE_CREATE 075714441f6c13be20e93b70dcdf6770c69c3af1ceca66c5e56f0f44ee518075
create table `providers` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `tax_id` varchar(30) null, `contact_name` varchar(255) null, `phone` varchar(255) null, `email` varchar(255) null, `address` varchar(255) null, `notes` text null, `credit_days` int unsigned not null default '30', `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null, `deleted_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 10 BASE_CREATE 281d69208ba4813d4f44a99d04a766458341e05dc1417fe6cc48bee52e64e5c4
create table `monedas` (`id` bigint unsigned not null auto_increment primary key, `codigo` varchar(3) not null, `nombre` varchar(255) not null, `es_base` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 11 BASE_CREATE 3a1adae4d43f2cc0b5bfff15112120aa5aaa710931f9543ad562e5621665e843
create table `tipos_cambio` (`id` bigint unsigned not null auto_increment primary key, `fecha` date not null, `moneda_origen_id` bigint unsigned not null, `moneda_destino_id` bigint unsigned not null, `tasa_compra` decimal(15, 6) not null, `tasa_venta` decimal(15, 6) not null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 12 BASE_CREATE 74835e5d1ca5a80c58cb4a250b8c6c9269fd91bac5d387335d02b4a5515563f9
create table `centros_costo` (`id` bigint unsigned not null auto_increment primary key, `codigo` varchar(255) not null, `nombre` varchar(255) not null, `activo` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 13 BASE_CREATE a2668adc405f7e3abbbf59fb5c55add6d7c4a1c48ecf5bdc0fe3c97e6a5eec70
create table `periodos_contables` (`id` bigint unsigned not null auto_increment primary key, `nombre` varchar(255) not null, `fecha_inicio` date not null, `fecha_fin` date not null, `estado` enum('abierto', 'cerrado') not null default 'abierto', `generado_automaticamente` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 14 BASE_CREATE a313d0584dbec2915c3b7f971235a6fb26994829e7c3333f24d9f93f1efba471
create table `cuentas_contables` (`id` bigint unsigned not null auto_increment primary key, `codigo` varchar(255) not null, `nombre` varchar(255) not null, `tipo` enum('activo', 'pasivo', 'patrimonio', 'ingreso', 'gasto', 'costo') not null, `naturaleza` enum('deudora', 'acreedora') not null, `cuenta_padre_id` bigint unsigned null, `nivel` int not null default '1', `permite_movimiento` tinyint(1) not null default '1', `activa` tinyint(1) not null default '1', `is_system_account` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 15 BASE_CREATE 194383d6a78029e1a2fd86e452c0b533aa9a0beeadca95710aee8ed696a63fea
create table `asientos_contables` (`id` bigint unsigned not null auto_increment primary key, `numero_asiento` varchar(255) not null, `fecha` date not null, `concepto` varchar(255) not null, `modulo_origen` varchar(255) null, `referencia_id` bigint unsigned null, `tipo_asiento` varchar(255) not null default 'diario', `periodo_id` bigint unsigned not null, `usuario_id` bigint unsigned not null, `estado` enum('borrador', 'contabilizado', 'anulado') not null default 'contabilizado', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 16 BASE_CREATE 5c410af7711e518dee6a40b92338deb2c46ccb8ec6c0640f445afc2d51ebb50e
create table `detalle_asientos` (`id` bigint unsigned not null auto_increment primary key, `asiento_id` bigint unsigned not null, `cuenta_id` bigint unsigned not null, `centro_costo_id` bigint unsigned null, `moneda_id` bigint unsigned not null, `tasa_cambio_id` bigint unsigned null, `debe` decimal(15, 2) not null default '0', `haber` decimal(15, 2) not null default '0', `descripcion` varchar(255) null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 17 BASE_CREATE 1fb4d124c131d77d2267fffb968919dea2f832a4e90fd2aafabf109986d3e0a6
create table `cash_sessions` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `fecha_apertura` timestamp not null default CURRENT_TIMESTAMP, `fecha_cierre` timestamp null, `monto_apertura` decimal(10, 2) not null default '0', `monto_teorico` decimal(10, 2) null, `monto_fisico` decimal(10, 2) null, `diferencia` decimal(10, 2) null, `estado` enum('abierta', 'cerrada') not null default 'abierta', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 18 BASE_CREATE 613a241a41667f8655586e5997ab991c23deaf6a74bc7b125ce826e7569eba93
create table `cuentas_por_pagar` (`id` bigint unsigned not null auto_increment primary key, `provider_id` bigint unsigned not null, `numero_documento` varchar(60) null, `gasto_id` bigint unsigned null, `purchase_invoice_id` bigint unsigned null, `fecha_emision` date not null, `fecha_vencimiento` date not null, `monto_original` decimal(15, 2) not null, `saldo_pendiente` decimal(15, 2) not null, `estado` ENUM('pendiente','parcial','pagada','anulada') NOT NULL DEFAULT 'pendiente', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 19 BASE_CREATE c6de48838979a6af12fee68e90d6b3671af0a54ada91dfa3caf98f9d4d645996
create table `comisiones_generadas` (`id` bigint unsigned not null auto_increment primary key, `empleado_id` bigint unsigned not null, `venta_id` bigint unsigned not null, `monto_venta` decimal(10, 2) not null, `porcentaje_aplicado` decimal(5, 2) not null, `monto_comision` decimal(10, 2) not null, `fecha` date not null, `periodo_nomina_id` bigint unsigned null, `estado` enum('pendiente', 'pagada', 'anulada') not null default 'pendiente', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 20 BASE_CREATE 3cea200c0932ce4d9a705255ba0d7560b8cb6d619152dc410d5e74705a49c1e0
create table `pagos` (`id` bigint unsigned not null auto_increment primary key, `venta_id` bigint unsigned not null, `metodo` enum('efectivo', 'bac', 'lafise') not null, `moneda` enum('nio', 'usd') not null default 'nio', `monto` decimal(15, 2) not null, `tasa` decimal(15, 6) not null default '1', `valor_nio` decimal(15, 2) not null, `tipo` enum('pago', 'vuelto') not null default 'pago', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 21 BASE_CREATE a357185c5058392ad0189ab69a5f833182eef5f57ad7683690786a6e07b1bc26
create table `lotes` (`id` bigint unsigned not null auto_increment primary key, `item_id` bigint unsigned not null, `purchase_invoice_line_id` bigint unsigned null, `lote` varchar(100) not null, `fecha_entrada` date not null, `fecha_vencimiento` date null, `cantidad_entrada` decimal(12, 4) not null, `cantidad_disponible` decimal(12, 4) not null, `costo_unitario` decimal(15, 6) not null, `created_at` timestamp null, `updated_at` timestamp null, `inventory_representation_version` tinyint unsigned null, `volumen_abierto` decimal(8, 2) null, `volumen_entrada` decimal(15, 2) null, `capacidad_envase` decimal(8, 2) null, `unidad_nativa` varchar(10) null, `open_item_guard` bigint unsigned as (CASE WHEN inventory_representation_version = 2 AND volumen_abierto > 0 THEN item_id ELSE NULL END) stored) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 22 BASE_CREATE db0a7a926bf94ccc35339ed2b07dc184aab4a6d7753a34bb2e45b049bd730d58
create table `customer_groups` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(120) not null, `description` varchar(255) null, `discount_percent` decimal(5, 2) not null default '0', `is_default` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 23 BASE_CREATE d2cdb561d4d02808c7d1842e52261ee62082866445386ba313e6eb4586618d8d
create table `service_categories` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(120) not null, `description` varchar(255) null, `color` varchar(20) null, `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 24 BASE_CREATE bdd4bf44814f97a8b38da74b6d3625da2fe01f086a39cbff256cb6b61f69a97a
create table `tax_templates` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(120) not null, `rate` decimal(5, 2) not null default '0', `is_default` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 25 BASE_CREATE 80886b2c2984a8c49a771f1585e8d7f4427c52ab05aed0b69f0e089c26b822af
create table `service_variants` (`id` bigint unsigned not null auto_increment primary key, `service_id` bigint unsigned not null, `name` varchar(100) not null, `price` decimal(10, 2) not null, `duration` int unsigned null, `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 26 BASE_CREATE ee374e2e6a2cf17b8d58e3183e436305ef33972c59f48c0ef1eda80399af5ba1
create table `purchase_invoices` (`id` bigint unsigned not null auto_increment primary key, `provider_id` bigint unsigned not null, `cuenta_por_pagar_id` bigint unsigned null, `numero_documento` varchar(60) null, `fecha_factura` date not null, `condicion_pago` enum('credito', 'contado') not null default 'credito', `metodo_pago_contado` varchar(20) null, `subtotal` decimal(15, 2) not null default '0', `descuento` decimal(15, 2) not null default '0', `gastos_envio` decimal(15, 2) not null default '0', `impuestos` decimal(15, 2) not null default '0', `total` decimal(15, 2) not null default '0', `estado` ENUM('pendiente_aprobacion','registrada','anulada') NOT NULL DEFAULT 'registrada', `aprobada_at` timestamp null, `aprobada_por` bigint unsigned null, `asiento_contable_id` bigint unsigned null, `notas` text null, `usuario_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 27 BASE_CREATE 17c71abaacb4b2e57d3e98eb0ed49b1ce9a065eba217b51c6fd394679f7fc312
create table `purchase_invoice_lines` (`id` bigint unsigned not null auto_increment primary key, `purchase_invoice_id` bigint unsigned not null, `item_id` bigint unsigned null, `descripcion` varchar(255) not null, `cantidad` decimal(12, 4) not null, `costo_unitario` decimal(15, 6) not null, `costo_unitario_final` decimal(15, 6) not null, `impuesto_porcentaje` decimal(5, 2) not null default '0', `impuesto_monto` decimal(15, 2) not null default '0', `valor_neto` decimal(15, 2) not null default '0', `total_linea` decimal(15, 2) not null default '0', `lote` varchar(100) null, `fecha_vencimiento` date null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 28 BASE_CREATE 4a961c7e6c65ba271e4d91c8c1ca57ca721cb01200a152f39a5f7a3c228ac26f
create table `stock_ledger_entries` (`id` bigint unsigned not null auto_increment primary key, `item_id` bigint unsigned null, `fecha` datetime not null, `movimiento` enum('entrada', 'salida', 'ajuste') not null, `origen` varchar(40) not null, `referencia_tipo` varchar(40) null, `referencia_id` bigint unsigned null, `cantidad` decimal(15, 4) not null, `volumen` decimal(15, 4) null, `costo_unitario` decimal(15, 6) not null default '0', `valor` decimal(15, 2) not null default '0', `saldo_cantidad` decimal(15, 4) not null default '0', `saldo_volumen` decimal(15, 4) null, `saldo_valor` decimal(15, 2) not null default '0', `costo_promedio` decimal(15, 6) not null default '0', `usuario_id` bigint unsigned null, `notas` varchar(255) null, `created_at` timestamp null, `updated_at` timestamp null, `inventory_representation_version` tinyint unsigned null, `sale_detail_id` bigint unsigned null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 29 BASE_CREATE 564a99aae68c16fbf194dea7d4c9927b360c5d2640ff0eb4f5bd9f371bcc7a9f
create table `stock_ledger_lot_allocations` (`id` bigint unsigned not null auto_increment primary key, `item_id` bigint unsigned not null, `stock_ledger_entry_id` bigint unsigned not null, `lote_id` bigint unsigned not null, `sale_detail_id` bigint unsigned null, `physical_delta` decimal(15, 2) not null, `native_unit` varchar(10) not null, `container_capacity` decimal(8, 2) not null, `closed_before` int unsigned not null, `closed_after` int unsigned not null, `open_before` decimal(8, 2) not null, `open_after` decimal(8, 2) not null, `value_delta` decimal(15, 2) not null, `reverses_allocation_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

-- 30 BASE_INDEX c9ed65c0705ca8a04eb994d433de6fb73d0cb6a40a2fae2824989e947d67abbe
alter table `users` add unique `users_email_unique`(`email`);

-- 31 BASE_INDEX dd28d994f0d8cc8b969bed3a9fcc6769211b1d997005b95ec2a7fa9b433001e5
alter table `items` add unique `items_codigo_unique`(`codigo`);

-- 32 BASE_INDEX 925356ec754fe04f0aa56a618bfbcfdc65c668616d1a0b1966e6675abdc02959
alter table `monedas` add unique `monedas_codigo_unique`(`codigo`);

-- 33 BASE_INDEX acad44493fb54ee8bc428948e8c57c3a7aeb492e33f765118dbaf767ad9b2025
alter table `centros_costo` add unique `centros_costo_codigo_unique`(`codigo`);

-- 34 BASE_INDEX faa70830bf4cd93323b5ab9b2ead20a7ad9e5b2f2878ee3905d2187f18d1799a
alter table `cuentas_contables` add unique `cuentas_contables_codigo_unique`(`codigo`);

-- 35 BASE_INDEX 2fe00c861d5f41738f4bf30ff78df8ec90c72650018c2cacc532b76fd36c257f
alter table `asientos_contables` add unique `asientos_contables_numero_asiento_unique`(`numero_asiento`);

-- 36 BASE_INDEX 7e6e8176ac5a05af6852538f21e47d6b390a4c1fbc4f4706012c370f7de2bc54
alter table `lotes` add unique `lotes_one_open_item_unique`(`open_item_guard`);

-- 37 BASE_INDEX d15dc1b09e186aeba197e348c81be192bcbb38ccff0599fa83bc053a28c589a0
alter table `lotes` add unique `lotes_id_item_allocation_unique`(`id`, `item_id`);

-- 38 BASE_INDEX 8a632a52fb698fb32ca072213870893b7d6ee77f37f53b2de21f6448c1a8ffa5
alter table `customer_groups` add unique `customer_groups_name_unique`(`name`);

-- 39 BASE_INDEX e03f8bed7ddb317106f1ca281d196c0db07dfe2289eb553edc4fedf1363fe412
alter table `service_categories` add unique `service_categories_name_unique`(`name`);

-- 40 BASE_INDEX 3d3f0ebb4e0a62918192bbfa97f4b16ab9f37d3f657951ec2052c915f84acbf4
alter table `tax_templates` add unique `tax_templates_name_unique`(`name`);

-- 41 BASE_INDEX 2cc43d7d382461041f74abdffce6e74e8f8fe83fb5d3284afa6e07ed0d33e2f3
alter table `service_variants` add index `service_variants_service_id_sort_order_index`(`service_id`, `sort_order`);

-- 42 BASE_INDEX d393cecfbf921157feb05dbf0a7f9676619fb6790861c4d96aabcf734d55e928
alter table `purchase_invoices` add index `purchase_invoices_provider_id_fecha_factura_index`(`provider_id`, `fecha_factura`);

-- 43 BASE_INDEX 58720f4e3192c43c14805d609994d7f6aaca180b151739dd636b2510c6845ef1
alter table `purchase_invoices` add index `purchase_invoices_cuenta_por_pagar_id_index`(`cuenta_por_pagar_id`);

-- 44 BASE_INDEX 8afa64518613cc79d6b8483e6e79cba49887a60b8ad5c6f728b865336f73325e
alter table `stock_ledger_entries` add index `stock_ledger_entries_item_id_fecha_index`(`item_id`, `fecha`);

-- 45 BASE_INDEX f62ee71bece93695d2f9d9b1b6554695ae3d4d578cefdb53b992ba76dcc4f875
alter table `stock_ledger_entries` add index `stock_ledger_entries_item_id_id_index`(`item_id`, `id`);

-- 46 BASE_INDEX d4dbccac18c983f369caaa00b9e85306d07ae094019f21ed9e898f57ba1583c5
alter table `stock_ledger_entries` add index `stock_ledger_entries_referencia_tipo_referencia_id_index`(`referencia_tipo`, `referencia_id`);

-- 47 BASE_INDEX c617c5892c96a2bf6aef31e237d452324bb3c83624a4ea401bcc2a2026fd0397
alter table `stock_ledger_entries` add unique `ledger_id_item_allocation_unique`(`id`, `item_id`);

-- 48 BASE_INDEX a25a93d0c0187c8b9d9ae3d8052b2fd9b601c20850ffad3e9c332f403474447c
alter table `stock_ledger_lot_allocations` add unique `allocations_original_lot_unique`(`id`, `item_id`, `lote_id`);

-- 49 BASE_INDEX 984391c03002f0595d1328cdae33738c5507c804750f76bb97679f349b304eda
alter table `stock_ledger_lot_allocations` add unique `stock_ledger_lot_allocations_reverses_allocation_id_unique`(`reverses_allocation_id`);

-- 50 BASE_FK 2819bb04f1884fc763fc01b4f48a5f0c54d01001d14b00b211bac08cf28ad65f
alter table `users` add constraint `users_role_id_foreign` foreign key (`role_id`) references `roles` (`id`);

-- 51 BASE_FK de6df79434d97c968f84cc702670e8f68ad81ac57edc6767df302afe91c80c43
alter table `items` add constraint `items_provider_id_foreign` foreign key (`provider_id`) references `providers` (`id`) on delete set null;

-- 52 BASE_FK 43ed24d0477da9366fb135ca2ad5c41755a4a51d1eb14a8a5d5c76d8eaf5a9bf
alter table `clients` add constraint `clients_customer_group_id_foreign` foreign key (`customer_group_id`) references `customer_groups` (`id`) on delete set null;

-- 53 BASE_FK f86f71917e5a624672549777e05d9409465b6214fc3e916d8828e9b4343ec1d2
alter table `appointments` add constraint `appointments_client_id_foreign` foreign key (`client_id`) references `clients` (`id`);

-- 54 BASE_FK 432d2cfbeacd936bfe0dac7ae98b2267543bbe9867498e8a5070471d5510d662
alter table `appointments` add constraint `appointments_service_id_services_foreign` foreign key (`service_id`) references `services` (`id`) on delete NO ACTION on update NO ACTION;

-- 55 BASE_FK 1f2ffabb54854aa2065d9524123b0f602eb8294e5cc795c2c7cae3216a86821a
alter table `services` add constraint `services_service_category_id_foreign` foreign key (`service_category_id`) references `service_categories` (`id`) on delete set null;

-- 56 BASE_FK 255058bc7e60cdf359d3cb11e30d034f3ed1a4bf5cb60a6728b8dc11d4151753
alter table `services` add constraint `services_tax_template_id_foreign` foreign key (`tax_template_id`) references `tax_templates` (`id`) on delete set null;

-- 57 BASE_FK d1b2a7da33d4908af4132753a76ced80d3675ec97cd12c872d649fa71158f214
alter table `sales` add constraint `sales_cashier_id_foreign` foreign key (`cashier_id`) references `users` (`id`);

-- 58 BASE_FK 856b6044cda430f3ed6395e2f4b67fb5412e3e752dc79949e9f3e6f9ac463b16
alter table `sales` add constraint `sales_client_id_foreign` foreign key (`client_id`) references `clients` (`id`);

-- 59 BASE_FK bcb6d70dbd7e74cc09969e2c089119cc0c604601d2c87f879565a639ee4ea1f4
alter table `sales` add constraint `sales_appointment_id_foreign` foreign key (`appointment_id`) references `appointments` (`id`);

-- 60 BASE_FK baf12b3f27e61ceecac1db9c9c97d636b789fdfb484e253133b0f44781607df4
alter table `sales` add constraint `sales_anulada_por_foreign` foreign key (`anulada_por`) references `users` (`id`);

-- 61 BASE_FK 456ee63e608d730b17191f1a087999f8c80b15eab82488324684c003224da478
alter table `sales` add constraint `sales_aprobada_por_foreign` foreign key (`aprobada_por`) references `users` (`id`);

-- 62 BASE_FK b9f1c14bef036be56cdd0d5abd020e59724da7159c3e5e82d9689b526c0e87ec
alter table `sale_details` add constraint `sale_details_sale_id_foreign` foreign key (`sale_id`) references `sales` (`id`) on delete cascade;

-- 63 BASE_FK 3fde3b6591e3e4cdde180dd6cd3f43a3ab688ef97972b4bb44b087db77da3e3d
alter table `sale_details` add constraint `sale_details_item_id_foreign` foreign key (`item_id`) references `items` (`id`);

-- 64 BASE_FK 3b784f5471fc4e1c1fb67fafb3c81bcc32a84031bd408d4e1cd1282eb55daa8b
alter table `sale_details` add constraint `sale_details_service_id_foreign` foreign key (`service_id`) references `services` (`id`);

-- 65 BASE_FK 2976031f572bdd7d58793cc5fc26f8c12461738e4d7826a726d9a6df5b358e33
alter table `sale_details` add constraint `sale_details_stylist_id_foreign` foreign key (`stylist_id`) references `users` (`id`);

-- 66 BASE_FK 88659b46f1c3d7af06f353051cb2a90ebe75126bd136ef955e105062c23a7a5b
alter table `sale_details` add constraint `sale_details_service_variant_id_foreign` foreign key (`service_variant_id`) references `service_variants` (`id`) on delete set null;

-- 67 BASE_FK fa794961df4fd65b63abe0d861530cc451298d45978c7e9cedca310e9a4bec50
alter table `tipos_cambio` add constraint `tipos_cambio_moneda_origen_id_foreign` foreign key (`moneda_origen_id`) references `monedas` (`id`);

-- 68 BASE_FK a6e38cbc7583e2370bb1f197f97350bd13d384cbabd84e1fc9f2a6bcb0748a80
alter table `tipos_cambio` add constraint `tipos_cambio_moneda_destino_id_foreign` foreign key (`moneda_destino_id`) references `monedas` (`id`);

-- 69 BASE_FK 4d187e67ffbfff08fc82ff58d591f47e63af0531e8c4c687c36c6415cc760112
alter table `cuentas_contables` add constraint `cuentas_contables_cuenta_padre_id_foreign` foreign key (`cuenta_padre_id`) references `cuentas_contables` (`id`) on delete cascade;

-- 70 BASE_FK 912d7682e76802657ea36452ec632c3fa2177f3592d853bd54dc05d3ddac31a9
alter table `asientos_contables` add constraint `asientos_contables_periodo_id_foreign` foreign key (`periodo_id`) references `periodos_contables` (`id`);

-- 71 BASE_FK a469e1c128ab7e0df32ba072e0d0d4c964f710c7162a1dcde272aec587dd26c9
alter table `asientos_contables` add constraint `asientos_contables_usuario_id_foreign` foreign key (`usuario_id`) references `users` (`id`);

-- 72 BASE_FK 47a09ac670ea4587482cacb397dd8be5ee34f2e1e1330d3706c2696d23838eca
alter table `detalle_asientos` add constraint `detalle_asientos_asiento_id_foreign` foreign key (`asiento_id`) references `asientos_contables` (`id`) on delete cascade;

-- 73 BASE_FK 04fbe4a8f5d4f8babc90d70e0dd889d4a73b7b73630307e7c168358ce58a1c14
alter table `detalle_asientos` add constraint `detalle_asientos_cuenta_id_foreign` foreign key (`cuenta_id`) references `cuentas_contables` (`id`);

-- 74 BASE_FK fa61510d97b18f95d9dcc43d5742dab30d4e5e94a773c93abd05715d92395e21
alter table `detalle_asientos` add constraint `detalle_asientos_centro_costo_id_foreign` foreign key (`centro_costo_id`) references `centros_costo` (`id`);

-- 75 BASE_FK b43a744c95b28d0059ec152e4cb9b7393756d795719385c8c3df1046551fd0ff
alter table `detalle_asientos` add constraint `detalle_asientos_moneda_id_foreign` foreign key (`moneda_id`) references `monedas` (`id`);

-- 76 BASE_FK ced0a657c7c0e56e3e39c02c5bd1e3d5dff806b97e029560df6c640a2d57251d
alter table `detalle_asientos` add constraint `detalle_asientos_tasa_cambio_id_foreign` foreign key (`tasa_cambio_id`) references `tipos_cambio` (`id`);

-- 77 BASE_FK 3f04bb8184137775708f0d41dcc25e8fbd891bfedcf310aca3a751889cb3ef2e
alter table `cash_sessions` add constraint `cash_sessions_user_id_foreign` foreign key (`user_id`) references `users` (`id`);

-- 78 BASE_FK 7e4e72a58633e539ac47a5daf25009e0370fe86962afed8d16702856507f1ab0
alter table `cuentas_por_pagar` add constraint `cuentas_por_pagar_provider_id_foreign` foreign key (`provider_id`) references `providers` (`id`) on delete cascade;

-- 79 BASE_FK bc1d0a675554bd003840945de89e991d33883394a538558578c705531fbfea0d
alter table `cuentas_por_pagar` add constraint `cuentas_por_pagar_purchase_invoice_id_foreign` foreign key (`purchase_invoice_id`) references `purchase_invoices` (`id`) on delete set null;

-- 80 BASE_FK 7ad27fa536f2409785c96735d6a01f4b724b5256bfa8324c0197c108cbba06b3
alter table `comisiones_generadas` add constraint `comisiones_generadas_empleado_id_foreign` foreign key (`empleado_id`) references `users` (`id`) on delete cascade;

-- 81 BASE_FK 25abcd9be3053ac1511e0f5f49bacf64f78db3a732e32b5ccaeaec514d567bb5
alter table `comisiones_generadas` add constraint `comisiones_generadas_venta_id_foreign` foreign key (`venta_id`) references `sales` (`id`) on delete cascade;

-- 82 BASE_FK 998e8e59b1eafe7840041e05e305f753faacf65c635bb29e11a30a833bcbea3b
alter table `pagos` add constraint `pagos_venta_id_foreign` foreign key (`venta_id`) references `sales` (`id`);

-- 83 BASE_FK d78d52c20bbcba3139d5f0c11af1e943b3db5151a97cd69f651b8f7a17be1b4c
alter table `lotes` add constraint `lotes_item_id_foreign` foreign key (`item_id`) references `items` (`id`);

-- 84 BASE_FK ae228ff48dc970a6aa14453f08f88a918a4f4da6292c1bc102ec786944967d23
alter table `lotes` add constraint `lotes_purchase_invoice_line_id_foreign` foreign key (`purchase_invoice_line_id`) references `purchase_invoice_lines` (`id`) on delete set null;

-- 85 BASE_FK 5b9606193ef518883361253e29ba239946a355f2474674c9dffd41dfe7ea2171
alter table `service_variants` add constraint `service_variants_service_id_foreign` foreign key (`service_id`) references `services` (`id`) on delete cascade;

-- 86 BASE_FK 50e0fffccbc2e1edc983287b3ca0708326f0199a485b61fd54c242b5866b05bc
alter table `purchase_invoices` add constraint `purchase_invoices_provider_id_foreign` foreign key (`provider_id`) references `providers` (`id`) on delete restrict;

-- 87 BASE_FK 9a27e6d6780058421c86ff34d75f7bf81a485255f739f875e99c40747cf58f50
alter table `purchase_invoices` add constraint `purchase_invoices_usuario_id_foreign` foreign key (`usuario_id`) references `users` (`id`) on delete set null;

-- 88 BASE_FK 61ddba47f779f0f7d42977df0cc6ab8c0fa8dbb26f7f306aaad305fca5d70e2a
alter table `purchase_invoices` add constraint `purchase_invoices_aprobada_por_foreign` foreign key (`aprobada_por`) references `users` (`id`);

-- 89 BASE_FK d2bf7e5e9ae2ba8b686ad9e29eb8e2dd7309006ff3d8c2fbbf95ce8e4408ecd8
alter table `purchase_invoice_lines` add constraint `purchase_invoice_lines_purchase_invoice_id_foreign` foreign key (`purchase_invoice_id`) references `purchase_invoices` (`id`) on delete cascade;

-- 90 BASE_FK 5806da27e0dae91102ebfcd7e0b315aa2782c5f175d150f037443ec470e5d21b
alter table `purchase_invoice_lines` add constraint `purchase_invoice_lines_item_id_foreign` foreign key (`item_id`) references `items` (`id`) on delete set null;

-- 91 BASE_FK fae681cb214e57b3fac5c4ebb58c34d686169c47dde5ef24214e79e165629ba8
alter table `stock_ledger_entries` add constraint `stock_ledger_entries_item_id_foreign` foreign key (`item_id`) references `items` (`id`) on delete set null;

-- 92 BASE_FK 27424be849c90d1b98d9c7a7a1f061acfec44e8fbcb0fb355ce0c7d403a621ca
alter table `stock_ledger_entries` add constraint `stock_ledger_entries_usuario_id_foreign` foreign key (`usuario_id`) references `users` (`id`) on delete set null;

-- 93 BASE_FK 714628695b91e52ecd0fd5f693763072d8000ce41ae8ed3b8ecb831f345545c1
alter table `stock_ledger_entries` add constraint `stock_ledger_entries_sale_detail_id_foreign` foreign key (`sale_detail_id`) references `sale_details` (`id`) on delete restrict on update restrict;

-- 94 BASE_FK 050596adea088e425ea43deb2591a0c94e9238a3a855f707a1251a9186100884
alter table `stock_ledger_lot_allocations` add constraint `stock_ledger_lot_allocations_sale_detail_id_foreign` foreign key (`sale_detail_id`) references `sale_details` (`id`) on delete restrict on update restrict;

-- 95 BASE_FK 27c1dcc636a9e5e27dda5095afbeff4109bda78f672cd88e252aac5b8f4bd9e5
alter table `stock_ledger_lot_allocations` add constraint `allocation_ledger_item_fk` foreign key (`stock_ledger_entry_id`, `item_id`) references `stock_ledger_entries` (`id`, `item_id`) on delete restrict on update restrict;

-- 96 BASE_FK e0c8df79889de927e5cf2902ff0e43086a8c9d1f868433128bf6f96d3af9ab9f
alter table `stock_ledger_lot_allocations` add constraint `allocation_lot_item_fk` foreign key (`lote_id`, `item_id`) references `lotes` (`id`, `item_id`) on delete restrict on update restrict;

-- 97 BASE_FK 464770a4b712e4aa7ae4f4d1b5e3fd34d68484f2abda2a2e7ae7fb8325f8b4a8
alter table `stock_ledger_lot_allocations` add constraint `allocation_original_lot_fk` foreign key (`reverses_allocation_id`, `item_id`, `lote_id`) references `stock_ledger_lot_allocations` (`id`, `item_id`, `lote_id`) on delete restrict on update restrict;

-- 98 BASE_CHECK 57f9b781890386749b4d06706e10d5e2304610fea98c4fe47f2e73aef38b2bd2
alter table `items` add CONSTRAINT items_representation_check CHECK (inventory_representation_version IS NULL OR (inventory_representation_version = 2 AND is_fractionable = 1 AND existencia_actual >= 0 AND total_volume > 0 AND current_volume BETWEEN 0 AND total_volume AND existencia_actual * total_volume + current_volume <= 99999999999.99));

-- 99 BASE_CHECK 9876cedbf793d31b35fbbf380fc730d16c2248a36b445e3fcca05c5fa47a2887
alter table `lotes` add CONSTRAINT lotes_representation_check CHECK (
            (inventory_representation_version IS NULL AND volumen_abierto IS NULL AND volumen_entrada IS NULL AND capacidad_envase IS NULL AND unidad_nativa IS NULL)
            OR (inventory_representation_version IS NOT NULL AND inventory_representation_version = 2
                AND volumen_abierto IS NOT NULL AND volumen_entrada IS NOT NULL AND capacidad_envase IS NOT NULL AND unidad_nativa IS NOT NULL
                AND capacidad_envase > 0 AND unidad_nativa IN ('ml','gr','oz')
                AND cantidad_entrada >= 0 AND cantidad_entrada = FLOOR(cantidad_entrada)
                AND cantidad_disponible >= 0 AND cantidad_disponible = FLOOR(cantidad_disponible)
                AND volumen_abierto BETWEEN 0 AND capacidad_envase
                AND volumen_entrada BETWEEN 0 AND 99999999999.99
                AND cantidad_entrada * capacidad_envase <= volumen_entrada
                AND cantidad_disponible * capacidad_envase + volumen_abierto <= volumen_entrada));

-- 100 BASE_CHECK 2bb7fa8b65f6e9586f5fa3624cd83b81aac44f40fade5af95bc23cd3037c282a
alter table `stock_ledger_entries` add CONSTRAINT ledger_representation_check CHECK (inventory_representation_version IS NULL OR (inventory_representation_version = 2 AND volumen IS NOT NULL AND saldo_volumen IS NOT NULL AND saldo_volumen >= 0 AND saldo_cantidad >= 0));

-- 101 BASE_CHECK aea9911d0cdbc0829e6acc1f3577b72198d0b950071fcfa0fa15fd28ae700003
alter table `stock_ledger_lot_allocations` add CONSTRAINT allocation_physical_check CHECK (
            container_capacity > 0 AND native_unit IN ('ml','gr','oz')
            AND open_before BETWEEN 0 AND container_capacity AND open_after BETWEEN 0 AND container_capacity
            AND closed_before * container_capacity + open_before <= 99999999999.99
            AND closed_after * container_capacity + open_after <= 99999999999.99
            AND physical_delta <> 0 AND ABS(physical_delta) <= 99999999999.99
            AND physical_delta = (CAST(closed_after AS DECIMAL(15,0))-CAST(closed_before AS DECIMAL(15,0))) * container_capacity + open_after - open_before);

-- 102 F1B 04f657497520bbc228290919d27eaf1bc287e869d3c55ba851c0c952f1ebf729
alter table `sales` add `unit_inventory_version` tinyint unsigned null;

-- 103 F1B 6ce80257dd02538c8486dca3d3647e72fccd4f00442be597293520a59a521e74
alter table `sales` add `unit_return_evidence` json null;

-- 104 F1B 5164dc7bf8d53906e264962e61483fd97a465114e25458255ce7bd38451e95a3
alter table `sale_details` add unique `f1b_detail_identity`(`id`, `sale_id`, `item_id`);

-- 105 F1B 451722ebd74afb47c35a1d89f236cae34b9b532ac842717caf779df349bd7227
alter table `lotes` add unique `f1b_lot_identity`(`id`, `item_id`);

-- 106 F1B 9feb7611498df860a11f6678325b232b320d11c6cab6c8e07147396d39cd4da2
alter table `stock_ledger_entries` add unique `f1b_ledger_identity`(`id`, `item_id`, `referencia_id`);

-- 107 F1B 4a620fc4fb31e805b278951d7bf6624e586b0e34dae5f4545360075dff869397
ALTER TABLE sales ADD CONSTRAINT f1b_sale_version CHECK ((unit_inventory_version IS NULL AND unit_return_evidence IS NULL) OR (unit_inventory_version IS NOT NULL AND unit_inventory_version = 1));

-- 108 F1B c1e4b53a3720215a8d1897702842f5afc0cfcf45674a358fa5a68a6abaf64ce7
create table `stock_unit_movements` (`id` bigint unsigned not null auto_increment primary key, `stock_ledger_entry_id` bigint unsigned not null, `sale_id` bigint unsigned not null, `sale_detail_id` bigint unsigned not null, `item_id` bigint unsigned not null, `quantity_delta` bigint not null, `value_delta` decimal(15, 2) not null, `inventory_account_id` bigint unsigned not null, `reverses_movement_id` bigint unsigned null, `source_detail_guard` bigint unsigned as (CASE WHEN reverses_movement_id IS NULL THEN sale_detail_id ELSE NULL END) stored, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 109 F1B 3b3648a7e8b400d7d9446c95e7f6753805e6ca72e3314d805e4783fcbdbd6b50
alter table `stock_unit_movements` add constraint `stock_unit_movements_sale_id_foreign` foreign key (`sale_id`) references `sales` (`id`) on delete restrict on update restrict;

-- 110 F1B da7488464c44e733d25fdcb15960c635a819ddafd094dc76c333efa658f9fadd
alter table `stock_unit_movements` add constraint `stock_unit_movements_inventory_account_id_foreign` foreign key (`inventory_account_id`) references `cuentas_contables` (`id`) on delete restrict on update restrict;

-- 111 F1B 73f7de064b1bbe89301d8b6f0467a947b8680e4ea910e5cc7766e11b85bb5983
alter table `stock_unit_movements` add unique `f1b_one_source_per_detail`(`source_detail_guard`);

-- 112 F1B 5fb203146c11b87e0fdfdd806b0be6cc8eb6a47b0d3a50aad3eff014fb4ef34a
alter table `stock_unit_movements` add unique `f1b_movement_identity`(`id`, `item_id`, `sale_id`, `sale_detail_id`);

-- 113 F1B 9ef79ec9d9bafef135959e1a2dad005595136007fff75ae90b5e763e1e17cd80
alter table `stock_unit_movements` add constraint `f1b_movement_ledger_fk` foreign key (`stock_ledger_entry_id`, `item_id`, `sale_id`) references `stock_ledger_entries` (`id`, `item_id`, `referencia_id`) on delete restrict on update restrict;

-- 114 F1B 96890985c9672fd6bd5b51e110804d92d0056cc916c3857f38d6a2ae29e4fd8c
alter table `stock_unit_movements` add constraint `f1b_movement_detail_fk` foreign key (`sale_detail_id`, `sale_id`, `item_id`) references `sale_details` (`id`, `sale_id`, `item_id`) on delete restrict on update restrict;

-- 115 F1B eb56d94735db4515b6cd9af6bef9ed3e063c223de6fabd346f424a0481474ffc
alter table `stock_unit_movements` add constraint `f1b_movement_source_fk` foreign key (`reverses_movement_id`, `item_id`, `sale_id`, `sale_detail_id`) references `stock_unit_movements` (`id`, `item_id`, `sale_id`, `sale_detail_id`) on delete restrict on update restrict;

-- 116 F1B f869bc7139687d0e012b83bf7de048b8bd1f891a23c519af143245a955331ebb
alter table `stock_unit_movements` add unique `stock_unit_movements_stock_ledger_entry_id_unique`(`stock_ledger_entry_id`);

-- 117 F1B 83a69ac6d24ed4b97f5c3c7b0ed98a0dee4cac9a7eb2f48b9acefec3ee428ec9
alter table `stock_unit_movements` add unique `stock_unit_movements_reverses_movement_id_unique`(`reverses_movement_id`);

-- 118 F1B 100309e7bf113c2597d26445c42063310f8e0b80f8b7c264bbde244ab73c8e52
ALTER TABLE stock_unit_movements ADD CONSTRAINT f1b_movement_sign CHECK (ABS(quantity_delta) BETWEEN 1 AND 2147483647 AND ((reverses_movement_id IS NULL AND quantity_delta < 0 AND value_delta <= 0) OR (reverses_movement_id IS NOT NULL AND quantity_delta > 0 AND value_delta >= 0)));

-- 119 F1B 4cea0c144ad5109abcef1b8047f69e5513aaed641c04328d6327057f33c81ce7
create table `stock_unit_lot_allocations` (`id` bigint unsigned not null auto_increment primary key, `unit_movement_id` bigint unsigned not null, `sale_id` bigint unsigned not null, `sale_detail_id` bigint unsigned not null, `item_id` bigint unsigned not null, `lote_id` bigint unsigned not null, `units_delta` bigint not null, `units_before` int unsigned not null, `units_after` int unsigned not null, `value_delta` decimal(15, 2) not null, `reverses_allocation_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 120 F1B 25790c4338e6d0ecf181fc61537ba5e4473b25d07f6b8fff11161fa3d9cbe36d
alter table `stock_unit_lot_allocations` add unique `f1b_one_allocation_per_lot`(`unit_movement_id`, `lote_id`);

-- 121 F1B 1404ededb428facf807767d690d92326ca5feb3223b3817ac491d63cf72adb9b
alter table `stock_unit_lot_allocations` add unique `f1b_allocation_identity`(`id`, `item_id`, `lote_id`, `sale_id`, `sale_detail_id`);

-- 122 F1B ed6e3208b0f1a87d86a514ffa9bddfb999d1a54b8d94c3f2191fc7b190e7bcf4
alter table `stock_unit_lot_allocations` add constraint `f1b_allocation_movement_fk` foreign key (`unit_movement_id`, `item_id`, `sale_id`, `sale_detail_id`) references `stock_unit_movements` (`id`, `item_id`, `sale_id`, `sale_detail_id`) on delete restrict on update restrict;

-- 123 F1B 92e524560bcd6594b6651f79b61407be817d4946d06d90ef58caf4f26a9ee6af
alter table `stock_unit_lot_allocations` add constraint `f1b_allocation_lot_fk` foreign key (`lote_id`, `item_id`) references `lotes` (`id`, `item_id`) on delete restrict on update restrict;

-- 124 F1B 0aa1daa0b93b478f1595610bdfc24342e42bb73cd3fcf596a2b9c49f00462c75
alter table `stock_unit_lot_allocations` add constraint `f1b_allocation_source_fk` foreign key (`reverses_allocation_id`, `item_id`, `lote_id`, `sale_id`, `sale_detail_id`) references `stock_unit_lot_allocations` (`id`, `item_id`, `lote_id`, `sale_id`, `sale_detail_id`) on delete restrict on update restrict;

-- 125 F1B 646f22e2ee4943d40e9615ad0ef777f35d63358549350d2f8bf3bc698419561b
alter table `stock_unit_lot_allocations` add unique `stock_unit_lot_allocations_reverses_allocation_id_unique`(`reverses_allocation_id`);

-- 126 F1B ea34b89351589f1d821894866a418650b173f7aa0f3475c49c953625bbe32ec8
ALTER TABLE stock_unit_lot_allocations ADD CONSTRAINT f1b_allocation_sign CHECK (ABS(units_delta) BETWEEN 1 AND 2147483647 AND units_before <= 2147483647 AND units_after <= 2147483647 AND units_delta = CAST(units_after AS SIGNED) - CAST(units_before AS SIGNED) AND ((reverses_allocation_id IS NULL AND units_delta < 0 AND value_delta <= 0) OR (reverses_allocation_id IS NOT NULL AND units_delta > 0 AND value_delta >= 0)));

-- 127 F1C 08efb369c803f966aa9c41a7fd341c30061c175bf57ff520f08927997f93aa01
alter table `cash_sessions` add `cash_refund_version` tinyint unsigned null;

-- 128 F1C 138e3978fe918fc64a91c69221c22cf61a8c0cb82b23f87a9c0c98cbfbc0b233
alter table `cash_sessions` add `fund_evidence` json null;

-- 129 F1C b6881178f6e07f03be09aa7f46dd3a95c7f1aacdc97b93ea582f8ae7756ab946
alter table `cash_sessions` add `f1c_open_owner` bigint unsigned as (CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END) stored;

-- 130 F1C a683accef31719762594cdd56b766a5f2c0afef9deac7e740db0a4ea10bd9000
alter table `cash_sessions` add unique `cash_sessions_f1c_open_owner_unique`(`f1c_open_owner`);

-- 131 F1C e018c483a998a26daf7fe4c73383bc03a51e8e3755647e9b0c0d87637e9bdb88
alter table `sales` add `cash_refund_version` tinyint unsigned null;

-- 132 F1C 7b6085db732ee64321753138d4523e5356f34537e100ba5ecff134660455591d
alter table `sales` add `refund_cash_session_id` bigint unsigned null;

-- 133 F1C 5e334eb9f2be907a3d575dbaf64da87b5c6269654b1a85a349cf7ffa7376019a
alter table `sales` add constraint `sales_refund_cash_session_id_foreign` foreign key (`refund_cash_session_id`) references `cash_sessions` (`id`) on delete restrict on update restrict;

-- 134 F1C 13c0bee89f6083c5fbc58c412a325c5ba0f1951983d63963e9e2417f1dfebb19
alter table `pagos` add `cash_session_id` bigint unsigned null;

-- 135 F1C 8f40f1a72363948f24dc8353528947a77cf646e762ac82976963782517905624
alter table `pagos` add constraint `pagos_cash_session_id_foreign` foreign key (`cash_session_id`) references `cash_sessions` (`id`) on delete restrict on update restrict;

-- 136 F1C a104b121a332cb0c056d9878351038e6f941c8772d62785ce1a5ad37f65e6ba7
alter table `pagos` add unique `f1c_payment_identity`(`id`, `venta_id`, `cash_session_id`);

-- 137 F1C fa13e69b3a3a354083447d7ee5917ff45ff0460b93861b73c38fa32baa96214f
alter table `sales` add unique `f1c_sale_fund_identity`(`id`, `refund_cash_session_id`);

-- 138 F1C 21edb241a946a4f268ec112adbda0caa4ce2928655851cd5077286cc324394ff
alter table `asientos_contables` add unique `f1c_income_identity`(`id`, `referencia_id`);

-- 139 F1C 4bdbe1bb344af74f521f86a3335116c0d1e5e54de5fe4251161722f139d25711
ALTER TABLE cash_sessions ADD CONSTRAINT f1c_session_contract CHECK ((cash_refund_version IS NULL AND fund_evidence IS NULL) OR (cash_refund_version = 1 AND cash_refund_version IS NOT NULL AND fund_evidence IS NOT NULL));

-- 140 F1C b74a9aca029ffcc1d295e90d1255e6b8f11ca73aa367d37314256a4d2b7da474
ALTER TABLE sales ADD CONSTRAINT f1c_sale_contract CHECK ((cash_refund_version IS NULL AND refund_cash_session_id IS NULL) OR (cash_refund_version IS NOT NULL AND cash_refund_version = 1 AND unit_inventory_version = 1 AND unit_inventory_version IS NOT NULL AND refund_cash_session_id IS NOT NULL));

-- 141 F1C f509f0b6f5ca53d66fb636b3d3f790f5f8cacd0421e39300932c5c4f161dabd7
create table `cash_refunds` (`id` bigint unsigned not null auto_increment primary key, `operation_id` char(36) not null, `fingerprint` char(64) not null, `sale_id` bigint unsigned not null, `cash_session_id` bigint unsigned not null, `amount` decimal(15, 2) not null, `currency` char(3) not null, `fund_delta` decimal(15, 2) null, `state` varchar(16) not null, `actor_id` bigint unsigned not null, `supervisor_id` bigint unsigned not null, `reference` varchar(160) not null, `reason` varchar(255) not null, `income_reversal_id` bigint unsigned not null, `disbursed_at` timestamp null, `delivery_evidence` json null, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 142 F1C e2cf4ce5fbb46d256b2e623a375db7971f134da43c4406acbb9c32ad72106edd
alter table `cash_refunds` add constraint `cash_refunds_cash_session_id_foreign` foreign key (`cash_session_id`) references `cash_sessions` (`id`) on delete restrict on update restrict;

-- 143 F1C 68dc98a508761a60ec07f68901a6e1e5d8c23abb6ede297ba2ed9c525aadc896
alter table `cash_refunds` add constraint `cash_refunds_actor_id_foreign` foreign key (`actor_id`) references `users` (`id`) on delete restrict on update restrict;

-- 144 F1C d4259c3b27f750d6e080b1941df602cdc1fa3dc16e47515a51f7a521e5c46a1a
alter table `cash_refunds` add constraint `cash_refunds_supervisor_id_foreign` foreign key (`supervisor_id`) references `users` (`id`) on delete restrict on update restrict;

-- 145 F1C 400c482020b97253955cb9ae45e3939026acf4f5ff470bd0ef9922c5adfe0eda
alter table `cash_refunds` add unique `f1c_refund_identity`(`id`, `sale_id`, `cash_session_id`);

-- 146 F1C 1da0354a9ce3ff73c4252c92837514b696b17a5b3221507f040339f14683ca55
alter table `cash_refunds` add constraint `f1c_sale_fund_fk` foreign key (`sale_id`, `cash_session_id`) references `sales` (`id`, `refund_cash_session_id`) on delete restrict on update restrict;

-- 147 F1C b4ea2010eea3bebf244f097ba6fe545e50b64100fdd6c8e37dfb8308dc5bbe4b
alter table `cash_refunds` add constraint `f1c_income_reversal_fk` foreign key (`income_reversal_id`, `sale_id`) references `asientos_contables` (`id`, `referencia_id`) on delete restrict on update restrict;

-- 148 F1C 9d3abb9198f599de8e5f831303f0f53d0a72e4dd921a261e61769a592b69a5a8
alter table `cash_refunds` add unique `cash_refunds_operation_id_unique`(`operation_id`);

-- 149 F1C b494189467295de4e3eebea2470e827e8602ecdeb5c9b2401904d16e4af74ef9
alter table `cash_refunds` add unique `cash_refunds_sale_id_unique`(`sale_id`);

-- 150 F1C 76170b49eb66399ac8790b195de2b0179183dbb692bdd6b9afa6b26a92f56c10
alter table `cash_refunds` add unique `cash_refunds_income_reversal_id_unique`(`income_reversal_id`);

-- 151 F1C c92cc47b9769bce7c4b0a964f6585117c64f681274bcd2e9ff124c8a90a71d64
ALTER TABLE cash_refunds ADD CONSTRAINT f1c_refund_contract CHECK (amount > 0 AND currency = 'nio' AND ((state = 'prepared' AND fund_delta IS NULL AND disbursed_at IS NULL AND delivery_evidence IS NULL) OR (state = 'recorded' AND fund_delta IS NOT NULL AND fund_delta = -amount AND disbursed_at IS NOT NULL AND delivery_evidence IS NOT NULL)));

-- 152 F1C 10d3c8a7b13e39ffc6bbea8e0959044bea641921330e474d2e253405f463f702
create table `cash_refund_payments` (`id` bigint unsigned not null auto_increment primary key, `refund_id` bigint unsigned not null, `sale_id` bigint unsigned not null, `cash_session_id` bigint unsigned not null, `payment_id` bigint unsigned not null, `original_delta` decimal(15, 2) not null, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 153 F1C 660824c1808c1b2135fe1d71b7f87b3034196cd18f92810559b25f735e1d3e82
alter table `cash_refund_payments` add constraint `f1c_refund_payment_fk` foreign key (`refund_id`, `sale_id`, `cash_session_id`) references `cash_refunds` (`id`, `sale_id`, `cash_session_id`) on delete restrict on update restrict;

-- 154 F1C 53238e4672564539ccb1a60dc65c6a6d68fa67796609627c2c96e7c9a2fd2f03
alter table `cash_refund_payments` add constraint `f1c_original_payment_fk` foreign key (`payment_id`, `sale_id`, `cash_session_id`) references `pagos` (`id`, `venta_id`, `cash_session_id`) on delete restrict on update restrict;

-- 155 F1C 2ea6dbc5dc011761a95fdc584e42c74cf48fee863f5d849ad3b1f956a3dd11dd
alter table `cash_refund_payments` add unique `cash_refund_payments_payment_id_unique`(`payment_id`);

-- 156 F1C d005ed08c108d4b67cfc8203b98a3c1ab05b255c50cb5d8c4bbeead480256d13
ALTER TABLE cash_refund_payments ADD CONSTRAINT f1c_payment_delta CHECK (original_delta <> 0);

-- 157 DURABLE_V2 872c08b958cff2f4b5869577a46a501f4d5718982cb53adf77450ed55480b41b
alter table `cash_sessions` add unique `demo_session_owner_identity`(`id`, `user_id`);

-- 158 DURABLE_V2 fb952ab4b7cf97058ddc276ede063418a62c4e6c70d85940beaf7adb8c645fb1
create table `cash_demo_runs` (`id` bigint unsigned not null auto_increment primary key, `run_uuid` char(36) not null, `instance_uuid` char(36) not null, `target_hash` char(64) not null, `contract_hash` char(64) not null, `protocol_version` tinyint unsigned not null, `owner_id` bigint unsigned not null, `state` varchar(24) not null, `generation` bigint unsigned not null, `cash_session_id` bigint unsigned null, `pending_operation_id` bigint unsigned null, `close_result` json null, `active_slot` tinyint unsigned as (CASE WHEN state IN ('PREPARED','ARMED','DRAINING','RECOVERY_REQUIRED') THEN 1 ELSE NULL END) stored, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 159 DURABLE_V2 b7d73e5f4b46dac2d980cf2df0f67861472df21bfa223d063bb813999fe8cd20
alter table `cash_demo_runs` add unique `demo_one_active_target`(`active_slot`);

-- 160 DURABLE_V2 ff1f9af22e320e04710f8f8438ed5936702669e1e183906c4d6090098ceebead
alter table `cash_demo_runs` add unique `demo_run_owner_identity`(`id`, `owner_id`);

-- 161 DURABLE_V2 dd04dfae49686610ceffdb9885188b6e13caaece5825ac461e2a56cbd165cb62
alter table `cash_demo_runs` add unique `demo_run_fund_identity`(`id`, `cash_session_id`, `owner_id`);

-- 162 DURABLE_V2 344255d717e4e9fe8421f597b4da168f71496021d9512099bac314da061444ac
alter table `cash_demo_runs` add constraint `demo_run_owner_fk` foreign key (`owner_id`) references `users` (`id`) on delete restrict on update restrict;

-- 163 DURABLE_V2 f54bf0d7d3c738e866c1f38e2a306d441d3f4f54d7f19a712708985f67e94c5e
alter table `cash_demo_runs` add constraint `demo_run_session_fk` foreign key (`cash_session_id`, `owner_id`) references `cash_sessions` (`id`, `user_id`) on delete restrict on update restrict;

-- 164 DURABLE_V2 0ece399df45fa4d49561bafcb81bad57232053e8d02c67f705a9033bf1482b1f
alter table `cash_demo_runs` add unique `cash_demo_runs_run_uuid_unique`(`run_uuid`);

-- 165 DURABLE_V2 9e427b9a2bed28410324d29521aeb3c3d6dbeac40931099f9fb28b57ca3476ef
alter table `cash_demo_runs` add unique `cash_demo_runs_cash_session_id_unique`(`cash_session_id`);

-- 166 DURABLE_V2 0f2002e43cebd588827dbe8b2cb967fbc19c193803b7f7b32013407c7ecbca46
alter table `cash_demo_runs` add unique `cash_demo_runs_pending_operation_id_unique`(`pending_operation_id`);

-- 167 DURABLE_V2 3783d530e1e14c2ab44e2cb1bf24ca63b4a5eff75e0ffc9f5e0e5a66df6e2e61
create table `cash_demo_operations` (`id` bigint unsigned not null auto_increment primary key, `operation_uuid` char(36) not null, `run_id` bigint unsigned not null, `owner_id` bigint unsigned not null, `cash_session_id` bigint unsigned null, `kind` varchar(16) not null, `claim_generation` bigint unsigned not null, `intent_hash` char(64) not null, `target_hash` char(64) not null, `contract_hash` char(64) not null, `state` varchar(16) not null, `sale_id` bigint unsigned null, `refund_id` bigint unsigned null, `result` json null, `postconditions` json null, `active_claim_run` bigint unsigned as (CASE WHEN state IN ('CLAIMED','UNCERTAIN') THEN run_id ELSE NULL END) stored, `created_at` timestamp null, `updated_at` timestamp null) engine = InnoDB;

-- 168 DURABLE_V2 4c00e0a938eb70b366fc2a4b57f6c243efff0000f38ed472ebbed3e90f5201d5
alter table `cash_demo_operations` add unique `demo_one_pending_claim`(`active_claim_run`);

-- 169 DURABLE_V2 817f12e4ac060aa628830abf81a72243c630d656dba7f960349e8698e9a75588
alter table `cash_demo_operations` add unique `demo_operation_generation`(`run_id`, `claim_generation`);

-- 170 DURABLE_V2 81d405fa929da9961ba32f2de6b0302e73c0a8a555d4c6a3f4762f0ff647a177
alter table `cash_demo_operations` add unique `demo_operation_run_identity`(`id`, `run_id`, `owner_id`);

-- 171 DURABLE_V2 11fd2d95e373417c93de5e1fcca6235cd26529f19c24312517a1d7abd6ef11b0
alter table `cash_demo_operations` add constraint `demo_operation_run_fk` foreign key (`run_id`, `owner_id`) references `cash_demo_runs` (`id`, `owner_id`) on delete restrict on update restrict;

-- 172 DURABLE_V2 6a150ed2279d4d80da996884da6b0e258bb8f95fafc5f0c6b0599ba0c13c822d
alter table `cash_demo_operations` add constraint `demo_operation_fund_fk` foreign key (`run_id`, `cash_session_id`, `owner_id`) references `cash_demo_runs` (`id`, `cash_session_id`, `owner_id`) on delete restrict on update restrict;

-- 173 DURABLE_V2 35e6a1209d9b4f7da35ec7334a8431c3a4f9609424c1f6b1d038fbe63e75f857
alter table `cash_demo_operations` add constraint `demo_operation_sale_fk` foreign key (`sale_id`) references `sales` (`id`) on delete restrict on update restrict;

-- 174 DURABLE_V2 18fb54a7444a4113a3393255f4314e7818851e73ea9efc11950690e5796a8b24
alter table `cash_demo_operations` add constraint `demo_operation_refund_fk` foreign key (`refund_id`) references `cash_refunds` (`id`) on delete restrict on update restrict;

-- 175 DURABLE_V2 2010d94702178e0eb31d5be01b75f84689b75e459a39f3c9d9becdf7d0182c30
alter table `cash_demo_operations` add unique `cash_demo_operations_operation_uuid_unique`(`operation_uuid`);

-- 176 DURABLE_V2 658c49410312c8e2c540fea5a6dc1f8f611ea569080af358b68c1cf2f498ab75
alter table `cash_demo_runs` add constraint `demo_run_pending_fk` foreign key (`pending_operation_id`, `id`, `owner_id`) references `cash_demo_operations` (`id`, `run_id`, `owner_id`) on delete restrict on update restrict;

-- 177 DURABLE_V2 bb5e3845af04070d19d6e58ffa6cc0ffdb232efccc38c831a4d828e5b285498b
ALTER TABLE cash_demo_runs ADD CONSTRAINT demo_run_state CHECK (protocol_version=2 AND generation<=9223372036854775807 AND state IN ('PREPARED','ARMED','DRAINING','CLOSED','FAILED','RECOVERY_REQUIRED') AND ((state IN ('PREPARED','FAILED') AND cash_session_id IS NULL) OR (state IN ('ARMED','DRAINING','CLOSED') AND cash_session_id IS NOT NULL) OR state='RECOVERY_REQUIRED') AND (state<>'CLOSED' OR (close_result IS NOT NULL AND pending_operation_id IS NULL)) AND (state<>'FAILED' OR pending_operation_id IS NULL));

-- 178 DURABLE_V2 3f97d6c3f77607986164b213abff73e5b8949eba022cc6448c8528f98c64d9fd
ALTER TABLE cash_demo_operations ADD CONSTRAINT demo_operation_state CHECK (claim_generation<=9223372036854775807 AND kind IN ('PREPARE','OPEN','SALE','REFUND','POSITION','DRAIN','CLOSE','RECOVERY') AND state IN ('CLAIMED','COMMITTED','ROLLED_BACK','UNCERTAIN') AND ((state='COMMITTED' AND result IS NOT NULL AND postconditions IS NOT NULL) OR (state<>'COMMITTED' AND result IS NULL AND postconditions IS NULL)) AND (state<>'COMMITTED' OR kind<>'OPEN' OR cash_session_id IS NOT NULL) AND (state<>'COMMITTED' OR kind<>'SALE' OR sale_id IS NOT NULL) AND (state<>'COMMITTED' OR kind<>'REFUND' OR (sale_id IS NOT NULL AND refund_id IS NOT NULL)));
