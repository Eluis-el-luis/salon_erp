. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w02-provider.php" @{admin=(Read-LabSecret 'admin'); provision=(Read-LabSecret 'provision')}
[IO.File]::WriteAllText("$LabRoot\evidence\w02-provider.json",($labResult|ConvertTo-Json -Depth 10))
$labResult|ConvertTo-Json -Depth 10
