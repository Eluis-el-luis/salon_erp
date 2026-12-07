"""Exercise candidate offline and record its actual test environment; never access VM/SQL."""
import hashlib,json,pathlib,subprocess
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p2-r3';T=R/'tests/LabWindows';php='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
p=D/'candidate-selftest.json';assert not p.exists()
args=[php,'-n','-d','disable_functions=ctype_digit',str(T/'w15-p2-r3-candidate-test.php')]
response=subprocess.run(args,capture_output=True,text=True);assert response.returncode==0,response.stderr
v=json.loads(response.stdout);assert v['passed']and v['assertions']==31
v.update({'VM_executed':False,'SQL_executed':0,'optional_function_absence_simulated_with':'disable_functions=ctype_digit','initial_Windows_n_only_run':'exit 1: environment prerequisite !function_exists(ctype_digit) false; Windows build includes this function even under -n','test_source_sha256':hashlib.sha256((T/'w15-p2-r3-candidate-test.php').read_bytes()).hexdigest()})
p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8');print(json.dumps(v))
