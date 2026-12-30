<#
.SYNOPSIS
    Installs the ContiSign Agent as a Windows Service with auto-restart recovery.
.EXAMPLE
    .\install-service.ps1 -ServerUrl "https://gateway.example.com" -EnrollmentCode "ABC123-XYZ789"
.NOTES
    Run from an elevated PowerShell. Publish first:
      dotnet publish ..\ContiSign.Agent\ContiSign.Agent.csproj -c Release -o .\publish
#>
param(
    [Parameter(Mandatory = $true)][string]$ServerUrl,
    [Parameter(Mandatory = $true)][string]$EnrollmentCode,
    [string]$InstallDir = "C:\Program Files\ContiSign\Agent",
    [string]$PublishDir = "$PSScriptRoot\publish",
    [string]$ServiceName = "ContiSign.Agent"
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path $PublishDir)) {
    throw "Publish output not found at $PublishDir. Run 'dotnet publish' first (see .NOTES)."
}

Write-Host "Installing to $InstallDir ..."
New-Item -ItemType Directory -Force -Path $InstallDir | Out-Null
Copy-Item -Path "$PublishDir\*" -Destination $InstallDir -Recurse -Force

# Inject ServerUrl + EnrollmentCode into appsettings.json.
$cfgPath = Join-Path $InstallDir "appsettings.json"
$cfg = Get-Content $cfgPath -Raw | ConvertFrom-Json
$cfg.Agent.ServerUrl = $ServerUrl
$cfg.Agent.EnrollmentCode = $EnrollmentCode
$cfg | ConvertTo-Json -Depth 10 | Set-Content $cfgPath -Encoding UTF8

$exe = Join-Path $InstallDir "ContiSign.Agent.exe"

# (Re)create the service.
if (Get-Service -Name $ServiceName -ErrorAction SilentlyContinue) {
    Write-Host "Stopping existing service ..."
    Stop-Service $ServiceName -Force -ErrorAction SilentlyContinue
    sc.exe delete $ServiceName | Out-Null
    Start-Sleep -Seconds 2
}

Write-Host "Creating service ..."
# LocalSystem so it runs with no user logged in; adjust to a dedicated account if preferred.
sc.exe create $ServiceName binPath= "`"$exe`"" start= auto obj= "LocalSystem" DisplayName= "ContiSign Gateway Agent" | Out-Null
sc.exe description $ServiceName "Detecta y registra documentos PDF en ContiSign a través del servidor central." | Out-Null

# Auto-restart on failure: restart after 5s, three times, reset the counter daily.
sc.exe failure $ServiceName reset= 86400 actions= restart/5000/restart/5000/restart/5000 | Out-Null
sc.exe failureflag $ServiceName 1 | Out-Null

Write-Host "Starting service ..."
Start-Service $ServiceName
Write-Host "Done. Logs: C:\ProgramData\ContiSign\Agent\logs"
