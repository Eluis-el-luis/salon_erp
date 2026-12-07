# Pure marker contract. No VM, file, process or network effects.
function Get-W15R1Pattern([string]$RunId,[string]$Tag,[bool]$Data=$false){
 if($RunId -notmatch '^[A-Z0-9-]{12,80}$' -or $Tag -notmatch '^[A-Z0-9_]{1,80}$'){throw 'Untrusted channel identity/tag'}
 $value=if($Data){'[A-Za-z0-9+/=]+'}else{'[0-9]+'}
 return '(?m)^W15R1\|'+[regex]::Escape($RunId)+'\|'+[regex]::Escape($Tag)+'\|(?<value>'+$value+')(?<ending>\r?\n)'
}
function Read-W15R1Marker([string]$Text,[string]$RunId,[string]$Tag,[bool]$Data=$false){
 $matches=[regex]::Matches($Text,(Get-W15R1Pattern $RunId $Tag $Data))
 if($matches.Count -gt 1){throw 'Duplicate channel acknowledgement; reconcile without repeating effects'}
 if($matches.Count -eq 0){return $null}
 return @{value=$matches[0].Groups['value'].Value;ending=$matches[0].Groups['ending'].Value;matched=$matches[0].Value}
}
