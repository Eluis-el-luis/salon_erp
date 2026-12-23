<?php

/*
 * Mapa clave lógica -> código de cuenta del catálogo.
 *
 * Los servicios resuelven cuentas con Cuentas::id('clave'), nunca con literales.
 * Hoy los códigos son los del catálogo ACTUAL; el despliegue 5+8 del plan
 * (docs/PLAN-ACTIVO.md) los cambiará a los oficiales editando solo este archivo.
 */
return [
    // Fondos
    'caja' => '1.1.1',
    'caja_usd' => '1.1.1.2',
    'bancos' => '1.1.2',
    'banco_lafise' => '1.1.2.1',
    'banco_bac' => '1.1.2.2',
    'banco_bac_usd' => '1.1.2.3',
    'banco_lafise_usd' => '1.1.2.4',
    'cxc_clientes' => '1.1.3',

    // Inventario
    'inventario_mercaderia' => '1.1.4',
    'inventario_insumos' => '1.1.5',
    'iva_credito' => '1.1.7',

    'caja_propinas_custodia' => '1.1.1.3',
    'anticipos_empleados' => '1.1.6',

    // Pasivos
    'proveedores' => '2.1.1',
    'retenciones_por_pagar' => '2.1.5',
    'propinas_por_pagar' => '2.1.6',

    // Ingresos y costos de venta
    'ingreso_servicios' => '4.1',
    'ingreso_productos' => '4.4',
    'descuentos_ventas' => '4.5',
    'costo_mercaderia' => '5.1',
    'costo_insumos' => '5.2',

    // Otros ingresos, gastos y patrimonio
    'ganancia_cambio' => '4.6',
    'intereses_ingreso' => '4.7',
    'sobrante_caja' => '7.3',
    'faltante_caja' => '7.4',
    'perdida_cambio' => '7.5',
    // Fase B: grupo (cuenta de nivel 1, sin movimiento) cuyas subcuentas de tipo gasto son «otros egresos», con total
    // propio en resultados y panel (App\Support\ClaseCuenta). No es una cuenta de asiento.
    'grupo_otros_egresos' => '7',
    'gasto_mermas' => '6.8',
    'gasto_bancario' => '6.9',
    'retiros_propietario' => '3.3',
    'utilidades_acumuladas' => '3.2',

    // Nómina
    'gasto_comisiones' => '5.3',
    'gasto_sueldos' => '6.7',
];
