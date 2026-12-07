"""Preserve executed source; prepare OFFLINE-only correction after R3 stop. Never launch VM."""
import pathlib,hashlib,json
R=pathlib.Path(__file__).resolve().parents[2];T=R/'tests/LabWindows';D=R/'docs/lab-w15-p2-r3'
source=T/'w15-p2-r3-health.php';s=source.read_text(encoding='utf-8')
old="$main=ctype_digit($props['MainPID']??'')?(int)$props['MainPID']:0;"
assert old in s
helper="""function r3SystemdPid(array $properties):int {
    $value=$properties['MainPID']??null;
    return is_string($value)&&preg_match('/^[1-9][0-9]{0,8}$/D',$value)&&(int)$value>1?(int)$value:0;
}
"""
s=s.replace('function r3Health():array {',helper+'function r3Health():array {').replace(old,'$main=r3SystemdPid($props);')
dest=T/'w15-p2-r3-health-candidate.php';assert not dest.exists();dest.write_text(s,encoding='utf-8')
test=(T/'w15-p2-r3-reader-test.php').read_text(encoding='utf-8').replace("__DIR__.'/w15-p2-r3-health.php'","__DIR__.'/w15-p2-r3-health-candidate.php'")
needle="echo json_encode(['passed'=>true"
extra="""foreach([[],['MainPID'=>null],['MainPID'=>false],['MainPID'=>''],['MainPID'=>'0'],['MainPID'=>'1'],['MainPID'=>'12x'],['MainPID'=>\"12\\n\"],['MainPID'=>'99999999999999999999']]as$p)checkR3(r3SystemdPid($p)===0);
foreach(['2','123','999999999']as$p)checkR3(r3SystemdPid(['MainPID'=>$p])===(int)$p);
checkR3(!function_exists('ctype_digit')); // Deliberately run PHP -n: reproduce absent optional extension.
"""
assert needle in test;test=test.replace(needle,extra+needle)
destTest=T/'w15-p2-r3-candidate-test.php';assert not destTest.exists();destTest.write_text(test,encoding='utf-8')
artifact={'reason':'R3 failed before PDO: ctype_digit unavailable under guest PHP -n; no MySQL failure inferred','executed_source':source.relative_to(R).as_posix(),'executed_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'offline_candidate':dest.relative_to(R).as_posix(),'candidate_sha256':hashlib.sha256(dest.read_bytes()).hexdigest(),'candidate_executed_on_VM':False,'restart_or_second_shutdown_authorized':False,'original_launch_seal_preserved':True}
p=D/'offline-correction.json';assert not p.exists();p.write_text(json.dumps(artifact,indent=2)+'\n',encoding='utf-8');print(json.dumps(artifact))
