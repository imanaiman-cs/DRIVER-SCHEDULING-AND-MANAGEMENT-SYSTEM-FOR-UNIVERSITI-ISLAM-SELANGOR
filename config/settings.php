<?php
// ============================================================
// The values behind the rules (SDD class attributes). Change them here; there is no settings table (SDD Table 3.1).
// ============================================================
return [
    // AccountController
    'APP_ENV'             => getenv('DSMS_ENV') ?: 'production',   // 'development' (set DSMS_ENV=development) shows the verification code on screen while e-mail is off; never in production
    'MAX_FAILED_ATTEMPTS' => 5,        // failed logins before the account is locked
    'LOCKOUT_MINUTES'     => 15,       // how long the account stays locked
    'IDLE_TIMEOUT_MIN'    => 30,       // minutes before an idle session ends; 0 = never
    'CODE_EXPIRY_MINUTES' => 15,       // a verification code expires after this many minutes
    'UIS_EMAIL_DOMAINS'   => ['uis.edu.my'],
    // RequestController
    'BUFFER_HOURS'        => 1,        // the reservation lasts until this many hours after the return time
    'CHARGE_PER_KM'       => 3.00,     // Personal request: RM per km of the round trip
    // Passengers each vehicle of a type may carry, [min, max]. A type outside its range cannot be picked on New Request
    // (2 passengers cannot ask for a van or a bus). Several vehicles share the passengers (100 -> 3 buses).
    // A type that is not listed (Lorry) has no rule. The Administrative Assistant and the Head of Admin may override with a reason.
    'PASSENGER_RANGES'    => ['Car' => [1, 4], 'MPV' => [3, 6], 'Van' => [7, 13], 'Bus' => [14, 44]],
    'URGENT_DAYS'         => 2,        // a request whose departure date is less than this many days after the submission date is Urgent
    // AssignmentController
    'TASK_DURATION_HOURS' => 1,        // default length of the outbound and the return task
    // TaskController: starter suggestions for the Locations / Waiting point of an internal task.
    // Places typed in earlier internal tasks are suggested anyway (most used first); add the usual ones here
    // so the list is not empty on a new server, e.g. ['Cleanpro, BSP', 'Smart Laundry, BSP'].
    'INTERNAL_PLACES'     => [],
    'INTERNAL_WAITING'    => ['Parking Pengurusan', 'Bulatan', 'Susur Gajah', '1st Café'],
    // NotificationService / DriverMessage: layout of the WhatsApp message to drivers
    //   'classic' = label, then the value on the next line   'compact' = label and value on one line, in groups
    //   'icons'   = compact with a small icon before each label
    'WHATSAPP_STYLE'      => 'compact',
    // RecommendationService
    'W_TASKS'             => 0.5,      // weight of the number of tasks this month
    'W_WEEKEND'           => 0.3,      // weight of the number of weekend tasks this month
    'W_EXPERIENCE'        => 0.2,      // weight of the years of experience
    'RECOMMEND_TOP'       => 3,        // the best-ranked drivers marked Recommended
    'RECENTLY_RETURNED_HOURS' => 24,   // a driver who finished a task or leave within this many hours before the trip is flagged Recently returned
    // ScheduledJob
    'REMINDER_HOURS'      => 24,       // reminder email after one day
    'LAPSE_HOURS'         => 48,       // lapse after two days
];
