<?php

/*
|--------------------------------------------------------------------------
| BITÁCORA: catálogo de acciones sensibles (fase D)
|--------------------------------------------------------------------------
| clave => etiqueta legible, ámbito y política de motivo.
|
| ambito: 'contable' (lo ve el contador en el panel) u 'operativo' (solo Álvaro).
| motivo: 'si'          obligatorio (BitacoraService lo exige, mínimo 5 caracteres);
|         'condicional' lo exige el llamador según el caso (p. ej. cierre con diferencia);
|         'opcional'    se guarda si viene.
|
| El PIN y los autorizadores por acción (D2) se agregan sobre estas mismas claves.
*/
return [
    'motivo_minimo' => 5,

    'acciones' => [
        'venta.anular' => ['etiqueta' => 'Anulación de venta', 'ambito' => 'contable', 'motivo' => 'si'],
        'producto.eliminar' => ['etiqueta' => 'Eliminación de producto', 'ambito' => 'operativo', 'motivo' => 'si'],
        'descuento.manual' => ['etiqueta' => 'Descuento manual', 'ambito' => 'operativo', 'motivo' => 'si'],
        'caja.abrir' => ['etiqueta' => 'Apertura de caja', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        'caja.cerrar' => ['etiqueta' => 'Cierre de caja', 'ambito' => 'contable', 'motivo' => 'condicional'],
        'caja_chica.gasto' => ['etiqueta' => 'Gasto de caja chica', 'ambito' => 'contable', 'motivo' => 'opcional'],
        'aprobacion.venta' => ['etiqueta' => 'Aprobación o rechazo de venta', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'aprobacion.compra' => ['etiqueta' => 'Aprobación o rechazo de compra', 'ambito' => 'operativo', 'motivo' => 'condicional'],
        'asiento.manual' => ['etiqueta' => 'Asiento manual', 'ambito' => 'contable', 'motivo' => 'si'],
        'asiento.reversar' => ['etiqueta' => 'Reversión de asiento manual', 'ambito' => 'contable', 'motivo' => 'si'],
        'inventario.merma' => ['etiqueta' => 'Merma de inventario', 'ambito' => 'operativo', 'motivo' => 'si'],
        'inventario.apertura' => ['etiqueta' => 'Apertura de kárdex', 'ambito' => 'operativo', 'motivo' => 'si'],
        'periodo.cierre' => ['etiqueta' => 'Cierre de período contable', 'ambito' => 'contable', 'motivo' => 'si'],
        'cita.estado' => ['etiqueta' => 'Cambio de estado de cita', 'ambito' => 'operativo', 'motivo' => 'opcional'],
        'autorizadores.editar' => ['etiqueta' => 'Cambio de autorizadores', 'ambito' => 'operativo', 'motivo' => 'opcional'],
    ],
];
