<?php
declare(strict_types=1);
// Read-only, stdin execution. No file is created, removed, renamed or rewritten.
$result=['run_id'=>'__RUN__','directories'=>[],'accepted'=>true];
foreach(['/opt','/opt/w15']as$p){$s=@lstat($p);$ok=$s!==false&&!is_link($p)&&($s['mode']&0170000)===0040000&&$s['uid']===0&&($s['mode']&0022)===0;$result['parents'][]=['path'=>$p,'accepted'=>$ok,'uid'=>$s['uid']??null,'mode'=>$s?decoct($s['mode']&07777):null,'link'=>is_link($p)];if(!$ok)$result['accepted']=false;}
if($result['accepted'])foreach(['/opt/w15/p2-0001','/opt/w15/p2-r1-0001']as$p){
    $s=@lstat($p);$row=['path'=>$p,'exists'=>$s!==false,'type'=>$s===false?'absent':(($s['mode']&0170000)===0040000?'directory':(is_link($p)?'symlink':'other')),'owner_uid'=>$s['uid']??null,'owner_gid'=>$s['gid']??null,'permissions'=>$s?decoct($s['mode']&07777):null,'link'=>is_link($p),'contents'=>[],'run_identifiers'=>[],'accepted'=>true];
    if($s!==false){
        if($row['type']!=='directory'||$row['link']||$s['uid']!==0||$s['gid']!==0||($s['mode']&07777)!==0700)$row['accepted']=false;
        if($row['accepted']){
            $names=array_values(array_diff(scandir($p),['.','..']));
            foreach(array_slice($names,0,64)as$name){$path=$p.'/'.$name;$fs=lstat($path);$isRegular=($fs['mode']&0170000)===0100000;$file=['name'=>$name,'uid'=>$fs['uid'],'gid'=>$fs['gid'],'mode'=>decoct($fs['mode']&07777),'size'=>$fs['size'],'symlink'=>is_link($path),'type'=>$isRegular?'regular':(($fs['mode']&0170000)===0040000?'directory':'other')];
                $sensitive=preg_match('/(?:secret|password|passwd|\.env|\.pem|\.key)/i',$name)===1;
                if($isRegular&&!$file['symlink']&&!$sensitive&&$fs['size']<=16777216)$file['sha256']=hash_file('sha256',$path);
                if($isRegular&&!$file['symlink']&&$fs['size']<=32768&&in_array($name,['payload.json','execution-started.json','channel-sentinel'],true)){
                    $text=file_get_contents($path);preg_match_all('/P2R[12]-[A-F0-9]{32}/',$text,$m);foreach($m[0]as$id)$row['run_identifiers'][]=$id;
                }
                $row['contents'][]=$file;
            }
            $row['immediate_entry_count']=count($names);$row['run_identifiers']=array_values(array_unique($row['run_identifiers']));
            // Both earlier attempts stopped before transferring anything. Only absent/empty is expected.
            if($names!==[])$row['accepted']=false;
        }
    }
    if(!$row['accepted'])$result['accepted']=false;$result['directories'][]=$row;
}
echo "\nW15R1|__RUN__|__DATA_TAG__|".base64_encode(json_encode($result,JSON_THROW_ON_ERROR))."\n";
exit($result['accepted']?0:3);
