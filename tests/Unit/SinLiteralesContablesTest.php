<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Plan A, paso 3 (b): app/ no debe contener códigos contables escritos a mano
 * (p. ej. '1.1.1.1'); se resuelven con Cuentas::id('clave') / Cuentas::codigo().
 * Solo config/cuentas.php conoce los códigos. Se inspeccionan los literales de
 * texto reales (tokens), no comentarios ni docblocks.
 */
class SinLiteralesContablesTest extends TestCase
{
    /**
     * Literales que NO son cuentas contables (versiones de MySQL/PHP, etc.).
     * Formato: 'ruta/relativa/a/app.php' => ['literal', ...].
     */
    private const NO_SON_CUENTAS = [
        'app/Services/CashDemoDurable/TargetProfile.php' => ['8.4.3'],                 // versión de MySQL
        'app/Services/SyntheticFinancialPresentationDraftReader.php' => ['8.3.30'],    // versión de PHP
        // Filas de ejemplo de la plantilla de importación del catálogo (datos de muestra para el usuario, no cuentas que el sistema resuelva).
        'app/Exports/PlantillaCuentasExport.php' => ['9.8', '9.8.1', '9.8.2'],
        // Línea calculada en memoria del balance (CODIGO_UTILIDAD_EJERCICIO); no es cuenta del catálogo. Ver hallazgo en docs/AUDITORIA-HALLAZGOS.md.
        'app/Http/Controllers/PeriodoContableController.php' => ['3.99'],
    ];

    public function test_app_no_contiene_codigos_contables_literales(): void
    {
        $encontrados = [];
        foreach ($this->archivosPhp(dirname(__DIR__, 2).'/app') as $ruta => $relativa) {
            foreach ($this->literales((string) file_get_contents($ruta)) as [$literal, $linea]) {
                if (in_array($literal, self::NO_SON_CUENTAS[$relativa] ?? [], true)) {
                    continue;
                }
                $encontrados[] = "{$relativa}:{$linea} '{$literal}'";
            }
        }

        $this->assertSame(
            [],
            $encontrados,
            "Códigos contables escritos a mano en app/ (usar Cuentas::id/codigo con config/cuentas.php):\n".implode("\n", $encontrados)
        );
    }

    /** @return iterable<string,string> ruta absoluta => ruta relativa a app/ */
    private function archivosPhp(string $base): iterable
    {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $archivo) {
            if ($archivo->isFile() && $archivo->getExtension() === 'php') {
                yield $archivo->getPathname() => 'app/'.str_replace('\\', '/', substr($archivo->getPathname(), strlen($base) + 1));
            }
        }
    }

    /** @return list<array{string,int}> */
    private function literales(string $codigo): array
    {
        $res = [];
        foreach (token_get_all($codigo) as $t) {
            if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $valor = substr($t[1], 1, -1);
                if (preg_match('/^[1-9]\d?\.\d{1,2}(?:\.\d{1,2}){0,3}$/', $valor)) {
                    $res[] = [$valor, $t[2]];
                }
            }
        }

        return $res;
    }
}
