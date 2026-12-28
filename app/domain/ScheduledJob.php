<?php
// ============================================================
// SDD_CLASS_211 - ScheduledJob (Domain Layer, SDD_PKG_200)
// Runs every hour (cron/run_jobs.php; also lightly on page loads): approval reminders after one day (UC020),
// lapsing requests not fully approved 48 hours after submission or at departure time (whichever is first),
// completing requests after the return date, and re-sending e-mails that failed (UC019).
// ============================================================

class ScheduledJob
{
    /** Hours after submission before a reminder is sent (24). */
    private int $reminderHours;
    /** Hours after submission before a request lapses (48). */
    private int $lapseHours;
    private NotificationService $notifier;
    private RequestController $requests;

    public function __construct()
    {
        $this->reminderHours = (int)setting('REMINDER_HOURS');
        $this->lapseHours = (int)setting('LAPSE_HOURS');
        $this->notifier = new NotificationService();
        $this->requests = new RequestController();
    }

    /** Runs every job and returns the counts. */
    public function run(): array
    {
        return ['reminders' => $this->sendReminders(), 'lapsed' => $this->lapseRequests(), 'completed' => $this->completeRequests(),
                'emails' => $this->notifier->retryFailedEmails()];
    }

    /** One reminder e-mail to the approving head for each request pending more than one day (SDD 5.22.2.2). */
    public function sendReminders(): int
    {
        $n = 0;
        foreach (Request::findPendingOlderThan($this->reminderHours) as $r) {
            if ((int)$r['reminder_sent'] || strtotime($r['depart_datetime']) <= time()) { continue; }
            $head = $this->requests->approverOf($r);
            if (!$head) { continue; }
            $lapseAt = min(strtotime($r['date_submitted']) + $this->lapseHours * 3600, strtotime($r['depart_datetime']));
            $left = max(1, (int)round(($lapseAt - time()) / 3600));
            $sent = $this->notifier->sendTemplate($head['email'], EmailTemplate::reminder((string)$head['name'], $this->requests->oneLine($r), $left,
                NotificationService::url('staff/request.php?id=' . $r['request_id']), (int)$r['request_id']));
            if ($sent || !mailEnabled()) {
                Request::update((int)$r['request_id'], ['reminder_sent' => 1]);
                RequestStatusHistory::record((int)$r['request_id'], $r['status'], $r['status'], null, 'Reminder email sent to ' . $head['name']);
                $n++;
            }
        }
        return $n;
    }

    /**
     * Marks every request (Personal included) that is still not fully approved (Pending, Approved by HoD or Driver Assigned)
     * more than 48 hours after submission, or when its departure time comes, whichever is first, as Lapsed (SDD 5.22.2.1).
     * Its tasks are cancelled, so the assigned drivers and the vehicle units are released, and the drivers are told.
     */
    public function lapseRequests(): int
    {
        $n = 0;
        $list = [];
        foreach (Request::findUnapprovedOlderThan($this->lapseHours) as $r) { $list[(int)$r['request_id']] = [$r, 'Not approved within two days']; }
        foreach (Request::findUnapprovedDeparted() as $r) { $list[(int)$r['request_id']] ??= [$r, 'Not approved before the departure time']; }
        foreach ($list as $id => [$r, $why]) {
            Database::beginTransaction();
            $now = Request::findByID($id, true);
            if ($now['status'] !== $r['status']) { Database::rollback(); continue; }
            Request::updateStatus($id, Request::LAPSED, null, $why);
            $tasks = Task::findByRequest($id);
            foreach ($tasks as $t) {
                if ($t['status'] !== Task::COMPLETED) { Task::updateStatus((int)$t['task_id'], Task::CANCELLED); }
                if ($p = DriverReplacement::findPendingByTask((int)$t['task_id'])) { DriverReplacement::updateStatus((int)$p['replacement_id'], DriverReplacement::REJECTED, null); }
            }
            Database::commit();
            $this->notifier->notify([(int)$r['requester_id']], "Your vehicle request #$id has lapsed: " . lcfirst($why) . '.', 'staff/request.php?id=' . $id);
            $drivers = array_values(array_unique(array_filter(array_map('intval', array_column($tasks, 'driver_id')))));
            if ($drivers) {
                $this->notifier->notify($drivers, "Vehicle request #$id (" . $r['destination'] . ', ' . fmtDT($r['depart_datetime']) . ') lapsed because it was not fully approved in time. Your task on it was cancelled.', 'driver/tasks.php');
                $this->notifier->notifyAdmins("Vehicle request #$id lapsed with driver(s) already assigned: the tasks were cancelled and the driver(s) are free again.", 'staff/request.php?id=' . $id);
            }
            $n++;
        }
        return $n;
    }

    /** Approved requests are Completed once the return date has passed (the drivers may still submit their task reports). */
    public function completeRequests(): int
    {
        $n = 0;
        foreach (Request::findApprovedReturned() as $r) {
            Request::updateStatus((int)$r['request_id'], Request::COMPLETED, null, 'The trip has ended');
            $n++;
        }
        return $n;
    }

    /** Runs the jobs at most once every 5 minutes (page loads). */
    public static function runThrottled(): void
    {
        $f = sys_get_temp_dir() . '/dsms_jobs_' . md5(DB_NAME . __DIR__);
        if (is_file($f) && time() - (int)@filemtime($f) < 300) { return; }
        $h = @fopen($f, 'c');
        if (!$h || !flock($h, LOCK_EX | LOCK_NB)) { return; }
        touch($f);
        try { (new self())->run(); } catch (Throwable $e) { appLog('error', 'jobs: ' . $e->getMessage()); }
        flock($h, LOCK_UN); fclose($h);
    }
}
