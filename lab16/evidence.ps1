param(
 [ValidateSet('Services','Smoke','Results','Profile','Load')][string]$Show='Results'
)
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=[Text.Encoding]::UTF8
$root=$PSScriptRoot;$docs=Join-Path $root 'docs'
function Show-File([string]$name){
 $p=Join-Path $docs $name
 if(-not(Test-Path $p)){throw "No $name. Run verify.ps1 -Mode Full -Phase All first."}
 Get-Content -Encoding UTF8 $p
}
switch($Show){
 Services {
   docker compose -p isit-lab16-own -f (Join-Path $root 'src/docker-compose.yml') --profile full --profile app ps
   if($LASTEXITCODE -ne 0){throw 'Docker compose ps failed'}
 }
 Smoke {Show-File 'smoke.txt'}
 Results {Show-File 'run-all.txt'}
 Profile {Show-File 'profile-results.md'}
 Load {Show-File 'load-test.txt'}
}
