<?php
// ============================================================
// includes/dashboard_ui.php  -  small pieces of HTML shared by the dashboards
// ============================================================


function dh($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

/**
 * The overview: one wide cell with what matters most now, then two or three small cells, split by thin lines.
 * $wide: ['n' => number] or ['ts' => time of a trip] or neither (an empty calendar), with 'label', 'title', 'meta', 'href' and
 *        'hot' (it needs action: the cell turns gold). 'title' and 'meta' are HTML, one span for each text that is translated.
 * $cells: [['label' => .., 'n' => .., 'note' => HTML, 'href' => ?.., 'hot' => ?bool, 'months' => ?int[]], ...]
 */
function dashOver(array $wide, array $cells, bool $solo = false): string
{
    $lead = isset($wide['n']) ? '<b class="ov-big dash-kpi-value">' . (int)$wide['n'] . '</b>'
          : (isset($wide['ts']) ? '<span class="ov-day"><span>' . date('D', $wide['ts']) . '</span><b>' . date('j', $wide['ts']) . '</b></span>'
                                : '<span class="ov-day"><i class="fas fa-calendar-check" aria-hidden="true"></i></span>');
    $h = '<div class="dash-over' . ($solo ? ' is-solo' : '') . '"><div class="ov-grid' . (count($cells) === 2 ? ' is-three' : '') . '">'
       . '<a class="ov-wide' . (isset($wide['n']) && !$wide['n'] ? ' is-zero' : '') . (!empty($wide['hot']) ? ' is-hot' : '') . '" href="' . dh($wide['href']) . '">' . $lead
       . '<span class="ov-text"><span class="ov-label">' . dh($wide['label']) . '</span><strong>' . $wide['title'] . '</strong>' . (($wide['meta'] ?? '') !== '' ? '<span class="ov-note">' . $wide['meta'] . '</span>' : '') . '</span>'
       . '<span class="ov-go" aria-hidden="true"><i class="fas fa-arrow-right"></i></span></a>';
    foreach ($cells as $c) {
        $cls = 'ov-cell' . ($c['n'] ? '' : ' is-zero') . (!empty($c['hot']) && $c['n'] ? ' is-hot' : '');
        $in = '<span class="ov-label">' . dh($c['label']) . '</span><span class="ov-mid"><b class="dash-kpi-value">' . (int)$c['n'] . '</b>' . (isset($c['months']) ? dashSpark($c['months']) : '') . '</span><span class="ov-note">' . $c['note'] . '</span>';
        $h .= !empty($c['href']) ? '<a class="' . $cls . '" href="' . dh($c['href']) . '">' . $in . '</a>' : '<div class="' . $cls . '">' . $in . '</div>';
    }
    return $h . '</div></div>';
}

/** A small line of the last months, this month at the right end. Nothing when every month is empty. */
function dashSpark(array $values): string
{
    if (!array_sum($values)) { return ''; }
    $values = array_values($values); $max = max($values); $pts = [];
    foreach ($values as $i => $v) { $pts[] = [$i * 100 / max(1, count($values) - 1), 30 - 26 * $v / $max]; }
    $d = dashSmooth($pts, 4, 30);
    return '<svg class="ov-spark" viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"><path class="fill" d="' . $d . ' L100 32 L0 32 Z"/><path class="line" d="' . $d . '"/></svg>';
}

/** This month against the one before, in words. */
function dashVersus(array $months): string
{
    $d = $months[5] - $months[4];
    return $d === 0 ? 'Same as last month' : abs($d) . ($d > 0 ? ' more' : ' fewer') . ' than last month';
}

/** "Tomorrow, 8:00 am" for the next days, otherwise the date. HTML: the day is translated on its own. */
function dashWhen(string $dt): string
{
    $ts = strtotime($dt);
    $day = [date('Y-m-d') => 'Today', date('Y-m-d', strtotime('+1 day')) => 'Tomorrow'][date('Y-m-d', $ts)] ?? null;
    return $day ? '<span>' . $day . '</span>, ' . date('g:i a', $ts) : dashSoon($dt);
}

/** "Tue, 05 Jan, 9:00 am": a coming date without its year, so the line stays short. */
function dashSoon(string $dt): string
{
    return date('D, d M, g:i a', strtotime($dt));
}

/** The sentence under the greeting: "Your next trip is tomorrow at 8:00 am." $what: 'trip' or 'task'. */
function dashSayNext(string $what, string $dt): string
{
    $ts = strtotime($dt);
    if ($ts <= time()) { return "Your $what is in progress now."; }
    $day = [date('Y-m-d') => 'today', date('Y-m-d', strtotime('+1 day')) => 'tomorrow'][date('Y-m-d', $ts)] ?? null;
    return "Your next $what is " . ($day ? $day . ' at ' . date('g:i a', $ts) : 'on ' . dashSoon($dt)) . '.';
}

/** The wide cell when nothing waits: the next trip, or an empty calendar. */
function dashOverTrip(?array $r, string $href, string $emptyHref, string $emptyNote): array
{
    return $r ? ['ts' => strtotime($r['depart_datetime']), 'label' => 'Next trip', 'title' => dh($r['destination']), 'meta' => dashWhen($r['depart_datetime']), 'href' => $href]
              : ['label' => 'Next trip', 'title' => 'No trip is planned', 'meta' => $emptyNote, 'href' => $emptyHref];
}

/** All the requests (or tasks) of each month of a monthlyTrend(). */
function dashMonthTotals(array $trend): array
{
    unset($trend['months']);
    return array_map(fn(...$n) => array_sum($n), ...array_values($trend));
}

/** The note of a cell that counts waiting requests: how many lapse within a day. */
function dashFootLapse(array $requests): string
{
    $n = count(array_filter($requests, fn($r) => lapsesSoon(lapseHoursLeft($r))));
    return !$requests ? 'Nothing is waiting' : ($n ? $n . ($n === 1 ? ' lapses' : ' lapse') . ' within 24 h' : 'None lapse within 24 h');
}

/** The last row of a capped list: "+ N more", linking to the full list. Empty when everything is shown. */
function dashMore(int $total, int $shown, string $href): string
{
    $n = $total - $shown;
    return $n > 0 ? '<a class="dash-row dash-more" href="' . dh($href) . '"><span>+ ' . $n . ' more</span><span class="text-xs">View all</span></a>' : '';
}

/** The approval steps of a request and the index of the last one done: [steps, at]. */
function dashStepList(array $r): array
{
    $steps = $r['driver_option'] === Request::WITH_DRIVER
        ? [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED, Request::APPROVED]
        : [Request::PENDING, Request::APPROVED_BY_HOD, Request::APPROVED];
    if ($r['purpose_type'] === Request::PERSONAL) { $steps = array_values(array_diff($steps, [Request::APPROVED_BY_HOD])); }
    $at = array_search($r['status'], $steps, true);
    return [$steps, $at === false ? ($r['status'] === Request::COMPLETED ? count($steps) : -1) : $at];
}

/** The steps of a request, with the current one marked. */
function dashStepper(array $r): string
{
    $steps = $r['driver_option'] === Request::WITH_DRIVER
        ? [Request::PENDING, Request::APPROVED_BY_HOD, Request::DRIVER_ASSIGNED, Request::APPROVED]
        : [Request::PENDING, Request::APPROVED_BY_HOD, Request::APPROVED];
    if ($r['purpose_type'] === Request::PERSONAL) { $steps = array_values(array_diff($steps, [Request::APPROVED_BY_HOD])); }
    $steps = array_combine($steps, $steps);
    $keys = array_keys($steps);
    $at = array_search($r['status'], $keys, true);
    if ($at === false) { $at = $r['status'] === Request::COMPLETED ? count($keys) : -1; }
    $h = '<ol class="dash-steps">';
    foreach ($keys as $i => $k) {
        $cls = $i < $at ? 'done' : ($i === $at ? 'now' : '');
        $h .= '<li class="' . $cls . '"><span class="dot"></span><span class="lbl">' . dh($steps[$k]) . '</span></li>';
    }
    return $h . '</ol>';
}

/** The name to greet with: "Norliza binti Abdul Rahman" -> "Norliza". */
function dashShortName(string $full): string
{
    return explode(' bin ', explode(' binti ', trim($full))[0])[0];
}

/**
 * The top of every dashboard: greeting and one sentence ($say) on the left, up to two pill buttons on the right
 * ([label, href, icon, primary?]), and the overview ($over, from dashOver()) as the lower half of the band.
 * When the overview has something to act on ($hot) it holds the only gold spot, so the buttons step back.
 */
function dashHeader(array $buttons, string $sub, string $say = '', string $over = '', bool $hot = false): string
{
    $h = '<div class="page-band page-band-over mb-6' . ($hot ? ' is-hot' : '') . '" data-dashboard><div class="ov-top"><div>'
       . ($sub !== '' ? '<p class="text-sm">' . dh($sub) . '</p>' : '')
       . '<h1>' . dashGreeting() . ', ' . dh(dashShortName($_SESSION['full_name'] ?? '')) . '</h1>' . ($say !== '' ? '<p class="ov-say">' . dh($say) . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">';
    foreach ($buttons as [$label, $href, $icon, $primary]) {
        $h .= '<a class="btn' . ($primary ? ' btn-neutral' : '') . '" href="' . dh($href) . '"><i class="fas fa-' . dh($icon) . '"></i>' . dh($label) . '</a>';
    }
    return $h . '</div></div>' . $over . '</div>';
}

/** Up to two initials of a name, for the small avatar circles. */
function dashInitials(string $name): string
{
    $parts = array_values(array_filter(preg_split('/\s+/', trim($name)), fn($w) => !in_array(strtolower($w), ['bin', 'binti', 'a/l', 'a/p'], true)));
    return strtoupper(substr($parts[0] ?? '?', 0, 1) . substr($parts[1] ?? '', 0, 1));
}

/** "Good morning" / "Good afternoon" / "Good evening" (Malaysia time). */
function dashGreeting(): string
{
    $h = (int)date('G');
    return $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
}

/** The small rounded labels in the hero banner: [[icon, text], ...] */
function dashChips(array $chips): string
{
    $h = '';
    foreach ($chips as [$icon, $text]) { $h .= '<span class="dash-chip"><i class="fas fa-' . dh($icon) . '"></i>' . dh($text) . '</span>'; }
    return $h;
}

/** A friendly empty state. */
function dashEmpty(string $text, string $icon = 'mug-hot'): string
{
    return '<div class="dash-empty"><i class="fas fa-' . dh($icon) . '"></i>' . dh($text) . '</div>';
}

/** DaisyUI colour name for the alert tones. */
function dashTone(string $tone): string
{
    return ['danger' => 'error', 'secondary' => 'neutral'][$tone] ?? $tone;
}

/** Waiting time as a short text: "3 h", "2 days". */
function dashWaiting($hours): string
{
    $h = (int)$hours;
    return $h < 48 ? max(0, $h) . ' h' : intdiv($h, 24) . ' days';
}

/** The tones the charts use: the theme's own colours, so light and dark mode both work. */
const DASH_TONE = ['primary' => 'var(--color-primary)', 'warning' => 'var(--color-warning)', 'error' => 'var(--color-error)', 'info' => 'var(--color-info)', 'neutral' => 'var(--color-neutral)', 'secondary' => 'var(--color-secondary)'];

function dashSmooth(array $pts, float $yMin = -INF, float $yMax = INF): string
{
    $d = 'M' . round($pts[0][0], 1) . ' ' . round($pts[0][1], 1);
    for ($i = 0; $i < count($pts) - 1; $i++) {
        $p0 = $pts[max(0, $i - 1)]; $p1 = $pts[$i]; $p2 = $pts[$i + 1]; $p3 = $pts[min(count($pts) - 1, $i + 2)];
        $c1x = $p1[0] + ($p2[0] - $p0[0]) / 6; $c1y = $p1[1] + ($p2[1] - $p0[1]) / 6;
        $c2x = $p2[0] - ($p3[0] - $p1[0]) / 6; $c2y = $p2[1] - ($p3[1] - $p1[1]) / 6;
        $c1y = min($yMax, max($yMin, $c1y)); $c2y = min($yMax, max($yMin, $c2y));   // never dip below the baseline or above the top
        $d .= ' C' . round($c1x, 1) . ' ' . round($c1y, 1) . ' ' . round($c2x, 1) . ' ' . round($c2y, 1) . ' ' . round($p2[0], 1) . ' ' . round($p2[1], 1);
    }
    return $d;
}

function dashTotals(array $labels, array $series): array
{
    $t = [];
    foreach ($labels as $i => $_) { $t[$i] = array_sum(array_map(fn($s) => (int)($s['data'][$i] ?? 0), $series)); }
    return $t;
}

/**
 * Trend line drawn as plain SVG (no chart library, so it also works offline): the total per month as a smooth line with a soft
 * fill, this month marked with a bubble. $series: [['label' => .., 'tone' => .., 'data' => [..]], ..], shown as count chips below.
 * The line draws itself on load (assets/js/motion.js, path[data-draw-path]).
 */
function dashLine(array $labels, array $series, string $title): string
{
    static $n = 0; $n++;
    $tot = dashTotals($labels, $series);
    $max = max(1, ...$tot); $step = max(1, (int)ceil($max / 3)); $top = $step * (int)ceil($max / $step);
    $W = 440; $H = 200; $L = 30; $R = 14; $T = 30; $B = 30; $pw = $W - $L - $R; $ph = $H - $T - $B; $c = count($labels); $g = $pw / max(1, $c);
    $yOf = fn($v) => $T + $ph - $ph * $v / $top; $xOf = fn($i) => $L + $g * ($i + .5);
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="dash-svg" role="img" aria-label="' . dh($title . ': ' . implode(', ', $tot)) . '"><defs><linearGradient id="lg' . $n . '" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--color-primary)" stop-opacity=".34"/><stop offset="1" stop-color="var(--color-primary)" stop-opacity="0"/></linearGradient></defs>';
    for ($v = 0; $v <= $top; $v += $step) {
        $y = round($yOf($v), 1);
        $svg .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $y . '" y2="' . $y . '" stroke="currentColor" stroke-opacity="' . ($v ? '.09' : '.25') . '"' . ($v ? ' stroke-dasharray="3 5"' : '') . '/><text x="' . ($L - 8) . '" y="' . ($y + 4) . '" text-anchor="end" font-size="12" fill="currentColor" fill-opacity=".55">' . $v . '</text>';
    }
    $pts = []; foreach ($tot as $i => $v) { $pts[] = [$xOf($i), $yOf($v)]; }
    $line = dashSmooth($pts, $T, $yOf(0));
    $svg .= '<path data-fade d="' . $line . ' L' . round($xOf($c - 1), 1) . ' ' . round($yOf(0), 1) . ' L' . round($xOf(0), 1) . ' ' . round($yOf(0), 1) . ' Z" fill="url(#lg' . $n . ')"/>';
    $svg .= '<path data-draw-path pathLength="1" d="' . $line . '" fill="none" stroke="var(--color-primary)" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="1"/>';
    $cur = date('Y-m');
    foreach ($labels as $i => $m) {
        [$x, $y] = $pts[$i]; $isCur = $m === $cur;
        $svg .= '<g data-fade><circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="' . ($isCur ? 6 : 4) . '" fill="var(--color-base-100)" stroke="var(--color-primary)" stroke-width="' . ($isCur ? 3.5 : 2.5) . '"><title>' . dh(date('M Y', strtotime($m . '-01')) . ': ' . $tot[$i]) . '</title></circle>';
        if ($isCur) { $svg .= '<rect x="' . round($x - 15, 1) . '" y="' . round($y - 32, 1) . '" width="30" height="21" rx="10.5" fill="var(--color-primary)"/><text x="' . round($x, 1) . '" y="' . round($y - 17.5, 1) . '" text-anchor="middle" font-size="12.5" font-weight="700" fill="var(--color-primary-content)">' . $tot[$i] . '</text>'; }
        $svg .= '</g><text x="' . round($x, 1) . '" y="' . ($H - 9) . '" text-anchor="middle" font-size="12.5" fill="currentColor" fill-opacity="' . ($isCur ? 1 : .6) . '"' . ($isCur ? ' font-weight="700"' : '') . '>' . dh(date('M', strtotime($m . '-01'))) . '</text>';
    }
    $totals = array_map(fn($s) => array_sum($s['data']), $series);
    return '<div class="dash-chart-svg">' . $svg . '</svg></div><div class="mt-3 flex flex-wrap gap-2">' . dashSeriesChips($series, $totals) . '</div>';
}

function dashSeriesChips(array $series, array $totals): string
{
    $h = '';
    foreach ($series as $i => $s) { $h .= '<span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold" style="background:color-mix(in oklab,' . (DASH_TONE[$s['tone']] ?? $s['tone']) . ' 14%,transparent)"><span class="size-2 rounded-full" style="background:' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '"></span>' . dh($s['label']) . ' <b class="tabular-nums">' . (int)$totals[$i] . '</b></span>'; }
    return $h;
}

/** A ring split by the series, with the total in the middle and a list with counts and percentages beside it. The segments draw one after the other (circle[data-seg]). */
function dashDonut(array $labels, array $series, string $title): string
{
    $totals = array_map(fn($s) => (int)array_sum($s['data']), $series);
    $sum = array_sum($totals);
    $r = 56; $C = 2 * M_PI * $r; $gap = $sum > 0 && count(array_filter($totals)) > 1 ? 5 : 0;
    $svg = '<svg viewBox="0 0 160 160" class="mx-auto block w-full" role="img" aria-label="' . dh($title . ': ' . $sum) . '"><circle cx="80" cy="80" r="' . $r . '" fill="none" stroke="currentColor" stroke-opacity=".08" stroke-width="20"/>';
    $off = 0;
    foreach ($series as $i => $s) {
        if ($totals[$i] <= 0) { continue; }
        $len = $C * $totals[$i] / $sum;
        $svg .= '<circle data-seg="' . round(max(0, $len - $gap), 2) . '" data-c="' . round($C, 2) . '" cx="80" cy="80" r="' . $r . '" fill="none" stroke="' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '" stroke-width="20" stroke-linecap="butt" stroke-dasharray="' . round(max(0, $len - $gap), 2) . ' ' . round($C - max(0, $len - $gap), 2) . '" stroke-dashoffset="' . round(-$off, 2) . '" transform="rotate(-90 80 80)"><title>' . dh($s['label'] . ': ' . $totals[$i]) . '</title></circle>';
        $off += $len;
    }
    $svg .= '<text x="80" y="82" text-anchor="middle" font-size="34" font-weight="800" fill="currentColor" style="font-variant-numeric:tabular-nums">' . $sum . '</text><text x="80" y="100" text-anchor="middle" font-size="10.5" fill="currentColor" fill-opacity=".6">' . dh($title) . '</text></svg>';
    $rows = '';
    foreach ($series as $i => $s) {
        $pct = $sum ? round(100 * $totals[$i] / $sum) : 0;
        $rows .= '<div class="flex items-center gap-3 text-sm"><span class="size-3 shrink-0 rounded-full" style="background:' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '"></span><span class="min-w-0 flex-1">' . dh($s['label']) . '</span><b class="tabular-nums">' . $totals[$i] . '</b><span class="w-10 text-end text-xs text-base-content/70 tabular-nums">' . $pct . '%</span></div>';
    }
    return '<div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-4"><div class="dash-chart-svg w-[190px] shrink-0">' . $svg . '</div><div class="flex min-w-[210px] flex-1 flex-col gap-3">' . $rows . '<div class="mt-1 text-xs text-base-content/70">Last 6 months</div></div></div>';
}

/**
 * Horizontal bars, one row per person: [['name' => .., 'parts' => [n, n, n], 'total' => n]], with the legend from $series
 * ([['label' => .., 'tone' => ..], ...]). Each bar grows from the left (the progress-bar motion in motion.js).
 */
function dashRows(array $rows, array $series, string $unit): string
{
    $max = max(1, ...array_column($rows, 'total'));
    $h = '<div class="dash-rows">';
    foreach ($rows as $r) {
        $segs = '';
        foreach ($r['parts'] as $i => $v) {
            if ($v > 0) { $segs .= '<span style="width:' . round(100 * $v / $max, 2) . '%;background:' . (DASH_TONE[$series[$i]['tone']] ?? $series[$i]['tone']) . '" title="' . dh($series[$i]['label'] . ': ' . $v) . '"></span>'; }
        }
        $h .= '<div class="dash-rows-line"><span class="dash-rows-name" title="' . dh($r['name']) . '">' . dh(dashShortName($r['name'])) . '</span>'
            . '<div class="dash-rows-bar" role="progressbar" aria-valuemin="0" aria-valuemax="' . $max . '" aria-valuenow="' . (int)$r['total'] . '" aria-label="' . dh($r['name'] . ': ' . $r['total'] . ' ' . $unit) . '">' . $segs . '</div>'
            . '<b class="dash-rows-n">' . (int)$r['total'] . '</b></div>';
    }
    $h .= '</div><ul class="dash-legend">';
    foreach ($series as $s) { $h .= '<li><span style="background:' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '"></span>' . dh($s['label']) . '</li>'; }
    return $h . '</ul>';
}

/** The "requests per month" card (line), from RequestController::monthlyTrend(). Empty state when nothing is in the period. */
function dashRequestsChart(array $trend, string $title, string $classes = ''): string
{
    $h = '<section class="dash-card ' . dh($classes) . '"><h2><span><i class="fas fa-chart-line"></i>' . dh($title) . '</span><small class="text-base-content/60">Last 6 months</small></h2>';
    if (!array_sum($trend['done']) && !array_sum($trend['open']) && !array_sum($trend['closed'])) {
        return $h . dashEmpty('No request in these months yet.', 'chart-line') . '</section>';
    }
    return $h . dashLine($trend['months'], dashRequestSeries($trend), $title) . '</section>';
}

/** The same numbers as a ring: how the requests of the last 6 months ended up. */
function dashRequestsDonut(array $trend, string $title, string $classes = ''): string
{
    $h = '<section class="dash-card ' . dh($classes) . '"><h2><span><i class="fas fa-chart-pie"></i>' . dh($title) . '</span></h2>';
    if (!array_sum($trend['done']) && !array_sum($trend['open']) && !array_sum($trend['closed'])) {
        return $h . dashEmpty('No request in these months yet.', 'chart-pie') . '</section>';
    }
    return $h . dashDonut($trend['months'], dashRequestSeries($trend), 'requests') . '</section>';
}

function dashRequestSeries(array $trend): array
{
    return [
        ['label' => 'Approved or completed', 'tone' => 'primary', 'data' => $trend['done']],
        ['label' => 'In progress', 'tone' => 'warning', 'data' => $trend['open']],
        ['label' => 'Rejected, cancelled or lapsed', 'tone' => 'error', 'data' => $trend['closed']],
    ];
}

/**
 * A chart. $type: doughnut|bar|line; $labels: string[]; $datasets: [['label'=>..., 'data'=>[...], 'color'=>'#hex'], ...].
 * A table with the same numbers is shown when the chart library cannot load (no internet).
 */
function dashChart(string $id, string $type, array $labels, array $datasets, array $opts = []): string
{
    $tr = fn($s) => function_exists('t') ? t((string)$s) : (string)$s;
    $tLabels = array_map($tr, array_values($labels));
    $tDatasets = array_map(function ($d) use ($tr) {
        if (isset($d['label'])) { $d['label'] = $tr($d['label']); }
        return $d;
    }, $datasets);
    $cfg = ['type' => $type, 'labels' => $tLabels, 'datasets' => $tDatasets, 'opts' => $opts];
    $centre = isset($opts['centre']) ? '<div class="dash-chart-centre"><div><b>' . dh($opts['centre'][0]) . '</b><span>' . dh($tr($opts['centre'][1])) . '</span></div></div>' : '';
    // A short spoken summary for screen readers; the full numbers are in the table below the chart
    $summary = [];
    foreach ($tLabels as $i => $l) { $summary[] = $l . ' ' . implode('/', array_map(fn($d) => (string)($d['data'][$i] ?? ''), $tDatasets)); }
    $aria = implode(', ', array_column($tDatasets, 'label')) . ': ' . implode(', ', array_slice($summary, 0, 12)) . (count($summary) > 12 ? ' …' : '');
    $h = '<div class="dash-chart" style="height:' . (int)($opts['height'] ?? 240) . 'px"><canvas id="' . dh($id) . '" role="img" aria-label="' . dh($aria) . '" data-chart="' . dh(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '"></canvas>' . $centre . '</div>';
    $h .= '<div class="dash-chart-fallback sr-only"><table class="table text-sm"><caption class="sr-only">Chart data</caption><tbody>';
    foreach ($labels as $i => $l) {
        $h .= '<tr><td>' . dh($l) . '</td>';
        foreach ($datasets as $d) { $h .= '<td class="text-end">' . dh($d['data'][$i] ?? '') . '</td>'; }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

/** Loads Chart.js and draws every canvas made by dashChart(). Call once, at the end of the page content. */
function dashChartScript(): void
{
    ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function () {
    var canvases = document.querySelectorAll('canvas[data-chart]');
    // the light palette, swapped for brighter tones that read on the dark theme
    var DARK = { '#0b5d3b': '#10b981', '#13a86a': '#34d399', '#1d4ed8': '#60a5fa', '#64748b': '#cbd5e1', '#101814': '#e7eeea' };
    function tone(c) { return document.documentElement.getAttribute('data-theme') === 'uis' ? (DARK[c] || c) : c; }
    function draw() {
    var light = document.documentElement.getAttribute('data-theme') === 'uis-light';
    canvases.forEach(function (el) {
        var old = typeof Chart !== 'undefined' && Chart.getChart(el); if (old) { old.destroy(); }
        var wrap = el.closest('.dash-chart');
        if (typeof Chart === 'undefined') {            // no chart library: show the numbers instead
            wrap.classList.add('hidden');
            var t = wrap.nextElementSibling;
            if (t) { t.classList.remove('sr-only'); }
            return;
        }
        Chart.defaults.color = light ? 'rgba(19,34,27,.75)' : 'rgba(230,239,233,.75)'; Chart.defaults.borderColor = light ? 'rgba(19,34,27,.08)' : 'rgba(255,255,255,.08)';
        var c = JSON.parse(el.getAttribute('data-chart'));
        var o = c.opts || {};
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var narrow = window.innerWidth < 576, stacked = !!o.stacked, horizontal = !!o.horizontal, round = c.type === 'doughnut';
        var datasets = c.datasets.map(function (d) {
            var color = tone(d.color || '#15804f');
            if (d.colors) { d = Object.assign({}, d, { colors: d.colors.map(tone) }); }
            var set = { label: d.label, data: d.data, borderWidth: round ? 2 : (c.type === 'line' ? 3 : 0), borderRadius: c.type === 'bar' ? 4 : 0 };
            if (round) { set.backgroundColor = d.colors; }
            else { set.backgroundColor = c.type === 'line' ? color + '33' : (d.colors || color); set.borderColor = d.colors || color; }
            if (c.type === 'line') { set.fill = true; set.tension = 0.35; set.pointRadius = 4; set.pointBackgroundColor = color; }
            return set;
        });
        var options = { responsive: true, maintainAspectRatio: false, animation: calm ? false : { duration: 400 },
            plugins: { legend: { display: round || datasets.length > 1, position: round && !narrow ? 'right' : 'bottom', labels: { boxWidth: 12, usePointStyle: true } } } };
        if (round) { options.cutout = '62%'; }
        else {
            options.indexAxis = horizontal ? 'y' : 'x';
            options.scales = { x: { stacked: stacked, grid: { display: horizontal }, beginAtZero: true, ticks: horizontal ? { precision: 0 } : {} }, y: { stacked: stacked, beginAtZero: true, ticks: { precision: 0 } } };
            if (horizontal) {                   // long names would be cut off in a narrow card: shorten them
                options.scales.y.ticks.callback = function (v) { var l = this.getLabelForValue(v); return l.length > 18 ? l.slice(0, 17) + '…' : l; };
            }
        }
        new Chart(el, { type: c.type, data: { labels: c.labels, datasets: datasets }, options: options });
    });
    }
    draw();
    document.addEventListener('uis-theme', draw);
})();
</script>
<?php
}
