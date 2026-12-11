<?php
// ============================================================
// UIS Driver Scheduling and Management System
// includes/mailer.php  –  sends the e-mail copy of every notification (PHPMailer, SMTP)
//
// Settings live in config/mail.php (copy of config/mail.sample.php).
// While sending is switched off, or a user has no valid address, or the SMTP server fails, the message is
// still written to logs/email.log and the in-system notification is kept: nothing is lost.
// ============================================================

require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

// ── Settings ─────────────────────────────────────────────────

/**
 * Loads config/mail.php over safe defaults (sending off).
 *
 * @return array<string, mixed>
 */
function mailConfig(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $defaults = [
        'enabled'     => false,
        'host'        => 'smtp.gmail.com',
        'port'        => 587,
        'encryption'  => 'tls',
        'auth'        => true,
        'username'    => '',
        'password'    => '',
        'from_email'  => '',
        'from_name'   => 'UIS Transport Unit',
        'reply_to'    => '',
        'redirect_to' => [],
    ];

    $file   = __DIR__ . '/../config/mail.php';
    $loaded = is_file($file) ? include $file : [];
    $config = array_merge($defaults, is_array($loaded) ? $loaded : []);

    if (is_string($config['redirect_to'])) {
        $config['redirect_to'] = preg_split('/[;,\s]+/', $config['redirect_to'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
    $config['redirect_to'] = array_values(array_filter(
        (array)$config['redirect_to'],
        fn($a) => is_string($a) && filter_var(trim($a), FILTER_VALIDATE_EMAIL)
    ));
    // DEMO OVERRIDE: route all outgoing e-mails to this inbox when redirect_to is empty.
    // Remove after demo (or set 'redirect_to' => false in config/mail.php to send to real recipients).
    if ($config['redirect_to'] === [] && ($loaded['redirect_to'] ?? null) !== false) {
        $config['redirect_to'] = ['imanaiman004@gmail.com'];
    }
    if ($config['from_email'] === '') {
        $config['from_email'] = (string)$config['username'];
    }

    return $config;
}

/**
 * True when real sending is configured and switched on.
 */
function mailEnabled(): bool
{
    $c = mailConfig();
    if ($c['enabled'] !== true || $c['host'] === '' || !filter_var($c['from_email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    return $c['auth'] !== true || ($c['username'] !== '' && $c['password'] !== '');
}

// ── Sending and logging ──────────────────────────────────────

/** Writes one line to logs/email.log (the SDD has no e-mail log table). */
function logEmail(array $row): void
{
    appLog('email', strtoupper((string)$row['status']) . ' to=' . ($row['to_email'] ?? '-') . ' kind=' . ($row['kind'] ?? 'notice')
        . ' subject="' . mb_substr((string)($row['subject'] ?? ''), 0, 120) . '"' . (!empty($row['error_message']) ? ' error="' . $row['error_message'] . '"' : ''));
}

/**
 * Sends (or, when switched off, only logs) one e-mail.
 *
 * @param array<string, mixed> $meta  driver_id, kind, ref_date, schedule_ids (int[])
 *
 * @return array{status: string, message: string}  status: sent | skipped | failed
 */
function sendMail(?string $to, string $subject, string $html, string $text, array $meta = []): array
{
    $to = $to !== null ? trim($to) : null;
    $log = [
        'driver_id'    => $meta['driver_id'] ?? null,
        'user_id'      => $meta['user_id'] ?? null,
        'to_email'     => $to,
        'subject'      => $subject,
        'kind'         => $meta['kind'] ?? 'notice',
        'ref_date'     => $meta['ref_date'] ?? null,
        'schedule_ids' => isset($meta['schedule_ids']) ? implode(',', array_map('intval', (array)$meta['schedule_ids'])) : null,
        'body_html'    => $html,
    ];

    if ($to === null || $to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $log['status']        = 'skipped';
        $log['error_message'] = 'No valid e-mail address.';
        logEmail($log);
        return ['status' => 'skipped', 'message' => $log['error_message']];
    }

    if (!mailEnabled()) {
        $log['status']        = 'skipped';
        $log['error_message'] = 'E-mail sending is switched off (see config/mail.php). The message was saved in the log only.';
        logEmail($log);
        return ['status' => 'skipped', 'message' => $log['error_message']];
    }

    $c          = mailConfig();
    $recipients = $c['redirect_to'] ?: [$to];
    if ($c['redirect_to']) {
        $subject             = '[TEST for ' . $to . '] ' . $subject;
        $log['subject']      = mb_substr($subject, 0, 255);
        $log['delivered_to'] = implode(', ', $recipients);
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = (string)$c['host'];
        $mail->Port       = (int)$c['port'];
        $mail->SMTPAuth   = $c['auth'] === true;
        $mail->Username   = (string)$c['username'];
        $mail->Password   = (string)$c['password'];
        $mail->SMTPSecure = $c['encryption'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS
                          : ($c['encryption'] === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : '');
        $mail->SMTPAutoTLS = $c['encryption'] === 'tls';
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom((string)$c['from_email'], (string)$c['from_name']);
        if ($c['reply_to'] !== '' && filter_var($c['reply_to'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo((string)$c['reply_to']);
        }
        foreach ($recipients as $r) {
            $mail->addAddress($r);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $text;
        $mail->send();

        $log['status'] = 'sent';
        logEmail($log);
        return ['status' => 'sent', 'message' => 'Sent to ' . implode(', ', $recipients) . '.'];
    } catch (MailException $e) {
        $log['status']        = 'failed';
        $log['error_message'] = $e->getMessage();
        logEmail($log);
        error_log('Mail failed: ' . $e->getMessage());
        return ['status' => 'failed', 'message' => $e->getMessage()];
    } catch (Throwable $e) {
        $log['status']        = 'failed';
        $log['error_message'] = $e->getMessage();
        logEmail($log);
        error_log('Mail failed: ' . $e->getMessage());
        return ['status' => 'failed', 'message' => $e->getMessage()];
    }
}

/**
 * One-line summary of several send results, for flash messages.
 *
 * @param array<int, array{status: string, message: string}> $results
 */
function emailSummary(array $results): string
{
    if (!$results) {
        return '';
    }
    $count = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
    foreach ($results as $r) {
        $count[$r['status']] = ($count[$r['status']] ?? 0) + 1;
    }
    $n = count($results);
    if ($count['failed'] > 0) {
        return $count['failed'] . ' of ' . $n . ' driver e-mail(s) could not be sent — see Notifications for details.';
    }
    if ($count['sent'] === 0 && !mailEnabled()) {
        return $n . ' driver e-mail(s) saved in the log (e-mail sending is switched off).';
    }
    if ($count['skipped'] > 0) {
        return $count['sent'] . ' driver e-mail(s) sent, ' . $count['skipped'] . ' skipped (no e-mail address).';
    }
    return $count['sent'] . ' driver e-mail(s) sent.';
}

// ── Templates ────────────────────────────────────────────────
