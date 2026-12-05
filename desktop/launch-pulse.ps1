<#
    Pulse Analytics - desktop launcher.

    Starts the private dashboard server on the loopback interface (once), waits
    until it really answers, then opens it in an app-style browser window.

    It runs with PULSE_DESKTOP_APP=1, so the dashboard uses its own long-lived
    session: sign in once and the app reopens already signed in. The website in a
    normal browser keeps the ordinary session and still asks for a login after
    signing out there.

    Every step is written to storage\logs\desktop-launch.log so a failure can be
    diagnosed instead of failing silently.

    Usage:  launch-pulse.ps1 [-ServerOnly] [-Stop]
#>
param(
    [switch]$ServerOnly,
    [switch]$Stop
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$ports       = 8097..8100
$logDir      = Join-Path $projectRoot 'storage\logs'
$logFile     = Join-Path $logDir 'desktop-launch.log'
$serverLog   = Join-Path $logDir 'desktop-server.log'
$serverOut   = Join-Path $logDir 'desktop-server.out.log'

New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Write-Log([string]$message) {
    $line = '{0} {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $message
    Add-Content -Path $logFile -Value $line -Encoding UTF8
}

function Show-Failure([string]$message) {
    Write-Log "FAILED: $message"
    try {
        Add-Type -AssemblyName System.Windows.Forms | Out-Null
        [System.Windows.Forms.MessageBox]::Show($message, 'Pulse Analytics',
            [System.Windows.Forms.MessageBoxButtons]::OK,
            [System.Windows.Forms.MessageBoxIcon]::Error) | Out-Null
    } catch {
        Write-Log 'Could not show the error dialog.'
    }
}

function Test-App([int]$port) {
    try {
        $response = Invoke-WebRequest -Uri "http://127.0.0.1:$port/login.php" -UseBasicParsing -TimeoutSec 2
        return ($response.StatusCode -eq 200 -and $response.Content -match 'Sign in|Pulse')
    } catch {
        return $false
    }
}

function Test-PortBusy([int]$port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $client.Connect('127.0.0.1', $port)
        return $true
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

function Get-PhpPath {
    foreach ($candidate in @('C:\xampp\php\php.exe', 'C:\php\php.exe')) {
        if (Test-Path $candidate) { return $candidate }
    }
    $command = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($command) { return $command.Source }
    return $null
}

function Get-AppPort {
    foreach ($port in $ports) {
        if (Test-App $port) { return $port }
    }
    return 0
}

try {
    Write-Log '--- launch requested'

    if ($Stop) {
        $stopped = 0
        foreach ($port in $ports) {
            if (-not (Test-App $port)) { continue }
            $owner = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue |
                Select-Object -First 1 -ExpandProperty OwningProcess
            if ($owner) {
                Stop-Process -Id $owner -Force -ErrorAction SilentlyContinue
                Write-Log "stopped server on port $port (pid $owner)"
                $stopped++
            }
        }
        Write-Log "stop finished ($stopped server(s))"
        exit 0
    }

    $port = Get-AppPort
    if ($port -gt 0) {
        Write-Log "reusing running server on port $port"
    } else {
        $php = Get-PhpPath
        if (-not $php) {
            Show-Failure "PHP was not found. Install XAMPP (expected C:\xampp\php\php.exe) or add php.exe to PATH."
            exit 1
        }

        $port = 0
        foreach ($candidate in $ports) {
            if (-not (Test-PortBusy $candidate)) { $port = $candidate; break }
        }
        if ($port -eq 0) {
            Show-Failure "No free port in 8097-8100. Close the other program using one of them and try again."
            exit 1
        }

        if ((Test-Path $serverLog) -and ((Get-Item $serverLog).Length -gt 1MB)) {
            Move-Item -Force $serverLog "$serverLog.old"
        }

        Write-Log "starting server with $php on port $port"
        $env:PULSE_DESKTOP_APP = '1'
        Start-Process -FilePath $php `
            -ArgumentList @('-S', "127.0.0.1:$port", '-t', 'public') `
            -WorkingDirectory $projectRoot `
            -WindowStyle Hidden `
            -RedirectStandardOutput $serverOut `
            -RedirectStandardError $serverLog | Out-Null

        $ready = $false
        for ($i = 0; $i -lt 60; $i++) {
            Start-Sleep -Milliseconds 250
            if (Test-App $port) { $ready = $true; break }
        }
        if (-not $ready) {
            $tail = ''
            if (Test-Path $serverLog) { $tail = (Get-Content $serverLog -Tail 10) -join [Environment]::NewLine }
            Show-Failure "The dashboard server did not start on port $port.`r`n`r`n$tail"
            exit 1
        }
        Write-Log "server ready on port $port"
    }

    $baseUrl = "http://127.0.0.1:$port"

    if ($ServerOnly) {
        Write-Log 'server-only mode; not opening a window'
        exit 0
    }

    $browser = @(
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
        "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
        "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe"
    ) | Where-Object { Test-Path $_ } | Select-Object -First 1

    $profileDir = Join-Path $env:LOCALAPPDATA 'PulseAnalytics\Browser'
    New-Item -ItemType Directory -Force -Path $profileDir | Out-Null

    if ($browser) {
        Write-Log "opening app window: $browser"
        Start-Process -FilePath $browser -ArgumentList @(
            "--app=$baseUrl/index.php",
            "--user-data-dir=$profileDir",
            '--no-first-run',
            '--no-default-browser-check',
            '--window-size=1500,950'
        ) | Out-Null
    } else {
        Write-Log 'no Edge/Chrome found; opening the default browser instead'
        Start-Process $baseUrl | Out-Null
    }

    Write-Log 'launch finished'
} catch {
    Show-Failure "The app could not start: $($_.Exception.Message)"
    exit 1
}
