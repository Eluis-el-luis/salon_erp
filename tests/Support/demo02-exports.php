<?php
declare(strict_types=1);
// Standalone: no tests/bootstrap.php, project bootstrap, .env, PDO or real database.
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Facade;
use App\Exports\KardexExport;
use App\Models\StockLedger;
use App\Models\Articulo;

final class Demo02MemoryConnection extends Connection {
    public array $reads=[];
    public function __construct(){parent::__construct(fn()=>throw new RuntimeException('PDO forbidden in DEMO-02 test'),'MEMORY_ONLY');}
    public function select($query,$bindings=[],$useReadPdo=true,array $fetchUsing=[]){
        $this->reads[]=['query'=>$query,'bindings'=>$bindings];
        if(str_contains($query,'stock_ledger_entries'))return [
            ['id'=>1,'item_id'=>2,'fecha'=>'2026-12-06 09:00:00','movimiento'=>'entrada','origen'=>'compra','referencia_id'=>10,'cantidad'=>'5','volumen'=>null,'costo_unitario'=>'20.00','valor'=>'100.00','saldo_cantidad'=>'5','saldo_volumen'=>null,'saldo_valor'=>'100.00','costo_promedio'=>'20.000000','usuario_id'=>1],
            ['id'=>2,'item_id'=>2,'fecha'=>'2026-12-06 10:00:00','movimiento'=>'salida','origen'=>'venta','referencia_id'=>11,'cantidad'=>'-2','volumen'=>null,'costo_unitario'=>'20.00','valor'=>'-40.00','saldo_cantidad'=>'3','saldo_volumen'=>null,'saldo_valor'=>'60.00','costo_promedio'=>'20.000000','usuario_id'=>1],
        ];
        if(str_contains($query,'users'))return [['id'=>1,'name'=>'[DEMO] Operador']];
        if(str_contains($query,'items'))return [['id'=>2,'producto'=>'[DEMO] Producto','type'=>'producto','is_fractionable'=>false,'existencia_actual'=>3,'current_volume'=>0,'costo_promedio'=>'20.000000','inventory_representation_version'=>null,'unit_measure'=>'uds']];
        throw new RuntimeException('Unexpected synthetic SELECT');
    }
    public function statement($query,$bindings=[]){throw new RuntimeException('Database writes forbidden');}
    public function affectingStatement($query,$bindings=[]){throw new RuntimeException('Database writes forbidden');}
}
$root=dirname(__DIR__,2);$temp=sys_get_temp_dir().'/salon-demo02-'.bin2hex(random_bytes(6));
mkdir($temp.'/layouts',0700,true);mkdir($temp.'/compiled',0700,true);mkdir($temp.'/excel',0700,true);
file_put_contents($temp.'/layouts/app.blade.php','<html><body>@yield("content")</body></html>');
$app=new Application($temp.'/empty-application');$app->useStoragePath($temp.'/storage');
$app->instance('env','demo');$app->instance('config',new Repository([
    'app'=>['key'=>'base64:'.base64_encode(str_repeat('x',32)),'debug'=>false,'locale'=>'es','timezone'=>'America/Managua'],
    'view'=>['paths'=>[$temp,$root.'/resources/views'],'compiled'=>$temp.'/compiled'],
    'excel'=>['temporary_files'=>['local_path'=>$temp.'/excel'],'cache'=>['driver'=>'memory']],
]));
Facade::setFacadeApplication($app);$app->instance('date',new Illuminate\Support\DateFactory);
$app->instance('request',Illuminate\Http\Request::create('http://demo.invalid/inventario/kardex?item_id=2'));
$app->register(Illuminate\Filesystem\FilesystemServiceProvider::class);
$app->register(Illuminate\View\ViewServiceProvider::class);
$app['view']->share('errors',new Illuminate\Support\ViewErrorBag);
$app->instance('session',new Illuminate\Session\Store('demo02',new Illuminate\Session\ArraySessionHandler(120)));
$app->register(Maatwebsite\Excel\ExcelServiceProvider::class);
$routes=$app['router'];
$routes->get('/inventario/kardex/excel',fn()=>null)->name('inventario.kardex.excel');
$routes->get('/inventario/kardex/pdf',fn()=>null)->name('inventario.kardex.pdf');
$routes->post('/inventario/kardex/apertura',fn()=>null)->name('inventario.kardex.apertura');
$routes->getRoutes()->refreshNameLookups();$app['url']->setRoutes($routes->getRoutes());
$memory=new Demo02MemoryConnection;$resolver=new ConnectionResolver(['memory'=>$memory]);$resolver->setDefaultConnection('memory');Model::setConnectionResolver($resolver);
$checks=0;function assertDemo02(bool $ok,string $why):void{global$checks;if(!$ok)throw new RuntimeException($why);$checks++;}
$export=new KardexExport(2);$rows=$export->collection();
assertDemo02($rows instanceof Illuminate\Support\Enumerable,'Installed FromCollection contract');
assertDemo02($rows->count()===2,'Synthetic ledger rows');assertDemo02($rows[1]['valor']===-40.0&&$rows[1]['saldo_valor']===60.0,'Historical values unchanged');
$writer=$app->make(Maatwebsite\Excel\Writer::class);$file=$writer->export($export,Maatwebsite\Excel\Excel::XLSX);
$path=$file->getLocalPath();assertDemo02(str_starts_with(file_get_contents($path),'PK'),'Real XLSX ZIP produced');
$book=PhpOffice\PhpSpreadsheet\IOFactory::load($path);$sheet=$book->getActiveSheet();
assertDemo02($sheet->getCell('A1')->getValue()==='Fecha','Real workbook headings');
assertDemo02($sheet->getCell('G3')->getValue()==-40&&$sheet->getCell('I3')->getValue()==60,'Real workbook monetary cells');
assertDemo02($sheet->getCell('K2')->getValue()==='[DEMO] Operador','Eager-loaded user mapped');
assertDemo02($sheet->getStyle('A1')->getFont()->getBold(),'Installed WithStyles contract applied');
$item=Articulo::find(2);$data=['articulos'=>collect([$item]),'articulo'=>$item,'entradas'=>StockLedger::with('usuario')->get(),'lotes'=>collect(),'requiereApertura'=>false,'resumenVolumen'=>null];
$html=$app['view']->make('inventory.kardex',$data)->render();
assertDemo02(str_contains($html,'[DEMO] Producto'),'Real Kardex Blade renders');
assertDemo02(str_contains($html,'kardex/excel?item_id=2'),'Excel link retained in demo');
$pdfAvailable=class_exists(Barryvdh\DomPDF\Facade\Pdf::class);
assertDemo02($pdfAvailable||!str_contains($html,'kardex/pdf?item_id=2'),'Missing PDF button hidden only in demo');
$app->instance('env','local');$normal=$app['view']->make('inventory.kardex',$data)->render();
assertDemo02(str_contains($normal,'kardex/pdf?item_id=2'),'Other environments unchanged');
$lock=json_decode(file_get_contents($root.'/composer.lock'),true,512,JSON_THROW_ON_ERROR);
$names=array_column($lock['packages'],'name');
assertDemo02(!in_array('barryvdh/laravel-dompdf',$names,true)&&!Composer\InstalledVersions::isInstalled('barryvdh/laravel-dompdf'),'PDF facade dependency absent in lock and installed packages');
assertDemo02(!Composer\InstalledVersions::isInstalled('dompdf/dompdf')&&!$pdfAvailable,'PDF engine/autoload absent');
echo json_encode(['passed'=>true,'assertions'=>$checks,'excel_version'=>Composer\InstalledVersions::getPrettyVersion('maatwebsite/excel'),'real_XLSX_written_and_read'=>true,'real_Kardex_child_Blade_rendered'=>true,'layout_stubbed'=>true,'database'=>'IN_MEMORY_QUERY_DOUBLE_NO_PDO','PDF'=>'HIDDEN_IN_APP_ENV_DEMO_BACKEND_UNFIXED','HTTP_end_to_end'=>'NOT_EXECUTED','artifact_directory'=>$temp],JSON_UNESCAPED_SLASHES)."\n";
