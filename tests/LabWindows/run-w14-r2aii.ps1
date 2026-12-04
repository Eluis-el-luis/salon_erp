param([Parameter(Mandatory=$true)][ValidateSet('preflight','coordinator','final')][string]$Phase)
. "$PSScriptRoot\common.ps1"
$os=Assert-LabServer
$os | Add-Member -NotePropertyName binary_sha256 -NotePropertyValue (Get-FileHash -LiteralPath $LabMysql -Algorithm SHA256).Hash
$os | Add-Member -NotePropertyName php_sha256 -NotePropertyValue (Get-FileHash -LiteralPath $LabPhp -Algorithm SHA256).Hash
$os | Add-Member -NotePropertyName executable -NotePropertyValue $LabMysql
$os | Add-Member -NotePropertyName configuration -NotePropertyValue "$LabRoot\my.ini"
$processes=@()
foreach($p in Get-CimInstance Win32_Process | Where-Object {$_.Name -in @('php.exe','php-cgi.exe','php-fpm.exe')}){
    $owner=Invoke-CimMethod -InputObject $p -MethodName GetOwner
    $processes+=@{pid=[int]$p.ProcessId;parent_pid=[int]$p.ParentProcessId;name=$p.Name;executable=$p.ExecutablePath;creation_date=[string]$p.CreationDate;owner_status=[int]$owner.ReturnValue;owner=if($owner.ReturnValue -eq 0){$owner.Domain+'\'+$owner.User}else{'unobservable'};command_line_recorded=$false;access_to_lab='not_proven_from_process_metadata'}
}
$os | Add-Member -NotePropertyName php_processes_before -NotePropertyValue $processes
$os | Add-Member -NotePropertyName credential_channels -NotePropertyValue @(@{name='runtime';existence=(Test-Path -LiteralPath "$LabRoot\secrets\runtime.dpapi");contents_recorded=$false},@{name='observer';existence=(Test-Path -LiteralPath "$LabRoot\secrets\observer.dpapi");contents_recorded=$false},@{name='provision';existence=(Test-Path -LiteralPath "$LabRoot\secrets\provision.dpapi");contents_recorded=$false},@{name='admin';existence=(Test-Path -LiteralPath "$LabRoot\secrets\admin.dpapi");contents_recorded=$false})
$external="$LabRoot\evidence\w14-r2aii-$Phase.json"
if(Test-Path -LiteralPath $external){throw 'R2A-II result exists; no overwrite'}
$payload=@{phase=$Phase;os=$os;runtime=Read-LabSecret 'runtime';observer=Read-LabSecret 'observer';provision=Read-LabSecret 'provision'}
$result=Invoke-LabPhp "$PSScriptRoot\w14-r2aii.php" $payload
[IO.File]::WriteAllText($external,($result|ConvertTo-Json -Depth 100))
$local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w14-r2a-ii'
if(-not(Test-Path -LiteralPath $local)){[void](New-Item -ItemType Directory -Path $local)}
if((Get-Item -LiteralPath $local).Attributes-band [IO.FileAttributes]::ReparsePoint){throw 'Redirected evidence directory'}
[IO.File]::Copy($external,(Join-Path $local "$Phase.json"),$false)
[pscustomobject]@{phase=$Phase;status=$result.status;reason=$result.reason;SQLSTATE=$result.SQLSTATE;assertions_passed=$result.assertions_passed;assertions_failed=$result.assertions_failed;connections=$result.connections;preservation=$result.preservation;coordinator=$result.coordinator_summary;operational=$result.operational;blockers=$result.blockers}|ConvertTo-Json -Depth 6
if($result.status -ne 'passed'){throw 'R2A-II stopped; preserve evidence'}
