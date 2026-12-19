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
    'cxc_clientes' => '1.1.3',

    // Inventario
    'inventario_mercaderia' => '1.1.4',
    'inventario_insumos' => '1.1.5',
    'iva_credito' => '1.1.7',

    // Pasivos
    'proveedores' => '2.1.1',

    // Ingresos y costos de venta
    'ingreso_servicios' => '4.1',
    'ingreso_productos' => '4.4',
    'descuentos_ventas' => '4.5',
    'costo_mercaderia' => '5.1',
    'costo_insumos' => '5.2',
];
