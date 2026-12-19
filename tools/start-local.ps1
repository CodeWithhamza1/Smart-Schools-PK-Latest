$ErrorActionPreference = 'Stop'
$projectDirectory = Split-Path -Parent $PSScriptRoot
$phpExecutable = 'C:\xampp\php\php.exe'
$logDirectory = Join-Path $projectDirectory '.local-runtime\server'
New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
$listener = Get-NetTCPConnection -LocalPort 8088 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if ($listener) {
    $runningProcess = Get-CimInstance Win32_Process -Filter ('ProcessId=' + $listener.OwningProcess)
    if ($runningProcess.CommandLine -like ('*' + $projectDirectory + '*local-router.php*')) {
        Write-Output 'Application is already running: http://localhost:8088/'
        return
    }
    throw 'Port 8088 is occupied by another application.'
}
$qpdfExecutable = Join-Path $projectDirectory '.local-runtime\qpdf\bin\qpdf.exe'
if (Test-Path -LiteralPath $qpdfExecutable) { $env:SCHOOL_QPDF_BINARY = $qpdfExecutable }
$arguments = @('-d', 'upload_max_filesize=128M', '-d', 'post_max_size=128M', '-S', '127.0.0.1:8088', '-t', ('"' + $projectDirectory + '"'), ('"' + (Join-Path $PSScriptRoot 'local-router.php') + '"'))
$serverProcess = Start-Process -FilePath $phpExecutable -ArgumentList $arguments -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDirectory 'stdout.log') -RedirectStandardError (Join-Path $logDirectory 'stderr.log')
Start-Sleep -Milliseconds 500
if ($serverProcess.HasExited) { throw ('PHP failed to start. See ' + (Join-Path $logDirectory 'stderr.log')) }
$serverProcess.Id | Set-Content -LiteralPath (Join-Path $logDirectory 'server.pid')
Write-Output ('Local server started (PID ' + $serverProcess.Id + '): http://localhost:8088/')
