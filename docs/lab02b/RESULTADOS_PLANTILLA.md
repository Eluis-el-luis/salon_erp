# LAB-02B — Plantilla de resultados sin secretos

**Plantilla sin ejecución Debian.** No convertir PENDIENTE en APROBADO sin evidencia real. El propietario revisará cualquier salida antes de compartirla. No incluir contraseñas, claves, tokens, `.env`, archivos de autenticación, respaldos, datos empresariales ni información de otros usuarios.

## Identificación de la comprobación

| Campo | Valor por completar |
| --- | --- |
| Fecha y zona de ejecución | PENDIENTE |
| VM / UUID esperado | lab-debian / c96090ae-c39e-4601-b481-753ffe8364b5 |
| Contexto efectivo | PENDIENTE: labrunner / lab-salon / root local ya autorizado |
| Script / versión | diagnostico-invitado.sh / LAB-02B/v1 |
| SHA-256 cotejado contra el original | PENDIENTE |
| Transporte autorizado del archivo | PENDIENTE; no habilitar canales para completar este campo |
| Comando ejecutado | PENDIENTE |
| Código de salida | PENDIENTE: 0 / 1 FALLO / 2 BLOQUEADO / 3 PENDIENTE / 64 argumentos |
| Inicio/fin sin operaciones SQL | PENDIENTE de constatación del propietario |

## Windows — comprobado en LAB-02B, no es evidencia Debian

| Control | Resultado registrado |
| --- | --- |
| Nombre/UUID | lab-debian / c96090ae-c39e-4601-b481-753ffe8364b5 |
| VMState | poweroff |
| NIC 1–8 | none |
| Clipboard / transferencias / drag-drop | disabled / off / disabled |
| VRDE | off |
| Registro global sharexd | **BLOQUEADO: sigue listado**. No se consultó contenido/historial ni se retiró |
| Revisión posterior a retirada manual | PENDIENTE: fecha, comando de consulta y ausencia de la entrada |

## Debian — todas las casillas pendientes hasta ejecutar

| Comprobación | Estado inicial | Evidencia no secreta / observaciones |
| --- | --- | --- |
| Debian 13 / arquitectura | PENDIENTE | |
| Disco y espacio libre por filesystem | PENDIENTE | |
| Montajes: ausencia de compartidos/red/FUSE | PENDIENTE | |
| PHP 8.4 | PENDIENTE | |
| Extensiones PHP requeridas | PENDIENTE | |
| Composer 2 | PENDIENTE | |
| Node 24 y ruta identificada | PENDIENTE | |
| npm consultado con ese Node | PENDIENTE | |
| Node accesible en sesión interactiva del runner | PENDIENTE | El PATH propio del diagnóstico no demuestra el original |
| MySQL binario/paquete 8.4, sin conexión | PENDIENTE | |
| Estado local mysql/mariadb/ssh/nftables | PENDIENTE | |
| Cuentas locales lab-salon y labrunner | PENDIENTE | |
| Membresías del runner | PENDIENTE | Sin listar miembros ajenos |
| CapEff de sesión labrunner | PENDIENTE | |
| Sudo/ACL/otras vías de elevación | PENDIENTE | Script no las certifica ni pide credenciales |
| Interfaces exclusivamente loopback | PENDIENTE | |
| Rutas IPv4 / IPv6 | PENDIENTE | |
| Policy routing | PENDIENTE | Revisar aparte; no deducirlo de las rutas |
| Listeners únicamente locales | PENDIENTE | Sin procesos, usuarios o peers |
| nftables legible / políticas / excepciones | PENDIENTE | Falta de permiso no equivale a reglas correctas |
| Directorios /srv/salon-lab y propietarios | PENDIENTE | Solo metadatos; ningún archivo de datos |
| Manifiestos no escribibles por runner | PENDIENTE | |
| Identidad SQL / grants / esquema | PENDIENTE | **Fuera de LAB-02B: no ejecutar SQL** |

## Resumen del diagnóstico

```text
NO EJECUTADO EN DEBIAN
APROBADO=pendiente
PENDIENTE=pendiente
BLOQUEADO=pendiente
FALLO=pendiente
```

Pegar aquí solo la salida del script revisada por el propietario. No adjuntar sesiones completas, historiales, prompts con contraseñas, configuraciones privadas ni logs del ERP.

## Decisión posterior

- [ ] Registro sharexd cerrado mediante consulta nueva, sin investigar la carpeta.
- [ ] Salidas reales recibidas y clasificadas; discrepancias conservadas.
- [ ] Bloqueos de aislamiento resueltos con autorización específica.
- [ ] Pendientes de permisos/herramientas/capacidad identificados sin corrección automática.
- [ ] Se puede diseñar LAB-03; **no equivale a autorizar DDL/DML/pruebas**.

Decisión y responsable: PENDIENTE. No afirmar que Debian o el laboratorio completo aprobaron a partir de esta plantilla.
