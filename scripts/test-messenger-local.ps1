<#
.SYNOPSIS
    Prueba local end-to-end para el webhook de Facebook Messenger, MUSE y GET/POST /api/reportes.
.DESCRIPTION
    Ejecuta con un solo comando:
      1) Verificación GET /api/webhooks/messenger (hub.mode, hub.verify_token, hub.challenge)
      2) POST /api/webhooks/messenger con firma HMAC-SHA256 automática (si MESSENGER_APP_SECRET está en .env):
         - Mensaje normal de consulta
         - Mensaje duplicado con el mismo mid (prueba idempotencia)
         - Mensaje que dispara escalamiento a humano por guardrails
      3) Consulta GET /api/reportes con Api-Token para confirmar persistencia.
.EXAMPLE
    .\scripts\test-messenger-local.ps1
.EXAMPLE
    .\scripts\test-messenger-local.ps1 -BaseUrl "http://127.0.0.1:8000" -EnvFile ".env"
#>
param(
    [string]$BaseUrl = 'http://127.0.0.1:8000',
    [string]$EnvFile = '.env',
    [string]$SenderId = 'psid_local_test_001'
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

function Read-DotEnv {
    param([string]$Path)

    if (-not (Test-Path $Path)) {
        throw "No se encontró el archivo de entorno: $Path"
    }

    $vars = @{}
    foreach ($line in Get-Content -Path $Path -Encoding UTF8) {
        if ($line -match '^\s*#' -or $line -match '^\s*$') {
            continue
        }
        if ($line -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$') {
            $key = $matches[1]
            $val = $matches[2].Trim()
            if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
                $val = $val.Substring(1, $val.Length - 2)
            }
            $vars[$key] = $val
        }
    }

    # Resolver referencias simples tipo ${API_TOKEN}
    foreach ($k in @($vars.Keys)) {
        $vars[$k] = [regex]::Replace($vars[$k], '\$\{([A-Za-z_][A-Za-z0-9_]*)\}', {
            param($m)
            $ref = $m.Groups[1].Value
            if ($vars.ContainsKey($ref)) { return $vars[$ref] }
            return $m.Value
        })
    }

    return $vars
}

function Get-HmacSha256Signature {
    param(
        [byte[]]$BodyBytes,
        [string]$Secret
    )

    $keyBytes = [System.Text.Encoding]::UTF8.GetBytes($Secret)
    $hmac = New-Object System.Security.Cryptography.HMACSHA256 -ArgumentList (,$keyBytes)
    try {
        $hashBytes = $hmac.ComputeHash($BodyBytes)
        $hex = -join ($hashBytes | ForEach-Object { $_.ToString('x2') })
        return "sha256=$hex"
    } finally {
        $hmac.Dispose()
    }
}

function New-MessengerPayloadJson {
    param(
        [string]$Psid,
        [string]$MessageId,
        [string]$Text
    )

    $timestampMs = [DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds()
    $payload = @{
        object = 'page'
        entry = @(
            @{
                id = 'page_local_test'
                time = $timestampMs
                messaging = @(
                    @{
                        sender = @{ id = $Psid }
                        recipient = @{ id = 'page_local_test' }
                        timestamp = $timestampMs
                        message = @{
                            mid = $MessageId
                            text = $Text
                        }
                    }
                )
            }
        )
    }

    return ($payload | ConvertTo-Json -Depth 8 -Compress)
}

function Invoke-SignedWebhookPost {
    param(
        [string]$Url,
        [string]$JsonBody,
        [string]$AppSecret
    )

    $bodyBytes = [System.Text.Encoding]::UTF8.GetBytes($JsonBody)
    $headers = @{
        'Accept' = 'application/json'
    }

    if (-not [string]::IsNullOrWhiteSpace($AppSecret)) {
        $headers['X-Hub-Signature-256'] = Get-HmacSha256Signature -BodyBytes $bodyBytes -Secret $AppSecret
    }

    $response = Invoke-WebRequest `
        -Method Post `
        -Uri $Url `
        -Headers $headers `
        -ContentType 'application/json; charset=utf-8' `
        -Body $bodyBytes `
        -UseBasicParsing

    return @{
        StatusCode = [int]$response.StatusCode
        Json = ($response.Content | ConvertFrom-Json)
    }
}

$BaseUrl = $BaseUrl.TrimEnd('/')
$envVars = Read-DotEnv -Path $EnvFile

$verifyToken = if ($envVars.ContainsKey('MESSENGER_VERIFY_TOKEN')) { $envVars['MESSENGER_VERIFY_TOKEN'] } else { '' }
$appSecret = if ($envVars.ContainsKey('MESSENGER_APP_SECRET')) { $envVars['MESSENGER_APP_SECRET'] } else { '' }
$apiToken = if ($envVars.ContainsKey('REPORTS_API_TOKEN') -and -not [string]::IsNullOrWhiteSpace($envVars['REPORTS_API_TOKEN'])) {
    $envVars['REPORTS_API_TOKEN']
} elseif ($envVars.ContainsKey('API_TOKEN')) {
    $envVars['API_TOKEN']
} else {
    ''
}
$reportsApiUrl = if ($envVars.ContainsKey('REPORTS_API_URL')) { $envVars['REPORTS_API_URL'] } else { '' }

Write-Host ''
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host " Prueba local E2E Messenger <-> MUSE ($BaseUrl)" -ForegroundColor Cyan
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host ("Firma X-Hub-Signature-256 : " + ($(if ($appSecret) { 'ACTIVA (usando MESSENGER_APP_SECRET de .env)' } else { 'DESACTIVADA (MESSENGER_APP_SECRET vacío en .env)' })))
Write-Host ("Persistencia de reportes  : " + ($(if ($reportsApiUrl) { "Externa ($reportsApiUrl)" } else { 'Interna (POST /api/reportes local)' })))
Write-Host ''

$failed = 0
$runSuffix = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$normalMid = "m_local_normal_$runSuffix"
$escalationMid = "m_local_escalate_$runSuffix"

# 1) Verificación GET /api/webhooks/messenger
Write-Host '[1/4] Verificación GET /api/webhooks/messenger...' -ForegroundColor Yellow
if ([string]::IsNullOrWhiteSpace($verifyToken)) {
    Write-Host '  FAIL: MESSENGER_VERIFY_TOKEN está vacío en .env. Define un valor antes de probar el GET de Meta.' -ForegroundColor Red
    $failed++
} else {
    $challenge = "challenge_$runSuffix"
    $encodedToken = [System.Uri]::EscapeDataString($verifyToken)
    $verifyUrl = "$BaseUrl/api/webhooks/messenger?hub.mode=subscribe&hub.verify_token=$encodedToken&hub.challenge=$challenge"

    try {
        $verifyRes = Invoke-WebRequest -Method Get -Uri $verifyUrl -UseBasicParsing
        if ([int]$verifyRes.StatusCode -eq 200 -and $verifyRes.Content.Trim() -eq $challenge) {
            Write-Host "  OK (HTTP 200): hub.challenge devuelto correctamente." -ForegroundColor Green
        } else {
            Write-Host "  FAIL: HTTP $($verifyRes.StatusCode), respuesta inesperada." -ForegroundColor Red
            $failed++
        }
    } catch {
        Write-Host "  FAIL: $($_.Exception.Message)" -ForegroundColor Red
        $failed++
    }
}

# 2a) POST mensaje normal
Write-Host "[2/4] POST mensaje normal (mid: $normalMid)..." -ForegroundColor Yellow
$normalJson = New-MessengerPayloadJson -Psid $SenderId -MessageId $normalMid -Text 'Hola MUSE, ¿cuál es su horario de atención general?'
try {
    $resNormal = Invoke-SignedWebhookPost -Url "$BaseUrl/api/webhooks/messenger" -JsonBody $normalJson -AppSecret $appSecret
    if ($resNormal.StatusCode -eq 200 -and $resNormal.Json.accepted -eq 1) {
        Write-Host "  OK (HTTP 200): accepted=$($resNormal.Json.accepted), duplicates=$($resNormal.Json.duplicates), ignored=$($resNormal.Json.ignored)" -ForegroundColor Green
    } else {
        Write-Host "  FAIL: HTTP $($resNormal.StatusCode) -> $($resNormal.Json | ConvertTo-Json -Compress)" -ForegroundColor Red
        $failed++
    }
} catch {
    Write-Host "  FAIL: $($_.Exception.Message)" -ForegroundColor Red
    $failed++
}

# 2b) POST duplicado con mismo mid (idempotencia)
Write-Host "[3/4] POST duplicado con mismo mid ($normalMid) para idempotencia..." -ForegroundColor Yellow
try {
    $resDup = Invoke-SignedWebhookPost -Url "$BaseUrl/api/webhooks/messenger" -JsonBody $normalJson -AppSecret $appSecret
    if ($resDup.StatusCode -eq 200 -and $resDup.Json.accepted -eq 0 -and $resDup.Json.duplicates -eq 1) {
        Write-Host "  OK (HTTP 200): duplicado bloqueado -> accepted=$($resDup.Json.accepted), duplicates=$($resDup.Json.duplicates)" -ForegroundColor Green
    } else {
        Write-Host "  FAIL: HTTP $($resDup.StatusCode) -> $($resDup.Json | ConvertTo-Json -Compress)" -ForegroundColor Red
        $failed++
    }
} catch {
    Write-Host "  FAIL: $($_.Exception.Message)" -ForegroundColor Red
    $failed++
}

# 2c) POST mensaje que dispara escalamiento por guardrails
Write-Host "[4/4] POST mensaje con escalamiento por guardrails (mid: $escalationMid)..." -ForegroundColor Yellow
$escalationJson = New-MessengerPayloadJson -Psid $SenderId -MessageId $escalationMid -Text 'Hola, necesito consultar mi saldo y hablar con un asesor humano.'
try {
    $resEsc = Invoke-SignedWebhookPost -Url "$BaseUrl/api/webhooks/messenger" -JsonBody $escalationJson -AppSecret $appSecret
    if ($resEsc.StatusCode -eq 200 -and $resEsc.Json.accepted -eq 1) {
        Write-Host "  OK (HTTP 200): accepted=$($resEsc.Json.accepted), duplicates=$($resEsc.Json.duplicates)" -ForegroundColor Green
    } else {
        Write-Host "  FAIL: HTTP $($resEsc.StatusCode) -> $($resEsc.Json | ConvertTo-Json -Compress)" -ForegroundColor Red
        $failed++
    }
} catch {
    Write-Host "  FAIL: $($_.Exception.Message)" -ForegroundColor Red
    $failed++
}

# 3) Verificación en GET /api/reportes
Write-Host ''
Write-Host '[Verificación] Consultando GET /api/reportes con Api-Token...' -ForegroundColor Yellow
if ([string]::IsNullOrWhiteSpace($apiToken)) {
    Write-Host '  WARN: API_TOKEN vacío en .env; no se pudo consultar GET /api/reportes.' -ForegroundColor DarkYellow
} else {
    Start-Sleep -Milliseconds 500
    $reportsEndpoint = if (-not [string]::IsNullOrWhiteSpace($reportsApiUrl)) { $reportsApiUrl } else { "$BaseUrl/api/reportes" }

    try {
        $reportsRes = Invoke-RestMethod `
            -Method Get `
            -Uri $reportsEndpoint `
            -Headers @{
                'Api-Token' = $apiToken
                'Accept' = 'application/json'
            }

        $expectedIds = @("messenger:$normalMid", "messenger:$escalationMid")
        $found = @()

        foreach ($row in @($reportsRes.data)) {
            $parsed = if ($row.data -is [string]) { $row.data | ConvertFrom-Json } else { $row.data }
            if ($null -ne $parsed -and $expectedIds -contains $parsed.request_id) {
                $found += $parsed
            }
        }

        if ($found.Count -ge 2) {
            Write-Host "  OK: Se encontraron $($found.Count) reportes nuevos en $reportsEndpoint" -ForegroundColor Green
        } else {
            Write-Host "  WARN: Se encontraron $($found.Count)/2 reportes esperados en $reportsEndpoint (revisa storage/logs/laravel.log si hubo error)." -ForegroundColor DarkYellow
            $failed++
        }

        foreach ($item in $found) {
            $m = $item.messenger
            Write-Host ("    - {0} | status={1} | escalated={2} | muse_ms={3} | messenger_ms={4} | error={5}" -f `
                $item.request_id, $m.status, $m.escalated, $m.muse_ms, $m.messenger_ms, ($(if ($m.error) { $m.error } else { 'none' })))
        }
    } catch {
        Write-Host "  FAIL al consultar reportes: $($_.Exception.Message)" -ForegroundColor Red
        $failed++
    }
}

Write-Host ''
if ($failed -eq 0) {
    Write-Host "Prueba E2E completada con éxito. Revisa el dashboard en: $BaseUrl/dashboard" -ForegroundColor Green
    exit 0
} else {
    Write-Host "Prueba E2E finalizó con $failed observación(es). Revisa los mensajes anteriores y storage/logs/laravel.log." -ForegroundColor Red
    exit 1
}

