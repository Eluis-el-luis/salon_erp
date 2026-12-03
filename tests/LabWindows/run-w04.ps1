. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if (Test-Path -LiteralPath "$LabRoot\evidence\LAB-W04-0001.json") { throw 'W04 already completed; rerun refused' }
if (-not (Test-Path -LiteralPath "$LabRoot\evidence\w04-prepared.json")) { throw 'W04 preparation required' }
$labStart=New-Object Diagnostics.ProcessStartInfo
$labStart.FileName=$LabPhp
$labStart.Arguments='-d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d max_execution_time=60 -d memory_limit=128M "'+$PSScriptRoot+'\w04-coordinator.php"'
$labStart.UseShellExecute=$false; $labStart.CreateNoWindow=$true
$labStart.RedirectStandardInput=$true; $labStart.RedirectStandardOutput=$true; $labStart.RedirectStandardError=$true
$labCoordinator=New-Object Diagnostics.Process; $labCoordinator.StartInfo=$labStart
[void]$labCoordinator.Start()
$labOutputTask=$labCoordinator.StandardOutput.ReadToEndAsync(); $labErrorTask=$labCoordinator.StandardError.ReadToEndAsync()
$labPayload=@{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
$labCoordinator.StandardInput.Write(($labPayload|ConvertTo-Json -Compress)); $labCoordinator.StandardInput.Close(); $labPayload.Clear()
if (-not $labCoordinator.WaitForExit(90000)) { $labCoordinator.Kill(); throw 'Owned coordinator exceeded wall timeout; own workers have independent time limits' }
$labOutput=$labOutputTask.Result; $labError=$labErrorTask.Result
if ($labCoordinator.ExitCode -ne 0 -or $labError.Length -gt 0) { throw 'W04 failed; private safe diagnostics retained; raw output suppressed' }
$labResult=$labOutput|ConvertFrom-Json
if ($labResult.status -ne 'passed') { throw 'W04 did not pass' }
$labResult|Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W04-0001.json",($labResult|ConvertTo-Json -Depth 30))
[pscustomobject]@{status=$labResult.status;run=$labResult.run;assertions=$labResult.assertions;coordinator_pid=$labResult.coordinator_pid;monitor_connection=$labResult.monitor_connection_id;observer_connection=$labResult.observer_connection_id;merma_first_a=$labResult.scenarios.merma_first.workers.A.outcome;merma_first_b=$labResult.scenarios.merma_first.workers.B.outcome;purchase_first_a=$labResult.scenarios.purchase_first.workers.A.outcome;purchase_first_b=$labResult.scenarios.purchase_first.workers.B.outcome;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
