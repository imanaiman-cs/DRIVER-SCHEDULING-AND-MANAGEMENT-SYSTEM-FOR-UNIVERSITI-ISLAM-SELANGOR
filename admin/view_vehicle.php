<?php
// ============================================================
// admin/view_vehicle.php  -  View Layer: VehicleUI (SDD_CLASS_103) - UC002B vehicle details, current mileage, current fuel level and upcoming bookings.
// Each upcoming booking can be moved to another vehicle (needed before Under Maintenance or Deactivate).
// ============================================================
$current_page = 'view_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireRoles([User::AA]);

$id = (int)($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$vc = new VehicleController();
$v = $vc->getVehicle($id);
if (!$v) { setFlash('danger', 'No record is found.'); header('Location: vehicles.php'); exit(); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'move') {
    redirectWithResult($vc->moveBooking((string)($_POST['kind'] ?? ''), (int)($_POST['booking_id'] ?? 0), (int)($_POST['new_vehicle'] ?? 0), $id), 'view_vehicle.php?id=' . $id . '#bookings');
}
$bookings = $vc->upcomingBookings($id);
$reports = $vc->latestReports($id);
$actions = '<a class="btn btn-ghost" href="vehicles.php"><i class="fas fa-arrow-left"></i>Back</a>';
if ($v['status'] !== Vehicle::INACTIVE) { $actions .= '<a class="btn btn-outline" href="edit_vehicle.php?id=' . $id . '"><i class="fas fa-pen"></i>Edit</a>'; }
$fuelPct = ['Full' => 100, '3/4' => 75, '1/2' => 50, '1/4' => 25, 'Empty' => 5][$v['fuel_level']] ?? 50;
$fuelCircum = 2 * M_PI * 22;
$fuelOffset = round($fuelCircum * (1 - $fuelPct / 100), 2);
$fuelSegs = (int)round($fuelPct / 10);
$latestRep = $reports[0] ?? null;
$condLabel = $v['status'] === Vehicle::ACTIVE
    ? (($latestRep && $latestRep['vehicle_condition'] === 'Problem') ? 'Attention' : 'Ready')
    : $v['status'];
// Small vertical bar heights derived from latest reports (or clean baseline)
$barHeights = [];
foreach (array_slice(array_reverse($reports), 0, 8) as $rp) {
    $barHeights[] = max(22, min(95, (int)(30 + ((int)$rp['end_mileage'] % 65))));
}
while (count($barHeights) < 8) { $barHeights[] = 20 + (count($barHeights) * 7) % 35; }
adminPageStart('Vehicle');
?>
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <a class="btn btn-sm btn-ghost" href="vehicles.php"><i class="fas fa-arrow-left"></i>Back</a>
    <div class="flex items-center gap-2">
        <?php if ($v['status'] !== Vehicle::INACTIVE): ?>
        <a class="btn btn-sm btn-outline" href="edit_vehicle.php?id=<?= $id ?>"><i class="fas fa-pen"></i>Edit</a>
        <?php endif; ?>
    </div>
</div>

<!-- Automotive Studio Showroom Stage -->
<section class="studio-stage mb-6">
    <div class="text-center">
        <div class="studio-stage-eyebrow"><?= h($v['type'] . ' · ' . $v['fuel_type'] . ' · Licence ' . $v['licence_required']) ?></div>
        <h1 class="studio-stage-title mt-1"><?= h($v['brand'] . ' ' . $v['model']) ?></h1>
        <div class="mt-2 flex items-center justify-center gap-2">
            <?= plate($v['plate_no']) ?>
            <?= vehicleStatusBadge($v['status']) ?>
        </div>
    </div>

    <div class="studio-stage-media">
        <div class="studio-stage-photo">
            <img class="h-full w-full object-cover object-center" src="<?= h(vehiclePhotoUrl($v['photo'] ?? null, $v['type'])) ?>" alt="<?= h($v['brand'] . ' ' . $v['model'] . ' (' . $v['plate_no'] . ')') ?>">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/35 via-transparent to-white/5"></div>
        </div>
        <!-- Subtle 360-style studio floor arc -->
        <svg class="studio-stage-arc" viewBox="0 0 600 54" fill="none" aria-hidden="true">
            <path d="M24 14 Q300 56 576 14" stroke="rgba(220,238,255,0.45)" stroke-width="1.5" stroke-dasharray="3 6"/>
            <circle cx="300" cy="35" r="3" fill="rgba(52,196,168,0.85)"/>
        </svg>
    </div>

    <!-- 3 Frosted Glass Metric Cards -->
    <div class="mt-2 grid grid-cols-1 gap-4 md:grid-cols-3">
        <!-- Card 1: Vehicle Details & Readiness -->
        <div class="studio-metric">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="studio-metric-icon"><i class="fas fa-car-side" aria-hidden="true"></i></span>
                    <div>
                        <div class="text-sm font-semibold text-white">Vehicle Details</div>
                        <div class="studio-metric-sub">Specs &amp; Status</div>
                    </div>
                </div>
                <i class="fas fa-chevron-right text-xs text-white/40" aria-hidden="true"></i>
            </div>
            <div class="flex items-end justify-between gap-3">
                <div>
                    <div class="studio-metric-val"><?= h($condLabel) ?></div>
                    <div class="studio-metric-sub mt-0.5"><?= h($v['status']) ?></div>
                </div>
                <svg class="h-10 w-24 shrink-0" viewBox="0 0 110 42" fill="none" aria-hidden="true">
                    <path d="M4 36 C28 34, 48 22, 106 8" stroke="rgba(52,196,168,0.85)" stroke-width="2" stroke-linecap="round"/>
                    <circle cx="106" cy="8" r="3" fill="#34c4a8"/>
                </svg>
                <div class="text-end text-xs">
                    <div class="font-bold text-white tabular-nums"><?= (int)$v['capacity'] ?> seats</div>
                    <div class="studio-metric-sub">Class <?= h($v['licence_required']) ?></div>
                </div>
            </div>
        </div>

        <!-- Card 2: Fuel Level & Bookings -->
        <div class="studio-metric">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="studio-metric-icon"><i class="fas fa-gas-pump" aria-hidden="true"></i></span>
                    <div>
                        <div class="text-sm font-semibold text-white">Fuel &amp; Schedule</div>
                        <div class="studio-metric-sub"><?= count($bookings) ?> upcoming booking(s)</div>
                    </div>
                </div>
                <a href="#bookings" class="text-white/45 hover:text-white" aria-label="Jump to upcoming bookings"><i class="fas fa-chevron-right text-xs" aria-hidden="true"></i></a>
            </div>
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <div class="studio-metric-val"><?= h($v['fuel_level']) ?></div>
                    <div class="studio-metric-sub mt-0.5"><?= h($v['fuel_type']) ?> &middot; <?= $fuelPct ?>%</div>
                    <div class="mt-2 flex gap-1" aria-hidden="true">
                        <?php for ($s = 1; $s <= 10; $s++): ?>
                        <span class="h-1.5 flex-1 rounded-full <?= $s <= $fuelSegs ? 'bg-primary' : 'bg-white/15' ?>"></span>
                        <?php endfor; ?>
                    </div>
                </div>
                <div class="relative grid size-14 shrink-0 place-items-center">
                    <svg class="size-14 -rotate-90" viewBox="0 0 52 52" aria-hidden="true">
                        <circle cx="26" cy="26" r="22" stroke="rgba(255,255,255,0.14)" stroke-width="4" fill="none"/>
                        <circle cx="26" cy="26" r="22" stroke="#34c4a8" stroke-width="4" stroke-linecap="round" fill="none"
                                stroke-dasharray="<?= round($fuelCircum, 2) ?>" stroke-dashoffset="<?= $fuelOffset ?>"/>
                    </svg>
                    <span class="absolute text-[11px] font-bold tabular-nums text-white"><?= $fuelPct ?>%</span>
                </div>
            </div>
        </div>

        <!-- Card 3: Odometer & Trip Reports -->
        <div class="studio-metric">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="studio-metric-icon"><i class="fas fa-gauge-high" aria-hidden="true"></i></span>
                    <div>
                        <div class="text-sm font-semibold text-white">Odometer</div>
                        <div class="studio-metric-sub"><?= count($reports) ?> recent report(s)</div>
                    </div>
                </div>
                <i class="fas fa-chevron-right text-xs text-white/40" aria-hidden="true"></i>
            </div>
            <div class="flex items-end justify-between gap-3">
                <div>
                    <div class="studio-metric-val"><?= number_format((int)$v['current_mileage']) ?></div>
                    <div class="studio-metric-sub mt-0.5">kilometres total</div>
                </div>
                <div class="flex h-11 items-end gap-1.5" aria-hidden="true">
                    <?php foreach ($barHeights as $bi => $bh): ?>
                    <span class="w-1.5 rounded-full <?= $bi === count($barHeights) - 1 ? 'bg-primary' : 'bg-white/35' ?>" style="height: <?= (int)$bh ?>%;"></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="grid grid-cols-12 items-start gap-5">
<div class="col-span-12 lg:col-span-5">
<?php cardStart('Vehicle details', 'circle-info', '!mb-0'); ?>
<dl>
    <?= dlRow('Plate number', plate($v['plate_no'])) ?>
    <?= dlRow('Vehicle type', h($v['type'])) ?>
    <?= dlRow('Brand / model', h($v['brand'] . ' ' . $v['model'])) ?>
    <?= dlRow('Fuel type', h($v['fuel_type'])) ?>
    <?= dlRow('Seating capacity', (string)(int)$v['capacity']) ?>
    <?= dlRow('Required licence class', h(Driver::LICENCE_CLASSES[$v['licence_required']] ?? $v['licence_required'])) ?>
    <?= dlRow('Current mileage', '<strong>' . number_format((int)$v['current_mileage']) . ' km</strong>') ?>
    <?= dlRow('Current fuel level', '<strong>' . h($v['fuel_level']) . '</strong>') ?>
    <?= dlRow('Status', vehicleStatusBadge($v['status'])) ?>
</dl>
<?php cardEnd(); ?>
</div>
<div class="col-span-12 flex flex-col gap-5 lg:col-span-7" id="bookings">
<?php cardStart('Upcoming bookings (' . count($bookings) . ')', 'calendar-check', '!mb-0'); ?>
<?php if (!$bookings): ?><p class="text-sm text-base-content/60">No upcoming booking.</p><?php endif; ?>
<?php foreach ($bookings as $b): $alts = $vc->alternatives($b, $v); ?>
<div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300/60 py-2.5 text-sm last:border-0">
    <div><a class="font-medium link-hover" href="<?= h(SITE_URL . '/' . $b['link']) ?>"><?= h($b['label']) ?></a><div class="text-xs text-base-content/60"><?= h(fmtPeriod($b['start'], $b['end'])) ?></div></div>
    <?php if ($v['status'] !== Vehicle::INACTIVE && $b['kind'] !== 'shortage'): ?>
    <form method="post" class="flex items-center gap-1"><input type="hidden" name="action" value="move"><input type="hidden" name="vehicle_id" value="<?= $id ?>">
        <input type="hidden" name="kind" value="<?= h($b['kind']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
        <label class="sr-only" for="nv<?= h($b['kind'] . $b['id']) ?>">Another vehicle</label>
        <select class="select select-xs w-44" id="nv<?= h($b['kind'] . $b['id']) ?>" name="new_vehicle" required><option value=""><?= $alts ? 'Assign another vehicle' : 'No vehicle free' ?></option>
            <?php foreach ($alts as $a): ?><option value="<?= (int)$a['vehicle_id'] ?>"><?= h($a['plate_no'] . ' ' . $a['brand'] . ' ' . $a['model']) ?></option><?php endforeach; ?></select>
        <button class="btn btn-xs btn-primary" type="submit" <?= $alts ? '' : 'disabled' ?>>Move</button></form>
    <?php endif; ?>
</div>
<?php endforeach; ?>
<?php cardEnd(); ?>
<?php cardStart('Latest task reports', 'clipboard-check', '!mb-0'); ?>
<?php if (!$reports): ?><p class="text-sm text-base-content/60">No report yet.</p><?php endif; ?>
<?php foreach ($reports as $rp): ?>
<div class="border-b border-base-300/60 py-2 text-sm last:border-0"><span class="font-medium"><?= h(fmtDT($rp['actual_return'])) ?></span> &middot; <?= h($rp['driver_name']) ?> &middot; <?= h(taskTypeLabel($rp)) ?>
    <div class="text-xs text-base-content/65">End mileage <?= number_format((int)$rp['end_mileage']) ?> km, fuel <?= h($rp['fuel_level']) ?>
    <?php if ($rp['vehicle_condition'] === 'Problem'): ?> <span class="badge badge-error badge-xs">Problem: <?= h($rp['problem_type']) ?></span> <?= h($rp['problem_desc']) ?><?php endif; ?></div></div>
<?php endforeach; ?>
<?php cardEnd(); ?>
</div>
</div>
<?php adminPageEnd(); ?>
