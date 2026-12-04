<?php
declare(strict_types=1);
// Offline source inventory. No application bootstrap, SQL or external laboratory files.
if(PHP_SAPI!=='cli'||php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new LogicException('PHP -n required');
$root=str_replace('\\','/',dirname(__DIR__,2));
$catalog=json_decode(file_get_contents(__DIR__.'/w14-r2a-writers.json'),true,512,JSON_THROW_ON_ERROR);
$publicMethods=static function(string $source):array{
    $tokens=token_get_all($source);$methods=[];
    for($i=0;$i<count($tokens);$i++){
        if(!is_array($tokens[$i])||$tokens[$i][0]!==T_FUNCTION)continue;
        $line=$tokens[$i][2];$text=$tokens[$i][1];$j=$i+1;
        while(isset($tokens[$j])&&is_array($tokens[$j])&&$tokens[$j][0]===T_WHITESPACE){$text.=$tokens[$j][1];$j++;}
        if(!isset($tokens[$j])||!is_array($tokens[$j])||$tokens[$j][0]!==T_STRING)continue;
        $name=$tokens[$j][1];
        for(;$j<count($tokens);$j++){$t=$tokens[$j];$text.=is_array($t)?$t[1]:$t;if($t==='{')break;if($t===';')break;}
        $depth=1;
        if(($tokens[$j]??null)==='{')for($j++;$j<count($tokens)&&$depth>0;$j++){
            $t=$tokens[$j];if($t==='{'||(is_array($t)&&in_array($t[0],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true)))$depth++;
            if($t==='}')$depth--;$text.=is_array($t)?$t[1]:$t;
        }
        $methods[$name]=['line'=>$line,'sha256'=>hash('sha256',$text)];
    }
    return$methods;
};
$writers=[];$counts=['A'=>0,'B'=>0,'C'=>0];
foreach($catalog['writers']as$w){
    $source=file_get_contents($root.'/'.$w['file']);$methods=$publicMethods($source);
    if(!isset($methods[$w['method']]))throw new LogicException('Catalog method absent: '.$w['id']);
    $w['anchor']=$w['file'].':'.$methods[$w['method']]['line'];
    $w['file_sha256']=hash('sha256',$source);$w['method_sha256']=$methods[$w['method']]['sha256'];
    $writers[]=$w;$counts[$w['category']]++;
}
// Bounded call-site inventory: candidate hits are evidence of inspection, not proof of a complete runtime graph.
$hits=[];$files=0;
foreach(['app','routes']as$d){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$d,FilesystemIterator::SKIP_DOTS));
    foreach($it as$f){
        if(!$f->isFile()||$f->getExtension()!=='php')continue;$files++;
        $source=file_get_contents($f->getPathname());$lines=preg_split('/\r?\n/',$source);
        $found=[];
        foreach($lines as$i=>$line)if(preg_match('/contabilizar[A-Z][a-zA-Z]*|reversarVenta|DetalleAsiento::|AsientoContable::|Pago::create|SesionCaja::|1\.1\.1|DB::(?:statement|unprepared)|->(?:statement|unprepared)\(/',$line))$found[]=['line'=>$i+1,'text'=>trim($line)];
        if($found)$hits[]=['file'=>substr(str_replace('\\','/',$f->getPathname()),strlen($root)+1),'sha256'=>hash('sha256',$source),'hits'=>$found];
    }
}
$output=['format'=>'LAB-W14-R2A-SOURCE-INVENTORY/1','SQL_executed'=>false,'application_bootstrapped'=>false,
    'catalog_sha256'=>hash_file('sha256',__DIR__.'/w14-r2a-writers.json'),'inspected_php_files'=>$files,
    'candidate_files'=>count($hits),'category_counts'=>$counts,'writers'=>$writers,'bounded_source_hits'=>$hits,
    'current_fund_exclusivity_accredited'=>false,'blocking_writers'=>array_column(array_values(array_filter($writers,fn($w)=>$w['category']==='C')),'id'),
    'limitations'=>['Static bounded inspection, not runtime reachability proof','Dynamic/container/polymorphic calls and direct SQL need independent containment','No physical cash segregation demonstrated']];
$suffix=$argv[1]??'';if(!in_array($suffix,['','verified'],true))throw new LogicException('Output scope');
$p=$root.'/docs/lab-w14-r2a/inventory'.($suffix?'-'.$suffix:'').'.json';if(file_exists($p))throw new LogicException('Evidence overwrite rejected');
file_put_contents($p,json_encode($output,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['writers'=>count($writers),'category_counts'=>$counts,'inspected_php_files'=>$files,'candidate_files'=>count($hits),'catalog_sha256'=>$output['catalog_sha256'],'SQL_executed'=>false]);
