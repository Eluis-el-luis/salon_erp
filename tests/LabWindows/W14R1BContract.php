<?php
declare(strict_types=1);
require_once __DIR__.'/W14R1Support.php';

/** Closed recovery contract. Does not open a connection or execute a migration. */
final class W14R1BContract
{
    public const ACCOUNT = 'lab_w01_provision@127.0.0.1';
    public static function read(string $path): array
    {
        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }
    public static function originalGrants(): array
    {
        return self::read(dirname(__DIR__, 2).'/docs/lab-w14-r1/ready.json')['identity']['provision']['grants'];
    }
    public static function covered(array $tuples, string $table, string $privilege): bool
    {
        foreach ($tuples as $g) {
            if ($g['user'] === 'lab_w01_provision' && $g['host'] === '127.0.0.1'
                && $g['privilege'] === $privilege
                && in_array($g['scope'], ['`salon_lab_core`.*', '`salon_lab_core`.`'.$table.'`'], true)) return true;
        }
        return false;
    }
    /** Inspect only the grantor authority actually needed, without requiring global ALL. */
    public static function grantor(array $lines, string $table, array $required): array
    {
        if(!in_array($table,['asientos_contables','cash_sessions','sales','cash_refunds','cash_refund_payments'],true))throw new RuntimeException('Grantor target outside contract');
        $scopes=['*.*','`salon_lab_core`.*','`salon_lab_core`.`'.$table.'`'];$available=[];$source=[];
        foreach($lines as$line){
            if(preg_match('/^REVOKE (.+) ON (.+) FROM `root`@`localhost`$/D',$line,$m)&&in_array($m[2],$scopes,true))throw new RuntimeException('Grantor has applicable partial revoke');
            if(!preg_match('/^GRANT ([A-Z_, ]+) ON (.+) TO `root`@`localhost` WITH GRANT OPTION$/D',$line,$m)||!in_array($m[2],$scopes,true))continue;
            $priv=explode(', ',$m[1]);
            foreach($required as$p)if(in_array($p,$priv,true)||in_array('ALL PRIVILEGES',$priv,true)){$available[]=$p;$source[]=['user'=>'root','host'=>'localhost','scope'=>$m[2],'privilege'=>$p,'grant_option'=>true];}
        }
        $available=array_values(array_unique($available));sort($available);$expected=$required;sort($expected);
        if($available!==$expected)throw new RuntimeException('Grantor lacks required table authority');
        return['user'=>'root','host'=>'localhost','table'=>$table,'required'=>$required,'authority'=>$source,'validated'=>true];
    }
    public static function classify(string $sql, int $position, array $parent): array
    {
        $s = W14Contract::recognize($sql, $position, $parent);
        $lex = W14Contract::tokens($sql);
        if (!in_array($lex[0], ['alter', 'create'], true) || $lex[1] !== 'table' || $lex[2] !== $s['table']) {
            throw new RuntimeException('R1B unsupported SQL verb/target');
        }
        $verb = strtoupper($lex[0]).' TABLE';
        if (($lex[0] === 'create') !== ($s['operation'] === 'create')) throw new RuntimeException('R1B verb mismatch');
        // MySQL 8.4 ALTER TABLE requires ALTER, CREATE, INSERT, regardless of ADD kind.
        $required = $lex[0] === 'alter' ? ['ALTER', 'CREATE', 'INSERT'] : ['CREATE'];
        // INDEX is included for explicit index creation, never used instead of ALTER.
        if ($s['operation'] === 'unique') $required[] = 'INDEX';
        $requirements = array_map(fn($p) => ['table'=>$s['table'], 'privilege'=>$p, 'reason'=>$verb], $required);
        $spec = W14::spec($s, $parent);
        if ($s['operation'] === 'foreign') {
            if (!isset($spec['target'], $spec['target_columns'])) throw new RuntimeException('R1B missing referenced identity');
            $requirements[] = ['table'=>$spec['target'], 'privilege'=>'REFERENCES', 'reason'=>'referenced parent'];
        }
        return ['verb'=>$verb, 'object_type'=>'TABLE', 'table'=>$s['table'], 'operation'=>$s['operation'],
            'requirements'=>$requirements, 'referenced_table'=>$spec['target']??null, 'expected_definition'=>$spec];
    }
    public static function build(): array
    {
        $root = dirname(__DIR__, 2);
        $parent = W14Contract::build();
        $r1 = W14R1Contract::build();
        if ($r1 !== self::read(__DIR__.'/w14-r1-remaining-ddl.json')) throw new RuntimeException('R1 manifest changed');
        $old = self::read($root.'/docs/lab-w14-r1/install.json');
        $inspection = self::read($root.'/docs/lab-w14-r1/inspection.json');
        if (count($old['completed']) !== 8 || $old['SQLSTATE'] !== '42000' || $old['driver_code'] !== 1142
            || $inspection['status'] !== 'passed' || $inspection['satisfied_original_positions'] !== range(1,11)) {
            throw new RuntimeException('R1B source evidence differs');
        }
        foreach ($old['completed'] as $i=>$done) {
            $s=$parent['statements'][$i+3];
            if ($done['sql']!==$s['sql'] || $done['sql_sha256']!==$s['sql_sha256'] || $done['SQLSTATE']!=='00000') {
                throw new RuntimeException('R1B eight confirmed SQL mismatch');
            }
        }
        $base = W14R1::original()['metadata'];
        $known = array_column($base['tables'], 'TABLE_NAME');
        $baseline = W13R1BContract::grants(self::originalGrants());
        $satisfied=[]; $remaining=[];
        foreach ($parent['statements'] as $s) {
            if ($s['position'] <= 11) { $s['execute']=false; $satisfied[]=$s; continue; }
            $c=self::classify($s['sql'], $s['position'], $parent);
            $exists=in_array($s['table'], $known, true);
            if (($s['operation']==='create') === $exists) throw new RuntimeException('R1B create/existence order');
            $existing=[]; $temporary=[];
            foreach ($c['requirements'] as $r) {
                if (self::covered($baseline, $r['table'], $r['privilege'])) $existing[]=$r;
                else {
                    if ($r['table'] !== $s['table'] || !in_array($r['privilege'], ['ALTER','INDEX'], true)) {
                        throw new RuntimeException('R1B privilege outside limited policy');
                    }
                    $temporary[]=$r;
                }
            }
            $dependency=[];
            if ($c['referenced_table'] !== null) {
                if (!in_array($c['referenced_table'], $known, true)) throw new RuntimeException('R1B parent not yet created');
                $def=$c['expected_definition']; $found=false;
                foreach ($base['indexes'] as $idx) {
                    if ($idx['TABLE_NAME']===$def['target'] && $idx['NON_UNIQUE']===0) {
                        $group=array_values(array_filter($base['indexes'], fn($v)=>$v['TABLE_NAME']===$idx['TABLE_NAME']&&$v['INDEX_NAME']===$idx['INDEX_NAME']));
                        if (array_column($group,'COLUMN_NAME')===$def['target_columns']) $found=true;
                    }
                }
                foreach (array_slice($parent['statements'],0,$s['position']-1) as $before) {
                    if ($before['table']!==$def['target']) continue;
                    if (($before['operation']==='unique' && W14::spec($before,$parent)['columns']===$def['target_columns'])
                        || ($before['operation']==='create' && $def['target_columns']===['id'])) {
                        $found=true; $dependency[]=$before['position'];
                    }
                }
                if (!$found) throw new RuntimeException('R1B referenced unique identity absent');
            }
            if ($s['operation']==='create') $known[]=$s['table'];
            $remaining[] = ['original_position'=>$s['position'], 'execute'=>true, 'sql'=>$s['sql'], 'sql_sha256'=>$s['sql_sha256'],
                'object'=>$s['object'], 'classification'=>$c, 'account'=>self::ACCOUNT,
                'target_exists_initially'=>in_array($s['table'],array_column($base['tables'],'TABLE_NAME'),true),
                'target_exists_before_statement'=>$exists, 'existing_privileges'=>$existing,
                'temporary_required'=>$temporary, 'grant_timing'=>'Only after verified CREATE/existence, immediately before first required statement',
                'revoke_condition'=>'Every success/error exit; exactly the privileges added; compare original complete grants',
                'requires_original_prefix'=>$s['position']-1, 'index_dependencies'=>$dependency,
                'expected_before'=>'Exact prefix; target object absent', 'expected_after'=>$c['expected_definition'],
                'offline_validation'=>'passed'];
        }
        $pins=[];
        foreach (['tests/LabWindows/w14-ddl-manifest.json','tests/LabWindows/w14-r1-remaining-ddl.json',
            'docs/lab-w14/install.json','docs/lab-w14-r1/install.json','docs/lab-w14-r1/inspection.json'] as $p) $pins[$p]=hash_file('sha256',$root.'/'.$p);
        $m=['format'=>'LAB-W14-R1B/1','identity'=>$parent['identity'],'migration'=>$parent['migration'],
            'migration_sha256'=>$parent['migration_sha256'],'parent_manifests'=>[$parent['manifest_sha256'],$r1['manifest_sha256']],
            'source_evidence_sha256'=>$pins,'privilege_sources'=>[
                'https://dev.mysql.com/doc/refman/8.4/en/alter-table.html',
                'https://dev.mysql.com/doc/refman/8.4/en/privileges-provided.html',
                'https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html'],
            'original_grants'=>self::originalGrants(),'satisfied'=>$satisfied,'remaining'=>$remaining,
            'F1c_capability_enabled'=>false,'business_executed'=>false];
        $m['manifest_sha256']=W14Contract::digest($m);return $m;
    }
    public static function manifest(): array
    {
        $m=self::read(__DIR__.'/w14-r1b-remaining-ddl.json');
        if ($m!==self::build() || W14Contract::digest($m)!==$m['manifest_sha256']) throw new RuntimeException('R1B sealed manifest differs');
        return $m;
    }
    public static function selftest(): array
    {
        $n=0;
        $assert=static function(bool $b)use(&$n):void{if(!$b)throw new RuntimeException('R1B offline assertion '.($n+1));$n++;};
        $reject=static function(Closure $f)use($assert):void{ $thrown=false;try{$f();}catch(RuntimeException){$thrown=true;}$assert($thrown); };
        $prior=W14R1Contract::selftest(); $m=self::manifest();$p=W14Contract::build();
        $assert(count($m['satisfied'])===11 && count($m['remaining'])===19);
        foreach($m['satisfied'] as$s)$assert($s['execute']===false && !in_array($s['sql'],array_column($m['remaining'],'sql'),true));
        foreach($m['remaining'] as$i=>$s){
            $pos=$i+12;$assert($s['original_position']===$pos && $s['requires_original_prefix']===$pos-1);
            $assert(hash('sha256',$s['sql'])===$s['sql_sha256']);
            $assert(self::classify($s['sql'],$pos,$p)===$s['classification']);
            $assert(self::classify(str_replace('`','',$s['sql']),$pos,$p)===$s['classification']);
            $priv=array_column($s['classification']['requirements'],'privilege');
            $assert(in_array($s['classification']['verb']==='ALTER TABLE'?'ALTER':'CREATE',$priv,true));
            if($s['classification']['verb']==='ALTER TABLE')$assert(in_array('CREATE',$priv,true)&&in_array('INSERT',$priv,true));
            foreach(['; DROP TABLE sales',' UNKNOWN_TOKEN'] as$tail)$reject(fn()=>self::classify($s['sql'].$tail,$pos,$p));
            $reject(fn()=>self::classify(str_replace($s['classification']['table'],'foreign_table',$s['sql']),$pos,$p));
            $reject(fn()=>self::classify($s['sql'],$pos-1,$p));
        }
        $assert(array_column($m['remaining'][0]['classification']['requirements'],'privilege')===['ALTER','CREATE','INSERT','INDEX']);
        foreach(['DROP TABLE sales','TRUNCATE sales','UPDATE sales SET total=0','ALTER TABLE sales ADD COLUMN arbitrary INT']as$sql)$reject(fn()=>self::classify($sql,12,$p));
        $expected=['GRANT ALTER, INDEX ON `salon_lab_core`.`asientos_contables` TO `lab_w01_provision`@`127.0.0.1`'];
        $assert(W13R1BContract::compare([str_replace('ALTER, INDEX','INDEX, ALTER',$expected[0])],$expected)['equal']);
        $assert(!W13R1BContract::compare([str_replace('ALTER, INDEX','INDEX',$expected[0])],$expected)['equal']);
        $assert(!W13R1BContract::compare([str_replace('ALTER, INDEX','ALTER, INDEX, CREATE',$expected[0])],$expected)['equal']);
        foreach(['root','another_user']as$user)$reject(fn()=>W13R1BContract::compare([str_replace('lab_w01_provision',$user,$expected[0])],$expected));
        $reject(fn()=>W13R1BContract::compare([str_replace('127.0.0.1','localhost',$expected[0])],$expected));
        $reject(fn()=>W13R1BContract::compare(['GRANT ALTER ON *.* TO `lab_w01_provision`@`127.0.0.1`'],$expected));
        $reject(fn()=>W13R1BContract::compare(['GRANT `role`@`%` TO `lab_w01_provision`@`127.0.0.1`'],$expected));
        $assert(!self::covered(W13R1BContract::grants($expected),'sales','ALTER'));
        $expanded=['GRANT SELECT, INSERT, CREATE, ALTER, INDEX ON *.* TO `root`@`localhost` WITH GRANT OPTION'];
        $assert(self::grantor($expanded,'asientos_contables',['ALTER','INDEX'])['validated']);
        $assert(self::grantor(['GRANT INDEX, ALTER ON `salon_lab_core`.`asientos_contables` TO `root`@`localhost` WITH GRANT OPTION'],'asientos_contables',['ALTER','INDEX'])['validated']);
        $reject(fn()=>self::grantor([str_replace('ALTER, INDEX','INDEX',$expanded[0])],'asientos_contables',['ALTER','INDEX']));
        $reject(fn()=>self::grantor([str_replace(' WITH GRANT OPTION','',$expanded[0])],'asientos_contables',['ALTER','INDEX']));
        $reject(fn()=>self::grantor([str_replace('`root`','`other`',$expanded[0])],'asientos_contables',['ALTER','INDEX']));
        $reject(fn()=>self::grantor([str_replace('`localhost`','`127.0.0.1`',$expanded[0])],'asientos_contables',['ALTER','INDEX']));
        $reject(fn()=>self::grantor(array_merge($expanded,['REVOKE ALTER ON `salon_lab_core`.* FROM `root`@`localhost`']),'asientos_contables',['ALTER','INDEX']));
        return ['passed'=>true,'assertions_passed'=>$n,'assertions_failed'=>0,'R1_normalizer_and_parent'=>$prior,'SQL_executed'=>0,'remaining_recognized'=>19];
    }
}
