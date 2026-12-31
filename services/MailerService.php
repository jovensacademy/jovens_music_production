<?php
/**
 * Centralized SMTP Mailer Service (powered by PHPMailer).
 *
 * Sends transactional HTML + plain-text UTF-8 emails for:
 *   1. Course Applications -> Applicant confirmation + Admin notification
 *   2. Masterclass Registrations -> Registrant confirmation + Admin notification
 *   3. Admin / CLI diagnostics -> SMTP auth check & test email
 *
 * Resilience & security contract:
 *   - Never throws uncaught exceptions; any SMTP error is caught, redacted of secrets,
 *     and logged to `logs/app.log` so DB inserts, Google Sheets sync, and 303 redirects never fail.
 *   - Strips CRLF/null bytes from headers/subjects to prevent header injection.
 *   - Escapes all dynamic strings in HTML templates via `htmlspecialchars`.
 */
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

final class MailerService
{
    /**
     * Read and normalise `.env` SMTP settings (never exposes password in public metadata).
     *
     * @return array{
     *   configured:bool,
     *   host:string,
     *   port:int,
     *   username:string,
     *   password:string,
     *   encryption:string,
     *   from_email:string,
     *   from_name:string,
     *   admin_recipients:list<string>,
     *   timeout:int,
     *   error:?string
     * }
     */
    public static function config(): array
    {
        $host = self::cleanHeader((string) env('SMTP_HOST', ''));
        $port = max(1, min(65535, env_int('SMTP_PORT', 587)));
        $username = self::cleanHeader((string) env('SMTP_USERNAME', ''));
        $password = (string) env('SMTP_PASSWORD', '');
        $encRaw = strtolower(trim((string) env('SMTP_ENCRYPTION', 'tls')));
        $encryption = in_array($encRaw, ['tls', 'starttls'], true)
            ? 'tls'
            : (in_array($encRaw, ['ssl', 'smtps'], true) ? 'ssl' : 'none');

        $fromEmail = self::cleanHeader((string) env('SMTP_FROM_EMAIL', ''));
        if ($fromEmail === '' && filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = $username;
        }
        $fromName = self::cleanHeader((string) env('SMTP_FROM_NAME', 'Jovens Academy'));
        if ($fromName === '') {
            $fromName = 'Jovens Academy';
        }

        // Parse comma/semicolon-separated ADMIN_NOTIFY_EMAIL; fall back to SMTP_FROM_EMAIL.
        $notifyRaw = (string) env('ADMIN_NOTIFY_EMAIL', '');
        $adminRecipients = self::parseEmailList($notifyRaw);
        if (!$adminRecipients && $fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $adminRecipients = [$fromEmail];
        }

        $timeout = max(3, min(25, env_int('SMTP_TIMEOUT', 10)));

        $error = null;
        if ($host === '') {
            $error = 'SMTP_HOST is not set in .env.';
        } elseif ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'SMTP_FROM_EMAIL is missing or invalid in .env.';
        }

        return [
            'configured'       => $error === null,
            'host'             => $host,
            'port'             => $port,
            'username'         => $username,
            'password'         => $password,
            'encryption'       => $encryption,
            'from_email'       => $fromEmail,
            'from_name'        => $fromName,
            'admin_recipients' => $adminRecipients,
            'timeout'          => $timeout,
            'error'            => $error,
        ];
    }

    /**
     * Send both the User Confirmation email and Admin Notification email for a submission.
     * Reuses a single keep-alive SMTP session so sending two messages requires only one TLS handshake.
     *
     * @param 'masterclass'|'course' $type
     * @param array<string,mixed>    $data Validated submission data from validate_*()
     * @return array{user_ok:bool,admin_ok:bool,skipped:bool,errors:array<string,string>}
     */
    public static function sendSubmissionEmails(string $type, int $id, array $data, ?string $createdAtUtc = null): array
    {
        $cfg = self::config();
        if (!$cfg['configured']) {
            self::logInfo('smtp skipped (unconfigured)', ['type' => $type, 'id' => $id, 'reason' => $cfg['error']]);
            return [
                'user_ok'  => false,
                'admin_ok' => false,
                'skipped'  => true,
                'errors'   => ['config' => (string) $cfg['error']],
            ];
        }

        $createdUtc = $createdAtUtc ?? now_utc();
        $messages = $type === 'masterclass'
            ? self::buildMasterclassEmails($id, $data, $createdUtc, $cfg)
            : self::buildCourseEmails($id, $data, $createdUtc, $cfg);

        $errors = [];
        $userOk = false;
        $adminOk = false;
        $mailer = null;

        try {
            $mailer = self::createMailer($cfg, true);

            // 1. User confirmation email
            $uRes = self::deliver($mailer, $cfg, $messages['user'], $type . '.user_confirm', $id);
            $userOk = $uRes['ok'];
            if (!$userOk && $uRes['error'] !== null) {
                $errors['user'] = $uRes['error'];
            }

            // 2. Admin notification email
            if ($cfg['admin_recipients']) {
                $aRes = self::deliver($mailer, $cfg, $messages['admin'], $type . '.admin_notify', $id);
                $adminOk = $aRes['ok'];
                if (!$adminOk && $aRes['error'] !== null) {
                    $errors['admin'] = $aRes['error'];
                }
            } else {
                $errors['admin'] = 'No valid ADMIN_NOTIFY_EMAIL or SMTP_FROM_EMAIL configured.';
                log_app_error('smtp admin notify skipped: no recipient', ['type' => $type, 'id' => $id]);
            }
        } catch (Throwable $e) {
            $safeErr = self::redact($e->getMessage(), $cfg['password']);
            $errors['exception'] = $safeErr;
            log_app_error('smtp batch exception', ['type' => $type, 'id' => $id, 'error' => $safeErr]);
        } finally {
            if ($mailer instanceof PHPMailer) {
                try {
                    $mailer->smtpClose();
                } catch (Throwable) {
                }
            }
        }

        return [
            'user_ok'  => $userOk,
            'admin_ok' => $adminOk,
            'skipped'  => false,
            'errors'   => $errors,
        ];
    }

    /**
     * Check SMTP configuration and optionally perform a live SMTP AUTH handshake (without sending an email).
     *
     * @return array{configured:bool,connected:bool,summary:string,error:?string}
     */
    public static function health(bool $verifyAuth = false): array
    {
        $cfg = self::config();
        if (!$cfg['configured']) {
            return [
                'configured' => false,
                'connected'  => false,
                'summary'    => (string) $cfg['error'],
                'error'      => $cfg['error'],
            ];
        }

        $adminList = $cfg['admin_recipients'] ? implode(', ', $cfg['admin_recipients']) : 'none';
        $baseSummary = sprintf(
            '%s:%d (%s) · From: %s · Admin alerts: %s',
            $cfg['host'],
            $cfg['port'],
            strtoupper($cfg['encryption']),
            $cfg['from_email'],
            $adminList
        );

        if (!$verifyAuth) {
            return [
                'configured' => true,
                'connected'  => true,
                'summary'    => $baseSummary,
                'error'      => null,
            ];
        }

        $smtp = new SMTP();
        try {
            [$connectHost, $tlsOpts] = self::resolveSmtpEndpoint($cfg['host']);
            $prefix = $cfg['encryption'] === 'ssl' ? 'ssl://' : '';
            if (!$smtp->connect($prefix . $connectHost, $cfg['port'], $cfg['timeout'], $tlsOpts)) {
                throw new RuntimeException('Could not connect to ' . $cfg['host'] . ':' . $cfg['port']);
            }
            if (!$smtp->hello(gethostname() ?: 'localhost')) {
                throw new RuntimeException('EHLO/HELO rejected by SMTP server.');
            }
            if ($cfg['encryption'] === 'tls') {
                if (!$smtp->startTLS()) {
                    throw new RuntimeException('STARTTLS handshake failed.');
                }
                $smtp->hello(gethostname() ?: 'localhost');
            }
            if ($cfg['username'] !== '') {
                if (!$smtp->authenticate($cfg['username'], $cfg['password'])) {
                    throw new RuntimeException('SMTP authentication failed for ' . $cfg['username']);
                }
            }
            $smtp->quit();
            $smtp->close();

            self::logInfo('smtp auth check succeeded', ['host' => $cfg['host'], 'port' => $cfg['port'], 'user' => $cfg['username']]);
            return [
                'configured' => true,
                'connected'  => true,
                'summary'    => 'Authenticated OK · ' . $baseSummary,
                'error'      => null,
            ];
        } catch (Throwable $e) {
            try {
                $smtp->close();
            } catch (Throwable) {
            }
            $safeErr = self::redact($e->getMessage(), $cfg['password']);
            log_app_error('smtp auth check failed', ['host' => $cfg['host'], 'port' => $cfg['port'], 'error' => $safeErr]);
            return [
                'configured' => true,
                'connected'  => false,
                'summary'    => 'Auth failed (' . $safeErr . ') · ' . $baseSummary,
                'error'      => $safeErr,
            ];
        }
    }

    /**
     * Send a live diagnostic test email to verify end-to-end delivery (used by Admin -> Settings & CLI).
     *
     * @return array{ok:bool,recipients:list<string>,error:?string}
     */
    public static function sendTestEmail(?string $toOverride = null): array
    {
        $cfg = self::config();
        if (!$cfg['configured']) {
            return ['ok' => false, 'recipients' => [], 'error' => (string) $cfg['error']];
        }

        $recipients = $toOverride !== null && trim($toOverride) !== ''
            ? self::parseEmailList($toOverride)
            : $cfg['admin_recipients'];

        if (!$recipients) {
            return ['ok' => false, 'recipients' => [], 'error' => 'No valid test recipient email configured.'];
        }

        $now = now_utc();
        $rows = [
            'Environment' => (string) env('APP_ENV', 'production'),
            'SMTP Server' => $cfg['host'] . ':' . $cfg['port'] . ' (' . strtoupper($cfg['encryption']) . ')',
            'From'        => $cfg['from_name'] . ' <' . $cfg['from_email'] . '>',
            'Recipients'  => implode(', ', $recipients),
            'Timestamp'   => $now . ' UTC',
        ];

        $html = self::renderEmailLayout(
            'SMTP Diagnostic',
            'SMTP Delivery Verified',
            'This is an automated test email from the Jovens Academy Music Production system confirming that your SMTP configuration is working.',
            $rows,
            'No action is needed — user confirmations and admin lead alerts are active.',
            'admin'
        );
        $text = self::renderPlainText(
            'SMTP Delivery Verified — Jovens Academy',
            'This is an automated test email confirming that your Jovens Academy SMTP configuration is working.',
            $rows,
            'No action is needed.'
        );

        try {
            $mailer = self::createMailer($cfg, false);
            $res = self::deliver($mailer, $cfg, [
                'to'       => $recipients,
                'reply_to' => null,
                'subject'  => 'Jovens Academy — SMTP Test (' . $now . ' UTC)',
                'html'     => $html,
                'text'     => $text,
            ], 'diagnostic.test', 0);

            return ['ok' => $res['ok'], 'recipients' => $recipients, 'error' => $res['error']];
        } catch (Throwable $e) {
            $safeErr = self::redact($e->getMessage(), $cfg['password']);
            log_app_error('smtp test email failed', ['error' => $safeErr]);
            return ['ok' => false, 'recipients' => $recipients, 'error' => $safeErr];
        }
    }

    /**
     * Build User + Admin email payloads for a Course Application.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $cfg
     * @return array{user:array<string,mixed>,admin:array<string,mixed>}
     */
    private static function buildCourseEmails(int $id, array $data, string $createdUtc, array $cfg): array
    {
        $name = (string) ($data['full_name'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $phone = (string) ($data['phone'] ?? '');
        $dob = (string) ($data['dob'] ?? '');
        $country = country_label((string) ($data['country'] ?? ''));
        $spec = (string) ($data['specialization'] ?? '');
        $course = (string) ($data['course_opted'] ?? '');
        $message = trim((string) ($data['message'] ?? ''));

        $userRows = [
            'Application ID'   => '#' . $id,
            'Applicant Name'   => $name,
            'Course Opted For' => $course,
            'Specialization'   => $spec,
        ];
        if ($message !== '') {
            $userRows['Your Message'] = $message;
        }

        $userIntro = 'Hi ' . $name . ', thank you for applying to Jovens Academy! We have received your application for ' . $course . '.';
        $userFooter = 'Our team will contact you within 24 hours to discuss batch timings, curriculum details, and next steps.';

        $adminRows = [
            'Application ID'   => '#' . $id,
            'Full Name'        => $name,
            'Email Address'    => $email,
            'Phone Number'     => $phone,
            'Date of Birth'    => $dob,
            'Country'          => $country,
            'Specialization'   => $spec,
            'Course Opted For' => $course,
            'Message'          => $message !== '' ? $message : '—',
            'Submitted (UTC)'  => $createdUtc . ' UTC',
        ];

        $adminUrl = rtrim((string) env('APP_URL', ''), '/') . '/admin/applications.php';

        return [
            'user' => [
                'to'       => [$email],
                'reply_to' => $cfg['admin_recipients'][0] ?? $cfg['from_email'],
                'subject'  => 'Application Received: ' . $course . ' — Jovens Academy',
                'html'     => self::renderEmailLayout('Course Application', 'Thank you for your application!', $userIntro, $userRows, $userFooter, 'user'),
                'text'     => self::renderPlainText('Thank you for your application! — Jovens Academy', $userIntro, $userRows, $userFooter),
            ],
            'admin' => [
                'to'            => $cfg['admin_recipients'],
                'reply_to'      => $email,
                'reply_to_name' => $name,
                'subject'       => '[New Course Application #' . $id . '] ' . $name . ' — ' . $course,
                'html'          => self::renderEmailLayout(
                    'New Course Application',
                    'New Course Application (#' . $id . ')',
                    'A new course application was submitted on the Jovens Academy website.',
                    $adminRows,
                    'Manage this application in the admin panel: ' . $adminUrl,
                    'admin'
                ),
                'text'          => self::renderPlainText(
                    'New Course Application (#' . $id . ') — Jovens Academy',
                    'A new course application was submitted on the Jovens Academy website.',
                    $adminRows,
                    'Admin panel: ' . $adminUrl
                ),
            ],
        ];
    }

    /**
     * Build User + Admin email payloads for a Masterclass Registration.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $cfg
     * @return array{user:array<string,mixed>,admin:array<string,mixed>}
     */
    private static function buildMasterclassEmails(int $id, array $data, string $createdUtc, array $cfg): array
    {
        $name = (string) ($data['full_name'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $cc = trim((string) ($data['phone_country_code'] ?? ''));
        $rawPhone = trim((string) ($data['phone'] ?? ''));
        $fullPhone = ($cc !== '' && !str_starts_with($rawPhone, '+')) ? trim($cc . ' ' . $rawPhone) : $rawPhone;
        $country = country_label((string) ($data['country'] ?? ''));
        $state = (string) ($data['state'] ?? '');
        $city = (string) ($data['city'] ?? '');
        $pincode = (string) ($data['pincode'] ?? '');
        $spec = (string) ($data['specialization'] ?? '');
        $userTz = (string) ($data['timezone'] ?? '');

        $session = is_array($data['_session'] ?? null) ? $data['_session'] : [];
        $sessionTitle = trim((string) ($session['title'] ?? '')) ?: 'Music Production Masterclass';
        $sessionRegion = trim((string) ($session['region'] ?? ''));
        $sessionDate = (string) ($session['session_date'] ?? '');
        $sessionTime = (string) ($session['start_time'] ?? '');
        $sessionTz = (string) ($session['timezone'] ?? '');
        $sessionDisplay = ($sessionDate !== '' && $sessionTime !== '' && $sessionTz !== '')
            ? format_session_display($sessionDate, $sessionTime, $sessionTz)
            : trim($sessionDate . ' ' . $sessionTime);
        $masterclassSummary = $sessionTitle
            . ($sessionRegion !== '' ? ' (' . $sessionRegion . ')' : '')
            . ($sessionDisplay !== '' ? ' · ' . $sessionDisplay : '');

        $userRows = [
            'Registration ID'      => '#' . $id,
            'Attendee Name'        => $name,
            'Selected Masterclass' => $sessionTitle . ($sessionRegion !== '' ? ' (' . $sessionRegion . ')' : ''),
            'Session Schedule'     => $sessionDisplay !== '' ? $sessionDisplay : 'Upcoming session',
            'Your Timezone'        => $userTz !== '' ? $userTz : ($sessionTz !== '' ? $sessionTz : '—'),
        ];

        $userIntro = 'Hi ' . $name . ', your free seat for the ' . $sessionTitle . ' at Jovens Academy is reserved!';
        $userFooter = 'Our team will contact you within 24 hours with your live session joining link and preparation details.';

        $adminRows = [
            'Registration ID'      => '#' . $id,
            'Full Name'            => $name,
            'Email Address'        => $email,
            'Phone Number'         => $fullPhone,
            'Country'              => $country,
            'State'                => $state,
            'City'                 => $city,
            'Pincode / ZIP'        => $pincode,
            'Specialization'       => $spec,
            'Selected Masterclass' => $masterclassSummary,
            'User Timezone'        => $userTz,
            'Submitted (UTC)'      => $createdUtc . ' UTC',
        ];

        $adminUrl = rtrim((string) env('APP_URL', ''), '/') . '/admin/enquiries.php';

        return [
            'user' => [
                'to'       => [$email],
                'reply_to' => $cfg['admin_recipients'][0] ?? $cfg['from_email'],
                'subject'  => 'Seat Reserved: ' . $sessionTitle . ' — Jovens Academy',
                'html'     => self::renderEmailLayout('Free Masterclass', 'Your seat is reserved!', $userIntro, $userRows, $userFooter, 'user'),
                'text'     => self::renderPlainText('Your seat is reserved! — Jovens Academy', $userIntro, $userRows, $userFooter),
            ],
            'admin' => [
                'to'            => $cfg['admin_recipients'],
                'reply_to'      => $email,
                'reply_to_name' => $name,
                'subject'       => '[New Masterclass Registration #' . $id . '] ' . $name . ' — ' . $sessionTitle,
                'html'          => self::renderEmailLayout(
                    'New Registration',
                    'New Masterclass Registration (#' . $id . ')',
                    'A new student registered for a free masterclass on the Jovens Academy website.',
                    $adminRows,
                    'Manage this registration in the admin panel: ' . $adminUrl,
                    'admin'
                ),
                'text'          => self::renderPlainText(
                    'New Masterclass Registration (#' . $id . ') — Jovens Academy',
                    'A new student registered for a free masterclass on the Jovens Academy website.',
                    $adminRows,
                    'Admin panel: ' . $adminUrl
                ),
            ],
        ];
    }

    /** Configure a fresh PHPMailer SMTP instance (prefers IPv4 with strict hostname TLS verification to avoid Windows IPv6 blackhole timeouts). */
    private static function createMailer(array $cfg, bool $keepAlive): PHPMailer
    {
        [$connectHost, $tlsOpts] = self::resolveSmtpEndpoint($cfg['host']);
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $connectHost;
        $mail->SMTPOptions = $tlsOpts;
        $mail->Port = $cfg['port'];
        $mail->Timeout = $cfg['timeout'];
        $mail->SMTPKeepAlive = $keepAlive;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;

        if ($cfg['username'] !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['username'];
            $mail->Password = $cfg['password'];
        } else {
            $mail->SMTPAuth = false;
        }

        if ($cfg['encryption'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($cfg['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        return $mail;
    }

    /**
     * Deliver a single message on an existing PHPMailer instance and log the outcome.
     *
     * @param array<string,mixed> $cfg
     * @param array<string,mixed> $msg
     * @return array{ok:bool,error:?string}
     */
    private static function deliver(PHPMailer $mail, array $cfg, array $msg, string $tag, int $recordId): array
    {
        try {
            $mail->clearAllRecipients();
            $mail->clearReplyTos();
            $mail->clearAttachments();
            $mail->clearCustomHeaders();

            $validRecipients = [];
            foreach (($msg['to'] ?? []) as $addr) {
                $clean = self::cleanHeader((string) $addr);
                if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                    $mail->addAddress($clean);
                    $validRecipients[] = $clean;
                }
            }
            if (!$validRecipients) {
                return ['ok' => false, 'error' => 'No valid recipient address for ' . $tag];
            }

            if (!empty($msg['reply_to'])) {
                $rt = self::cleanHeader((string) $msg['reply_to']);
                $rtName = self::cleanHeader((string) ($msg['reply_to_name'] ?? ''));
                if (filter_var($rt, FILTER_VALIDATE_EMAIL)) {
                    $mail->addReplyTo($rt, $rtName);
                }
            }

            $mail->isHTML(true);
            $mail->Subject = self::cleanHeader((string) ($msg['subject'] ?? 'Jovens Academy'));
            $mail->Body = (string) ($msg['html'] ?? '');
            $mail->AltBody = (string) ($msg['text'] ?? '');

            $mail->send();

            self::logInfo('smtp delivered', [
                'tag' => $tag,
                'id'  => $recordId,
                'to'  => implode(',', $validRecipients),
            ]);
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $safeErr = self::redact($e->getMessage(), (string) ($cfg['password'] ?? ''));
            log_app_error('smtp send failed', [
                'tag'   => $tag,
                'id'    => $recordId,
                'error' => $safeErr,
            ]);
            return ['ok' => false, 'error' => $safeErr];
        }
    }

    /**
     * Render a clean, high-contrast light-theme HTML email card with escaped dynamic values.
     *
     * @param array<string,string> $rows
     * @param 'user'|'admin'       $variant
     */
    private static function renderEmailLayout(
        string $eyebrow,
        string $heading,
        string $intro,
        array $rows,
        string $footerNote,
        string $variant = 'user'
    ): string {
        $isAdmin = $variant === 'admin';
        $badgeBg = $isAdmin ? '#EFF6FF' : '#FEF3C7';
        $badgeBorder = $isAdmin ? '#BFDBFE' : '#FDE68A';
        $badgeText = $isAdmin ? '#1D4ED8' : '#92400E';

        $noteBg = $isAdmin ? '#EFF6FF' : '#FFFBEB';
        $noteBorder = $isAdmin ? '#2563EB' : '#D97706';

        $rowsHtml = '';
        $totalRows = count($rows);
        $idx = 0;
        foreach ($rows as $label => $value) {
            $idx++;
            $rowBorder = $idx < $totalRows ? 'border-bottom:1px solid #E5E7EB;' : '';
            $safeLabel = e($label);
            $safeVal = nl2br(e($value), false);
            $rowsHtml .= '<tr>'
                . '<td style="padding:11px 16px;' . $rowBorder . 'color:#6B7280;font-size:13px;font-weight:600;width:38%;vertical-align:top;">' . $safeLabel . '</td>'
                . '<td style="padding:11px 16px;' . $rowBorder . 'color:#111827;font-size:13.5px;font-weight:600;vertical-align:top;word-break:break-word;">' . $safeVal . '</td>'
                . '</tr>';
        }

        return '<!DOCTYPE html>'
            . '<html lang="en">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light">'
            . '<meta name="supported-color-schemes" content="light">'
            . '<style>:root{color-scheme:light;supported-color-schemes:light;}</style>'
            . '</head>'
            . '<body bgcolor="#F3F4F6" style="margin:0;padding:0;background-color:#F3F4F6;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#374151;-webkit-font-smoothing:antialiased;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#F3F4F6" style="background-color:#F3F4F6;padding:28px 14px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#FFFFFF" style="max-width:600px;margin:0 auto;background-color:#FFFFFF;border:1px solid #E5E7EB;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(17,24,39,0.05);text-align:left;">'
            . '<tr><td bgcolor="#FFFFFF" style="padding:26px 28px 20px;background-color:#FFFFFF;border-bottom:1px solid #E5E7EB;">'
            . '<div style="margin:0 0 12px;font-size:12px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6B7280;">Jovens Academy</div>'
            . '<div style="display:inline-block;padding:4px 11px;border-radius:999px;background-color:' . $badgeBg . ';border:1px solid ' . $badgeBorder . ';color:' . $badgeText . ';font-size:11px;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;">' . e($eyebrow) . '</div>'
            . '<h1 style="margin:12px 0 0;font-size:22px;line-height:1.3;color:#111827;font-weight:700;">' . e($heading) . '</h1>'
            . '</td></tr>'
            . '<tr><td bgcolor="#FFFFFF" style="padding:24px 28px;background-color:#FFFFFF;">'
            . '<p style="margin:0 0 18px;font-size:14.5px;line-height:1.65;color:#374151;">' . e($intro) . '</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#F9FAFB" style="background-color:#F9FAFB;border:1px solid #E5E7EB;border-radius:10px;overflow:hidden;border-collapse:separate;border-spacing:0;">'
            . $rowsHtml
            . '</table>'
            . '<div style="margin-top:20px;padding:13px 16px;border-radius:8px;background-color:' . $noteBg . ';border-left:3px solid ' . $noteBorder . ';color:#374151;font-size:13.5px;line-height:1.55;">'
            . e($footerNote)
            . '</div>'
            . '</td></tr>'
            . '<tr><td bgcolor="#F9FAFB" style="padding:16px 28px;background-color:#F9FAFB;border-top:1px solid #E5E7EB;color:#6B7280;font-size:12px;text-align:center;">'
            . '&copy; ' . gmdate('Y') . ' Jovens Academy. All rights reserved.'
            . '</td></tr>'
            . '</table>'
            . '</td></tr>'
            . '</table>'
            . '</body></html>';
    }

    /**
     * Render clean UTF-8 plain-text alternative body.
     *
     * @param array<string,string> $rows
     */
    private static function renderPlainText(string $heading, string $intro, array $rows, string $footerNote): string
    {
        $lines = [
            $heading,
            str_repeat('=', mb_strlen($heading)),
            '',
            $intro,
            '',
        ];
        foreach ($rows as $label => $value) {
            $lines[] = $label . ': ' . $value;
        }
        $lines[] = '';
        $lines[] = $footerNote;
        $lines[] = '';
        $lines[] = '— Jovens Academy';
        return implode("\r\n", $lines);
    }

    /**
     * Resolve an SMTP hostname to IPv4 when available while pinning OpenSSL `peer_name`
     * to the original hostname so TLS certificate verification stays 100% strict and
     * Windows IPv6 port-587 blackholes never cause 10-second socket timeouts.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function resolveSmtpEndpoint(string $host): array
    {
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host, []];
        }
        $ipv4 = @gethostbyname($host);
        if (is_string($ipv4) && $ipv4 !== '' && $ipv4 !== $host && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return [
                $ipv4,
                [
                    'ssl' => [
                        'verify_peer'      => true,
                        'verify_peer_name' => true,
                        'peer_name'        => $host,
                    ],
                ],
            ];
        }
        return [$host, []];
    }

    /** Strip CR, LF and NUL characters from header values and subjects to prevent header injection. */
    public static function cleanHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    /**
     * Parse comma/semicolon-separated emails into a deduplicated valid list.
     *
     * @return list<string>
     */
    public static function parseEmailList(string $raw): array
    {
        $parts = preg_split('/[,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $clean = self::cleanHeader($p);
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $key = strtolower($clean);
                if (!isset($out[$key])) {
                    $out[$key] = $clean;
                }
            }
        }
        return array_values($out);
    }

    /** Redact SMTP password if it ever appears in an error string. */
    private static function redact(string $message, string $secret): string
    {
        if ($secret !== '' && str_contains($message, $secret)) {
            $message = str_replace($secret, '[REDACTED]', $message);
        }
        return $message;
    }

    /** Write a structured delivery/status entry to `logs/app.log`. */
    private static function logInfo(string $message, array $context = []): void
    {
        $suffix = $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
        error_log('[mail] ' . $message . $suffix);
    }
}
