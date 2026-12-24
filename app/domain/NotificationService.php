<?php
// ============================================================
// SDD_CLASS_210 - NotificationService (Domain Layer, SDD_PKG_200)
// Sends in-system notifications and e-mails for all subsystems. Drivers get WhatsApp (OpenWA, config/whatsapp.php)
// instead of e-mail (only their account details are e-mailed). An e-mail failure is logged and never stops the main action.
// ============================================================

class NotificationService
{
    /** Address of the UIS email server (config/mail.php). */
    private string $smtpHost;

    public function __construct()
    {
        $this->smtpHost = (string)(mailConfig()['host'] ?? '');
    }

    /**
     * Saves a notification for each user and sends the same message by e-mail (SDD 5.21.2.1).
     * $whatsapp: the WhatsApp text for drivers (DriverMessage); null = the message and the link; '' = no WhatsApp.
     */
    public function notify(array $userIDs, string $message, ?string $link = null, ?string $whatsapp = null): void
    {
        foreach (array_unique(array_filter(array_map('intval', $userIDs))) as $uid) {
            $u = User::findByID($uid);
            if (!$u) { continue; }
            $nid = Notification::create($uid, $message, $link);
            if ($u['role'] === User::DRIVER) {
                Notification::markEmailSent($nid);   // drivers get WhatsApp, not e-mail (so the hourly retry skips it too)
            } elseif ($this->sendTemplate($u['email'], EmailTemplate::notification((string)$u['name'], $message, $link))) {
                Notification::markEmailSent($nid);
            }
            if ($u['role'] === User::DRIVER && $whatsapp !== '' && function_exists('sendWhatsApp')) {   // '' = no WhatsApp for this one
                $text = $whatsapp ?? "[UIS Vehicle Section] $message\n" . self::url($link);
                try { sendWhatsApp($uid, $u['phone_no'], $text); } catch (Throwable $e) { appLog('whatsapp', $e->getMessage()); }
            }
        }
    }

    /** Notifies every active user with the role. */
    public function notifyRole(string $role, string $message, ?string $link = null): void
    {
        $this->notify(array_column(User::findByRole($role), 'user_id'), $message, $link);
    }

    /** Everything the Administrative Assistant must act on goes to the Head of Admin as well (the Head of Admin can do all the AA use cases). */
    public function notifyAdmins(string $message, ?string $link = null): void
    {
        $this->notify(array_merge(array_column(User::findByRole(User::AA), 'user_id'), array_column(User::findByRole(User::HOA), 'user_id')), $message, $link);
    }

    /** Sends one e-mail through SMTP. True when it was sent (or e-mail is switched off and it was only logged). */
    public function sendEmail(?string $to, string $subject, string $body, ?string $html = null, array $meta = []): bool
    {
        $res = sendMail($to, $subject, $html ?? EmailTemplate::plain($subject, $body), $body, $meta);
        return $res['status'] === 'sent';
    }

    /** Sends an e-mail made by EmailTemplate (['subject', 'html', 'text']). */
    public function sendTemplate(?string $to, array $mail, array $meta = []): bool
    {
        return $this->sendEmail($to, $mail['subject'], $mail['text'], $mail['html'], $meta);
    }

    /** Returns the number of unread notifications. */
    public function countUnread(int $userID): int
    {
        return Notification::countUnread($userID);
    }

    /** The notifications of the user, a page at a time. */
    public function listForUser(int $userID, int $limit, int $offset): array
    {
        return ['rows' => Notification::findByUser($userID, $limit, $offset), 'total' => Notification::countByUser($userID), 'unread' => Notification::countUnread($userID)];
    }

    /** Marks the notification as read and returns the page it opens (relative links of this system only). */
    public function openNotification(int $notificationID, int $userID): string
    {
        $n = Notification::findByID($notificationID, $userID);
        if (!$n) { return SITE_URL . '/notifications.php'; }
        Notification::markRead($notificationID, $userID);
        $link = trim((string)$n['link']);
        $safe = $link !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:|^//|[\\\x00-\x1f]#i', $link) && !str_contains($link, '..');
        return $safe ? SITE_URL . '/' . ltrim($link, '/') : SITE_URL . '/notifications.php';
    }

    public function markAllRead(int $userID): void
    {
        Notification::markAllRead($userID);
    }

    /** Removes one of the user's notifications. */
    public function deleteNotification(int $notificationID, int $userID): bool
    {
        return Notification::delete($notificationID, $userID);
    }

    /** Removes all the user's notifications; returns how many. */
    public function deleteAll(int $userID): int
    {
        return Notification::deleteAll($userID);
    }

    /** Removes the chosen notifications of the user; returns how many. */
    public function deleteMany(array $notificationIDs, int $userID): int
    {
        return Notification::deleteMany($notificationIDs, $userID);
    }

    /** Removes all the notifications the user has read; returns how many. */
    public function deleteRead(int $userID): int
    {
        return Notification::deleteRead($userID);
    }

    /** E-mails of recent notifications that failed are sent again (called by the ScheduledJob). */
    public function retryFailedEmails(): int
    {
        if (!mailEnabled()) { return 0; }
        $n = 0;
        foreach (Notification::findEmailNotSent() as $row) {
            if ($this->sendTemplate($row['email'], EmailTemplate::notification((string)$row['name'], (string)$row['message'], $row['link']))) {
                Notification::markEmailSent((int)$row['notification_id']);
                $n++;
            }
        }
        return $n;
    }

    /** A stored link (page below SITE_URL) as a full address. */
    public static function url(?string $link): string
    {
        return $link ? rtrim(SITE_URL, '/') . '/' . ltrim($link, '/') : SITE_URL . '/notifications.php';
    }
}
