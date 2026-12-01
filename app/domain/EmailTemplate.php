<?php
// ============================================================
// EmailTemplate (Domain Layer, helper of NotificationService)
// The HTML of every e-mail the system sends (English), in one UIS layout:
//   green header with the crest -> label (e.g. VEHICLE REQUEST) -> "Assalamualaikum <name>," -> title -> message
//   -> button to the page -> "Thank you, UIS Vehicle Section" -> footer.
// Table layout with inline styles so it shows the same in Gmail, Outlook and the UIS mail.
// Drivers get WhatsApp instead (DriverMessage, in Malay).
// ============================================================

class EmailTemplate
{
    /** Colour of the label and the message box: [text, background, border]. */
    private const TONES = [
        'green' => ['#0b5d3b', '#e9f4ee', '#0b5d3b'],
        'amber' => ['#a75d0b', '#fdf4e7', '#d98a1c'],
        'red'   => ['#b42318', '#fdeeec', '#d9483b'],
        'blue'  => ['#1d4ed8', '#eaf0fd', '#3b6fe0'],
    ];

    /**
     * Label, tone and title of a notification, from its wording: [pattern, title ($1 = request number), label, tone].
     * The first pattern that matches is used.
     */
    private const RULES = [
        ['/returned the driver assignment of request #(\d+)/i', 'Driver assignment of request #$1 returned', 'ACTION NEEDED', 'amber'],
        ['/driver assignment of request #(\d+).*waiting for your approval/i', 'Driver assignment of request #$1 needs your approval', 'ACTION NEEDED', 'amber'],
        ['/request #(\d+).*waiting for driver assignment/i', 'Request #$1 is waiting for driver assignment', 'ACTION NEEDED', 'amber'],
        ['/request #(\d+).*waiting for your approval/i', 'Request #$1 needs your approval', 'ACTION NEEDED', 'amber'],
        ['/waiting for your approval #(\d+)/i', 'Request #$1 needs your approval', 'ACTION NEEDED', 'amber'],
        ['/request #(\d+) was rejected/i', 'Request #$1 was rejected', 'VEHICLE REQUEST', 'red'],
        ['/request #(\d+) has lapsed/i', 'Request #$1 has lapsed', 'VEHICLE REQUEST', 'red'],
        ['/request #(\d+).*cancel/i', 'Request #$1 was cancelled', 'VEHICLE REQUEST', 'red'],
        ['/request #(\d+) was approved by the Head of Department/i', 'Request #$1 approved by the Head of Department', 'VEHICLE REQUEST', 'green'],
        ['/trip of your request #(\d+) was changed/i', 'Driver changed for request #$1', 'VEHICLE REQUEST', 'green'],
        ['/assignment of request #(\d+) was approved/i', 'Driver assignment of request #$1 approved', 'VEHICLE REQUEST', 'green'],
        ['/request #(\d+).*was approved/i', 'Request #$1 was approved', 'VEHICLE REQUEST', 'green'],
        ['/welfare duty schedule.*waiting for your approval/i', 'Welfare duty schedule needs your approval', 'ACTION NEEDED', 'amber'],
        ['/returned the welfare duty schedule/i', 'Welfare duty schedule returned', 'ACTION NEEDED', 'amber'],
        ['/approved the welfare duty schedule/i', 'Welfare duty schedule approved', 'WELFARE DUTY', 'green'],
        ['/internal task.*waiting for your approval/i', 'Internal task needs your approval', 'ACTION NEEDED', 'amber'],
        ['/returned the driver assignment of internal task/i', 'Internal task returned', 'ACTION NEEDED', 'amber'],
        ['/approved internal task/i', 'Internal task approved', 'INTERNAL TASK', 'green'],
        ['/driver replacement.*waiting for your approval/i', 'Driver replacement needs your approval', 'ACTION NEEDED', 'amber'],
        ['/rejected the driver replacement/i', 'Driver replacement rejected', 'DRIVER REPLACEMENT', 'red'],
        ['/approved the driver replacement/i', 'Driver replacement approved', 'DRIVER REPLACEMENT', 'green'],
        ['/^Schedule change:/i', 'Schedule change needs your approval', 'ACTION NEEDED', 'amber'],
        ['/please replace the driver/i', 'Drivers to replace', 'ACTION NEEDED', 'amber'],
        ['/please confirm the role/i', 'Head of Department role to confirm', 'ACTION NEEDED', 'amber'],
        ['/Head of Department role .*was confirmed/i', 'Your Head of Department role is confirmed', 'ACCOUNT', 'green'],
        ['/Head of Department role was not confirmed/i', 'Head of Department role not confirmed', 'ACCOUNT', 'red'],
        ['/account was updated/i', 'Your account was updated', 'ACCOUNT', 'blue'],
    ];

    /** Button text by the page the notification opens. */
    private const BUTTONS = [
        'admin/assign_driver.php' => 'Assign the driver', 'admin/approvals.php' => 'Review approvals', 'supervisor/approvals.php' => 'Review requests',
        'admin/users.php' => 'Review accounts', 'admin/schedule_changes.php' => 'Review schedule changes', 'admin/schedule.php' => 'Open the schedule',
        'admin/welfare.php' => 'Open welfare duty', 'admin/internal_tasks.php' => 'Open internal tasks', 'admin/task.php' => 'View the task',
        'profile.php' => 'Open my profile',
    ];

    /** The e-mail of an in-system notification: ['subject', 'html', 'text']. */
    public static function notification(string $name, string $message, ?string $link): array
    {
        [$title, $label, $tone] = ['Update from the Vehicle Section', 'NOTIFICATION', 'blue'];
        foreach (self::RULES as [$re, $t, $l, $tn]) {
            if (preg_match($re, $message, $m)) { [$title, $label, $tone] = [preg_replace('/\$1/', $m[1] ?? '', $t), $l, $tn]; break; }
        }
        if (stripos($message, 'URGENT') === 0) { [$label, $tone] = ['URGENT &middot; ACTION NEEDED', 'red']; }
        $url = NotificationService::url($link);
        $button = 'Open in DSMS';
        $path = (string)strtok((string)$link, '?');
        if (preg_match('#staff/request\.php\?id=(\d+)#', (string)$link, $m)) { $button = 'View request #' . $m[1]; }
        elseif (isset(self::BUTTONS[$path])) { $button = self::BUTTONS[$path]; }
        // "Reason: ..." on its own line
        $body = preg_replace('/\.?\s+Reason:\s*/', '.<br><strong>Reason:</strong> ', self::h($message), 1);
        $html = self::layout($name, $label, $tone, $title, self::box($body, $tone), $button, $url);
        return ['subject' => 'DSMS: ' . html_entity_decode(strip_tags($title)), 'html' => $html, 'text' => self::text($name, $message, $url)];
    }

    /** The one-day reminder to an approver (ScheduledJob). */
    public static function reminder(string $name, string $requestLine, int $hoursLeft, string $url, int $requestID): array
    {
        $body = self::box('Vehicle request ' . self::h($requestLine) . ' is still waiting for your approval.', 'amber')
              . '<div style="margin-top:12px">It lapses in about <strong>' . $hoursLeft . ' hour(s)</strong> if it is not approved.</div>';
        $msg = "Reminder: vehicle request $requestLine is still waiting for your approval. It lapses in about $hoursLeft hour(s) if it is not approved.";
        return ['subject' => "DSMS reminder: request #$requestID is waiting for your approval",
                'html' => self::layout($name, 'REMINDER', 'amber', "Request #$requestID is waiting for your approval", $body, 'Review request #' . $requestID, $url),
                'text' => self::text($name, $msg, $url)];
    }

    /** The verification code of Register / Reset Password. */
    public static function code(string $code, string $what, int $minutes): array
    {
        $body = 'Use this code to ' . self::h($what) . ':'
              . '<div style="margin:18px 0 12px;text-align:center"><span style="display:inline-block;font-family:Consolas,Menlo,monospace;font-size:34px;font-weight:bold;letter-spacing:10px;color:#0b5d3b;background:#f0f7f3;border:1px dashed #9cc7b0;border-radius:12px;padding:14px 22px 14px 32px">' . self::h($code) . '</span></div>'
              . '<div style="font-size:13px;color:#8a948e;text-align:center">The code expires in ' . $minutes . ' minutes. If you did not ask for it, you can ignore this e-mail.</div>';
        return ['subject' => 'DSMS verification code',
                'html' => self::layout('', 'VERIFICATION CODE', 'blue', 'Your verification code', $body, null, null),
                'text' => "Assalamualaikum,\n\nYour verification code to $what is $code.\nIt expires in $minutes minutes. If you did not ask for it, ignore this e-mail.\n\nUIS Vehicle Section (DSMS)"];
    }

    /** The login details of a new driver account. */
    public static function driverAccount(string $name, string $staffID, string $password, string $loginUrl): array
    {
        $body = 'Your driver account for the UIS Driver Scheduling &amp; Management System was created. Sign in with these details:'
              . '<div style="margin-top:14px">' . self::details(['Staff ID' => self::h($staffID), 'Password' => '<span style="font-family:Consolas,Menlo,monospace">' . self::h($password) . '</span>']) . '</div>'
              . '<div style="margin-top:12px;font-size:13.5px;color:#6b7280">You may change the password in Profile &gt; Change Password.</div>';
        return ['subject' => 'DSMS: your driver account',
                'html' => self::layout($name, 'ACCOUNT', 'blue', 'Your driver account is ready', $body, 'Sign in to DSMS', $loginUrl),
                'text' => self::text($name, "Your driver account for the UIS Driver Scheduling and Management System was created.\n\nStaff ID: $staffID\nPassword: $password\n\nYou may change the password in Profile > Change Password.", $loginUrl)];
    }

    /** Any other e-mail: the subject as the title and the text as the message. */
    public static function plain(string $subject, string $text): string
    {
        return self::layout('', 'NOTIFICATION', 'blue', self::h($subject), nl2br(self::h($text), false), null, null);
    }

    // ------------------------------------------------------------ layout

    private static function layout(string $name, string $label, string $tone, string $title, string $bodyHtml, ?string $button, ?string $url): string
    {
        [$fg, $bg, $bd] = self::TONES[$tone] ?? self::TONES['blue'];
        $site = rtrim(SITE_URL, '/');
        $crest = $site . '/assets/images/uis-favicon.png';
        $host = preg_replace('#^https?://#', '', $site);
        $greet = 'Assalamualaikum' . ($name !== '' ? ' <strong style="color:#111827">' . self::h($name) . '</strong>' : '') . ',';
        $btn = $url ? '
  <tr><td style="padding:6px 36px 0" align="left">
    <table role="presentation" cellpadding="0" cellspacing="0"><tr><td bgcolor="#0b5d3b" style="border-radius:999px;background:#0b5d3b">
      <a href="' . self::h($url) . '" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:999px">' . self::h((string)$button) . ' &nbsp;&rarr;</a>
    </td></tr></table></td></tr>
  <tr><td style="padding:12px 36px 0;font-size:12px;line-height:1.5;color:#8a948e">Button not working? Copy this link:<br><a href="' . self::h($url) . '" style="color:#0b5d3b;word-break:break-all">' . self::h($url) . '</a></td></tr>' : '';
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#eef3f0">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#eef3f0" style="background:#eef3f0;padding:32px 12px;font-family:\'Segoe UI\',Arial,Helvetica,sans-serif">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(7,48,31,.10)">
  <tr><td bgcolor="#0b5d3b" style="background:#0b5d3b;background-image:linear-gradient(135deg,#07301f 0%,#0b5d3b 60%,#12784d 100%);padding:30px 36px 26px" align="center">
    <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:#ffffff;border-radius:50%;border:3px solid #d4a017;width:58px;height:58px;text-align:center;vertical-align:middle">
      <img src="' . self::h($crest) . '" width="40" height="40" alt="UIS" style="display:inline-block;vertical-align:middle;border:0"></td></tr></table>
    <div style="margin-top:12px;font-size:18px;font-weight:bold;color:#ffffff">Universiti Islam Selangor</div>
    <div style="margin:8px auto 0;width:40px;height:2px;background:#d4a017;font-size:0;line-height:0">&nbsp;</div>
    <div style="margin-top:8px;font-size:11px;letter-spacing:2px;color:#cfe5d8">VEHICLE SECTION &middot; DSMS</div>
  </td></tr>
  <tr><td style="padding:32px 36px 0">
    <span style="display:inline-block;font-size:10.5px;font-weight:bold;letter-spacing:1.6px;color:' . $fg . ';background:' . $bg . ';border:1px solid ' . $bd . ';border-radius:999px;padding:4px 10px">' . $label . '</span>
    <div style="margin-top:16px;font-size:15px;color:#4b5563">' . $greet . '</div>
    <div style="margin-top:8px;font-size:21px;line-height:1.35;font-weight:bold;color:#0f2a1d">' . $title . '</div>
  </td></tr>
  <tr><td style="padding:16px 36px 22px;font-size:15px;line-height:1.65;color:#374151">' . $bodyHtml . '</td></tr>' . $btn . '
  <tr><td style="padding:30px 36px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="border-top:1px solid #edf0ee;padding-top:20px;font-size:14px;line-height:1.6;color:#374151">
      Thank you,<br><strong style="color:#0b5d3b">UIS Vehicle Section</strong><br><span style="font-size:12.5px;color:#8a948e">Administration and Infrastructure Division (BPI)</span>
    </td></tr></table></td></tr>
  <tr><td bgcolor="#f5f8f6" style="background:#f5f8f6;padding:18px 36px;font-size:11.5px;line-height:1.7;color:#8a948e" align="center">
    This e-mail was sent automatically by the UIS Driver Scheduling &amp; Management System. Please do not reply.<br>
    <a href="' . self::h($site) . '" style="color:#0b5d3b;text-decoration:none;font-weight:bold">' . self::h($host) . '</a> &nbsp;&middot;&nbsp; &copy; ' . date('Y') . ' Universiti Islam Selangor
  </td></tr>
</table></td></tr></table></body></html>';
    }

    /** The message in a soft box with a coloured left border. */
    private static function box(string $html, string $tone): string
    {
        [, $bg, $bd] = self::TONES[$tone] ?? self::TONES['blue'];
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="background:' . $bg . ';border-left:4px solid ' . $bd . ';border-radius:6px;padding:14px 16px;font-size:15px;line-height:1.6;color:#1f2937">' . $html . '</td></tr></table>';
    }

    /** Label / value rows. */
    private static function details(array $rows): string
    {
        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3ebe6;border-radius:12px;border-collapse:separate;overflow:hidden">';
        $i = 0;
        foreach ($rows as $k => $v) {
            $bg = $i++ % 2 ? '#ffffff' : '#f7faf8';
            $h .= '<tr><td style="background:' . $bg . ';padding:10px 14px;width:38%;font-size:12.5px;color:#6b7280">' . self::h($k) . '</td><td style="background:' . $bg . ';padding:10px 14px;font-size:14px;color:#111827;font-weight:600">' . $v . '</td></tr>';
        }
        return $h . '</table>';
    }

    /** The plain-text part (for mail apps that do not show HTML). */
    private static function text(string $name, string $message, ?string $url): string
    {
        return 'Assalamualaikum' . ($name !== '' ? " $name" : '') . ",\n\n$message\n\n" . ($url ? "Open: $url\n\n" : '') . "Thank you,\nUIS Vehicle Section (DSMS)";
    }

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}
