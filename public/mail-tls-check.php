<?php

declare(strict_types=1);

// Temporary, read-only SMTP TLS diagnostic. Remove after testing.
const CHECK_KEY = 'taqa-tls-check-9d24f3c81a6b';
const SMTP_HOST = 'smtp-relay.brevo.com';
const SMTP_PORT = 587;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function smtpReply($socket): string
{
    $reply = '';
    do {
        $line = fgets($socket, 1024);
        if ($line === false) {
            throw new RuntimeException('SMTP server closed the connection before replying.');
        }
        $reply .= $line;
    } while (isset($line[3]) && $line[3] === '-');

    return trim($reply);
}

function runCheck(): array
{
    $dns = [];
    foreach ([DNS_A, DNS_AAAA] as $type) {
        $records = @dns_get_record(SMTP_HOST, $type) ?: [];
        foreach ($records as $record) {
            $dns[] = $record['ip'] ?? $record['ipv6'] ?? '';
        }
    }

    $context = stream_context_create(['ssl' => [
        'peer_name' => SMTP_HOST,
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'capture_peer_cert' => true,
        'SNI_enabled' => true,
    ]]);

    $socket = @stream_socket_client('tcp://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        throw new RuntimeException('TCP connection failed (' . $errno . '): ' . $errstr);
    }
    stream_set_timeout($socket, 12);

    $banner = smtpReply($socket);
    fwrite($socket, "EHLO mail-check.local\r\n");
    $ehlo = smtpReply($socket);
    fwrite($socket, "STARTTLS\r\n");
    $starttls = smtpReply($socket);

    $result = [
        'host' => SMTP_HOST,
        'port' => SMTP_PORT,
        'dns_addresses' => array_values(array_unique(array_filter($dns))),
        'smtp_banner' => $banner,
        'ehlo_reply' => $ehlo,
        'starttls_reply' => $starttls,
    ];

    if (strncmp($starttls, '220', 3) !== 0) {
        fclose($socket);
        $result['tls_verified'] = false;
        $result['error'] = 'Server did not accept STARTTLS.';
        return $result;
    }

    $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
    $params = stream_context_get_params($socket);
    $certificate = $params['options']['ssl']['peer_certificate'] ?? null;
    if ($certificate) {
        $parsed = openssl_x509_parse($certificate);
        $result['certificate_subject'] = $parsed['subject'] ?? [];
        $result['certificate_issuer'] = $parsed['issuer'] ?? [];
        $result['certificate_san'] = $parsed['extensions']['subjectAltName'] ?? '';
        $result['certificate_valid_from'] = isset($parsed['validFrom_time_t']) ? gmdate('c', $parsed['validFrom_time_t']) : null;
        $result['certificate_valid_to'] = isset($parsed['validTo_time_t']) ? gmdate('c', $parsed['validTo_time_t']) : null;
    }
    $meta = stream_get_meta_data($socket);
    fclose($socket);

    $result['tls_verified'] = $crypto === true;
    if ($crypto !== true) {
        $result['error'] = $meta['crypto']['peer_certificate_chain'][0]['subject']['CN'] ?? 'TLS handshake failed; inspect the certificate subject and SAN above.';
    }

    return $result;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo '<!doctype html><meta charset="utf-8"><title>SMTP TLS check</title><h1>SMTP TLS check</h1>';
    echo '<form method="post"><label>Check key <input type="password" name="key" required></label> <button>Run check</button></form>';
    exit;
}

if (!hash_equals(CHECK_KEY, (string) ($_POST['key'] ?? ''))) {
    http_response_code(403);
    exit('Invalid check key.');
}

try {
    $output = runCheck();
} catch (Throwable $e) {
    $output = ['host' => SMTP_HOST, 'port' => SMTP_PORT, 'tls_verified' => false, 'error' => get_class($e) . ': ' . $e->getMessage()];
}

echo '<h1>SMTP TLS result</h1><pre>' . h(json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</pre>';