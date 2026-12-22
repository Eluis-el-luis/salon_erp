<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Un solo dialogo del sistema (resources/js/dialogo.js + components/dialogo.blade.php) reemplaza a los
 * alert(), confirm() y prompt() nativos y a los modales sueltos. El comportamiento del JavaScript se
 * comprueba en el navegador; aqui se fija lo que PHP si puede garantizar: que no vuelvan los dialogos
 * nativos y que el layout monte el dialogo unico.
 */
class DialogoUnicoTest extends TestCase
{
    use DatabaseTransactions;

    /** Archivos que mencionan los nombres nativos solo en comentarios o texto de documentacion. */
    private const PERMITIDOS = ['resources/js/dialogo.js', 'resources/views/components/dialogo.blade.php'];

    /** @return list<string> */
    private function archivosDeInterfaz(): array
    {
        $archivos = [];
        foreach (['resources/views', 'resources/js'] as $carpeta) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($carpeta), RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $archivo) {
                if (preg_match('/\.(php|js)$/', $archivo->getFilename())) {
                    $archivos[] = str_replace('\\', '/', substr($archivo->getPathname(), strlen(base_path()) + 1));
                }
            }
        }

        return $archivos;
    }

    public function test_ninguna_vista_ni_script_usa_alert_confirm_o_prompt_nativos(): void
    {
        $encontrados = [];
        foreach ($this->archivosDeInterfaz() as $ruta) {
            if (in_array($ruta, self::PERMITIDOS, true)) {
                continue;
            }
            foreach (file(base_path($ruta)) as $n => $linea) {
                // Una llamada suelta o via window.; Dialogo.confirmar y similares no coinciden.
                if (preg_match('/(?<![\w.])(?:window\.)?(alert|confirm|prompt)\s*\(/', $linea, $m)) {
                    $encontrados[] = $ruta.':'.($n + 1).' '.$m[1].'()';
                }
            }
        }

        $this->assertSame([], $encontrados, "Usa el dialogo unico (Dialogo.aviso, Dialogo.confirmar, Dialogo.motivo o data-dialogo-*):\n".implode("\n", $encontrados));
    }

    public function test_el_layout_monta_el_dialogo_unico_y_no_los_modales_antiguos(): void
    {
        $usuario = Usuario::create([
            'name' => 'Dialogo', 'email' => uniqid('dlg').'@dlg.test', 'password' => 'clave-segura-1',
            'role' => 'recepcion', 'role_id' => Rol::firstOrCreate(['name' => 'Dialogo'])->id, 'is_active' => true,
        ]);

        $this->actingAs($usuario)->get('/pos')->assertOk()
            ->assertSee('x-data="dialogoSistema"', false)
            ->assertDontSee('pinAutorizacion', false)
            ->assertDontSee('showConfirm', false);
    }

    public function test_los_modales_antiguos_ya_no_existen(): void
    {
        $this->assertFileDoesNotExist(base_path('resources/js/pin-modal.js'));
        $this->assertFileDoesNotExist(base_path('resources/views/components/pin-modal.blade.php'));
        $this->assertFileExists(base_path('resources/js/dialogo.js'));
    }

    public function test_los_formularios_declarativos_conservan_el_campo_de_motivo_que_lee_el_servidor(): void
    {
        // Cada formulario con data-dialogo-motivo debe tener el campo al que se copia el motivo.
        foreach ([
            'resources/views/accounting/asientos/index.blade.php',
            'resources/views/accounting/asientos/show.blade.php',
            'resources/views/accounting/periodos/index.blade.php',
            'resources/views/accounting/periodos/show.blade.php',
        ] as $ruta) {
            $fuente = file_get_contents(base_path($ruta));
            $this->assertStringContainsString('data-dialogo-motivo', $fuente, $ruta);
            $this->assertMatchesRegularExpression('/<input type="hidden" name="motivo"/', $fuente, $ruta);
        }
    }
}
