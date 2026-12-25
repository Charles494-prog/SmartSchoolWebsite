param([Parameter(Mandatory)][string]$OldSetup, [Parameter(Mandatory)][string]$NewSetup, [string]$Evidence = 'evidence')
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName UIAutomationClient, UIAutomationTypes, System.Windows.Forms, System.Drawing
$Root = 'C:\SmartSchool'; $App = "$Root\app"; $Php = "$Root\php\php.exe"; $Db = "$App\database\database.sqlite"
$Records = Join-Path $PSScriptRoot 'records.php'
New-Item -ItemType Directory -Force $Evidence | Out-Null
$Evidence = (Resolve-Path $Evidence).Path
$script:shot = 0

function Save-Screen($name) {
    $script:shot++
    $area = [System.Windows.Forms.SystemInformation]::VirtualScreen
    $image = New-Object System.Drawing.Bitmap($area.Width, $area.Height)
    $canvas = [System.Drawing.Graphics]::FromImage($image)
    try { $canvas.CopyFromScreen($area.Location, [System.Drawing.Point]::Empty, $area.Size) } catch { Write-Host "no picture: $_" }
    $image.Save((Join-Path $Evidence ('{0:d2}-{1}.png' -f $script:shot, $name)))
    $canvas.Dispose(); $image.Dispose()
}
function Get-Windows {
    [System.Windows.Automation.AutomationElement]::RootElement.FindAll('Children', [System.Windows.Automation.Condition]::TrueCondition)
}
function Wait-Window([string[]]$titles, [int]$seconds = 300) {
    $end = (Get-Date).AddSeconds($seconds)
    while ((Get-Date) -lt $end) {
        foreach ($w in Get-Windows) { try { if ($titles -contains $w.Current.Name) { return $w } } catch { } }
        Start-Sleep -Milliseconds 500
    }
    Save-Screen 'window-not-found'
    throw "No window named: $($titles -join ', '). Open: $((Get-Windows | ForEach-Object { $_.Current.Name }) -join ' | ')"
}
function Get-Texts($window) {
    ($window.FindAll('Descendants', [System.Windows.Automation.Condition]::TrueCondition) | ForEach-Object { $_.Current.Name }) -join "`n"
}
function Push-Button($window, [string]$name) {
    foreach ($e in $window.FindAll('Descendants', [System.Windows.Automation.Condition]::TrueCondition)) {
        if (($e.Current.Name -replace '&', '') -eq $name) {
            $e.GetCurrentPattern([System.Windows.Automation.InvokePattern]::Pattern).Invoke()
            return
        }
    }
    throw "No button named $name in: $(Get-Texts $window)"
}
function Open-SmartSchool {
    Start-Process powershell.exe -ArgumentList "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$Root\SmartSchool.ps1`""
}
function Wait-Running {
    $w = Wait-Window @('SmartSchool - network', 'SmartSchool Server') 600
    if ($w.Current.Name -eq 'SmartSchool - network') { Push-Button $w 'No'; $w = Wait-Window @('SmartSchool Server') 120 }
    $url = ((Get-Content "$App\.env" | Where-Object { $_ -like 'APP_URL=*' }) -replace '^APP_URL=', '').Trim()
    for ($i = 0; $i -lt 60; $i++) {
        try { if ((Invoke-WebRequest "$url/login" -UseBasicParsing -TimeoutSec 10).StatusCode -eq 200) { return $url } } catch { }
        Start-Sleep 2
    }
    Save-Screen 'site-not-open'
    throw "The website did not open at $url"
}
function Install-Setup($file) {
    $p = Start-Process $file -ArgumentList '/S' -Wait -PassThru
    if ($p.ExitCode -ne 0) { throw "$file ended with code $($p.ExitCode)" }
}
function Invoke-Records($mode, $json = '-') {
    & $Php $Records $mode $Db $json | Tee-Object -FilePath (Join-Path $Evidence 'records.log') -Append
    if ($LASTEXITCODE -ne 0) { throw "Records check failed: $mode" }
}
function Assert($ok, $text) { if (-not $ok) { Save-Screen 'failed'; throw "FAILED: $text" }; Write-Host "PASS: $text" }

try {
    Write-Host '--- 1. Install the old public version and use it'
    Install-Setup $OldSetup
    Open-SmartSchool
    $w = Wait-Window @('SmartSchool - first-time setup')
    Save-Screen 'old-first-time-setup'
    Push-Button $w 'Continue'
    Wait-Running | Out-Null
    Save-Screen 'old-running'
    Invoke-Records 'fill'
    New-Item -ItemType Directory -Force "$App\storage\app\private\test" | Out-Null
    Set-Content "$App\storage\app\private\test\upload.txt" 'a school file'
    $before = Join-Path $Evidence 'before.json'
    Invoke-Records 'save' $before
    $key = Get-Content "$App\.env" | Where-Object { $_ -like 'APP_KEY=*' }
    $oldRoutes = (Get-FileHash "$App\routes\web.php").Hash

    Write-Host '--- 2. An update that breaks must put the old version back'
    Install-Setup $NewSetup
    Assert (Test-Path "$App\app\Console\Commands\UpdateSchool.php") 'Setup.exe replaced the program while SmartSchool was open'
    $newRoutes = (Get-FileHash "$App\routes\web.php").Hash
    Set-Content "$App\database\migrations\2099_01_01_000000_break_on_purpose.php" '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new RuntimeException("broken on purpose"); } };'
    Open-SmartSchool
    $w = Wait-Window @('SmartSchool') 600
    while ((Get-Texts $w) -notmatch 'could not finish') { Start-Sleep 1; $w = Wait-Window @('SmartSchool') 600 }
    Save-Screen 'broken-update-message'
    Assert ((Get-Texts $w) -match 'earlier version was put back') 'the message says the earlier version was put back'
    Push-Button $w 'OK'
    Wait-Running | Out-Null
    Save-Screen 'old-running-again'
    Assert ((Get-FileHash "$App\routes\web.php").Hash -eq $oldRoutes) 'the old program files are back'
    Invoke-Records 'compare' $before

    Write-Host '--- 3. The real update'
    Install-Setup $NewSetup
    Push-Location $App
    Remove-Item 'bootstrap\cache\*.php' -ErrorAction SilentlyContinue
    & $Php artisan eschool:update --hold
    $held = $LASTEXITCODE
    Pop-Location
    Assert ($held -eq 0 -and (Test-Path "$App\storage\app\private\backups\update-state.json")) 'the computer stopped right after the database step'
    Open-SmartSchool
    Wait-Running | Out-Null
    Save-Screen 'new-running'
    Assert ((Get-FileHash "$App\routes\web.php").Hash -eq $newRoutes) 'the new program files are in place'
    Assert (-not (Test-Path "$Root\previous")) 'the kept old version was cleaned up'
    Assert (-not (Test-Path "$App\database\migrations\2099_01_01_000000_break_on_purpose.php")) 'files from an earlier copy do not stay behind'
    Assert (Test-Path "$App\storage\app\private\backups\before-update-*.sqlite") 'a backup was made first'
    Assert ((Get-Content "$App\.env" | Where-Object { $_ -like 'APP_KEY=*' }) -eq $key) 'the school key is unchanged'
    Assert ((Get-Content "$App\storage\app\private\test\upload.txt") -eq 'a school file') 'school files are unchanged'
    Push-Location $App
    $status = (& $Php artisan migrate:status) -join "`n"
    Pop-Location
    Assert ($status -notmatch 'Pending') 'the database is fully up to date'
    Invoke-Records 'compare' $before
    Write-Host 'ALL PASSED'
} finally {
    Save-Screen 'last'
    Copy-Item "$App\storage\logs\*" $Evidence -Recurse -ErrorAction SilentlyContinue
}
