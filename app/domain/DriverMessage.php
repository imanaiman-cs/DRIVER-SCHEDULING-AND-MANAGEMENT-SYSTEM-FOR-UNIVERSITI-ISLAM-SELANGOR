<?php
// ============================================================
// DriverMessage (Domain Layer, helper of NotificationService)
// The WhatsApp text a driver gets, in the format the Vehicle Section already uses by hand:
//
//   *TUGASAN PEMANDU*                          <- title in bold
//
//   *Nama Pemandu :* FADZILLAH BIN MOHD NOOR   <- compact layout: label and value on one line, rows in groups
//   ...
//   sekiranya Pegawai lewat daripada masa ditetapkan, ...
//
// Only the WhatsApp text changes; the in-system notification and the e-mail keep their own wording.
// ============================================================

class DriverMessage
{
    private const FOOTER = 'Sekiranya Pegawai lewat daripada masa ditetapkan, Pemandu adalah dipohon untuk menghubungi Pegawai berkaitan untuk tindakan selanjutnya.';

    /**
     * A request trip. $tasks are this driver's tasks of the request (outbound and/or return).
     * Both trips: the whole period (departure to return). One trip: that trip only, marked PERGI / BALIK SAHAJA.
     */
    public static function requestTask(array $request, array $tasks, bool $replacement = false): string
    {
        $t = $tasks[0];
        $trips = array_map(fn($x) => (string)$x['trip_type'], $tasks);
        $both = count(array_unique($trips)) > 1;
        if ($both) {
            [$from, $to] = [$request['depart_datetime'], $request['return_datetime']];
            $trip = null;
        } else {
            $out = strcasecmp($trips[0], 'Outbound') === 0;
            $from = $out ? $request['depart_datetime'] : $request['return_datetime'];
            $to = null;
            $trip = $out ? 'PERGI SAHAJA' : 'BALIK SAHAJA';
        }
        $point = Request::findCoords((int)$request['request_id']);
        $rows = [
            'Nama Pemandu' => $t['driver_name'],
            'Tarikh Tugasan' => self::dates($from, $to),
            'Masa' => self::times($from, $to),
            'Perjalanan' => $trip,
            'Kenderaan' => self::vehicle($t),
            'Lokasi' => $request['destination'],
            'Peta' => self::mapLink($point, (string)$request['destination']),
            'Tempat Menunggu' => $request['pickup_location_name'] ?? '',
            'Tujuan' => $request['purpose'],
            'Pegawai' => $request['officer_name'] ?? null,
            'No. Tel' => $request['officer_phone'] ?? null,
            'Butiran Lanjut' => self::taskLink($t),
        ];
        return self::build($replacement ? 'TUGASAN PEMANDU (GANTIAN)' : 'TUGASAN PEMANDU', $rows, true);
    }

    /** An internal task (workshop, refuelling, ...). Each line of Locations gets its own map link. */
    public static function internalTask(array $t, bool $replacement = false): string
    {
        $places = [];
        foreach (preg_split('/\R/u', (string)($t['locations'] ?? '')) as $line) {
            $p = trim(preg_replace('/^\s*(\d+\s*[.)]|[-*\x{2022}])\s*/u', '', $line));
            if ($p !== '') { $places[] = $p; }
        }
        $lokasi = $places ? implode("\n", array_map(fn($i, $p) => (count($places) > 1 ? ($i + 1) . '. ' : '') . $p, array_keys($places), $places)) : null;
        $peta = $places ? implode("\n", array_map(fn($p) => self::mapLink(null, $p), $places)) : null;
        $rows = [
            'Nama Pemandu' => $t['driver_name'],
            'Tarikh Tugasan' => self::dates($t['start_datetime'], $t['end_datetime']),
            'Masa' => self::times($t['start_datetime'], $t['end_datetime']),
            'Jenis Tugasan' => self::taskType((string)$t['task_type']),
            'Kenderaan' => self::vehicle($t),
            'Lokasi' => $lokasi,
            'Peta' => $peta,
            'Tempat Menunggu' => $t['waiting_point'] ?? null,
            'Tujuan' => $t['description'] ?? null,
            'Pegawai' => $t['internal_officer_name'] ?? null,
            'No. Tel' => $t['internal_officer_phone'] ?? null,
            'Butiran Lanjut' => self::taskLink($t),
        ];
        $hasOfficer = !empty($t['internal_officer_name']) || !empty($t['internal_officer_phone']);
        return self::build($replacement ? 'TUGASAN PEMANDU (GANTIAN)' : 'TUGASAN PEMANDU', $rows, $hasOfficer);
    }

    /** One day of welfare duty (24 hours). */
    public static function welfareDuty(array $t): string
    {
        return self::build('TUGASAN PEMANDU (WELFARE DUTY)', [
            'Nama Pemandu' => $t['driver_name'],
            'Tarikh Tugasan' => self::dates($t['start_datetime'], null),
            'Masa' => '24 JAM (BERMULA ' . self::clock($t['start_datetime']) . ')',
            'Kenderaan' => self::vehicle($t),
            'Butiran Lanjut' => self::taskLink($t),
        ], false);
    }

    /** The driver who was taken off a task (replacement approved). */
    public static function removedFromTask(array $t, string $driverName, string $reason): string
    {
        return self::build('PEMBATALAN TUGASAN PEMANDU', [
            'Nama Pemandu' => $driverName,
            'Tarikh Tugasan' => self::dates($t['start_datetime'], null),
            'Masa' => self::times($t['start_datetime'], $t['end_datetime']),
            'Kenderaan' => self::vehicle($t),
            'Lokasi' => $t['destination'] ?? null,
            'Sebab' => $reason,
        ], false) . "\n\nTugasan ini telah diserahkan kepada pemandu lain.";
    }

    // ------------------------------------------------------------ formatting

    /** Layout of the message (config/settings.php WHATSAPP_STYLE): 'classic' | 'compact' | 'icons'. Tests may set it. */
    public static ?string $style = null;

    /** Rows in groups, separated by an empty line in the compact layouts. */
    private const GROUPS = [
        ['Nama Pemandu', 'Tarikh Tugasan', 'Masa', 'Perjalanan', 'Jenis Tugasan', 'Kenderaan'],
        ['Lokasi', 'Peta', 'Tempat Menunggu'],
        ['Tujuan', 'Sebab'],
        ['Pegawai', 'No. Tel'],
        ['Butiran Lanjut'],
    ];
    /** Shown under the task link: the driver must send the Task Report (UC024) after the trip. */
    private const REPORT_NOTE = 'Selepas tugasan selesai, jangan lupa hantar Laporan Tugasan melalui pautan di atas.';
    private const ICONS = ['Nama Pemandu' => "\u{1F464}", 'Tarikh Tugasan' => "\u{1F4C5}", 'Masa' => "\u{1F552}", 'Perjalanan' => "\u{1F501}",
        'Jenis Tugasan' => "\u{1F527}", 'Kenderaan' => "\u{1F697}", 'Lokasi' => "\u{1F4CD}", 'Peta' => "\u{1F5FA}\u{FE0F}", 'Tempat Menunggu' => "\u{1F4CC}",
        'Tujuan' => "\u{1F4DD}", 'Sebab' => "\u{2757}", 'Pegawai' => "\u{1F465}", 'No. Tel' => "\u{1F4DE}", 'Butiran Lanjut' => "\u{1F517}"];

    private static function build(string $title, array $rows, bool $footer): string
    {
        // Phone number as digits only (0123000001) so WhatsApp offers to call it with one tap
        if (!empty($rows['No. Tel'])) { $rows['No. Tel'] = preg_replace('/[^0-9+]/', '', (string)$rows['No. Tel']); }
        $style = self::$style ?? (string)(setting('WHATSAPP_STYLE') ?? 'classic');
        $out = ['*' . $title . '*'];
        if ($style === 'classic') {
            // label in bold, value on the next line (the format typed by hand before)
            $out[] = '';
            foreach ($rows as $label => $value) {
                $value = trim((string)$value);
                if ($value === '') { continue; }
                if ($label === 'Butiran Lanjut') { $out[] = ''; }
                $out[] = '*' . $label . ' :*';
                $out[] = in_array($label, ['Peta', 'Butiran Lanjut'], true) ? $value : mb_strtoupper($value);
            }
        } else {
            // label and value on one line, rows in groups
            foreach (self::GROUPS as $group) {
                $lines = [];
                foreach ($group as $label) {
                    $value = trim((string)($rows[$label] ?? ''));
                    if ($value === '') { continue; }
                    if (!in_array($label, ['Peta', 'Butiran Lanjut'], true)) { $value = mb_strtoupper($value); }
                    $icon = $style === 'icons' ? (self::ICONS[$label] ?? '') . ' ' : '';
                    $lines[] = $icon . '*' . $label . ' :* ' . (str_contains($value, "\n") ? "\n" . $value : $value);
                }
                if ($lines) { $out[] = ''; array_push($out, ...$lines); }
            }
        }
        if (!empty($rows['Butiran Lanjut'])) { $out[] = '_' . self::REPORT_NOTE . '_'; }
        if ($footer) { $out[] = ''; $out[] = $style === 'classic' ? self::FOOTER : '_' . self::FOOTER . '_'; }
        return implode("\n", $out);
    }

    /** 24.11.2026, or 24.11.2026 - 26.11.2026 when the trip ends on another day. */
    private static function dates(string $from, ?string $to): string
    {
        $a = date('d.m.Y', strtotime($from));
        $b = $to ? date('d.m.Y', strtotime($to)) : $a;
        return $a === $b ? $a : "$a - $b";
    }

    /** 8.00 PAGI - 4.30 PETANG (or one time). */
    private static function times(string $from, ?string $to): string
    {
        return self::clock($from) . ($to ? ' - ' . self::clock($to) : '');
    }

    private static function clock(string $dt): string
    {
        $ts = strtotime($dt);
        $h = (int)date('G', $ts);
        $part = $h < 12 ? 'PAGI' : ($h < 14 ? 'TENGAHARI' : ($h < 19 ? 'PETANG' : 'MALAM'));
        if ($h === 0) { $part = 'MALAM'; }
        return date('g.i', $ts) . ' ' . $part;
    }

    /** PROTON SAGA - BKL 995 */
    private static function vehicle(array $t): string
    {
        $name = trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? ''));
        $plate = $t['plate_no'] ?? $t['vendor_plate_no'] ?? '';
        return trim($name . ($plate !== '' ? ' - ' . $plate : ''), ' -');
    }

    private static function taskType(string $type): string
    {
        $bm = ['Workshop' => 'BENGKEL', 'Refuelling' => 'ISI MINYAK', 'Test Drive' => 'PANDU UJI', 'Operations' => 'OPERASI', 'Other' => 'LAIN-LAIN'];
        return $bm[$type] ?? $type;
    }

    /** The task page in the system (task details and the Task Report). */
    private static function taskLink(array $t): ?string
    {
        return !empty($t['task_id']) ? NotificationService::url('driver/task.php?id=' . (int)$t['task_id']) : null;
    }

    /** Google Maps: the saved pin when there is one, otherwise a search for the place. */
    private static function mapLink(?array $point, string $place): string
    {
        $q = $point ? sprintf('%.6F,%.6F', $point['lat'], $point['lng']) : str_replace(['%20', '%2C'], ['+', ','], rawurlencode($place));
        return 'https://maps.google.com/?q=' . $q;
    }
}
