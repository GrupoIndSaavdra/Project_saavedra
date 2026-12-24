# ==============================================================================
# Instalador de Windows Task Scheduler para Bot de Telegram - Project Saavedra
# Ejecucion recomendada (PowerShell como Administrador):
#   powershell -ExecutionPolicy Bypass -File .\tools\setup_telegram_bot.ps1 -RunAsSystem -StartNow
# ==============================================================================

param(
    [string]$PhpPath = "",
    [switch]$RunAsSystem,
    [switch]$StartNow,
    [switch]$NoGui
)

$ErrorActionPreference = "Stop"

Write-Host ""
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host "   CONFIGURANDO BOT DE TELEGRAM EN WINDOWS TASK SCHEDULER" -ForegroundColor Yellow
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host ""

# 1. Resolver ruta del proyecto
$projectDir = (Resolve-Path "$PSScriptRoot\..").Path

# 2. Detectar PHP (priorizando XAMPP en servidor local)
$php = $PhpPath
if (-not $php -or -not (Test-Path $php)) {
    $candidates = @(
        "C:\xampp\php\php.exe",
        "D:\xampp\php\php.exe",
        "C:\php\php.exe"
    )
    foreach ($cand in $candidates) {
        if (Test-Path $cand) {
            $php = $cand
            break
        }
    }
}

if (-not $php -or -not (Test-Path $php)) {
    $phpCmd = Get-Command php -ErrorAction SilentlyContinue
    if ($phpCmd) {
        $php = $phpCmd.Source
    }
}

if (-not $php -or -not (Test-Path $php)) {
    Write-Host "[ERROR] No se pudo encontrar php.exe (XAMPP o PATH)." -ForegroundColor Red
    exit 1
}

$taskName = "Saavedra_Telegram_Bot"

Write-Host "  [+] PHP Detectado: $php" -ForegroundColor Green
Write-Host "  [+] Directorio:    $projectDir" -ForegroundColor Green
Write-Host "  [+] Tarea:         $taskName" -ForegroundColor Green
Write-Host "  [+] Cuenta:        $(if ($RunAsSystem) { 'NT AUTHORITY\SYSTEM (arranca al boot sin login)' } else { 'Usuario actual' })" -ForegroundColor Green
Write-Host ""

$principalBlock = if ($RunAsSystem) {
@"
  <Principals>
    <Principal id="Author">
      <UserId>S-1-5-18</UserId>
      <RunLevel>HighestAvailable</RunLevel>
    </Principal>
  </Principals>
"@
} else {
""
}

# 3. Construir XML nativo con BootTrigger (retraso 30s), ejecucion permanente y auto-reinicio
$xml = @"
<?xml version="1.0" encoding="UTF-16"?>
<Task version="1.2" xmlns="http://schemas.microsoft.com/windows/2004/02/mit/task">
  <RegistrationInfo>
    <Description>Bot de Telegram operativo (Long Polling) para respaldos y monitoreo - Project Saavedra</Description>
    <Author>Grupo Industrial Saavedra</Author>
  </RegistrationInfo>
$principalBlock
  <Triggers>
    <BootTrigger>
      <Enabled>true</Enabled>
      <Delay>PT30S</Delay>
    </BootTrigger>
    <TimeTrigger>
      <Repetition>
        <Interval>PT5M</Interval>
        <StopAtDurationEnd>false</StopAtDurationEnd>
      </Repetition>
      <StartBoundary>2020-01-01T00:01:00</StartBoundary>
      <Enabled>true</Enabled>
    </TimeTrigger>
  </Triggers>
  <Settings>
    <MultipleInstancesPolicy>IgnoreNew</MultipleInstancesPolicy>
    <DisallowStartIfOnBatteries>false</DisallowStartIfOnBatteries>
    <StopIfGoingOnBatteries>false</StopIfGoingOnBatteries>
    <StartWhenAvailable>true</StartWhenAvailable>
    <AllowStartOnDemand>true</AllowStartOnDemand>
    <Enabled>true</Enabled>
    <Hidden>true</Hidden>
    <ExecutionTimeLimit>PT0S</ExecutionTimeLimit>
    <RestartOnFailure>
      <Interval>PT1M</Interval>
      <Count>999</Count>
    </RestartOnFailure>
  </Settings>
  <Actions Context="Author">
    <Exec>
      <Command>$php</Command>
      <Arguments>artisan telegram:bot</Arguments>
      <WorkingDirectory>$projectDir</WorkingDirectory>
    </Exec>
  </Actions>
</Task>
"@

$tempXml = Join-Path $env:TEMP "saavedra_telegram_bot_config.xml"
try {
    [System.IO.File]::WriteAllText($tempXml, $xml, [System.Text.Encoding]::Unicode)

    $output = & schtasks /create /tn $taskName /xml "$tempXml" /f 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "schtasks fallo al registrar el XML: $output"
    }

    if ($StartNow) {
        Write-Host "  [+] Iniciando tarea '$taskName' ahora mismo..." -ForegroundColor Yellow
        & schtasks /run /tn $taskName | Out-Null
    }

    Write-Host "====================================================================" -ForegroundColor Cyan
    Write-Host "  [EXITO] Tarea '$taskName' configurada correctamente." -ForegroundColor Green
    Write-Host ""
    Write-Host "  - Ejecutable:       $php artisan telegram:bot" -ForegroundColor Gray
    Write-Host "  - Arranque:         Al iniciar Windows (+30s) y watchdog cada 5 min" -ForegroundColor Gray
    Write-Host "  - Concurrencia:     IgnoreNew + lock PHP (nunca corre duplicado)" -ForegroundColor Gray
    Write-Host "  - Auto-reinicio:    Cada 1 minuto en caso de fallo" -ForegroundColor Gray
    Write-Host "  - Log del bot:      $projectDir\storage\logs\telegram_bot-*.log" -ForegroundColor Gray
    Write-Host "====================================================================" -ForegroundColor Cyan
    Write-Host ""

    if (-not $NoGui) {
        Start-Process "taskschd.msc"
    }
}
catch {
    Write-Host "[ERROR] Fallo al crear la tarea del bot de Telegram: $_" -ForegroundColor Red
    exit 1
}
finally {
    if (Test-Path $tempXml) {
        Remove-Item $tempXml -Force -ErrorAction SilentlyContinue
    }
}
