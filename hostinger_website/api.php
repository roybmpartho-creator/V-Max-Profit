<?php
/**
 * V-Max Profit — PHP API Backend for Hostinger Shared / Business Hosting (public_html)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$configPath = __DIR__ . '/config.php';
$config = file_exists($configPath) ? require $configPath : [];

define('OFFICIAL_DEPOSIT_WALLET', '0xe59dca55642127ebac2fb92c1f0cffdfdccdd840');
define('BSC_USDT_CONTRACT', '0x55d398326f99059ff775485246999027b3197955');
define('TRANSFER_TOPIC', '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef');

$BSC_RPC_URLS = [
    'https://bsc-dataseed.binance.org/',
    'https://bsc-dataseed.bnbchain.org/',
    'https://bsc-dataseed1.defibit.io/',
    'https://bsc-dataseed1.ninicoin.io/',
    'https://bsc-rpc.publicnode.com',
];

$JWT_SECRET = (string)($config['JWT_SECRET'] ?? 'vmax_profit_jwt_secret_2026');
$ADMIN_EMAIL = strtolower(trim((string)($config['ADMIN_EMAIL'] ?? '')));
$ADMIN_PASSWORD = (string)($config['ADMIN_PASSWORD'] ?? '');

$DATA_DIR = __DIR__ . '/data';
$DATA_FILE = $DATA_DIR . '/store.json';

function defaultShareLevels(): array
{
    return [
        ['level' => 1, 'name' => 'V-Max Share Level 1', 'investmentPrice' => 15.0, 'dailyProfit' => 3.0, 'holdingDays' => 180],
        ['level' => 2, 'name' => 'V-Max Share Level 2', 'investmentPrice' => 30.0, 'dailyProfit' => 6.0, 'holdingDays' => 180],
        ['level' => 3, 'name' => 'V-Max Share Level 3', 'investmentPrice' => 60.0, 'dailyProfit' => 12.0, 'holdingDays' => 180],
        ['level' => 4, 'name' => 'V-Max Share Level 4', 'investmentPrice' => 120.0, 'dailyProfit' => 24.0, 'holdingDays' => 180],
        ['level' => 5, 'name' => 'V-Max Share Level 5', 'investmentPrice' => 240.0, 'dailyProfit' => 48.0, 'holdingDays' => 180],
        ['level' => 6, 'name' => 'V-Max Share Level 6', 'investmentPrice' => 480.0, 'dailyProfit' => 96.0, 'holdingDays' => 180],
        ['level' => 7, 'name' => 'V-Max Share Level 7', 'investmentPrice' => 960.0, 'dailyProfit' => 192.0, 'holdingDays' => 180],
        ['level' => 8, 'name' => 'V-Max Share Level 8', 'investmentPrice' => 1920.0, 'dailyProfit' => 384.0, 'holdingDays' => 180],
        ['level' => 9, 'name' => 'V-Max Share Level 9', 'investmentPrice' => 3840.0, 'dailyProfit' => 768.0, 'holdingDays' => 180],
        ['level' => 10, 'name' => 'V-Max Share Level 10', 'investmentPrice' => 7680.0, 'dailyProfit' => 1536.0, 'holdingDays' => 180],
        ['level' => 11, 'name' => 'V-Max Share Level 11', 'investmentPrice' => 10000.0, 'dailyProfit' => 2000.0, 'holdingDays' => 180],
        ['level' => 12, 'name' => 'V-Max Share Level 12', 'investmentPrice' => 50000.0, 'dailyProfit' => 10000.0, 'holdingDays' => 180],
    ];
}

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    $res = base64_decode(strtr($data, '-_', '+/'), true);
    return $res === false ? '' : $res;
}

function jwtEncode(array $payload, string $secret, int $ttlSeconds = 604800): string
{
    $header = base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload['iat'] = time();
    $payload['exp'] = time() + $ttlSeconds;
    $body = base64UrlEncode(json_encode($payload));
    $sig = base64UrlEncode(hash_hmac('sha256', "$header.$body", $secret, true));
    return "$header.$body.$sig";
}

function jwtDecode(string $token, string $secret): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$header, $body, $sig] = $parts;
    $expectedSig = base64UrlEncode(hash_hmac('sha256', "$header.$body", $secret, true));
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }
    $payload = json_decode(base64UrlDecode($body), true);
    if (!is_array($payload) || (($payload['exp'] ?? 0) < time())) {
        return null;
    }
    return $payload;
}

function getBearerToken(): ?string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';
    if (!$auth && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strtolower((string)$k) === 'authorization') {
                $auth = (string)$v;
                break;
            }
        }
    }
    if (stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }
    return null;
}

function requireAuth(string $jwtSecret): array
{
    $token = getBearerToken();
    if (!$token) {
        sendJson(401, ['success' => false, 'message' => 'Authentication token required.']);
    }
    $claims = jwtDecode($token, $jwtSecret);
    if (!$claims) {
        sendJson(401, ['success' => false, 'message' => 'Session expired. Please sign in again.']);
    }
    return $claims;
}

function requireAdmin(string $jwtSecret): array
{
    $claims = requireAuth($jwtSecret);
    if (($claims['role'] ?? '') !== 'ADMIN') {
        sendJson(403, ['success' => false, 'message' => 'Administrator access required.']);
    }
    return $claims;
}

function loadStore(string $dataDir, string $dataFile, string $adminEmail, string $adminPassword): array
{
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }

    $store = [
        'users' => [],
        'pendingRegistrations' => [],
        'transactions' => [],
        'usedTxHashes' => [],
        'spinHistory' => [],
        'holdings' => [],
        'shareLevels' => defaultShareLevels(),
    ];

    if (file_exists($dataFile)) {
        $raw = @file_get_contents($dataFile);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $store = array_merge($store, $decoded);
        }
    }

    // Normalize users map keyed by lowercase email
    $usersByEmail = [];
    foreach (($store['users'] ?? []) as $k => $u) {
        if (is_array($u) && !empty($u['email'])) {
            $usersByEmail[strtolower((string)$u['email'])] = $u;
        }
    }
    $store['users'] = $usersByEmail;

    // Prune expired pending OTP registrations
    $nowMs = (int)round(microtime(true) * 1000);
    $activePending = [];
    foreach (($store['pendingRegistrations'] ?? []) as $p) {
        if (is_array($p) && !empty($p['email']) && (($p['expiresAt'] ?? 0) > $nowMs)) {
            $activePending[strtolower((string)$p['email'])] = $p;
        }
    }
    $store['pendingRegistrations'] = $activePending;

    if (!is_array($store['shareLevels']) || count($store['shareLevels']) !== count(defaultShareLevels())) {
        $store['shareLevels'] = defaultShareLevels();
    }

    // Ensure configured Admin exists if set in config.php
    if ($adminEmail !== '' && $adminPassword !== '' && $adminPassword !== 'change_admin_password_here') {
        if (!isset($store['users'][$adminEmail])) {
            $store['users'][$adminEmail] = [
                'id' => 'ADMIN-001',
                'fullName' => 'Master Administrator',
                'email' => $adminEmail,
                'passwordHash' => password_hash($adminPassword, PASSWORD_BCRYPT),
                'country' => 'United States',
                'availableBalance' => 50000.0,
                'holdingBalance' => 0.0,
                'bonusBalance' => 0.0,
                'tier100Spins' => 0,
                'tier1000Spins' => 0,
                'totalSpinWinnings' => 0.0,
                'isEmailVerified' => true,
                'role' => 'ADMIN',
                'isBanned' => false,
                'referralCode' => 'VMAX-ADMIN1',
                'referredBy' => null,
                'createdAt' => gmdate('c'),
            ];
            saveStore($dataDir, $dataFile, $store);
        }
    }

    return $store;
}

function saveStore(string $dataDir, string $dataFile, array $store): void
{
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }

    $nowMs = (int)round(microtime(true) * 1000);
    $pendingList = [];
    foreach (($store['pendingRegistrations'] ?? []) as $p) {
        if (is_array($p) && (($p['expiresAt'] ?? 0) > $nowMs)) {
            $pendingList[] = $p;
        }
    }

    $payload = [
        'users' => array_values($store['users'] ?? []),
        'pendingRegistrations' => $pendingList,
        'usedCaptchaNonces' => array_slice(array_values($store['usedCaptchaNonces'] ?? []), -500),
        'transactions' => array_slice(array_values($store['transactions'] ?? []), -1500),
        'usedTxHashes' => array_values(array_unique(array_map('strtolower', $store['usedTxHashes'] ?? []))),
        'spinHistory' => array_slice(array_values($store['spinHistory'] ?? []), -500),
        'holdings' => array_slice(array_values($store['holdings'] ?? []), -1000),
        'shareLevels' => $store['shareLevels'] ?? defaultShareLevels(),
    ];

    $fp = @fopen($dataFile, 'c+');
    if ($fp) {
        if (flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
}

function sanitizeUser(array $user): array
{
    return [
        'id' => (string)($user['id'] ?? ''),
        'fullName' => (string)($user['fullName'] ?? ''),
        'email' => (string)($user['email'] ?? ''),
        'country' => (string)($user['country'] ?? 'United States'),
        'availableBalance' => round((float)($user['availableBalance'] ?? 0), 2),
        'holdingBalance' => round((float)($user['holdingBalance'] ?? 0), 2),
        'bonusBalance' => round((float)($user['bonusBalance'] ?? 0), 2),
        'tier100Spins' => (int)($user['tier100Spins'] ?? 0),
        'tier1000Spins' => (int)($user['tier1000Spins'] ?? 0),
        'totalSpinWinnings' => round((float)($user['totalSpinWinnings'] ?? 0), 2),
        'isEmailVerified' => (bool)($user['isEmailVerified'] ?? false),
        'role' => (string)($user['role'] ?? 'USER'),
        'isBanned' => (bool)($user['isBanned'] ?? false),
        'referralCode' => (string)($user['referralCode'] ?? ''),
        'referredBy' => $user['referredBy'] ?? null,
        'createdAt' => (string)($user['createdAt'] ?? ''),
    ];
}

function findUserKey(array $users, ?string $userId, ?string $email): ?string
{
    if ($email !== null && trim($email) !== '') {
        $k = strtolower(trim($email));
        if (isset($users[$k])) {
            return $k;
        }
    }
    if ($userId !== null && trim($userId) !== '') {
        foreach ($users as $k => $u) {
            if (($u['id'] ?? '') === $userId) {
                return $k;
            }
        }
    }
    return null;
}

// ------------------------------------------------------------------
// EMAIL OTP DELIVERY (Google Script / Brevo / Resend / SMTP SSL/TLS)
// ------------------------------------------------------------------
function curlPostJson(string $url, array $body, array $headers = [], int $timeout = 15): array
{
    $ch = curl_init($url);
    $allHeaders = array_merge(['Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_HTTPHEADER => $allHeaders,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['status' => $status, 'body' => $response, 'error' => $err];
}

function smtpReadResponse($fp): string
{
    $resp = '';
    while (($line = fgets($fp, 515)) !== false) {
        $resp .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $resp;
}

function smtpCmd($fp, string $cmd, array $expectedCodes): array
{
    fwrite($fp, $cmd . "\r\n");
    $resp = smtpReadResponse($fp);
    $code = (int)substr(trim($resp), 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        return ['ok' => false, 'error' => trim($resp) ?: 'Unexpected SMTP response'];
    }
    return ['ok' => true, 'resp' => $resp];
}

function sendViaSmtp(string $host, int $port, string $user, string $pass, string $to, string $subject, string $htmlBody): array
{
    $transport = $port === 465 ? "ssl://$host:$port" : "tcp://$host:$port";
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ],
    ]);
    $fp = @stream_socket_client($transport, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['sent' => false, 'reason' => "SMTP connect failed ($host:$port): $errstr ($errno)"];
    }
    stream_set_timeout($fp, 12);

    $greeting = smtpReadResponse($fp);
    if ((int)substr(trim($greeting), 0, 3) !== 220) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP greeting error: ' . trim($greeting)];
    }

    $serverName = $_SERVER['SERVER_NAME'] ?? 'vmaxprofit.com';
    $r = smtpCmd($fp, "EHLO $serverName", [250]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP EHLO error: ' . $r['error']];
    }

    if ($port === 587) {
        $r = smtpCmd($fp, 'STARTTLS', [220]);
        if (!$r['ok']) {
            fclose($fp);
            return ['sent' => false, 'reason' => 'SMTP STARTTLS error: ' . $r['error']];
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return ['sent' => false, 'reason' => 'SMTP TLS handshake failed'];
        }
        $r = smtpCmd($fp, "EHLO $serverName", [250]);
        if (!$r['ok']) {
            fclose($fp);
            return ['sent' => false, 'reason' => 'SMTP post-TLS EHLO error: ' . $r['error']];
        }
    }

    $r = smtpCmd($fp, 'AUTH LOGIN', [334]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP AUTH LOGIN rejected: ' . $r['error']];
    }
    $r = smtpCmd($fp, base64_encode($user), [334]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP username rejected: ' . $r['error']];
    }
    $r = smtpCmd($fp, base64_encode($pass), [235]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP password/App Password rejected: ' . $r['error']];
    }

    $r = smtpCmd($fp, "MAIL FROM:<$user>", [250]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP MAIL FROM error: ' . $r['error']];
    }
    $r = smtpCmd($fp, "RCPT TO:<$to>", [250, 251]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP RCPT TO error: ' . $r['error']];
    }
    $r = smtpCmd($fp, 'DATA', [354]);
    if (!$r['ok']) {
        fclose($fp);
        return ['sent' => false, 'reason' => 'SMTP DATA error: ' . $r['error']];
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $msg = "From: \"V-MAX\" <$user>\r\n"
        . "Reply-To: <$user>\r\n"
        . "To: <$to>\r\n"
        . "Subject: $encodedSubject\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($htmlBody));
    $msg = preg_replace('/^\./m', '..', $msg);

    fwrite($fp, $msg . "\r\n.\r\n");
    $dataResp = smtpReadResponse($fp);
    smtpCmd($fp, 'QUIT', [221, 250]);
    fclose($fp);

    if ((int)substr(trim($dataResp), 0, 3) !== 250) {
        return ['sent' => false, 'reason' => 'SMTP message send failed: ' . trim($dataResp)];
    }

    return ['sent' => true, 'provider' => "SMTP_$port"];
}

function buildOtpEmailHtml(string $fullName, string $otpCode): string
{
    $safeName = htmlspecialchars(trim($fullName) !== '' ? trim($fullName) : 'Member', ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
    $spacedOtp = implode(' ', str_split($safeOtp));

    return '<div style="margin:0;padding:24px 12px;background-color:#060A15;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:480px;margin:0 auto;background-color:#0E1730;border-radius:16px;border:1px solid #1E293B;overflow:hidden;">'
        . '<tr><td style="padding:28px 24px 22px 24px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin-bottom:22px;"><tr>'
        . '<td style="vertical-align:middle;padding-right:10px;">'
        . '<div style="width:28px;height:28px;border-radius:999px;background-color:#00B8FF;color:#FFFFFF;font-size:16px;font-weight:900;line-height:28px;text-align:center;">&#10003;</div>'
        . '</td>'
        . '<td style="vertical-align:middle;">'
        . '<div style="display:inline-block;padding:5px 12px;border-radius:4px;background:linear-gradient(90deg,#1E293B 0%,#0284C7 55%,#7C3AED 100%);background-color:#0284C7;color:#FFFFFF;font-size:18px;font-weight:900;letter-spacing:0.5px;">V-MAX</div>'
        . '</td>'
        . '</tr></table>'
        . '<div style="font-size:18px;font-weight:800;color:#FFFFFF;margin-bottom:14px;">Hi ' . $safeName . '</div>'
        . '<div style="font-size:15px;line-height:1.55;color:#CBD5E1;margin-bottom:24px;">Use this code to confirm your email address for V-MAX registration</div>'
        . '<div style="text-align:center;margin:0 auto 24px auto;">'
        . '<div style="display:inline-block;background-color:#050811;border:1px solid #172554;border-radius:10px;padding:15px 30px;font-size:28px;font-weight:800;letter-spacing:4px;color:#FFFFFF;font-family:Courier New,monospace;">'
        . $spacedOtp
        . '</div></div>'
        . '<div style="font-size:13px;line-height:1.6;color:#94A3B8;">This code will work for the next 10 minutes. If you didn\'t ask for this account, just ignore this email.</div>'
        . '</td></tr>'
        . '<tr><td style="background-color:#080D1D;border-top:1px solid #1E293B;padding:16px 24px;text-align:center;">'
        . '<div style="font-size:12px;font-weight:700;color:#38BDF8;letter-spacing:0.4px;">V-MAX Profit &bull; 24/7 Verified Security</div>'
        . '</td></tr>'
        . '</table></div>';
}

function sendOtpEmail(array $config, string $recipientEmail, string $otpCode, string $fullName = 'Member'): array
{
    $subject = "V-MAX verification code: $otpCode";
    $textBody = "Hi $fullName,\n\nUse this code to confirm your email address for V-MAX registration: $otpCode\n\nThis code will work for the next 10 minutes.";
    $htmlBody = buildOtpEmailHtml($fullName, $otpCode);

    $googleScriptUrl = trim((string)($config['GOOGLE_SCRIPT_MAIL_URL'] ?? ''));
    if ($googleScriptUrl !== '') {
        $res = curlPostJson($googleScriptUrl, [
            'to' => $recipientEmail,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => $textBody,
        ]);
        $decoded = $res['body'] ? json_decode((string)$res['body'], true) : null;
        if ($res['status'] >= 200 && $res['status'] < 300 && (!is_array($decoded) || ($decoded['ok'] ?? true) !== false)) {
            return ['sent' => true, 'provider' => 'GOOGLE_SCRIPT'];
        }
        return ['sent' => false, 'reason' => 'Google Script email relay failed: ' . ($res['error'] ?: 'HTTP ' . $res['status'])];
    }

    $brevoKey = trim((string)($config['BREVO_API_KEY'] ?? ''));
    $emailUser = trim((string)($config['EMAIL_USER'] ?? ''));
    if ($brevoKey !== '') {
        $senderEmail = ($emailUser !== '' && strpos($emailUser, 'your_') === false) ? $emailUser : 'no-reply@vmaxprofit.com';
        $res = curlPostJson(
            'https://api.brevo.com/v3/smtp/email',
            [
                'sender' => ['name' => 'V-MAX', 'email' => $senderEmail],
                'to' => [['email' => $recipientEmail]],
                'subject' => $subject,
                'htmlContent' => $htmlBody,
            ],
            ['api-key: ' . $brevoKey]
        );
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return ['sent' => true, 'provider' => 'BREVO'];
        }
        return ['sent' => false, 'reason' => 'Brevo email delivery failed (HTTP ' . $res['status'] . ').'];
    }

    $resendKey = trim((string)($config['RESEND_API_KEY'] ?? ''));
    if ($resendKey !== '') {
        $res = curlPostJson(
            'https://api.resend.com/emails',
            [
                'from' => 'V-MAX <onboarding@resend.dev>',
                'to' => [$recipientEmail],
                'subject' => $subject,
                'html' => $htmlBody,
            ],
            ['Authorization: Bearer ' . $resendKey]
        );
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return ['sent' => true, 'provider' => 'RESEND'];
        }
        return ['sent' => false, 'reason' => 'Resend email delivery failed (HTTP ' . $res['status'] . ').'];
    }

    $emailPass = preg_replace('/\s+/', '', (string)($config['EMAIL_PASS'] ?? ''));
    $emailHost = trim((string)($config['EMAIL_HOST'] ?? 'smtp.gmail.com'));
    if (
        $emailUser !== '' &&
        strpos($emailUser, 'your_') === false &&
        $emailPass !== '' &&
        $emailPass !== 'your_16_char_gmail_app_password'
    ) {
        $ports = !empty($config['EMAIL_PORT']) ? [(int)$config['EMAIL_PORT']] : [465, 587];
        $lastErr = '';
        foreach ($ports as $port) {
            $attempt = sendViaSmtp($emailHost, $port, $emailUser, $emailPass, $recipientEmail, $subject, $htmlBody);
            if ($attempt['sent']) {
                return $attempt;
            }
            $lastErr = $attempt['reason'] ?? 'Unknown SMTP error';
        }
        return ['sent' => false, 'reason' => 'Failed to deliver OTP email: ' . $lastErr];
    }

    if (!isset($config['USE_PHP_MAIL_FALLBACK']) || !empty($config['USE_PHP_MAIL_FALLBACK'])) {
        $hostDomain = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'vmaxprofit.com'));
        if ($hostDomain === '' || $hostDomain === 'localhost' || filter_var($hostDomain, FILTER_VALIDATE_IP)) {
            $hostDomain = 'vmaxprofit.com';
        }
        $fromHeader = ($emailUser !== '' && strpos($emailUser, 'your_') === false && filter_var($emailUser, FILTER_VALIDATE_EMAIL))
            ? $emailUser
            : 'no-reply@' . $hostDomain;
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "From: \"V-MAX\" <$fromHeader>\r\n"
            . "Reply-To: <$fromHeader>\r\n"
            . "X-Mailer: PHP/" . phpversion() . "\r\n";
        if (@mail($recipientEmail, $subject, $htmlBody, $headers, "-f$fromHeader")) {
            return ['sent' => true, 'provider' => 'HOSTINGER_PHP_MAIL'];
        }
    }

    return [
        'sent' => false,
        'notConfigured' => true,
        'reason' => 'Email OTP delivery is not configured yet in config.php. Add your Gmail App Password or GOOGLE_SCRIPT_MAIL_URL once to enable automatic Gmail OTPs.',
    ];
}

// ------------------------------------------------------------------
// EXACT 18-DECIMAL HEX TO USDT CONVERTER & BEP20 VERIFIER
// ------------------------------------------------------------------
function hexWeiToUsdt(string $hexData): float
{
    $clean = strtolower(preg_replace('/^0x/', '', trim($hexData)));
    $clean = preg_replace('/[^0-9a-f]/', '', $clean);
    if ($clean === '' || $clean === '0') {
        return 0.0;
    }

    $dec = '0';
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $nibble = hexdec($clean[$i]);
        $carry = $nibble;
        $newDec = '';
        for ($j = strlen($dec) - 1; $j >= 0; $j--) {
            $val = ((int)$dec[$j] * 16) + $carry;
            $newDec = (string)($val % 10) . $newDec;
            $carry = intdiv($val, 10);
        }
        while ($carry > 0) {
            $newDec = (string)($carry % 10) . $newDec;
            $carry = intdiv($carry, 10);
        }
        $dec = ltrim($newDec, '0');
        if ($dec === '') {
            $dec = '0';
        }
    }

    $dec = str_pad($dec, 19, '0', STR_PAD_LEFT);
    $whole = substr($dec, 0, -18);
    $frac = substr($dec, -18, 4);
    return (float)($whole . '.' . $frac);
}

function extractTxHash(string $input): string
{
    if (preg_match('/0x[a-fA-F0-9]{64}/', $input, $m)) {
        return strtolower($m[0]);
    }
    return strtolower(trim($input));
}

function parseBscReceipt(?array $receipt): ?array
{
    if (!is_array($receipt)) {
        return null;
    }
    if (strtolower((string)($receipt['status'] ?? '')) !== '0x1') {
        return ['valid' => false, 'message' => 'Blockchain transaction status failed (not Successful).'];
    }

    $expectedWallet = strtolower(OFFICIAL_DEPOSIT_WALLET);
    $logs = is_array($receipt['logs'] ?? null) ? $receipt['logs'] : [];
    $matchedAmount = 0.0;

    foreach ($logs as $log) {
        if (!is_array($log)) {
            continue;
        }
        $contract = strtolower((string)($log['address'] ?? ''));
        $topics = is_array($log['topics'] ?? null) ? $log['topics'] : [];
        if (
            $contract === strtolower(BSC_USDT_CONTRACT) &&
            count($topics) >= 3 &&
            strtolower((string)$topics[0]) === strtolower(TRANSFER_TOPIC)
        ) {
            $toAddress = '0x' . strtolower(substr((string)$topics[2], -40));
            if ($toAddress === $expectedWallet) {
                $matchedAmount += hexWeiToUsdt((string)($log['data'] ?? '0x0'));
            }
        }
    }

    if ($matchedAmount <= 0) {
        return [
            'valid' => false,
            'message' => 'Receiver address mismatch or not a BEP20 USDT transfer to ' . OFFICIAL_DEPOSIT_WALLET . '.',
        ];
    }
    if ($matchedAmount < 15.0) {
        return [
            'valid' => false,
            'message' => 'Minimum deposit is $15 USDT. Detected $' . number_format($matchedAmount, 2) . ' USDT.',
        ];
    }

    return ['valid' => true, 'amount' => round($matchedAmount, 2)];
}

function verifyBscUsdtTransaction(array $config, array $usedTxHashes, string $txHash, array $rpcUrls): array
{
    $cleanHash = extractTxHash($txHash);
    if (!preg_match('/^0x[a-f0-9]{64}$/', $cleanHash)) {
        return ['valid' => false, 'message' => 'Invalid TxID format. Enter a 66-character hash starting with 0x.'];
    }
    if (in_array($cleanHash, $usedTxHashes, true)) {
        return ['valid' => false, 'duplicate' => true, 'message' => 'TxID already used'];
    }

    $bscKey = trim((string)($config['BSCSCAN_API_KEY'] ?? ''));
    if ($bscKey !== '') {
        $ch = curl_init("https://api.bscscan.com/api?module=proxy&action=eth_getTransactionReceipt&txhash=$cleanHash&apikey=$bscKey");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $json = $raw ? json_decode($raw, true) : null;
        if (is_array($json) && isset($json['result']) && is_array($json['result'])) {
            $parsed = parseBscReceipt($json['result']);
            if ($parsed !== null) {
                return $parsed;
            }
        }
    }

    foreach ($rpcUrls as $rpcUrl) {
        $res = curlPostJson($rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => 'eth_getTransactionReceipt',
            'params' => [$cleanHash],
            'id' => 1,
        ], [], 10);
        $json = $res['body'] ? json_decode((string)$res['body'], true) : null;
        if (is_array($json) && isset($json['result']) && is_array($json['result'])) {
            $parsed = parseBscReceipt($json['result']);
            if ($parsed !== null) {
                return $parsed;
            }
        }
    }

    return [
        'valid' => false,
        'message' => 'Transaction not found or still confirming on BSC BEP20 network. Please wait 30 seconds and retry.',
    ];
}

// ------------------------------------------------------------------
// ROUTE RESOLUTION
// ------------------------------------------------------------------
$route = trim((string)($_GET['route'] ?? ''), '/');
if ($route === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (preg_match('#/api/(.*)$#', $uriPath, $m)) {
        $route = trim($m[1], '/');
    }
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$store = loadStore($DATA_DIR, $DATA_FILE, $ADMIN_EMAIL, $ADMIN_PASSWORD);

// 1. HEALTH & EMAIL STATUS
if ($method === 'GET' && $route === 'health') {
    sendJson(200, [
        'status' => 'ONLINE',
        'app' => 'V-Max Profit',
        'network' => 'BSC BEP20',
        'timestamp' => gmdate('c'),
    ]);
}

if ($method === 'GET' && $route === 'public/overview') {
    sendJson(200, [
        'success' => true,
        'shareLevels' => $store['shareLevels'],
    ]);
}

if ($method === 'GET' && $route === 'auth/email-status') {
    $provider = 'NOT_CONFIGURED';
    if (trim((string)($config['GOOGLE_SCRIPT_MAIL_URL'] ?? '')) !== '') {
        $provider = 'GOOGLE_SCRIPT_HTTPS';
    } elseif (trim((string)($config['BREVO_API_KEY'] ?? '')) !== '') {
        $provider = 'BREVO_HTTPS';
    } elseif (trim((string)($config['RESEND_API_KEY'] ?? '')) !== '') {
        $provider = 'RESEND_HTTPS';
    } elseif (
        trim((string)($config['EMAIL_USER'] ?? '')) !== '' &&
        strpos((string)$config['EMAIL_USER'], 'your_') === false &&
        trim((string)($config['EMAIL_PASS'] ?? '')) !== '' &&
        trim((string)$config['EMAIL_PASS']) !== 'your_16_char_gmail_app_password'
    ) {
        $provider = 'SMTP_' . ($config['EMAIL_HOST'] ?? 'smtp.gmail.com');
    } elseif (!empty($config['USE_PHP_MAIL_FALLBACK'])) {
        $provider = 'HOSTINGER_PHP_MAIL';
    }
    sendJson(200, ['ok' => true, 'emailRelayProvider' => $provider]);
}

if ($method === 'GET' && $route === 'auth/captcha') {
    $pool = [1, 2, 3, 4, 5, 6, 7, 8, 9];
    shuffle($pool);
    $chosen = array_slice($pool, 0, 3);
    $expected = $chosen;
    sort($expected, SORT_NUMERIC);

    $slots = [
        ['x' => 14, 'y' => 24, 'rot' => -8],
        ['x' => 42, 'y' => 16, 'rot' => 7],
        ['x' => 68, 'y' => 28, 'rot' => -6],
        ['x' => 26, 'y' => 60, 'rot' => 6],
        ['x' => 56, 'y' => 64, 'rot' => -7],
    ];
    shuffle($slots);

    $bubbles = [];
    for ($i = 0; $i < 3; $i++) {
        $bubbles[] = [
            'value' => $chosen[$i],
            'x' => $slots[$i]['x'],
            'y' => $slots[$i]['y'],
            'rot' => $slots[$i]['rot'],
        ];
    }
    $decoys = [
        ['x' => $slots[3]['x'], 'y' => $slots[3]['y'], 'rot' => $slots[3]['rot']],
        ['x' => $slots[4]['x'], 'y' => $slots[4]['y'], 'rot' => $slots[4]['rot']],
    ];

    $nonce = bin2hex(random_bytes(8));
    $captchaToken = jwtEncode([
        'kind' => 'quick_check',
        'expected' => array_values($expected),
        'nonce' => $nonce,
    ], $JWT_SECRET, 600);

    sendJson(200, [
        'success' => true,
        'captchaToken' => $captchaToken,
        'bubbles' => $bubbles,
        'decoys' => $decoys,
    ]);
}

// 2. AUTH: REGISTER (QUICK CHECK CAPTCHA — NO GMAIL OTP)
if ($method === 'POST' && $route === 'auth/register') {
    $body = getJsonBody();
    $fullName = trim((string)($body['fullName'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');
    $country = trim((string)($body['country'] ?? 'United States')) ?: 'United States';
    $rawRef = trim((string)($body['referralCode'] ?? ''));
    $captchaToken = (string)($body['captchaToken'] ?? '');
    $captchaAnswer = $body['captchaAnswer'] ?? [];

    if ($fullName === '' || $email === '' || $password === '') {
        sendJson(400, ['success' => false, 'message' => 'Full name, Gmail, and password are required.']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJson(400, ['success' => false, 'message' => 'Please enter a valid Gmail address.']);
    }
    if (strlen($password) < 6) {
        sendJson(400, ['success' => false, 'message' => 'Password must be at least 6 characters.']);
    }
    if (isset($store['users'][$email]) || ($ADMIN_EMAIL !== '' && $email === $ADMIN_EMAIL)) {
        sendJson(409, [
            'success' => false,
            'message' => 'An account with this Gmail already exists. Only one account per Gmail is allowed.',
        ]);
    }

    $captchaClaims = $captchaToken !== '' ? jwtDecode($captchaToken, $JWT_SECRET) : null;
    if (!is_array($captchaClaims) || ($captchaClaims['kind'] ?? '') !== 'quick_check') {
        sendJson(400, ['success' => false, 'message' => 'Please complete the Quick check captcha (smallest to largest) first.']);
    }
    $nonce = (string)($captchaClaims['nonce'] ?? '');
    $usedNonces = $store['usedCaptchaNonces'] ?? [];
    if ($nonce !== '' && in_array($nonce, $usedNonces, true)) {
        sendJson(400, ['success' => false, 'message' => 'Quick check expired. Please tap refresh and solve it again.']);
    }
    $expectedArr = array_map('intval', is_array($captchaClaims['expected'] ?? null) ? $captchaClaims['expected'] : []);
    $answerArr = array_map('intval', is_array($captchaAnswer) ? $captchaAnswer : []);
    if (count($expectedArr) !== 3 || $expectedArr !== $answerArr) {
        sendJson(400, ['success' => false, 'message' => 'Quick check incorrect. Select the numbers in order from smallest to largest.']);
    }

    if ($nonce !== '') {
        $usedNonces[] = $nonce;
        $store['usedCaptchaNonces'] = array_slice($usedNonces, -500);
    }

    $cleanedRef = null;
    if ($rawRef !== '') {
        $parts = explode('?ref=', $rawRef);
        $last = end($parts);
        $parts2 = explode('/ref/', (string)$last);
        $cleanedRef = strtoupper(trim((string)end($parts2)));
        if ($cleanedRef === '') {
            $cleanedRef = null;
        }
    }

    $newUser = [
        'id' => 'USR-' . random_int(100000, 999999),
        'fullName' => $fullName,
        'email' => $email,
        'passwordHash' => password_hash($password, PASSWORD_BCRYPT),
        'country' => $country,
        'availableBalance' => 0.0,
        'holdingBalance' => 0.0,
        'bonusBalance' => 0.0,
        'tier100Spins' => 0,
        'tier1000Spins' => 0,
        'totalSpinWinnings' => 0.0,
        'isEmailVerified' => true,
        'role' => 'USER',
        'isBanned' => false,
        'referralCode' => 'VMAX-' . random_int(100000, 999999),
        'referredBy' => $cleanedRef,
        'createdAt' => gmdate('c'),
    ];

    $store['users'][$email] = $newUser;
    saveStore($DATA_DIR, $DATA_FILE, $store);

    $token = jwtEncode(['id' => $newUser['id'], 'email' => $newUser['email'], 'role' => 'USER'], $JWT_SECRET);
    sendJson(200, [
        'success' => true,
        'message' => 'Account created successfully! Welcome to V-MAX Profit.',
        'token' => $token,
        'user' => sanitizeUser($newUser),
    ]);
}

// 5. AUTH: LOGIN
if ($method === 'POST' && $route === 'auth/login') {
    $body = getJsonBody();
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');

    if ($email === '' || $password === '') {
        sendJson(400, ['success' => false, 'message' => 'Email and password required.']);
    }

    if (
        $ADMIN_EMAIL !== '' &&
        $ADMIN_PASSWORD !== '' &&
        $ADMIN_PASSWORD !== 'change_admin_password_here' &&
        $email === $ADMIN_EMAIL &&
        hash_equals($ADMIN_PASSWORD, $password)
    ) {
        $adminUser = $store['users'][$ADMIN_EMAIL];
        $token = jwtEncode(['id' => $adminUser['id'], 'email' => $adminUser['email'], 'role' => 'ADMIN'], $JWT_SECRET);
        sendJson(200, [
            'success' => true,
            'message' => 'Welcome back, Administrator.',
            'token' => $token,
            'user' => sanitizeUser($adminUser),
        ]);
    }

    $user = $store['users'][$email] ?? null;
    if (!is_array($user)) {
        sendJson(404, ['success' => false, 'message' => 'Account not registered. No account found with this Gmail. Please register first.']);
    }
    if (!empty($user['isBanned'])) {
        sendJson(403, ['success' => false, 'message' => 'This account has been suspended.']);
    }
    if (!password_verify($password, (string)($user['passwordHash'] ?? ''))) {
        sendJson(401, ['success' => false, 'message' => 'Wrong password. Please check your password and try again.']);
    }

    $token = jwtEncode(['id' => $user['id'], 'email' => $user['email'], 'role' => $user['role'] ?? 'USER'], $JWT_SECRET);
    sendJson(200, [
        'success' => true,
        'message' => 'Welcome back, ' . $user['fullName'] . '!',
        'token' => $token,
        'user' => sanitizeUser($user),
    ]);
}

// 6. PROFILE / DASHBOARD (/api/me)
if ($method === 'GET' && $route === 'me') {
    $claims = requireAuth($JWT_SECRET);
    $key = findUserKey($store['users'], $claims['id'] ?? null, $claims['email'] ?? null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }
    $user = $store['users'][$key];

    $myReferrals = [];
    foreach ($store['users'] as $u) {
        if (!empty($u['referredBy']) && ($u['referredBy'] === $user['referralCode'] || $u['referredBy'] === $user['id'])) {
            $myReferrals[] = $u;
        }
    }

    $qualifiedCount = 0;
    $refHistory = [];
    foreach ($myReferrals as $r) {
        $hasDeposit = false;
        foreach ($store['transactions'] as $t) {
            if (($t['userId'] ?? '') === $r['id'] && ($t['type'] ?? '') === 'DEPOSIT' && ($t['status'] ?? '') === 'APPROVED') {
                $hasDeposit = true;
                break;
            }
        }
        if ($hasDeposit) {
            $qualifiedCount++;
        }
        $refHistory[] = [
            'id' => $r['id'],
            'fullName' => $r['fullName'],
            'qualified' => $hasDeposit,
            'createdAt' => $r['createdAt'] ?? '',
        ];
    }

    $refIncome = 0.0;
    $myTransactions = [];
    foreach ($store['transactions'] as $t) {
        if (($t['userId'] ?? '') === $user['id']) {
            $myTransactions[] = $t;
            if (($t['type'] ?? '') === 'REFERRAL_BONUS') {
                $refIncome += (float)($t['amount'] ?? 0);
            }
        }
    }

    $myHoldings = array_values(array_reverse(array_filter(
        $store['holdings'],
        fn ($h) => ($h['userId'] ?? '') === $user['id']
    )));

    $mySpins = array_values(array_reverse(array_slice(array_filter(
        $store['spinHistory'],
        fn ($s) => ($s['userId'] ?? '') === $user['id']
    ), -25)));

    sendJson(200, [
        'success' => true,
        'user' => sanitizeUser($user),
        'shareLevels' => $store['shareLevels'],
        'holdings' => $myHoldings,
        'referrals' => [
            'totalCount' => count($myReferrals),
            'qualifiedCount' => $qualifiedCount,
            'totalIncome' => round($refIncome, 2),
            'history' => $refHistory,
        ],
        'transactions' => array_reverse(array_slice($myTransactions, -50)),
        'spinHistory' => $mySpins,
    ]);
}

// 7. SHARE BUY & DAILY CLAIM
if ($method === 'POST' && $route === 'shares/buy') {
    $claims = requireAuth($JWT_SECRET);
    $key = findUserKey($store['users'], $claims['id'] ?? null, $claims['email'] ?? null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }
    if (!empty($store['users'][$key]['isBanned'])) {
        sendJson(403, ['success' => false, 'message' => 'Account suspended.']);
    }

    $body = getJsonBody();
    $levelNum = (int)($body['level'] ?? 0);
    $lvl = null;
    foreach ($store['shareLevels'] as $candidate) {
        if ((int)$candidate['level'] === $levelNum) {
            $lvl = $candidate;
            break;
        }
    }
    if (!$lvl) {
        sendJson(404, ['success' => false, 'message' => 'Share level not found.']);
    }

    $uid = $store['users'][$key]['id'];
    foreach ($store['holdings'] as $h) {
        if (($h['userId'] ?? '') === $uid && (int)($h['level'] ?? 0) === $levelNum && ($h['status'] ?? '') === 'ACTIVE') {
            sendJson(400, ['success' => false, 'message' => 'You already hold an active ' . $lvl['name'] . '.']);
        }
    }

    $price = (float)$lvl['investmentPrice'];
    if ((float)($store['users'][$key]['availableBalance'] ?? 0) < $price) {
        sendJson(400, [
            'success' => false,
            'message' => 'Insufficient Available Balance. Need $' . number_format($price, 2) . ' USDT.',
        ]);
    }

    $store['users'][$key]['availableBalance'] = round((float)$store['users'][$key]['availableBalance'] - $price, 2);
    $store['users'][$key]['holdingBalance'] = round((float)($store['users'][$key]['holdingBalance'] ?? 0) + $price, 2);

    $nowMs = (int)round(microtime(true) * 1000);
    $holding = [
        'id' => 'HLD-' . $nowMs . '-' . random_int(100, 999),
        'userId' => $uid,
        'level' => (int)$lvl['level'],
        'name' => (string)$lvl['name'],
        'amountInvested' => $price,
        'dailyProfit' => (float)$lvl['dailyProfit'],
        'holdingDays' => (int)$lvl['holdingDays'],
        'lastClaimAt' => $nowMs,
        'status' => 'ACTIVE',
        'createdAt' => gmdate('c'),
    ];
    $store['holdings'][] = $holding;
    $store['transactions'][] = [
        'txId' => $holding['id'],
        'userId' => $uid,
        'type' => 'SHARE_BUY',
        'amount' => $price,
        'netAmount' => $price,
        'network' => $lvl['name'],
        'status' => 'APPROVED',
        'createdAt' => gmdate('c'),
    ];
    saveStore($DATA_DIR, $DATA_FILE, $store);

    sendJson(200, [
        'success' => true,
        'message' => 'Activated ' . $lvl['name'] . '! Daily profit: +$' . number_format((float)$lvl['dailyProfit'], 2) . ' USDT.',
        'holding' => $holding,
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

if ($method === 'POST' && $route === 'shares/claim') {
    $claims = requireAuth($JWT_SECRET);
    $key = findUserKey($store['users'], $claims['id'] ?? null, $claims['email'] ?? null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }

    $body = getJsonBody();
    $holdingId = (string)($body['holdingId'] ?? '');
    $uid = $store['users'][$key]['id'];
    $holdingIdx = null;
    foreach ($store['holdings'] as $idx => $h) {
        if (($h['id'] ?? '') === $holdingId && ($h['userId'] ?? '') === $uid && ($h['status'] ?? '') === 'ACTIVE') {
            $holdingIdx = $idx;
            break;
        }
    }
    if ($holdingIdx === null) {
        sendJson(404, ['success' => false, 'message' => 'Active holding not found.']);
    }

    $nowMs = (int)round(microtime(true) * 1000);
    $lastClaim = (int)($store['holdings'][$holdingIdx]['lastClaimAt'] ?? $nowMs);
    $elapsed = $nowMs - $lastClaim;
    $oneDayMs = 86400000;
    if ($elapsed < $oneDayMs) {
        $minsLeft = (int)ceil(($oneDayMs - $elapsed) / 60000);
        $hrs = intdiv($minsLeft, 60);
        $mins = $minsLeft % 60;
        sendJson(400, ['success' => false, 'message' => "Next daily profit claim unlocks in {$hrs}h {$mins}m."]);
    }

    $levelNum = (int)$store['holdings'][$holdingIdx]['level'];
    $profit = (float)$store['holdings'][$holdingIdx]['dailyProfit'];
    foreach ($store['shareLevels'] as $lvl) {
        if ((int)$lvl['level'] === $levelNum) {
            $profit = round((float)$lvl['dailyProfit'], 2);
            break;
        }
    }

    $store['holdings'][$holdingIdx]['lastClaimAt'] = $nowMs;
    $store['users'][$key]['availableBalance'] = round((float)$store['users'][$key]['availableBalance'] + $profit, 2);
    $store['transactions'][] = [
        'txId' => 'CLM-' . $nowMs,
        'userId' => $uid,
        'type' => 'DAILY_CLAIM',
        'amount' => $profit,
        'netAmount' => $profit,
        'network' => $store['holdings'][$holdingIdx]['name'],
        'status' => 'APPROVED',
        'createdAt' => gmdate('c'),
    ];
    saveStore($DATA_DIR, $DATA_FILE, $store);

    sendJson(200, [
        'success' => true,
        'message' => 'Claimed +$' . number_format($profit, 2) . ' USDT daily profit from ' . $store['holdings'][$holdingIdx]['name'] . '!',
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

// 8. BEP20 AUTO-DEPOSIT VERIFICATION + 5% REFERRAL + LUCKY SPINS
if ($method === 'POST' && $route === 'deposit/verify-bep20') {
    $claims = requireAuth($JWT_SECRET);
    $body = getJsonBody();
    $cleanHash = extractTxHash((string)($body['txHash'] ?? ''));
    if ($cleanHash === '') {
        sendJson(400, ['success' => false, 'message' => 'TxID is required.']);
    }

    if (in_array($cleanHash, $store['usedTxHashes'], true)) {
        sendJson(409, ['success' => false, 'message' => 'TxID already used']);
    }

    $key = findUserKey($store['users'], $claims['id'] ?? ($body['userId'] ?? null), $claims['email'] ?? ($body['email'] ?? null));
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User account not found.']);
    }
    if (!empty($store['users'][$key]['isBanned'])) {
        sendJson(403, ['success' => false, 'message' => 'Account suspended.']);
    }

    $verification = verifyBscUsdtTransaction($config, $store['usedTxHashes'], $cleanHash, $BSC_RPC_URLS);
    if (empty($verification['valid'])) {
        $code = !empty($verification['duplicate']) ? 409 : 400;
        sendJson($code, ['success' => false, 'message' => $verification['message'] ?? 'Verification failed.']);
    }

    $verifiedAmount = (float)$verification['amount'];
    $store['usedTxHashes'][] = $cleanHash;
    $store['users'][$key]['availableBalance'] = round((float)$store['users'][$key]['availableBalance'] + $verifiedAmount, 2);

    if ($verifiedAmount >= 1000.0) {
        $store['users'][$key]['tier1000Spins'] = (int)($store['users'][$key]['tier1000Spins'] ?? 0) + 6;
    } elseif ($verifiedAmount >= 100.0) {
        $store['users'][$key]['tier100Spins'] = (int)($store['users'][$key]['tier100Spins'] ?? 0) + 3;
    }

    $depositTx = [
        'txId' => 'DEP-' . time() . '-' . random_int(100, 999),
        'userId' => $store['users'][$key]['id'],
        'userEmail' => $store['users'][$key]['email'],
        'type' => 'DEPOSIT',
        'amount' => $verifiedAmount,
        'netAmount' => $verifiedAmount,
        'network' => 'BSC BEP20',
        'txHash' => $cleanHash,
        'status' => 'APPROVED',
        'createdAt' => gmdate('c'),
    ];
    $store['transactions'][] = $depositTx;

    $referredBy = $store['users'][$key]['referredBy'] ?? null;
    if (!empty($referredBy)) {
        foreach ($store['users'] as $rk => $rUser) {
            if (($rUser['referralCode'] ?? '') === $referredBy || ($rUser['id'] ?? '') === $referredBy) {
                if ($rUser['id'] !== $store['users'][$key]['id']) {
                    $commission = round($verifiedAmount * 0.05, 2);
                    $store['users'][$rk]['availableBalance'] = round((float)($rUser['availableBalance'] ?? 0) + $commission, 2);
                    $store['transactions'][] = [
                        'txId' => 'REF-' . time() . '-' . random_int(100, 999),
                        'userId' => $rUser['id'],
                        'fromUserId' => $store['users'][$key]['id'],
                        'type' => 'REFERRAL_BONUS',
                        'amount' => $commission,
                        'netAmount' => $commission,
                        'network' => '5% Deposit Commission',
                        'status' => 'APPROVED',
                        'createdAt' => gmdate('c'),
                    ];
                }
                break;
            }
        }
    }

    saveStore($DATA_DIR, $DATA_FILE, $store);
    sendJson(200, [
        'success' => true,
        'message' => 'Deposit verified! +$' . number_format($verifiedAmount, 2) . ' USDT credited to your balance.',
        'deposit' => $depositTx,
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

// 9. LUCKY SPIN REWARDS
if ($method === 'POST' && $route === 'rewards/spin') {
    $claims = requireAuth($JWT_SECRET);
    $key = findUserKey($store['users'], $claims['id'] ?? null, $claims['email'] ?? null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }

    if ((int)($store['users'][$key]['tier1000Spins'] ?? 0) > 0) {
        $tier = 'TIER_1000';
        $store['users'][$key]['tier1000Spins'] = (int)$store['users'][$key]['tier1000Spins'] - 1;
        $pool = [0.90, 1.00, 9.00];
    } elseif ((int)($store['users'][$key]['tier100Spins'] ?? 0) > 0) {
        $tier = 'TIER_100';
        $store['users'][$key]['tier100Spins'] = (int)$store['users'][$key]['tier100Spins'] - 1;
        $pool = [0.09, 0.50, 0.90, 1.00];
    } else {
        sendJson(400, [
            'success' => false,
            'message' => 'Deposit $100+ USDT (3 Spins) or $1,000+ USDT (6 Spins) to unlock Lucky Spin.',
        ]);
    }

    $prizeAmount = $pool[random_int(0, count($pool) - 1)];
    $store['users'][$key]['availableBalance'] = round((float)$store['users'][$key]['availableBalance'] + $prizeAmount, 2);
    $store['users'][$key]['totalSpinWinnings'] = round((float)($store['users'][$key]['totalSpinWinnings'] ?? 0) + $prizeAmount, 2);

    $spinId = 'SPIN-' . time() . '-' . random_int(10, 99);
    $spinRecord = [
        'id' => $spinId,
        'userId' => $store['users'][$key]['id'],
        'tier' => $tier,
        'prizeAmount' => $prizeAmount,
        'createdAt' => gmdate('c'),
    ];
    $store['spinHistory'][] = $spinRecord;
    $store['transactions'][] = [
        'txId' => $spinId,
        'userId' => $store['users'][$key]['id'],
        'type' => 'SPIN_REWARD',
        'amount' => $prizeAmount,
        'netAmount' => $prizeAmount,
        'network' => 'Lucky Spin Lottery',
        'status' => 'APPROVED',
        'createdAt' => gmdate('c'),
    ];
    saveStore($DATA_DIR, $DATA_FILE, $store);

    sendJson(200, [
        'success' => true,
        'prizeAmount' => $prizeAmount,
        'message' => 'Congratulations! You won $' . number_format($prizeAmount, 2) . ' USDT!',
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

// 10. WITHDRAWAL
if ($method === 'POST' && $route === 'wallet/withdraw') {
    $claims = requireAuth($JWT_SECRET);
    $body = getJsonBody();
    $amount = (float)($body['amount'] ?? 0);
    $wallet = trim((string)($body['destinationWallet'] ?? ''));
    $wdMethod = strtoupper((string)($body['method'] ?? 'STANDARD'));

    if ($amount < 10.0) {
        sendJson(400, ['success' => false, 'message' => 'Minimum withdrawal is $10 USDT.']);
    }
    if (strpos($wallet, '0x') !== 0 || strlen($wallet) < 26) {
        sendJson(400, ['success' => false, 'message' => 'Enter your personal BEP20 USDT wallet address starting with 0x.']);
    }

    $key = findUserKey($store['users'], $claims['id'] ?? ($body['userId'] ?? null), $claims['email'] ?? ($body['email'] ?? null));
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User account not found.']);
    }
    if ((float)$store['users'][$key]['availableBalance'] < $amount) {
        sendJson(400, ['success' => false, 'message' => 'Insufficient Available Balance.']);
    }

    $isManualFree = strpos($wdMethod, 'MANUAL') !== false;
    $feePercent = $isManualFree ? 0.0 : 10.0;
    $feeAmount = round($amount * ($feePercent / 100.0), 2);
    $netAmount = round($amount - $feeAmount, 2);

    $store['users'][$key]['availableBalance'] = round((float)$store['users'][$key]['availableBalance'] - $amount, 2);
    $wdTx = [
        'txId' => 'WD-' . time(),
        'userId' => $store['users'][$key]['id'],
        'userEmail' => $store['users'][$key]['email'],
        'type' => 'WITHDRAWAL',
        'amount' => round($amount, 2),
        'feePercent' => $feePercent,
        'feeAmount' => $feeAmount,
        'netAmount' => $netAmount,
        'network' => 'BSC BEP20',
        'method' => $isManualFree ? 'Manual Payout (0% Free, 1-2 Days)' : 'Standard Fast Payout (10% Fee)',
        'walletAddress' => $wallet,
        'status' => 'PENDING',
        'createdAt' => gmdate('c'),
    ];
    $store['transactions'][] = $wdTx;
    saveStore($DATA_DIR, $DATA_FILE, $store);

    sendJson(200, [
        'success' => true,
        'message' => 'Withdrawal request submitted ($' . number_format($amount, 2) . ' USDT, Net: $' . number_format($netAmount, 2) . ' USDT). Status: Pending Admin Approval.',
        'withdrawal' => $wdTx,
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

// 11. ADMIN ENDPOINTS
if ($method === 'GET' && $route === 'admin/overview') {
    requireAdmin($JWT_SECRET);
    $usersById = [];
    foreach ($store['users'] as $u) {
        $usersById[(string)($u['id'] ?? '')] = $u;
    }

    $userList = [];
    $totalDeposited = 0.0;
    $totalHolding = 0.0;
    $pendingWdCount = 0;
    $pendingWdAmount = 0.0;
    $approvedWdAmount = 0.0;
    $activeTasksCount = 0;

    foreach ($store['users'] as $u) {
        $uid = (string)($u['id'] ?? '');
        $uDep = 0.0;
        $uWd = 0.0;
        $uClaims = 0.0;
        $uRefEarned = 0.0;
        foreach ($store['transactions'] as $t) {
            if (($t['userId'] ?? '') !== $uid) {
                continue;
            }
            $type = (string)($t['type'] ?? '');
            $amt = (float)($t['amount'] ?? 0);
            if ($type === 'DEPOSIT' && ($t['status'] ?? '') === 'APPROVED') {
                $uDep += $amt;
            } elseif ($type === 'WITHDRAWAL' && ($t['status'] ?? '') !== 'REJECTED') {
                $uWd += $amt;
            } elseif ($type === 'DAILY_CLAIM') {
                $uClaims += $amt;
            } elseif ($type === 'REFERRAL_BONUS') {
                $uRefEarned += $amt;
            }
        }
        $uTasks = 0;
        foreach ($store['holdings'] as $h) {
            if (($h['userId'] ?? '') === $uid && ($h['status'] ?? '') === 'ACTIVE') {
                $uTasks++;
            }
        }
        $uRefCount = 0;
        foreach ($store['users'] as $other) {
            if (!empty($other['referredBy']) && ($other['referredBy'] === ($u['referralCode'] ?? '') || $other['referredBy'] === $uid)) {
                $uRefCount++;
            }
        }

        $san = sanitizeUser($u);
        $san['totalDeposited'] = round($uDep, 2);
        $san['totalWithdrawn'] = round($uWd, 2);
        $san['totalClaimsEarned'] = round($uClaims, 2);
        $san['activeTasksCount'] = $uTasks;
        $san['referralCount'] = $uRefCount;
        $san['referralEarned'] = round($uRefEarned, 2);
        $userList[] = $san;
        $totalHolding += (float)($u['holdingBalance'] ?? 0);
    }

    $deposits = [];
    $withdrawals = [];
    $allTx = [];
    foreach (array_reverse($store['transactions']) as $t) {
        $uid = (string)($t['userId'] ?? '');
        $uObj = $usersById[$uid] ?? null;
        $enriched = $t;
        $enriched['userEmail'] = (string)($t['userEmail'] ?? ($uObj['email'] ?? ''));
        $enriched['userName'] = (string)($uObj['fullName'] ?? '');
        if (($t['type'] ?? '') === 'DEPOSIT') {
            $deposits[] = $enriched;
            if (($t['status'] ?? '') === 'APPROVED') {
                $totalDeposited += (float)($t['amount'] ?? 0);
            }
        } elseif (($t['type'] ?? '') === 'WITHDRAWAL') {
            $withdrawals[] = $enriched;
            if (($t['status'] ?? '') === 'PENDING') {
                $pendingWdCount++;
                $pendingWdAmount += (float)($t['amount'] ?? 0);
            } elseif (($t['status'] ?? '') === 'APPROVED') {
                $approvedWdAmount += (float)($t['amount'] ?? 0);
            }
        }
        if (count($allTx) < 250) {
            $allTx[] = $enriched;
        }
    }

    $allHoldings = [];
    foreach (array_reverse($store['holdings']) as $h) {
        $uid = (string)($h['userId'] ?? '');
        $uObj = $usersById[$uid] ?? null;
        $enrichedH = $h;
        $enrichedH['userEmail'] = (string)($uObj['email'] ?? '');
        $enrichedH['userName'] = (string)($uObj['fullName'] ?? '');
        if (($h['status'] ?? '') === 'ACTIVE') {
            $activeTasksCount++;
        }
        $allHoldings[] = $enrichedH;
    }

    sendJson(200, [
        'success' => true,
        'summary' => [
            'totalUsers' => count($userList),
            'totalDeposited' => round($totalDeposited, 2),
            'totalHolding' => round($totalHolding, 2),
            'pendingWithdrawalsCount' => $pendingWdCount,
            'pendingWithdrawalsAmount' => round($pendingWdAmount, 2),
            'approvedWithdrawalsAmount' => round($approvedWdAmount, 2),
            'activeTasksCount' => $activeTasksCount,
        ],
        'users' => $userList,
        'holdings' => $allHoldings,
        'deposits' => $deposits,
        'withdrawals' => $withdrawals,
        'transactions' => $allTx,
        'shareLevels' => $store['shareLevels'],
    ]);
}

if ($method === 'POST' && $route === 'admin/adjust-balance') {
    requireAdmin($JWT_SECRET);
    $body = getJsonBody();
    $key = findUserKey($store['users'], $body['userId'] ?? null, null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }
    if (isset($body['availableBalance']) && is_numeric($body['availableBalance'])) {
        $store['users'][$key]['availableBalance'] = round((float)$body['availableBalance'], 2);
    }
    if (isset($body['holdingBalance']) && is_numeric($body['holdingBalance'])) {
        $store['users'][$key]['holdingBalance'] = round((float)$body['holdingBalance'], 2);
    }
    if (isset($body['bonusBalance']) && is_numeric($body['bonusBalance'])) {
        $store['users'][$key]['bonusBalance'] = round((float)$body['bonusBalance'], 2);
    }
    saveStore($DATA_DIR, $DATA_FILE, $store);
    sendJson(200, [
        'success' => true,
        'message' => 'Balance updated for ' . $store['users'][$key]['id'] . '.',
        'user' => sanitizeUser($store['users'][$key]),
    ]);
}

if ($method === 'POST' && $route === 'admin/toggle-ban') {
    requireAdmin($JWT_SECRET);
    $body = getJsonBody();
    $key = findUserKey($store['users'], $body['userId'] ?? null, null);
    if ($key === null) {
        sendJson(404, ['success' => false, 'message' => 'User not found.']);
    }
    if (($store['users'][$key]['role'] ?? 'USER') === 'ADMIN') {
        sendJson(400, ['success' => false, 'message' => 'Cannot ban administrator account.']);
    }
    $nextBan = !empty($store['users'][$key]['isBanned']) ? false : true;
    $store['users'][$key]['isBanned'] = $nextBan;
    saveStore($DATA_DIR, $DATA_FILE, $store);
    sendJson(200, [
        'success' => true,
        'message' => 'User ' . $store['users'][$key]['id'] . ' is now ' . ($nextBan ? 'BANNED' : 'ACTIVE') . '.',
        'isBanned' => $nextBan,
    ]);
}

if ($method === 'POST' && $route === 'admin/withdraw/status') {
    requireAdmin($JWT_SECRET);
    $body = getJsonBody();
    $txId = (string)($body['txId'] ?? '');
    $nextStatus = strtoupper((string)($body['status'] ?? 'REJECTED')) === 'APPROVED' ? 'APPROVED' : 'REJECTED';

    $wdIdx = null;
    foreach ($store['transactions'] as $idx => $t) {
        if (($t['txId'] ?? '') === $txId && ($t['type'] ?? '') === 'WITHDRAWAL') {
            $wdIdx = $idx;
            break;
        }
    }
    if ($wdIdx === null) {
        sendJson(404, ['success' => false, 'message' => 'Withdrawal record not found.']);
    }

    if (($store['transactions'][$wdIdx]['status'] ?? '') === 'PENDING' && $nextStatus === 'REJECTED') {
        $uk = findUserKey($store['users'], $store['transactions'][$wdIdx]['userId'] ?? null, null);
        if ($uk !== null) {
            $store['users'][$uk]['availableBalance'] = round(
                (float)$store['users'][$uk]['availableBalance'] + (float)$store['transactions'][$wdIdx]['amount'],
                2
            );
        }
    }
    $store['transactions'][$wdIdx]['status'] = $nextStatus;
    saveStore($DATA_DIR, $DATA_FILE, $store);
    sendJson(200, [
        'success' => true,
        'message' => "Withdrawal $txId updated to $nextStatus.",
        'withdrawal' => $store['transactions'][$wdIdx],
    ]);
}

if ($method === 'POST' && $route === 'admin/update-level') {
    requireAdmin($JWT_SECRET);
    $body = getJsonBody();
    $levelNum = (int)($body['level'] ?? 0);
    $price = (float)($body['investmentPrice'] ?? 0);
    $profit = (float)($body['dailyProfit'] ?? -1);

    $found = false;
    foreach ($store['shareLevels'] as $idx => $lvl) {
        if ((int)$lvl['level'] === $levelNum) {
            if ($price > 0) {
                $store['shareLevels'][$idx]['investmentPrice'] = round($price, 2);
            }
            if ($profit >= 0) {
                $store['shareLevels'][$idx]['dailyProfit'] = round($profit, 2);
            }
            $found = true;
            break;
        }
    }
    if (!$found) {
        sendJson(404, ['success' => false, 'message' => 'Share level not found.']);
    }
    saveStore($DATA_DIR, $DATA_FILE, $store);
    sendJson(200, [
        'success' => true,
        'message' => "Updated V-Max Share Level $levelNum settings.",
        'shareLevels' => $store['shareLevels'],
    ]);
}

sendJson(404, ['success' => false, 'message' => 'API endpoint not found.']);
