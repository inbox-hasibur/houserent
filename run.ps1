<#
.SYNOPSIS
    Starts HouseRent on XAMPP localhost with error handling.
.EXAMPLE
    .\run.ps1
#>

try {
    $projectDir = $PSScriptRoot
    $xamppDir   = "C:\xampp"
    $htdocsLink = Join-Path $xamppDir "htdocs\houserent"
    $url        = "http://localhost/houserent/"

    if (-not (Test-Path (Join-Path $xamppDir "htdocs"))) {
        throw "XAMPP htdocs directory was not found at $xamppDir\htdocs."
    }

    if (-not (Test-Path $htdocsLink)) {
        New-Item -ItemType Junction -Path $htdocsLink -Target $projectDir -ErrorAction Stop | Out-Null
        Write-Host "Linked $htdocsLink -> $projectDir" -ForegroundColor Green
    }

    if (-not (Get-Process -Name "httpd" -ErrorAction SilentlyContinue)) {
        $apacheBat = Join-Path $xamppDir "apache_start.bat"
        if (-not (Test-Path $apacheBat)) {
            throw "Apache starter not found at $apacheBat."
        }
        Start-Process -FilePath $apacheBat -WindowStyle Hidden -ErrorAction Stop
        Start-Sleep -Seconds 2
        Write-Host "Started XAMPP Apache." -ForegroundColor Green
    }

    if (-not (Get-Process -Name "mysqld" -ErrorAction SilentlyContinue)) {
        $mysqlBat = Join-Path $xamppDir "mysql_start.bat"
        if (Test-Path $mysqlBat) {
            Start-Process -FilePath $mysqlBat -WindowStyle Hidden -ErrorAction Stop
            Start-Sleep -Seconds 2
            Write-Host "Started XAMPP MySQL." -ForegroundColor Green
        }
    }

    Start-Process $url -ErrorAction Stop
    Write-Host "HouseRent is running at $url" -ForegroundColor Cyan
} catch {
    Write-Host "Error starting HouseRent on localhost: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
