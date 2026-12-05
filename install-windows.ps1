<#
    Pulse Analytics - Windows setup for a downloaded copy.

    Run after downloading/unzipping the repository:
        powershell -NoProfile -ExecutionPolicy Bypass -File install-windows.ps1

    It asks for your MySQL details, writes config/config.php, creates the
    database + tables + first administrator, installs the desktop app
    shortcuts and starts the app.
#>
$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$configFile  = Join-Path $projectRoot 'config\config.php'
$sampleFile  = Join-Path $projectRoot 'config\config.sample.php'

function Pause-Exit([int]$code) {
    Write-Host ''
    Read-Host 'Press Enter to close'
    exit $code
}

function Ask([string]$prompt, [string]$default) {
    if ($default -ne '') {
        $answer = Read-Host "$prompt [$default]"
        if ([string]::IsNullOrWhiteSpace($answer)) { return $default }
        return $answer.Trim()
    }
    do { $answer = Read-Host $prompt } while ([string]::IsNullOrWhiteSpace($answer))
    return $answer.Trim()
}

try {
    Write-Host '=============================================='
    Write-Host ' Pulse Analytics - Windows setup'
    Write-Host '=============================================='
    Write-Host ''

    # --- PHP -----------------------------------------------------------------
    $php = $null
    foreach ($candidate in @('C:\xampp\php\php.exe', 'C:\php\php.exe')) {
        if (Test-Path $candidate) { $php = $candidate; break }
    }
    if (-not $php) {
        $command = Get-Command php.exe -ErrorAction SilentlyContinue
        if ($command) { $php = $command.Source }
    }
    if (-not $php) {
        Write-Host 'PHP was not found.' -ForegroundColor Red
        Write-Host 'Install XAMPP (https://www.apachefriends.org/) so that C:\xampp\php\php.exe exists,'
        Write-Host 'then start MySQL from the XAMPP Control Panel and run this script again.'
        Pause-Exit 1
    }
    Write-Host "PHP: $php"
    & $php -v | Select-Object -First 1

    # --- Configuration -------------------------------------------------------
    if (Test-Path $configFile) {
        Write-Host ''
        Write-Host 'config/config.php already exists - keeping it.' -ForegroundColor Yellow
    } else {
        Write-Host ''
        Write-Host 'MySQL / MariaDB connection (XAMPP defaults are in brackets):'
        $dbHost = Ask 'Database host' 'localhost'
        $dbPort = Ask 'Database port' '3306'
        $dbName = Ask 'Database name' 'pulse_analytics'
        $dbUser = Ask 'Database user' 'root'
        $dbPass = Read-Host 'Database password (blank for the XAMPP default)'

        $config = Get-Content $sampleFile -Raw
        $config = $config.Replace("'host'    => 'localhost'", "'host'    => '" + $dbHost.Replace("'", "\'") + "'")
        $config = $config.Replace("'port'    => 3306", "'port'    => " + [int]$dbPort)
        $config = $config.Replace("'name'    => 'pulse_analytics'", "'name'    => '" + $dbName.Replace("'", "\'") + "'")
        $config = $config.Replace("'user'    => 'pulse_user'", "'user'    => '" + $dbUser.Replace("'", "\'") + "'")
        $config = $config.Replace("'pass'    => 'CHANGE_ME'", "'pass'    => '" + $dbPass.Replace("'", "\'") + "'")
        $config = $config.Replace("'url'      => 'https://analytics.example.com'", "'url'      => 'http://127.0.0.1:8097'")
        $config = $config.Replace("'force_https'          => true", "'force_https'          => false")
        # Write without a BOM: Windows PowerShell's UTF8 encoder adds one, and a
        # BOM in an included PHP file would be printed before the HTTP headers.
        $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
        [System.IO.File]::WriteAllText($configFile, $config, $utf8NoBom)
        Write-Host "Wrote $configFile"
    }

    # --- Database, tables, first administrator -------------------------------
    Write-Host ''
    $email = Ask 'Administrator email' 'admin@example.com'
    $name = Ask 'Administrator name' 'Administrator'
    do {
        $adminPassword = Read-Host 'Administrator password (at least 10 characters)' -AsSecureString
        $plain = [Runtime.InteropServices.Marshal]::PtrToStringAuto(
            [Runtime.InteropServices.Marshal]::SecureStringToBSTR($adminPassword))
    } while ($plain.Length -lt 10)

    Write-Host ''
    Write-Host 'Creating the database, tables and administrator...'
    & $php (Join-Path $projectRoot 'bin\install.php') "--email=$email" "--password=$plain" "--name=$name"
    if ($LASTEXITCODE -ne 0) {
        Write-Host 'Installation failed. Check that MySQL is running and the credentials are correct.' -ForegroundColor Red
        Pause-Exit 1
    }

    # --- Desktop app ---------------------------------------------------------
    Write-Host ''
    Write-Host 'Installing the desktop app shortcuts...'
    & (Join-Path $projectRoot 'desktop\install-app.ps1')

    Write-Host ''
    Write-Host 'Starting Pulse Analytics...'
    & (Join-Path $projectRoot 'desktop\launch-pulse.ps1')

    Write-Host ''
    Write-Host 'Done. Sign in with:' -ForegroundColor Green
    Write-Host "  Email:    $email"
    Write-Host "  Password: (the password you just chose)"
    Write-Host 'The app is on your Desktop and in the Start Menu.'
    Pause-Exit 0
} catch {
    Write-Host ''
    Write-Host "Setup failed: $($_.Exception.Message)" -ForegroundColor Red
    Pause-Exit 1
}
