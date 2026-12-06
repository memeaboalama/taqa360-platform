<?php

declare(strict_types=1);

/*
 * Temporary SMTP diagnostic endpoint. Remove this file after testing.
 * The access key is embedded here so no .env or command-line setup is needed.
 */

const MAIL_DIAGNOSTIC_KEY = 'taqa-mail-check-7f2c9a1d4e6b8f0c';

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Mail;

header((($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'Content-Type: text/plain' : 'Content-Type: text/html') . '; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function respond(int $status, string $message): never
{
    http_response_code($status);
    echo $message . "\n";
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Mail diagnostic</title></head><body>';
    echo '<h1>SMTP diagnostic</h1><form method="post">';
    echo '<label>Diagnostic token <input type="password" name="token" required></label><br><br>';
    echo '<label>Test recipient <input type="email" name="recipient" required></label><br><br>';
    echo '<button type="submit">Send one test email</button></form></body></html>';
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$kernel = $app->make(ConsoleKernel::class);
$kernel->bootstrap();

$expectedToken = MAIL_DIAGNOSTIC_KEY;
$providedToken = (string) ($_POST['token'] ?? '');
if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    respond(403, 'Invalid diagnostic token.');
}

$recipient = filter_var(trim((string) ($_POST['recipient'] ?? '')), FILTER_VALIDATE_EMAIL);
if ($recipient === false) {
    respond(422, 'Enter a valid recipient email address.');
}

$mailConfig = config('mail');
$mailerName = (string) config('mail.default');
$mailerConfig = $mailConfig['mailers'][$mailerName] ?? [];
$transport = (string) ($mailerConfig['transport'] ?? $mailerName);
$host = (string) ($mailerConfig['host'] ?? '');
$port = $mailerConfig['port'] ?? '';
$encryption = (string) ($mailerConfig['encryption'] ?? '');
$username = (string) ($mailerConfig['username'] ?? '');
$from = (string) ($mailConfig['from']['address'] ?? '');
$queue = (string) config('queue.default', 'unknown');
$logPath = storage_path('logs/mail-diagnostic.log');

$record = static function (string $result, ?Throwable $exception = null) use (
    $logPath, $mailerName, $transport, $host, $port, $encryption, $username, $from, $queue, $recipient
): void {
    $message = $exception ? get_class($exception) . ': ' . $exception->getMessage() : null;
    foreach ([$username, (string) config('mail.mailers.' . $mailerName . '.password', ''), (string) config('mail.mailers.' . $mailerName . '.url', '')] as $secret) {
        if ($secret !== '') {
            $message = str_replace($secret, '[REDACTED]', (string) $message);
        }
    }
    $entry = [
        'time_utc' => gmdate('c'),
        'result' => $result,
        'mailer' => $mailerName,
        'transport' => $transport,
        'host' => $host,
        'port' => $port,
        'encryption' => $encryption,
        'username_configured' => $username !== '',
        'from' => $from,
        'queue_connection' => $queue,
        'recipient' => $recipient,
        'error' => $message,
    ];
    @file_put_contents($logPath, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
};

try {
    Mail::mailer($mailerName)->raw(
        'This is a one-time SMTP diagnostic message. If you received it, SMTP accepted and delivered this test email.',
        static function ($message) use ($recipient, $from): void {
            $message->to($recipient)->subject('SMTP diagnostic test');
            if ($from !== '') {
                $message->from($from, (string) config('mail.from.name', ''));
            }
        }
    );
    $record('accepted_by_smtp');
    respond(200, 'SMTP accepted the test message. Check the recipient inbox and spam folder. Details were saved to storage/logs/mail-diagnostic.log.');
} catch (Throwable $exception) {
    $record('failed', $exception);
    respond(500, 'SMTP send failed. Check storage/logs/mail-diagnostic.log for the sanitized error and active settings.');
}
