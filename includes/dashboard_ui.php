<?php
// ============================================================
// includes/dashboard_ui.php  -  small pieces of HTML shared by the dashboards
// ============================================================


function dh($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

/** A KPI card. $trend comes from dashTrend() (or null). $good: is "up" good news? */
function dashKpi(string $label, $value, string $icon, string $tone, ?string $href = null, ?array $trend = null, bool $upIsGood = true, string $hint = ''): string
{
    $t = '';
    if ($trend !== null) {
        $up = $trend['dir'] === 'up'; $flat = $trend['dir'] === 'flat';
        $cls = $flat ? 'text-base-content/60' : (($up === $upIsGood) ? 'text-success' : 'text-error');
        $arrow = $flat ? 'minus' : ($up ? 'arrow-trend-up' : 'arrow-trend-down');
        $t = '<span class="dash-trend ' . $cls . '" title="Compared with last month"><i class="fas fa-' . $arrow . '"></i> ' . ($trend['pct'] === null ? 'new' : ($trend['pct'] > 0 ? '+' : '') . $trend['pct'] . '%') . '</span>';
    }
    $hot = in_array($tone, ['warning', 'danger'], true) && (float)$value > 0 ? ' dash-kpi-hot' : '';
    $inner = '<div class="dash-kpi dash-kpi-' . dh($tone) . $hot . '"><div class="dash-kpi-icon"><i class="fas fa-' . dh($icon) . '"></i></div>'
           . '<div class="dash-kpi-body"><div class="dash-kpi-value">' . dh($value) . ' ' . $t . '</div><div class="dash-kpi-label">' . dh($label) . '</div>'
           . ($hint !== '' ? '<div class="dash-kpi-hint">' . dh($hint) . '</div>' : '') . '</div></div>';
    return $href ? '<a class="block h-full no-underline" href="' . dh($href) . '">' . $inner . '</a>' : $inner;
}

/** The last row of a capped list: "+ N more", linking to the full list. Empty when everything is shown. */
function dashMore(int $total, int $shown, string $href): string
{
    $n = $total - $shown;
    return $n > 0 ? '<a class="dash-row dash-more" href="' . dh($href) . '"><span>+ ' . $n . ' more</span><span class="text-xs">View all</span></a>' : '';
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

/** The top of every dashboard: greeting on the left, up to two pill buttons on the right ([label, href, icon, primary?]). */
function dashHeader(array $buttons, string $sub = ''): string
{
    $h = '<div class="page-band mb-6 flex flex-wrap items-end justify-between gap-4" data-dashboard><div>';
    if ($sub !== '') { $h .= '<p class="text-sm text-base-content/65">' . dh($sub) . '</p>'; }
    $h .= '<h1>' . dashGreeting() . ', ' . dh(dashShortName($_SESSION['full_name'] ?? '')) . '</h1></div><div class="flex flex-wrap items-center gap-2">';
    foreach ($buttons as [$label, $href, $icon, $primary]) {
        $h .= '<a class="btn' . ($primary ? ' btn-neutral' : '') . '" href="' . dh($href) . '"><i class="fas fa-' . dh($icon) . '"></i>' . dh($label) . '</a>';
    }
    return $h . '</div></div>';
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

/**
 * Stacked column chart drawn as plain SVG (no chart library, so it also works offline).
 * $labels: the x axis ("2026-12" turns into "Dec"); $series: [['label' => 'Done', 'tone' => 'primary', 'data' => [..]], ...].
 * The columns grow from the baseline when the page opens (assets/js/motion.js, rect[data-bar]).
 */
function dashColumns(array $labels, array $series, string $title): string
{
    $n = count($labels);
    $totals = [];
    foreach ($labels as $i => $_) { $totals[$i] = array_sum(array_map(fn($s) => (int)($s['data'][$i] ?? 0), $series)); }
    $max = max(1, ...$totals);
    $step = max(1, (int)ceil($max / 4));
    $top = $step * (int)ceil($max / $step);
    $W = 440; $H = 200; $L = 30; $R = 8; $T = 20; $B = 30;
    $pw = $W - $L - $R; $ph = $H - $T - $B;
    $yOf = fn($v) => $T + $ph - ($ph * $v / $top);
    $g = $pw / max(1, $n); $bw = min(44, $g * 0.56);
    $aria = $title . ': ';
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="dash-svg" role="img" aria-label="__ARIA__">';
    for ($v = 0; $v <= $top; $v += $step) {
        $y = round($yOf($v), 1);
        $svg .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $y . '" y2="' . $y . '" stroke="currentColor" stroke-opacity="' . ($v === 0 ? '.28' : '.1') . '"' . ($v === 0 ? '' : ' stroke-dasharray="3 4"') . '/>'
              . '<text x="' . ($L - 6) . '" y="' . ($y + 3.5) . '" text-anchor="end" font-size="12.5" fill="currentColor" fill-opacity=".6">' . $v . '</text>';
    }
    $cur = date('Y-m');
    $summary = [];
    foreach ($labels as $i => $m) {
        $x = $L + $g * $i + ($g - $bw) / 2;
        $acc = 0;
        foreach ($series as $s) {
            $v = (int)($s['data'][$i] ?? 0);
            if ($v <= 0) { continue; }
            $y1 = $yOf($acc + $v); $h = $yOf($acc) - $y1;
            $svg .= '<rect data-bar x="' . round($x, 1) . '" y="' . round($y1, 1) . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="3" fill="' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '" stroke="var(--color-base-100)" stroke-width="1.5"><title>' . dh(date('M Y', strtotime($m . '-01')) . ' · ' . $s['label'] . ': ' . $v) . '</title></rect>';
            $acc += $v;
        }
        if ($totals[$i] > 0) {
            $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . round($yOf($totals[$i]) - 5, 1) . '" text-anchor="middle" font-size="13" font-weight="700" fill="currentColor">' . $totals[$i] . '</text>';
        }
        $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($H - 9) . '" text-anchor="middle" font-size="12.5" fill="currentColor" fill-opacity="' . ($m === $cur ? '1' : '.65') . '"' . ($m === $cur ? ' font-weight="700"' : '') . '>' . dh(date('M', strtotime($m . '-01'))) . '</text>';
        $summary[] = date('M', strtotime($m . '-01')) . ' ' . $totals[$i];
    }
    $svg = str_replace('__ARIA__', dh($aria . implode(', ', $summary)), $svg) . '</svg>';
    $legend = '<ul class="dash-legend">';
    foreach ($series as $s) { $legend .= '<li><span style="background:' . (DASH_TONE[$s['tone']] ?? $s['tone']) . '"></span>' . dh($s['label']) . '</li>'; }
    return '<div class="dash-chart-svg">' . $svg . '</div>' . $legend . '</ul>';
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

/** The "requests per month" card, from RequestController::monthlyTrend(). Empty state when nothing is in the period. */
function dashRequestsChart(array $trend, string $title, string $classes = ''): string
{
    $h = '<section class="dash-card ' . dh($classes) . '"><h2><span><i class="fas fa-chart-column"></i>' . dh($title) . '</span><small class="text-base-content/60">Last 6 months</small></h2>';
    if (!array_sum($trend['done']) && !array_sum($trend['open']) && !array_sum($trend['closed'])) {
        return $h . dashEmpty('No request in these months yet.', 'chart-column') . '</section>';
    }
    return $h . dashColumns($trend['months'], [
        ['label' => 'Approved or completed', 'tone' => 'primary', 'data' => $trend['done']],
        ['label' => 'In progress', 'tone' => 'warning', 'data' => $trend['open']],
        ['label' => 'Rejected, cancelled or lapsed', 'tone' => 'error', 'data' => $trend['closed']],
    ], $title) . '</section>';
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
