# Pure marker contract. No VM, file, process or network effects.
function Get-W15R1Pattern([string]$RunId,[string]$Tag,[bool]$Data=$false){
 if($RunId -notmatch '^[A-Z0-9-]{12,80}\z' -or $Tag -notmatch '^[A-Z0-9_]{1,80}\z'){throw 'Untrusted channel identity/tag'}
 $value=if($Data){'[A-Za-z0-9+/=]+'}else{'[0-9]+'}
 return '(?m)^W15R1\|'+[regex]::Escape($RunId)+'\|'+[regex]::Escape($Tag)+'\|(?<value>'+$value+')(?<ending>\r?\n)'
}
function Read-W15R1Marker([string]$Text,[string]$RunId,[string]$Tag,[bool]$Data=$false){
 $matches=[regex]::Matches($Text,(Get-W15R1Pattern $RunId $Tag $Data))
 if($matches.Count -gt 1){throw 'Duplicate channel acknowledgement; reconcile without repeating effects'}
 if($matches.Count -eq 0){return $null}
 return @{value=$matches[0].Groups['value'].Value;ending=$matches[0].Groups['ending'].Value;matched=$matches[0].Value}
}
function Get-W15R1TtyCaptureCommand([string]$RunId,[string]$Tag){
 $null=Get-W15R1Pattern $RunId $Tag $true
 return 'w15_r1_tty=$(stty -g) && w15_r1_tty64=$(printf ''%s'' "$w15_r1_tty" | base64 -w 0) && printf ''\nW15R1|'+$RunId+'|'+$Tag+'|%s\n'' "$w15_r1_tty64"'
}
function Read-W15R1TtyState([string]$Text,[string]$RunId,[string]$Tag){
 $frame=Read-W15R1Marker $Text $RunId $Tag $true;if($null -eq $frame){throw 'R1 typed TTY frame absent'}
 $bytes=[Convert]::FromBase64String($frame.value);$utf8=New-Object Text.UTF8Encoding($false,$true);$state=$utf8.GetString($bytes)
 if([Convert]::ToBase64String($utf8.GetBytes($state)) -ne $frame.value -or $state -notmatch '^[0-9a-f]+(?::[0-9a-f]+)+\z'){throw 'R1 invalid typed TTY value'}
 $parts=$state.Split(':');if($parts.Length -lt 8 -or $parts.Length -gt 64){throw 'R1 TTY field count'}
 foreach($part in $parts){if($part.Length -gt 8){throw 'R1 TTY field length'}}
 return $state
}
