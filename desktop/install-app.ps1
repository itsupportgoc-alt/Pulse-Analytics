<#
    Pulse Analytics - install the desktop app for this Windows account.

    Creates the app icon and Desktop + Start Menu shortcuts. Run it again after
    moving the project folder so the shortcuts point at the new location.

    Usage:  powershell -NoProfile -ExecutionPolicy Bypass -File desktop\install-app.ps1
#>
param(
    [switch]$Uninstall
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$appName     = 'Pulse Analytics'
$iconPath    = Join-Path $projectRoot 'desktop\pulse-analytics.ico'
$scriptPath  = Join-Path $projectRoot 'desktop\launch-pulse.ps1'

$desktopDir  = [Environment]::GetFolderPath('Desktop')
$startMenu   = [Environment]::GetFolderPath('Programs')
$shortcuts   = @(
    (Join-Path $desktopDir "$appName.lnk"),
    (Join-Path $startMenu "$appName.lnk")
)

$shell = New-Object -ComObject WScript.Shell

if ($Uninstall) {
    foreach ($shortcut in $shortcuts) {
        if (Test-Path $shortcut) { Remove-Item -Force $shortcut }
    }
    Write-Host "Removed the $appName shortcuts."
    exit 0
}

if (-not (Test-Path $scriptPath)) {
    throw "Launcher not found: $scriptPath"
}

# --- App icon -------------------------------------------------------------
if (-not (Test-Path $iconPath)) {
    Add-Type -AssemblyName System.Drawing

    $size = 256
    $bitmap = New-Object System.Drawing.Bitmap($size, $size)
    $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
    $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $graphics.Clear([System.Drawing.Color]::Transparent)

    $bounds = New-Object System.Drawing.Rectangle(0, 0, $size, $size)
    $brush = New-Object System.Drawing.Drawing2D.LinearGradientBrush(
        $bounds,
        [System.Drawing.Color]::FromArgb(37, 99, 235),
        [System.Drawing.Color]::FromArgb(6, 182, 212),
        45.0
    )
    $radius = 58
    $rounded = New-Object System.Drawing.Drawing2D.GraphicsPath
    $rounded.AddArc(0, 0, $radius, $radius, 180, 90)
    $rounded.AddArc($size - $radius, 0, $radius, $radius, 270, 90)
    $rounded.AddArc($size - $radius, $size - $radius, $radius, $radius, 0, 90)
    $rounded.AddArc(0, $size - $radius, $radius, $radius, 90, 90)
    $rounded.CloseFigure()
    $graphics.FillPath($brush, $rounded)

    $pen = New-Object System.Drawing.Pen([System.Drawing.Color]::White, 16)
    $pen.StartCap = [System.Drawing.Drawing2D.LineCap]::Round
    $pen.EndCap = [System.Drawing.Drawing2D.LineCap]::Round
    $pen.LineJoin = [System.Drawing.Drawing2D.LineJoin]::Round

    $points = @(
        (New-Object System.Drawing.PointF(34, 146)),
        (New-Object System.Drawing.PointF(88, 146)),
        (New-Object System.Drawing.PointF(112, 88)),
        (New-Object System.Drawing.PointF(144, 196)),
        (New-Object System.Drawing.PointF(168, 122)),
        (New-Object System.Drawing.PointF(184, 146)),
        (New-Object System.Drawing.PointF(222, 146))
    )
    $graphics.DrawLines($pen, $points)

    $stream = New-Object System.IO.MemoryStream
    $bitmap.Save($stream, [System.Drawing.Imaging.ImageFormat]::Png)
    $png = $stream.ToArray()

    $file = [System.IO.File]::Create($iconPath)
    $writer = New-Object System.IO.BinaryWriter($file)
    $writer.Write([UInt16]0)          # reserved
    $writer.Write([UInt16]1)          # icon
    $writer.Write([UInt16]1)          # one image
    $writer.Write([Byte]0)            # width 256
    $writer.Write([Byte]0)            # height 256
    $writer.Write([Byte]0)            # palette
    $writer.Write([Byte]0)            # reserved
    $writer.Write([UInt16]1)          # planes
    $writer.Write([UInt16]32)         # bits per pixel
    $writer.Write([UInt32]$png.Length)
    $writer.Write([UInt32]22)         # image data offset
    $writer.Write($png)
    $writer.Close()

    $graphics.Dispose()
    $bitmap.Dispose()
    Write-Host "Created icon: $iconPath"
}

# --- Shortcuts ------------------------------------------------------------
foreach ($shortcut in $shortcuts) {
    $item = $shell.CreateShortcut($shortcut)
    $item.TargetPath       = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $item.Arguments        = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "' + $scriptPath + '"'
    $item.WorkingDirectory = $projectRoot
    $item.IconLocation     = "$iconPath,0"
    $item.Description      = 'Pulse Analytics dashboard (stays signed in)'
    $item.WindowStyle      = 1
    $item.Save()
    Write-Host "Created shortcut: $shortcut"
}

Write-Host "`n$appName is installed. Open it from the Desktop or the Start Menu."
