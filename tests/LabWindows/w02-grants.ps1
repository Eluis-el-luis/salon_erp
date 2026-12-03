. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b' -or -not (Test-Path -LiteralPath "$LabRoot\evidence\w02-preflight.json")) { throw 'W02 preflight required' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w02-grants.php" @{admin=(Read-LabSecret 'admin'); provision=(Read-LabSecret 'provision')}
[IO.File]::WriteAllText("$LabRoot\evidence\w02-grants.json",($labResult|ConvertTo-Json -Depth 10))
$labResult|ConvertTo-Json -Depth 10
