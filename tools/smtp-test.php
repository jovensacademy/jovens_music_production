<?php
/**
 * CLI SMTP diagnostic tool (never web-accessible, never prints passwords).
 *
 * Usage:
 *   php tools/smtp-test.php --auth-only
 *   php tools/smtp-test.php
 *   php tools/smtp-test.php recipient@example.com
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

define('BOOTSTRAP_NO_HTTP', true);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$args = array_slice($argv ?? [], 1);
$authOnly = in_array('--auth-only', $args, true);
$recipientArg = null;
foreach ($args as $a) {
    if (!str_starts_with($a, '--')) {
        $recipientArg = $a;
        break;
    }
}

$auth = MailerService::health(true);
echo 'SMTP Config : ' . ($auth['configured'] ? 'CONFIGURED' : 'NOT CONFIGURED') . PHP_EOL;
echo 'SMTP Auth   : ' . ($auth['connected'] ? 'OK' : 'FAILED') . PHP_EOL;
echo 'Summary     : ' . $auth['summary'] . PHP_EOL;

if (!$auth['connected']) {
    exit(1);
}

if ($authOnly) {
    exit(0);
}

$send = MailerService::sendTestEmail($recipientArg);
echo 'Test Mail   : ' . ($send['ok'] ? 'SENT to ' . implode(', ', $send['recipients']) : 'FAILED (' . ($send['error'] ?? 'unknown') . ')') . PHP_EOL;
exit($send['ok'] ? 0 : 1);
