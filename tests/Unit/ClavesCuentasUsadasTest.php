<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Plan A, paso 3 (c): toda clave escrita en una llamada Cuentas::id(...) o
 * Cuentas::codigo(...) dentro de app/ debe existir en config/cuentas.php.
 * Sin base de datos: se analizan los tokens de cada archivo. Las claves que
 * llegan por variable no se pueden verificar aquí; solo se revisan los
 * literales de texto dentro de los paréntesis de la llamada (incluye ternarios).
 */
class ClavesCuentasUsadasTest extends TestCase
{
    public function test_toda_clave_usada_con_cuentas_existe_en_el_config(): void
    {
        $base = dirname(__DIR__, 2);
        $mapa = require $base.'/config/cuentas.php';
        $usos = $this->clavesUsadas($base.'/app');

        $this->assertNotEmpty($usos, 'No se encontró ningún uso de Cuentas::id/codigo: el analizador no funciona.');

        $faltantes = [];
        foreach ($usos as [$clave, $archivo, $linea]) {
            if (! array_key_exists($clave, $mapa)) {
                $faltantes[] = "{$archivo}:{$linea} '{$clave}'";
            }
        }

        $this->assertSame([], $faltantes, "Claves usadas con Cuentas::id/codigo que no existen en config/cuentas.php:\n".implode("\n", $faltantes));
    }

    /** @return list<array{string,string,int}> clave, archivo relativo, línea */
    private function clavesUsadas(string $app): array
    {
        $res = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $archivo) {
            if (! $archivo->isFile() || $archivo->getExtension() !== 'php') {
                continue;
            }
            $rel = 'app/'.str_replace('\\', '/', substr($archivo->getPathname(), strlen($app) + 1));
            $tokens = array_values(array_filter(
                token_get_all((string) file_get_contents($archivo->getPathname())),
                fn ($t) => ! (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))
            ));

            for ($i = 0, $n = count($tokens); $i < $n - 4; $i++) {
                $estatica = $this->esCuentas($tokens[$i]) && $tokens[$i + 1][0] === T_DOUBLE_COLON;
                $metodo = $tokens[$i + 2];
                if ($estatica) {
                    // Cuentas::id('clave') / Cuentas::codigo('clave')
                    if (! is_array($metodo) || ! in_array($metodo[1], ['id', 'codigo'], true) || $tokens[$i + 3] !== '(') {
                        continue;
                    }
                } elseif (is_array($tokens[$i]) && $tokens[$i][0] === T_OBJECT_OPERATOR
                    && is_array($tokens[$i + 1]) && $tokens[$i + 1][1] === 'cuentaId' && $tokens[$i + 2] === '(') {
                    // $this->cuentaId('clave') en ContabilidadService
                } else {
                    continue;
                }
                $inicio = $estatica ? $i + 4 : $i + 3; // primer token tras el '('
                $prof = 1;
                for ($j = $inicio; $j < $n && $prof > 0; $j++) {
                    $t = $tokens[$j];
                    if ($t === '(') {
                        $prof++;
                    } elseif ($t === ')') {
                        $prof--;
                    } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $res[] = [substr($t[1], 1, -1), $rel, $t[2]];
                    }
                }
            }
        }

        return $res;
    }

    private function esCuentas($token): bool
    {
        return is_array($token)
            && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
            && ($token[1] === 'Cuentas' || str_ends_with($token[1], '\\Cuentas'));
    }
}
