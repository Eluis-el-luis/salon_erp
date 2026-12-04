. "$PSScriptRoot\common.ps1"
$labOs=Assert-LabServer
if ($labOs.uuid -ne '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b') { throw 'W01 UUID required' }
if ((Test-Path -LiteralPath "$LabRoot\evidence\LAB-W09-0001.json") -or -not (Test-Path -LiteralPath "$LabRoot\evidence\w09-prepared.json")) { throw 'W09 run state rejected' }
$labStart=New-Object Diagnostics.ProcessStartInfo
$labStart.FileName=$LabPhp
$labStart.Arguments='-d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d max_execution_time=60 -d memory_limit=128M "'+$PSScriptRoot+'\w09-coordinator.php"'
$labStart.UseShellExecute=$false; $labStart.CreateNoWindow=$true
$labStart.RedirectStandardInput=$true; $labStart.RedirectStandardOutput=$true; $labStart.RedirectStandardError=$true
$labCoordinator=New-Object Diagnostics.Process; $labCoordinator.StartInfo=$labStart
[void]$labCoordinator.Start()
$labOutputTask=$labCoordinator.StandardOutput.ReadToEndAsync(); $labErrorTask=$labCoordinator.StandardError.ReadToEndAsync()
$labPayload=@{runtime=(Read-LabSecret 'runtime');observer=(Read-LabSecret 'observer')}
$labCoordinator.StandardInput.Write(($labPayload|ConvertTo-Json -Compress)); $labCoordinator.StandardInput.Close(); $labPayload.Clear()
if (-not $labCoordinator.WaitForExit(60000)) { $labCoordinator.Kill(); throw 'Owned W09 coordinator exceeded wall timeout; workers have independent limits' }
$labOutput=$labOutputTask.Result; $labError=$labErrorTask.Result
if ($labCoordinator.ExitCode -ne 0 -or $labError.Length -gt 0) { throw 'W09 failed; safe diagnostics retained; raw output suppressed' }
$labResult=$labOutput|ConvertFrom-Json
if ($labResult.status -ne 'passed') { throw 'W09 did not pass' }
$labResult|Add-Member -NotePropertyName os -NotePropertyValue $labOs
[IO.File]::WriteAllText("$LabRoot\evidence\LAB-W09-0001.json",($labResult|ConvertTo-Json -Depth 65))
[pscustomobject]@{status=$labResult.status;assertions=$labResult.assertions;failed=$labResult.failed_assertions;coordinator_pid=$labResult.coordinator_pid;monitor_connection=$labResult.monitor_connection_id;observer_connection=$labResult.observer_connection_id;insufficient_A=$labResult.scenarios.insufficient.workers.A.outcome;insufficient_B=$labResult.scenarios.insufficient.workers.B.outcome;sufficient_A=$labResult.scenarios.sufficient.workers.A.outcome;sufficient_B=$labResult.scenarios.sufficient.workers.B.outcome;historical_unchanged=$labResult.historical_unchanged}|ConvertTo-Json
