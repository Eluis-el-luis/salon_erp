$ErrorActionPreference='Stop'
$source='E:\laragon\www\salon-erp\docs\demo-06';$target='E:\laragon\www\salon-demo-202612'
$dest=Join-Path $target 'docs\demo-06'
if(Test-Path -LiteralPath $dest){throw 'Demo06 staging exists; preserve'}
foreach($path in @($target,(Join-Path $target 'storage\app\private'))){if((Get-Item -LiteralPath $path -Force).Attributes -band [IO.FileAttributes]::ReparsePoint){throw 'Redirected demo path'}}
New-Item -ItemType Directory -Path $dest|Out-Null
[IO.File]::Copy((Join-Path $source 'activate.php'),(Join-Path $dest 'activate.php'),$false)
$file=Join-Path $target 'storage\app\private\demo06-access.json';if(Test-Path -LiteralPath $file){throw 'Credential file exists'}
[IO.File]::WriteAllText($file,'')
$acl=New-Object Security.AccessControl.FileSecurity;$acl.SetAccessRuleProtection($true,$false)
foreach($sid in @([Security.Principal.WindowsIdentity]::GetCurrent().User,(New-Object Security.Principal.SecurityIdentifier('S-1-5-18')),(New-Object Security.Principal.SecurityIdentifier('S-1-5-32-544')))){$acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($sid,'FullControl','Allow')))}
Set-Acl -LiteralPath $file -AclObject $acl
'Demo06 helper staged; private access file reserved; no SQL.'
