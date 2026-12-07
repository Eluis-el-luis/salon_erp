# New resources only. No guest, SQL, secrets, network, imported disk or old VM operations.
param([switch]$ResumeRegistered)
$ErrorActionPreference='Stop'
$w15Root='E:\salon-lab-w15'
$w15VBox='C:\Program Files\Oracle\VirtualBox\VBoxManage.exe'
$w15Name='salon-demo-w15-p0'
$w15Local=Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'docs\lab-w15-p0'
if((Test-Path -LiteralPath $w15Root) -and -not $ResumeRegistered){throw 'New W15 path already exists: inspect, never reuse silently'}
if($ResumeRegistered -and -not(Test-Path -LiteralPath $w15Root)){throw 'Explicit recovery requires the original new path'}
if((Get-Item -LiteralPath 'E:\' -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected drive root'}
$w15Free=(Get-PSDrive -Name E).Free
$w15OS=Get-CimInstance Win32_OperatingSystem
$w15CPU=Get-CimInstance Win32_Processor
$w15Computer=Get-CimInstance Win32_ComputerSystem
if($w15Free -lt 30GB -or $w15OS.FreePhysicalMemory -lt 3GB/1KB){throw 'Insufficient host headroom'}
$w15Initial=@(& $w15VBox list vms)
if($LASTEXITCODE -ne 0 -or (-not $ResumeRegistered -and ($w15Initial -match ('^"'+[regex]::Escape($w15Name)+'"')))){throw 'VM name collision or enumeration failure'}
$w15InitialRunning=@(& $w15VBox list runningvms)
if($LASTEXITCODE -ne 0){throw 'Cannot enumerate running VMs'}
if(-not $ResumeRegistered){[void](New-Item -ItemType Directory -Path $w15Root);[void](New-Item -ItemType Directory -Path "$w15Root\evidence")}
if(-not(Test-Path -LiteralPath $w15Local)){[void](New-Item -ItemType Directory -Path $w15Local)}
$w15Events=New-Object Collections.Generic.List[object]
$w15Id=$null
function Save-W15([string]$Name,$Data){
    if($Name -notmatch '^[a-z0-9-]+$'){throw 'Evidence name'}
    $path=Join-Path "$w15Root\evidence" "$Name.json"
    if(Test-Path -LiteralPath $path){throw 'No evidence overwrite'}
    [IO.File]::WriteAllText($path,($Data|ConvertTo-Json -Depth 15))
    [IO.File]::Copy($path,(Join-Path $w15Local "$Name.json"),$false)
}
function Invoke-W15VBox([string]$Label,[string[]]$Arguments){
    # No secret or client-controlled argument is accepted by this fixed infrastructure script.
    $si=New-Object Diagnostics.ProcessStartInfo
    $si.FileName=$w15VBox
    $si.Arguments=($Arguments|ForEach-Object {'"'+$_.Replace('"','\"')+'"'}) -join ' '
    $si.UseShellExecute=$false;$si.CreateNoWindow=$true;$si.RedirectStandardOutput=$true;$si.RedirectStandardError=$true
    $p=New-Object Diagnostics.Process;$p.StartInfo=$si
    Write-OutputToHost $Label
    [void]$p.Start();$outTask=$p.StandardOutput.ReadToEndAsync();$errTask=$p.StandardError.ReadToEndAsync()
    if(-not $p.WaitForExit(30000)){$p.Kill();throw 'Own VBoxManage process exceeded bounded timeout'}
    $out=$outTask.GetAwaiter().GetResult();$err=$errTask.GetAwaiter().GetResult()
    $r=[pscustomobject]@{label=$Label;arguments=$Arguments;exit_code=$p.ExitCode;stdout=$out;stderr=$err;utc=[DateTime]::UtcNow.ToString('o')}
    $w15Events.Add($r);Save-W15 $Label $r;return $r
}
function Write-OutputToHost([string]$Text){[Console]::WriteLine('W15: '+$Text)}
if(-not $ResumeRegistered){Save-W15 'host-preflight' ([ordered]@{utc=[DateTime]::UtcNow.ToString('o');vbox_version=(& $w15VBox --version);vbox_sha256=(Get-FileHash -LiteralPath $w15VBox -Algorithm SHA256).Hash;
    OS=$w15OS.Caption;total_memory_kib=$w15OS.TotalVisibleMemorySize;free_memory_kib=$w15OS.FreePhysicalMemory;
    CPU=$w15CPU.Name;cores=$w15CPU.NumberOfCores;logical_processors=$w15CPU.NumberOfLogicalProcessors;virtualization_firmware_reported=$w15CPU.VirtualizationFirmwareEnabled;
    hypervisor_present=$w15Computer.HypervisorPresent;E_free_bytes=$w15Free;registered_vms=$w15Initial;running_vms=$w15InitialRunning;
    new_root=$w15Root;network_permission='Owner explicitly approved temporary NAT for package provisioning; NOT enabled in this probe';
    planned_resources=@{ram_mib=3072;cpus=2;VDI_max_mib=20480;dynamic=$true};probe_resources=@{ram_mib=1024;cpus=1;disks=0;NICs=0}})}
try{
    if($ResumeRegistered){
        $previous=Get-Content -LiteralPath "$w15Root\evidence\host-preflight.json" -Raw|ConvertFrom-Json
        if((Get-FileHash -LiteralPath $w15VBox -Algorithm SHA256).Hash -ne $previous.vbox_sha256){throw 'Recovery executable differs'}
        foreach($entry in Get-ChildItem -LiteralPath $w15Root -Force -Recurse){if($entry.Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Recovery redirected path'}}
        $r=Get-Content -LiteralPath "$w15Root\evidence\create-vm.json" -Raw|ConvertFrom-Json
        $w15Initial=@($previous.registered_vms)
    }else{$r=Invoke-W15VBox 'create-vm' @('createvm','--name',$w15Name,'--ostype','Debian_64','--basefolder',"$w15Root\vm",'--register')}
    if($r.exit_code -ne 0){throw 'New VM registration failed'}
    $match=[regex]::Match($r.stdout,'UUID:\s*([0-9a-fA-F-]{36})')
    if(-not $match.Success){throw 'New generated VM UUID not recognized'}
    $w15Id=$match.Groups[1].Value
    if($ResumeRegistered){
        $registered=Invoke-W15VBox 'resume-registered-vm' @('showvminfo',$w15Id,'--machinereadable')
        if($registered.exit_code -ne 0 -or $registered.stdout -notmatch '(?m)^VMState="poweroff"\r?$' -or $registered.stdout -notmatch '(?m)^name="salon-demo-w15-p0"\r?$' -or $registered.stdout -match 'storagecontrollername|SharedFolderNameMachineMapping'){throw 'Recovery state differs from new empty registered VM'}
    }
    $arguments=@('modifyvm',$w15Id,'--memory','1024','--cpus','1','--vram','16','--graphicscontroller','vmsvga','--audio-enabled','off',
        '--clipboard-mode','disabled','--clipboard-file-transfers','disabled','--drag-and-drop','disabled','--usb-ohci','off','--usb-ehci','off','--usb-xhci','off',
        '--vrde','off','--recording','off','--autostart-enabled','off','--default-frontend','headless','--boot1','disk','--boot2','none','--boot3','none','--boot4','none','--paravirt-provider','kvm','--nested-hw-virt','off')
    foreach($i in 1..8){$arguments+=@("--nic$i",'none')}
    $r=Invoke-W15VBox 'configure-probe' $arguments
    if($r.exit_code -ne 0){throw 'New VM configuration rejected'}
    $before=Invoke-W15VBox 'vm-before-start' @('showvminfo',$w15Id,'--machinereadable')
    if($before.exit_code -ne 0 -or ([regex]::Matches($before.stdout,'(?m)^nic[1-8]="none"\r?$')).Count -ne 8 -or $before.stdout -match 'storagecontrollername|SharedFolderNameMachineMapping'){throw 'Probe isolation configuration differs'}
    $start=Invoke-W15VBox 'start-probe' @('startvm',$w15Id,'--type','headless')
    $after=Invoke-W15VBox 'vm-after-start' @('showvminfo',$w15Id,'--machinereadable')
    $booted=$start.exit_code -eq 0 -and $after.stdout -match '(?m)^VMState="running"\r?$'
    if($booted){$stop=Invoke-W15VBox 'stop-own-empty-probe' @('controlvm',$w15Id,'poweroff');if($stop.exit_code -ne 0){throw 'Own empty probe did not stop'}}
    $final=Invoke-W15VBox 'vm-final' @('showvminfo',$w15Id,'--machinereadable')
    $others=@(& $w15VBox list vms | Where-Object {$_ -notmatch ('\{'+[regex]::Escape($w15Id)+'\}')})
    if(Compare-Object ($w15Initial|Sort-Object) ($others|Sort-Object)){throw 'Other VM registration list changed'}
    $logs=@()
    foreach($f in Get-ChildItem -LiteralPath "$w15Root\vm\$w15Name\Logs" -File -Filter 'VBox*.log' -ErrorAction SilentlyContinue){
        $logs+=@{path=$f.FullName;sha256=(Get-FileHash -LiteralPath $f.FullName -Algorithm SHA256).Hash;diagnostic=@(Get-Content -LiteralPath $f.FullName | Select-String -Pattern 'VERR_|VT-x|NEM:|WHv|Hyper-V|ERROR' | ForEach-Object {$_.Line})}
    }
    Save-W15 'probe-result' ([ordered]@{status=if($booted){'hypervisor_probe_passed'}else{'blocked_hypervisor_start'};vm_name=$w15Name;vm_uuid=$w15Id;booted=$booted;logs=$logs;
        final_state=$final.stdout;other_vm_registrations_unchanged=$true;other_vm_commands_issued=0;disks_created=0;NICs_enabled=0;secrets_created=0;SQL_executed=$false;operational_authorization=$false})
    [pscustomobject]@{booted=$booted;vm_uuid=$w15Id;status=if($booted){'probe_passed'}else{'blocked'};SQL=$false;NICs=0}|ConvertTo-Json
}catch{
    Save-W15 $(if($ResumeRegistered){'probe-resume-stopped'}else{'probe-stopped'}) ([ordered]@{status='stopped';reason=$_.Exception.Message;vm_uuid=$w15Id;events_completed=@($w15Events|ForEach-Object {$_.label});SQL_executed=$false;operational_authorization=$false})
    throw
}
