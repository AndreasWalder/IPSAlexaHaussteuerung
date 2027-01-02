# Run periodically on the Symcon Windows host (e.g. once a minute via Task Scheduler).
# Read-only process monitor; writes only the small local diagnostics snapshot.
param([string]$LogDirectory = 'C:\ProgramData\Symcon\logs')
$ErrorActionPreference = 'Stop'
$path = Join-Path $LogDirectory 'ips-process-health131.json'
$now = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$old = $null
if (Test-Path -LiteralPath $path) {
    try { $old = Get-Content -LiteralPath $path -Raw | ConvertFrom-Json } catch {}
}
$sample = [ordered]@{ schema = 'symcon-process131'; at = $now; state = 'not_running' }
$service = Get-CimInstance Win32_Service | Where-Object { $_.DisplayName -eq 'IP-Symcon Environment' } | Select-Object -First 1
if ($service -and $service.ProcessId -gt 0) {
    $p = Get-Process -Id $service.ProcessId -ErrorAction SilentlyContinue
    if ($p -and $p.ProcessName -eq 'ips') {
        $started = ([DateTimeOffset]$p.StartTime).ToUnixTimeSeconds()
        $cpuSeconds = [double]$p.CPU
        $sample.state = 'ok'
        $sample.pid = $p.Id
        $sample.started = $started
        $sample.privateBytes = $p.PrivateMemorySize64
        $sample.workingSetBytes = $p.WorkingSet64
        $sample.cpuSeconds = $cpuSeconds
        $sample.cpuPct = $null
        if ($old -and $old.pid -eq $p.Id -and $old.started -eq $started -and $now -gt $old.at -and $cpuSeconds -ge $old.cpuSeconds) {
            $sample.cpuPct = [Math]::Round(100 * ($cpuSeconds - $old.cpuSeconds) / (($now - $old.at) * [Environment]::ProcessorCount), 2)
        }
    }
}
$tmp = "$path.$PID.tmp"
try {
    [IO.File]::WriteAllText($tmp, ($sample | ConvertTo-Json -Compress), (New-Object Text.UTF8Encoding($false)))
    if ([IO.File]::Exists($path)) { [IO.File]::Replace($tmp, $path, $null) }
    else { [IO.File]::Move($tmp, $path) }
} finally { if (Test-Path -LiteralPath $tmp) { Remove-Item -LiteralPath $tmp -Force } }
