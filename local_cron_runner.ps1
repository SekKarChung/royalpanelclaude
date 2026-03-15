$baseUrl = "http://127.0.0.1:8080"
$cronKey = "a7b3c8d9e2f1g4h5i6j7k8l9m0n1o2p3"

$endpoints = @(
    "/core/module/client/cron/api_orders.php",
    "/core/module/client/cron/site_orders.php",
    "/core/module/client/cron/api_subscriptions.php",
    "/core/module/client/cron/site_subscriptions.php",
    "/core/module/client/cron/dripfeed.php",
    "/core/module/client/cron/refill.php",
    "/core/module/client/cron/providers.php",
    "/core/module/client/cron/currency_update.php"
)

Write-Host "Starting Local Cron Runner for RoyalPanel..." -ForegroundColor Cyan
Write-Host "Target: $baseUrl" -ForegroundColor Gray
Write-Host "Press Ctrl+C to stop.`n"

while ($true) {
    $timestamp = Get-Date -Format "HH:mm:ss"
    Write-Host "[$timestamp] Running cron jobs..." -ForegroundColor Yellow

    foreach ($ep in $endpoints) {
        # Use format operator to ensure clean string construction
        $url = "{0}{1}?key={2}" -f $baseUrl, $ep, $cronKey
        # Debug output
        # Write-Host "DEBUG: Calling $url" -ForegroundColor DarkGray
        
        try {
            $response = Invoke-WebRequest -Uri $url -Method Get -UseBasicParsing
            $status = $response.StatusCode
            if ($status -eq 200) {
                Write-Host "  Success: $ep" -ForegroundColor Green
            }
            else {
                Write-Host "  Failed ($status): $ep" -ForegroundColor Red
            }
        }
        catch {
            Write-Host "  Error: $ep - $($_.Exception.Message)" -ForegroundColor Red
        }
    }

    Write-Host "Waiting 60 seconds..." -ForegroundColor Gray
    Start-Sleep -Seconds 60
}
