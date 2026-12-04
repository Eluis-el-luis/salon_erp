. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w11-prepared.json") -or (Test-Path -LiteralPath "$LabRoot\evidence\LAB-W11-0001.json")) { throw 'W11 run state rejected' }
$labResult=Invoke-LabPhp "$PSScriptRoot\w11-characterize.php" @{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
if ($labResult.status -ne 'characterized' -or $labResult.classification -notin @('A','B','C')) { throw 'W11 did not characterize a supported result' }
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W11-0001.json",($labResult|ConvertTo-Json -Depth 60))
[pscustomobject]@{status=$labResult.status;classification=$labResult.classification;assertions_passed=$labResult.assertions_passed;assertions_failed=$labResult.assertions_failed;characterization_failures=$labResult.characterization_assertions_failed;difference_cents=$labResult.milestones.applied.ledger_minus_GL_cents;connections=$labResult.connections;transaction_level=$labResult.transaction_level;historical_unchanged=$labResult.historical_unchanged;ephemeral_PIN_cleared=$labResult.ephemeral_PIN_cleared;correction_performed=$labResult.correction_performed}|ConvertTo-Json -Depth 6
