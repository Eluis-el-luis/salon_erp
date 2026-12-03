. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\LAB-W02-0001.json") { throw 'W02 already completed; rerun refused' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w02-integration.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
$labResult|Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W02-0001.json",($labResult|ConvertTo-Json -Depth 24))
[pscustomobject]@{status=$labResult.status;run=$labResult.run;assertions=$labResult.assertions;scenarios=$labResult.scenarios;connections=$labResult.connection_ids;item_id=$labResult.item_id;purchase_id=$labResult.purchase_id;merma_id=$labResult.merma_id;h01_unchanged=$labResult.h01_unchanged;foreign_keys_enforced=$labResult.foreign_keys_enforced;purchase_journal=$labResult.purchase_journal;merma_journal=$labResult.merma_journal}|ConvertTo-Json -Depth 8
