<?php
// ============================================================
// staff/request_vehicle.php  -  View Layer: RequestUI (SDD_CLASS_104) displayDateTimeForm(), displayAvailability(), displayRequestForm()
//   UC018 Submit Vehicle Request through RequestController (Staff, Head of Department, Driver, Administrative Assistant, Head of Admin)
//   1. departure date + time and return date + time -> Check Availability
//   2. the vehicle types (car, MPV, van, bus, lorry) with the units left for that period; type + quantity
//      With Driver | Pay and Claim (car) | Self Drive (lorry, drivers with a GDL licence only)
//   3. purpose type (Official / Unofficial; Personal for lorries), purpose, destination + full address, waiting
//      location, passengers, supporting letter (Official / Unofficial) or round-trip distance (Personal, RM3/km)
// The vehicles are reserved on Submit (first submitted, first served). Missing buses are hired from a vendor.
// ============================================================
$current_page = 'request_vehicle.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
requireLogin();   // every role may submit a request (UC018)

$me = currentUser();
$rc = new RequestController();
$errors = [];
$formError = null;
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$p = ['depart_date' => (string)($src['depart_date'] ?? ''), 'depart_time' => (string)($src['depart_time'] ?? ''),
      'return_date' => (string)($src['return_date'] ?? ''), 'return_time' => (string)($src['return_time'] ?? ''),
      'no_of_passengers' => (string)($src['no_of_passengers'] ?? '')];
$checked = $p['depart_date'] !== '';
$depart = $return = null;
$periodOk = false;
if ($checked) {
    [$errors, $depart, $return] = $rc->checkPeriod($p['depart_date'], $p['depart_time'], $p['return_date'], $p['return_time']);
    $pax = (int)$p['no_of_passengers'];
    if ($pax < 1 || $pax > 500) { $errors['no_of_passengers'] = 'Enter the number of passengers (1 to 500).'; }
    $periodOk = !$errors;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $res = $rc->submitRequest($me, $_POST, $_FILES['document'] ?? null);
    if ($res['ok']) { redirectWithResult($res, 'request.php?id=' . $res['request_id']); }
    $errors = $res['errors'] ?? [];
    $formError = $res['message'] . (isset($errors['general']) ? ' ' . $errors['general'] : '');
}

$units = $periodOk ? $rc->checkAvailability($depart, $return) : null;
$urgent = $depart && $units !== null && $rc->isUrgent($depart);
$chargePerKm = $rc->getChargePerKm();
$v = fn($k, $d = '') => h($_POST[$k] ?? $d);
$pickupPlaces = PickupLocation::findAll(true);   // UC034: Active locations only
$pickChoice = (string)($_POST['pickup_location_id'] ?? '');
$pickOther = $pickChoice === 'other' ? (string)($_POST['pickup_location_other'] ?? '') : '';
$docType = (string)($_POST['document_type'] ?? '');
$showInstructions = $_SERVER['REQUEST_METHOD'] !== 'POST' && !$checked;   // the Important Instructions pop-up opens before the form
$selType = (string)($_POST['vehicle_type'] ?? '');
$pax = max(1, (int)$p['no_of_passengers']);
$canOverride = $rc->canOverridePassengerRule($me);
$overridden = $canOverride && !empty($_POST['passenger_override']) ? $selType : '';
$approverName = $rc->approverForUser($me)['name'] ?? '';
$typeIcons = ['Car' => 'car', 'MPV' => 'car-side', 'Van' => 'van-shuttle', 'Bus' => 'bus', 'Lorry' => 'truck'];
$options = [];
foreach (Vehicle::TYPES as $t) { $options[$t] = $rc->driverOptionsFor($me, $t); }

adminPageStart('New Request');
?>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin="" />
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
<style>
.uis-map-pin { width: 22px; height: 22px; border-radius: 9999px; background: var(--color-primary, #065f46); border: 3px solid #fff; box-shadow: 0 4px 12px rgba(0,0,0,.35); cursor: grab; position: relative; transition: transform .15s ease; }
.uis-map-pin:active { cursor: grabbing; transform: scale(1.15); }
.uis-map-pin::after { content: ""; position: absolute; inset: -6px; border-radius: 9999px; border: 2px solid var(--color-primary, #065f46); opacity: .35; pointer-events: none; }
.maplibregl-popup-content { background: var(--color-base-100, #fff); color: var(--color-base-content, #111827); border: 1px solid var(--color-base-300, #e5e7eb); border-radius: 0.75rem; padding: 0.625rem 0.75rem; box-shadow: 0 10px 25px rgba(0,0,0,.25); font-family: inherit; }
.maplibregl-popup-anchor-bottom .maplibregl-popup-tip { border-top-color: var(--color-base-100, #fff); }
.maplibregl-popup-anchor-top .maplibregl-popup-tip { border-bottom-color: var(--color-base-100, #fff); }
.maplibregl-popup-anchor-left .maplibregl-popup-tip { border-right-color: var(--color-base-100, #fff); }
.maplibregl-popup-anchor-right .maplibregl-popup-tip { border-left-color: var(--color-base-100, #fff); }
[data-theme="uis"] .maplibregl-ctrl-group { background: var(--color-base-200, #1f2937); border: 1px solid var(--color-base-300, #374151); }
[data-theme="uis"] .maplibregl-ctrl-group button { filter: invert(1) hue-rotate(180deg); }
</style>
<?php
pageHeader('New Vehicle Request', 'car-side', 'Enter the trip dates and times, select a vehicle type from the vehicles still available, then fill in the trip details.');
?>
<?php if ($formError): ?><div class="alert alert-soft alert-error mb-5" role="alert"><i class="fas fa-circle-exclamation"></i><span><?= h($formError) ?></span></div><?php endif; ?>

<?php cardStart('1. Trip period', 'clock'); ?>
<?php if ($showInstructions): ?>
<dialog id="instructionsModal" class="modal" aria-labelledby="instructionsTitle">
    <div class="modal-box max-w-lg">
        <h2 class="flex items-center gap-2 text-lg font-extrabold" id="instructionsTitle"><i class="fas fa-circle-info text-primary" aria-hidden="true"></i>Important Instructions</h2>
        <p class="mt-2 text-sm text-base-content/70">Please read before you fill in the request.</p>
        <ul class="mt-3 list-disc space-y-2 ps-5 text-sm">
            <li>Submit the request at least <strong>2 days</strong> before the trip.</li>
            <li>A request that is not approved within <strong>2 days</strong> after submission (or by the departure time, if that comes first) lapses.</li>
            <li>One request is for <strong>one trip only</strong>.</li>
            <li>A student activity must be requested by a <strong>staff member or lecturer</strong>.</li>
        </ul>
        <div class="modal-action"><button type="button" class="btn btn-primary" id="instructionsOk"><i class="fas fa-check"></i>I understand</button></div>
    </div>
</dialog>
<script>
(function () {
    var d = document.getElementById('instructionsModal');
    var KEY = 'dsms_instructions_seen_v1', seen = false;
    try { seen = localStorage.getItem(KEY) === '1'; } catch (e) {}
    if (seen) { return; }   // shown once per browser; the rules stay in Help & Guide
    d.addEventListener('cancel', function (e) { e.preventDefault(); });   // only "I understand" continues
    document.getElementById('instructionsOk').addEventListener('click', function () {
        try { localStorage.setItem(KEY, '1'); } catch (e) {}
        d.close();
    });
    d.showModal();
})();
</script>
<?php endif; ?>
<div class="mb-4 flex items-start gap-2 text-sm text-base-content/70"><i class="fas fa-circle-info mt-0.5 text-primary" aria-hidden="true"></i><div class="space-y-1">
    <p>Submit the request at least <strong>2 days</strong> before the trip.</p>
    <p>A request that is not approved within <strong>2 days</strong> after submission (or by the departure time, if that comes first) lapses.</p>
</div></div>
<form method="get" class="grid grid-cols-12 items-end gap-3" novalidate>
    <div class="col-span-6 md:col-span-4 lg:col-span-3"><label class="mb-1 block text-sm font-medium" for="depart_date">Departure date</label>
        <input type="date" class="input w-full<?= errClass($errors, 'depart') ?>" id="depart_date" name="depart_date" min="<?= date('Y-m-d') ?>" value="<?= h($p['depart_date']) ?>" required></div>
    <div class="col-span-6 md:col-span-2 lg:col-span-2"><label class="mb-1 block text-sm font-medium" for="depart_time">Departure time</label>
        <input type="time" class="input w-full<?= errClass($errors, 'depart') ?>" id="depart_time" name="depart_time" value="<?= h($p['depart_time'] ?: '08:00') ?>" required></div>
    <div class="col-span-6 md:col-span-4 lg:col-span-3"><label class="mb-1 block text-sm font-medium" for="return_date">Return date</label>
        <input type="date" class="input w-full<?= errClass($errors, 'return') ?>" id="return_date" name="return_date" min="<?= date('Y-m-d') ?>" value="<?= h($p['return_date']) ?>" required></div>
    <div class="col-span-6 md:col-span-2 lg:col-span-2"><label class="mb-1 block text-sm font-medium" for="return_time">Return time</label>
        <input type="time" class="input w-full<?= errClass($errors, 'return') ?>" id="return_time" name="return_time" value="<?= h($p['return_time'] ?: '17:00') ?>" required></div>
    <div class="col-span-6 md:col-span-3 lg:col-span-2"><label class="mb-1 block text-sm font-medium" for="no_of_passengers">Passengers</label>
        <input type="number" class="input w-full<?= errClass($errors, 'no_of_passengers') ?>" id="no_of_passengers" name="no_of_passengers" min="1" max="500" inputmode="numeric" value="<?= h($p['no_of_passengers']) ?>" placeholder="e.g. 3" required></div>
    <div class="col-span-12"><?= fieldError($errors, 'depart') ?><?= fieldError($errors, 'return') ?><?= fieldError($errors, 'no_of_passengers') ?></div>
    <div class="col-span-12 flex justify-end"><button class="btn btn-primary w-full sm:w-auto sm:min-w-64" type="submit"><i class="fas fa-magnifying-glass"></i>Check Availability</button></div>
</form>
<?php cardEnd(); ?>

<?php if ($units !== null): ?>
<?php if ($urgent): ?>
<div class="alert alert-soft alert-warning mb-5" role="alert"><i class="fas fa-bolt"></i><span><strong>Urgent request.</strong> The departure is less than two days away. The request is saved as Urgent and shown at the top of the approvers' lists.</span></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" novalidate id="requestForm">
    <?php foreach ($p as $k => $val): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($val) ?>"><?php endforeach; ?>

    <?php cardStart('2. Vehicle', 'bus'); ?>
    <p class="mb-3 text-sm text-base-content/65">Units left for <?= h(fmtPeriod($depart, $return)) ?> and the vehicles that suit <strong><?= $pax ?> passenger<?= $pax === 1 ? '' : 's' ?></strong>. A vehicle stays reserved until <?= h((int)setting('BUFFER_HOURS')) ?> hour after the return time.</p>
    <input type="hidden" name="passenger_override" id="passenger_override" value="<?= $overridden !== '' ? '1' : '' ?>">
    <input type="hidden" name="override_reason" id="override_reason" value="<?= $overridden !== '' ? $v('override_reason') : '' ?>">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" role="radiogroup" aria-label="Vehicle type">
        <?php foreach (Vehicle::TYPES as $t):
            $left = $units[$t];
            $noUnits = $left === 0 && !in_array($t, ['Bus', 'Car'], true);   /* 0 units: cannot be selected (a bus can come from a vendor, a car can be Pay and Claim) */
            $range = $rc->passengerRange($t);
            $fitQ = $rc->fitQuantity($t, $pax, $t === 'Bus' ? 20 : max(1, $left));
            $noFit = $range && $fitQ === null;                               /* the passenger rule (PASSENGER_RANGES) */
            $isOverridden = $noFit && $overridden === $t;
            $disabled = $noUnits || ($noFit && !$isOverridden);
            $why = !$noFit ? '' : ($pax < $range[0] ? 'Too big for ' . $pax . ' passenger' . ($pax === 1 ? '' : 's') : 'Not enough seats for ' . $pax);
        ?>
        <div class="flex flex-col">
        <label class="flex flex-1 cursor-pointer flex-col items-center gap-1 rounded-lg border border-base-300 p-3 text-center has-[:checked]:border-primary has-[:checked]:bg-primary/5 <?= $disabled ? 'cursor-not-allowed opacity-50' : '' ?>" data-type-card="<?= $t ?>">
            <input type="radio" class="radio radio-primary radio-sm" name="vehicle_type" value="<?= $t ?>" data-left="<?= $left ?>" data-options="<?= h(implode(',', $options[$t])) ?>"
                   data-min="<?= $range[0] ?? '' ?>" data-max="<?= $range[1] ?? '' ?>" data-fitq="<?= $fitQ ?? '' ?>" data-nofit="<?= $noFit ? '1' : '' ?>"
                   <?= $selType === $t ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?>>
            <i class="fas fa-<?= $typeIcons[$t] ?> text-2xl text-primary" aria-hidden="true"></i>
            <span class="font-semibold"><?= $t ?></span>
            <span class="text-xs <?= $left ? 'text-success' : 'text-error' ?>"><?= $left ?> unit<?= $left === 1 ? '' : 's' ?> left</span>
            <?php if ($why !== ''): ?><span class="text-xs font-medium text-error"><?= h($why) ?></span>
            <?php elseif ($range): ?><span class="text-xs text-base-content/70"><?= $range[0] ?>&ndash;<?= $range[1] ?> passengers each</span>
            <?php else: ?><span class="text-xs text-base-content/70">Goods, any passengers</span><?php endif; ?>
        </label>
        <?php if ($noFit && !$noUnits && $canOverride): ?>
            <button type="button" class="btn btn-ghost btn-xs mt-1 text-warning<?= $isOverridden ? ' hidden' : '' ?>" data-override="<?= $t ?>"><i class="fas fa-unlock" aria-hidden="true"></i>Use anyway</button>
        <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?= fieldError($errors, 'vehicle_type') ?>
    <div class="alert alert-soft alert-warning mt-3 text-sm<?= $overridden !== '' ? '' : ' hidden' ?>" id="overrideNote"><i class="fas fa-unlock"></i>
        <span><strong>Passenger rule override.</strong> <span id="overrideText"><?= $overridden !== '' ? $v('override_reason') : '' ?></span></span></div>
    <div class="mt-4 grid grid-cols-12 gap-4">
        <div class="col-span-12 md:col-span-4" id="optionBox">
            <label class="mb-1 block text-sm font-medium" for="driver_option">Driver</label>
            <select class="select w-full<?= errClass($errors, 'driver_option', 'select') ?>" id="driver_option" name="driver_option">
                <option value="With Driver">With Driver</option>
                <option value="Pay and Claim" <?= ($_POST['driver_option'] ?? '') === 'Pay and Claim' ? 'selected' : '' ?>>Pay and Claim (use my own car)</option>
                <option value="Self Drive" <?= ($_POST['driver_option'] ?? '') === 'Self Drive' ? 'selected' : '' ?>>Self Drive (I drive the lorry)</option>
            </select>
            <?= fieldError($errors, 'driver_option') ?>
            <div class="mt-1 text-xs text-base-content/60" id="optionHint"></div>
        </div>
        <div class="col-span-6 md:col-span-2" id="qtyBox">
            <label class="mb-1 block text-sm font-medium" for="quantity">Quantity</label>
            <input type="number" class="input w-full<?= errClass($errors, 'quantity') ?>" id="quantity" name="quantity" min="1" max="20" value="<?= $v('quantity', '1') ?>">
            <?= fieldError($errors, 'quantity') ?>
        </div>
        <div class="col-span-12 md:col-span-6">
            <div class="alert alert-soft alert-warning hidden text-sm" id="vendorWarn"><i class="fas fa-triangle-exclamation"></i><span></span></div>
            <div class="alert alert-soft alert-error hidden text-sm" id="qtyError"><i class="fas fa-circle-exclamation"></i><span>Not enough vehicles are available.</span></div>
            <div class="alert alert-soft alert-error hidden text-sm" id="paxError"><i class="fas fa-users"></i><span></span></div>
        </div>
    </div>
    <?php cardEnd(); ?>

    <?php cardStart('3. Trip details', 'route'); ?>
    <div class="grid grid-cols-12 gap-4">
        <div class="col-span-12 md:col-span-4">
            <label class="mb-1 block text-sm font-medium" for="purpose_type">Purpose type</label>
            <select class="select w-full<?= errClass($errors, 'purpose_type', 'select') ?>" id="purpose_type" name="purpose_type" required>
                <option value="Official">Official</option>
                <option value="Unofficial" <?= ($_POST['purpose_type'] ?? '') === 'Unofficial' ? 'selected' : '' ?>>Unofficial</option>
                <option value="Personal" <?= ($_POST['purpose_type'] ?? '') === 'Personal' ? 'selected' : '' ?>>Personal (lorry only, charged per km)</option>
            </select>
            <?= fieldError($errors, 'purpose_type') ?>
        </div>
        <div class="col-span-12 md:col-span-8">
            <label class="mb-1 block text-sm font-medium" for="purpose">Purpose</label>
            <input class="input w-full<?= errClass($errors, 'purpose') ?>" id="purpose" name="purpose" maxlength="255" required value="<?= $v('purpose') ?>">
            <?= fieldError($errors, 'purpose') ?>
        </div>
        <div class="col-span-12 md:col-span-5">
            <label class="mb-1 block text-sm font-medium" for="destination">Destination</label>
            <div class="relative">
                <input class="input w-full<?= errClass($errors, 'destination') ?>" id="destination" name="destination" maxlength="255" required value="<?= $v('destination') ?>" placeholder="e.g. Putrajaya International Convention Centre (or multiple stops)"
                       autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="destSuggest" aria-describedby="destHint">
                <ul id="destSuggest" role="listbox" aria-label="Destination suggestions" class="absolute inset-x-0 top-full z-30 mt-1 hidden max-h-72 overflow-y-auto rounded-box border border-base-300 bg-base-100 p-1 shadow-lg"></ul>
            </div>
            <div class="mt-1 text-xs text-base-content/60" id="destHint" aria-live="polite">Type at least 3 letters to see suggestions.</div>
            <?= fieldError($errors, 'destination') ?>
        </div>
        <div class="col-span-12 md:col-span-7">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <label class="text-sm font-medium" for="address">Full address of the destination</label>
                <button type="button" class="btn btn-ghost btn-xs" id="addrMapBtn"><i class="fas fa-map-location-dot" aria-hidden="true"></i>Find on map</button>
            </div>
            <textarea class="textarea w-full<?= errClass($errors, 'address', 'textarea') ?>" id="address" name="address" rows="2" maxlength="255" required><?= $v('address') ?></textarea>
            <div class="mt-1 hidden text-xs text-base-content/60" id="addrHint" aria-live="polite"></div>
            <?= fieldError($errors, 'address') ?>
        </div>
        <input type="hidden" name="dest_lat" id="dest_lat" value="<?= $v('dest_lat') ?>"><input type="hidden" name="dest_lng" id="dest_lng" value="<?= $v('dest_lng') ?>">
        <div class="col-span-12 hidden" id="destMapBox">
            <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-medium"><i class="fas fa-location-dot me-1 text-primary" aria-hidden="true"></i>Location on the map</span>
                <a class="link link-primary text-xs" id="destMapLink" href="#" target="_blank" rel="noopener">Open in Google Maps <i class="fas fa-arrow-up-right-from-square ms-0.5" aria-hidden="true"></i></a>
            </div>
            <div id="destMap" class="h-72 w-full overflow-hidden rounded-xl border border-base-300 bg-base-200 shadow-sm md:h-80 relative z-0"></div>
            <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-xs text-base-content/65">
                <span id="pinStatus"><i class="fas fa-hand-pointer me-1 text-primary" aria-hidden="true"></i>Drag the pin or click the map to adjust the exact location.</span>
                <span>Vector map &copy; OpenFreeMap &middot; &copy; OpenStreetMap</span>
            </div>
        </div>
        <div class="col-span-12 md:col-span-6">
            <label class="mb-1 block text-sm font-medium" for="pickup_location_id">Pickup location</label>
            <select class="select w-full<?= errClass($errors, 'pickup_location_id', 'select') ?>" id="pickup_location_id" name="pickup_location_id" required>
                <option value="">Select the pickup location</option>
                <?php foreach ($pickupPlaces as $pl): ?><option value="<?= (int)$pl['pickup_location_id'] ?>" <?= $pickChoice === (string)$pl['pickup_location_id'] ? 'selected' : '' ?>><?= h($pl['name']) ?></option><?php endforeach; ?>
                <option value="other" <?= $pickChoice === 'other' ? 'selected' : '' ?>>Other</option>
            </select>
            <?= fieldError($errors, 'pickup_location_id') ?>
            <input class="input mt-2 w-full<?= $pickChoice === 'other' ? '' : ' hidden' ?><?= errClass($errors, 'pickup_location_other') ?>" id="pickup_location_other" name="pickup_location_other" maxlength="150" value="<?= h($pickOther) ?>" placeholder="Type the pickup location">
            <?= fieldError($errors, 'pickup_location_other') ?>
        </div>
        <div class="col-span-12 sm:col-span-6 md:col-span-3">
            <label class="mb-1 block text-sm font-medium" for="officer_name">Officer name</label>
            <input class="input w-full" id="officer_name" name="officer_name" maxlength="120" value="<?= $v('officer_name', $me['name']) ?>">
        </div>
        <div class="col-span-12 sm:col-span-6 md:col-span-3">
            <label class="mb-1 block text-sm font-medium" for="officer_phone">Officer phone</label>
            <input class="input w-full" id="officer_phone" name="officer_phone" maxlength="30" value="<?= $v('officer_phone', $me['phone_no'] ?? '') ?>">
        </div>
        <div class="col-span-12 md:col-span-6" id="docBox">
            <label class="mb-1 block text-sm font-medium" for="document_type">Document type</label>
            <select class="select mb-3 w-full<?= errClass($errors, 'document_type', 'select') ?>" id="document_type" name="document_type">
                <option value="">Select the document type</option>
                <?php foreach (Request::DOCUMENT_TYPES as $dt): ?><option value="<?= h($dt) ?>" <?= $docType === $dt ? 'selected' : '' ?>><?= h($dt) ?></option><?php endforeach; ?>
            </select>
            <?= fieldError($errors, 'document_type') ?>
            <label class="mb-1 block text-sm font-medium" for="document">Supporting letter</label>
            <input type="file" class="file-input w-full<?= errClass($errors, 'document', 'file-input') ?>" id="document" name="document" data-max-mb="5" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
            <?= fieldError($errors, 'document') ?>
            <div class="mt-1 text-xs text-base-content/60">Required for Official and Unofficial. Not needed for Personal. PDF, JPG or PNG, max 5 MB.</div>
            <div class="mt-1 text-xs text-primary" id="docHint" data-official="Attach the invitation letter or instruction minuted by an officer or management." data-unofficial="Attach the meeting minutes or the paper work with its budget."></div>
        </div>
        <div class="col-span-12 hidden md:col-span-6" id="distanceBox">
            <label class="mb-1 block text-sm font-medium" for="distance_km">Round-trip distance (km)</label>
            <input type="number" class="input w-full<?= errClass($errors, 'distance_km') ?>" id="distance_km" name="distance_km" min="1" step="0.1" value="<?= $v('distance_km') ?>">
            <?= fieldError($errors, 'distance_km') ?>
            <div class="mt-1 text-sm">Estimated charge: <strong id="chargeOut">RM 0.00</strong> <span class="text-xs text-base-content/60">(RM <?= number_format($chargePerKm, 2) ?> per km)</span></div>
        </div>
    </div>
    <p class="mt-4 text-sm text-base-content/65" id="routeHint" data-hod="<?= h($approverName) ?>"></p>
    <div class="mt-4 flex justify-end gap-2"><a class="btn btn-ghost" href="my_requests.php">Cancel</a><button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i>Submit</button></div>
    <?php cardEnd(); ?>
</form>

<script>
(function () {
    function t(s) { return typeof window.uisT === 'function' ? window.uisT(s) : s; }
    var form = document.getElementById('requestForm');
    var types = form.querySelectorAll('input[name="vehicle_type"]');
    var opt = document.getElementById('driver_option'), qty = document.getElementById('quantity'), qtyBox = document.getElementById('qtyBox');
    var ptype = document.getElementById('purpose_type'), doc = document.getElementById('docBox'), dist = document.getElementById('distanceBox');
    var km = document.getElementById('distance_km'), out = document.getElementById('chargeOut'), rate = <?= json_encode($chargePerKm) ?>;
    var vendor = document.getElementById('vendorWarn'), qErr = document.getElementById('qtyError'), hint = document.getElementById('optionHint'), route = document.getElementById('routeHint');
    var t = window.uisT || function (s) { return s; };
    function sel() { var c = form.querySelector('input[name="vehicle_type"]:checked'); return c; }
    // Passenger rule (PASSENGER_RANGES): every vehicle must carry between min and max passengers
    var pax = <?= (int)$pax ?>, paxErr = document.getElementById('paxError');
    var ovFlag = document.getElementById('passenger_override'), ovReason = document.getElementById('override_reason');
    var ovNote = document.getElementById('overrideNote'), ovText = document.getElementById('overrideText');
    function fits(c, q) {
        if (!c || c.dataset.min === '') { return true; }
        var lo = parseInt(c.dataset.min, 10), hi = parseInt(c.dataset.max, 10);
        return q >= 1 && Math.floor(pax / q) >= lo && Math.ceil(pax / q) <= hi;
    }
    function overridden(c) { return c && ovFlag.value === '1' && c.dataset.overridden === '1'; }
    var lastType = null;
    function refresh() {
        var c = sel(), type = c ? c.value : '', left = c ? parseInt(c.dataset.left, 10) : 0;
        if (c && type !== lastType) {   // a new type: start from the quantity that suits the passengers
            lastType = type;
            if (c.dataset.fitq && !fits(c, parseInt(qty.value || '1', 10))) { qty.value = c.dataset.fitq; }
            if (!overridden(c)) { ovFlag.value = ''; ovReason.value = ''; ovNote.classList.add('hidden'); }
        }
        var allowed = c ? c.dataset.options.split(',') : ['With Driver'];
        Array.prototype.forEach.call(opt.options, function (o) { o.hidden = o.disabled = allowed.indexOf(o.value) < 0; });
        if (allowed.indexOf(opt.value) < 0) { opt.value = 'With Driver'; }
        hint.textContent = type === 'Car' ? t('Pay and Claim: you use your own car; no vehicle is reserved.') : (type === 'Lorry' && allowed.indexOf('Self Drive') >= 0 ? t('Self Drive: you drive the lorry without a UIS driver.') : '');
        var single = opt.value !== 'With Driver';
        qtyBox.classList.toggle('hidden', single);
        if (single) { qty.value = 1; }
        var n = parseInt(qty.value || '1', 10);
        var short = opt.value !== 'Pay and Claim' && c && n > left;
        vendor.classList.toggle('hidden', !(short && type === 'Bus'));
        if (short && type === 'Bus') { vendor.querySelector('span').textContent = t('Only ' + left + ' bus(es) left for this slot. You may still submit — the Vehicle Section will review and arrange the remaining ' + (n - left) + ' bus(es).'); }
        qErr.classList.toggle('hidden', !(short && type !== 'Bus'));
        var badPax = c && !overridden(c) && !fits(c, n);
        paxErr.classList.toggle('hidden', !badPax);
        if (badPax) {
            paxErr.querySelector('span').textContent = t(n + ' x ' + type + ' does not suit ' + pax + ' passenger(s). Each ' + type + ' carries ' + c.dataset.min + ' to ' + c.dataset.max + ' passengers.')
                + (c.dataset.fitq ? ' ' + t('Use') + ' ' + c.dataset.fitq + '.' : '');
        }
        Array.prototype.forEach.call(ptype.options, function (o) { if (o.value === 'Personal') { o.hidden = o.disabled = type !== 'Lorry'; } });
        if (ptype.value === 'Personal' && type !== 'Lorry') { ptype.value = 'Official'; }
        var personal = ptype.value === 'Personal';
        var dh = document.getElementById('docHint');
        dh.textContent = personal ? '' : t(ptype.value === 'Unofficial' ? dh.dataset.unofficial : dh.dataset.official);
        doc.classList.toggle('hidden', personal); dist.classList.toggle('hidden', !personal);
        docType.required = !personal;
        out.textContent = 'RM ' + ((parseFloat(km.value) || 0) * rate).toFixed(2);
        route.textContent = personal ? t('A Personal request goes to the Administrative Assistant, then the Head of Admin. You pay the charge.')
            : (route.dataset.hod ? t('The request goes to ' + route.dataset.hod + ' for approval' + (opt.value === 'With Driver' ? ', then the Vehicle Section assigns the driver.' : ', then the Head of Admin.')) : '');
    }
    [opt, qty, ptype, km].forEach(function (el) { el.addEventListener('input', refresh); el.addEventListener('change', refresh); });
    types.forEach(function (r) { r.addEventListener('change', refresh); });
    var wChoice = document.getElementById('pickup_location_id'), wOther = document.getElementById('pickup_location_other');
    function syncWaiting() {
        var other = wChoice.value === 'other';
        wOther.classList.toggle('hidden', !other); wOther.required = other;
    }
    wChoice.addEventListener('change', syncWaiting); syncWaiting();
    var docType = document.getElementById('document_type');
    form.addEventListener('submit', function (e) {
        syncWaiting();
        var c = sel();
        if (!c) { e.preventDefault(); window.UIS.alert(t('Select a vehicle type.')); return; }
        if (!qErr.classList.contains('hidden')) { e.preventDefault(); window.UIS.alert(t('Not enough vehicles are available. Lower the quantity or pick another vehicle type.')); return; }
        if (!paxErr.classList.contains('hidden')) { e.preventDefault(); window.UIS.alert(t(paxErr.querySelector('span').textContent)); }
    });
    // Administrative Assistant / Head of Admin: use a vehicle outside the passenger rule, with a reason
    form.querySelectorAll('[data-override]').forEach(function (b) {
        b.addEventListener('click', function () {
            var type = b.dataset.override;
            window.UIS.askReason({ title: t('Use the ' + type + ' anyway?'), tone: 'warning', confirmText: t('Use anyway'),
                text: t('The ' + type + ' does not suit ' + pax + ' passenger(s). The reason is saved with the request.'),
                label: t('Reason'), placeholder: t('e.g. Carrying equipment for the programme') }).then(function (reason) {
                if (!reason) { return; }
                var r = form.querySelector('input[name="vehicle_type"][value="' + type + '"]');
                form.querySelectorAll('input[name="vehicle_type"]').forEach(function (x) { delete x.dataset.overridden; });
                r.disabled = false; r.dataset.overridden = '1'; r.checked = true;
                r.closest('label').classList.remove('cursor-not-allowed', 'opacity-50');
                ovFlag.value = '1'; ovReason.value = reason; ovText.textContent = reason; ovNote.classList.remove('hidden');
                b.classList.add('hidden');
                lastType = type; refresh();
            });
        });
    });
    (function () { var c = sel(); if (c && ovFlag.value === '1') { c.dataset.overridden = '1'; } })();
    refresh();
    // Destination suggestions (api/destination_suggestions.php, OpenStreetMap). Picking one fills the
    // destination name and the full address (unless the user has typed their own address).
    var dest = document.getElementById('destination'), list = document.getElementById('destSuggest'), dHint = document.getElementById('destHint');
    var addr = document.getElementById('address'), dTimer = null, dCtrl = null, dItems = [], dActive = -1, dFilled = null;
    var dDefault = dHint.textContent;
    function dClose() { list.classList.add('hidden'); list.innerHTML = ''; dest.setAttribute('aria-expanded', 'false'); dest.removeAttribute('aria-activedescendant'); dActive = -1; }
    function dMark(i) {
        dActive = i;
        Array.prototype.forEach.call(list.children, function (li, k) {
            var on = k === i; li.setAttribute('aria-selected', on ? 'true' : 'false'); li.classList.toggle('bg-base-200', on);
            if (on) { dest.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); }
        });
    }
    function resolveItem(it, cb) {
        if (it && it.lat != null && it.lon != null) { cb(it); return; }
        if (!it || !it.magicKey) { cb(null); return; }
        fetch('../api/destination_suggestions.php?magicKey=' + encodeURIComponent(it.magicKey) + '&text=' + encodeURIComponent(it.rawText || it.address || it.name), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { cb(d && d.ok && d.lat != null ? d : null); })
            .catch(function () { cb(null); });
    }
    function dPick(i) {
        var it = dItems[i]; if (!it) { return; }
        dest.value = it.name.slice(0, 255);
        if (addr) { addr.value = dFilled = it.address.slice(0, 255); }
        dClose();
        if (it.lat != null && it.lon != null) {
            dMap(it);
            dHint.textContent = dDefault;
        } else {
            dHint.textContent = t('Loading map…');
            resolveItem(it, function (res) {
                if (res) {
                    dest.value = res.name.slice(0, 255);
                    if (addr) { addr.value = dFilled = res.address.slice(0, 255); }
                    dMap(res);
                }
                dHint.textContent = dDefault;
            });
        }
        dest.focus();
    }
    // Interactive vector map with MapLibre GL + OpenFreeMap (modern mapcn-style basemap, no key needed)
    var mapBox = document.getElementById('destMapBox'), mapLink = document.getElementById('destMapLink'), pinStatus = document.getElementById('pinStatus');
    var mlMap = null, mlMarker = null, mlPopup = null;
    // The pin is sent with the request (dest_lat / dest_lng) so the driver can navigate to it
    var latIn = document.getElementById('dest_lat'), lngIn = document.getElementById('dest_lng');
    function setCoords(lat, lon) {
        latIn.value = (lat === '' || lat == null) ? '' : Number(lat).toFixed(6);
        lngIn.value = (lon === '' || lon == null) ? '' : Number(lon).toFixed(6);
    }

    function buildPopupNode(title, sub) {
        var wrap = document.createElement('div');
        wrap.className = 'text-xs leading-snug max-w-[220px]';
        var b = document.createElement('div'); b.className = 'font-semibold text-base-content'; b.textContent = title || t('Destination');
        var s = document.createElement('div'); s.className = 'mt-0.5 text-base-content/70'; s.textContent = sub || '';
        wrap.appendChild(b); if (sub) { wrap.appendChild(s); }
        return wrap;
    }

    function onPinMoved(lat, lon) {
        setCoords(lat, lon);
        mapLink.href = 'https://www.google.com/maps/search/?api=1&query=' + lat.toFixed(6) + ',' + lon.toFixed(6);
        if (pinStatus) {
            pinStatus.innerHTML = '<i class="fas fa-spinner fa-spin me-1 text-primary"></i>' + t('Updating address from pin...') + ' (' + lat.toFixed(5) + ', ' + lon.toFixed(5) + ')';
        }
        fetch('../api/destination_suggestions.php?lat=' + encodeURIComponent(lat.toFixed(6)) + '&lon=' + encodeURIComponent(lon.toFixed(6)), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.ok && d.address) {
                    addr.value = dFilled = d.address.slice(0, 255);
                    if (pinStatus) {
                        pinStatus.innerHTML = '<i class="fas fa-check-circle me-1 text-success"></i>' + t('Pin adjusted:') + ' <strong>' + (d.name || lat.toFixed(5) + ', ' + lon.toFixed(5)) + '</strong>';
                    }
                    if (mlPopup) {
                        mlPopup.setDOMContent(buildPopupNode(d.name || t('Adjusted location'), d.address));
                    }
                } else if (pinStatus) {
                    pinStatus.innerHTML = '<i class="fas fa-location-dot me-1 text-primary"></i>' + t('Pin moved to:') + ' ' + lat.toFixed(5) + ', ' + lon.toFixed(5);
                }
            })
            .catch(function () {
                if (pinStatus) {
                    pinStatus.innerHTML = '<i class="fas fa-location-dot me-1 text-primary"></i>' + t('Pin moved to:') + ' ' + lat.toFixed(5) + ', ' + lon.toFixed(5);
                }
            });
    }

    function mapStyleUrl() {
        return document.documentElement.getAttribute('data-theme') === 'uis'
            ? 'https://tiles.openfreemap.org/styles/dark'
            : 'https://tiles.openfreemap.org/styles/bright';
    }

    function dMap(it) {
        var lat = parseFloat(it && it.lat), lon = parseFloat(it && it.lon);
        if (!isFinite(lat) || !isFinite(lon)) { mapBox.classList.add('hidden'); setCoords('', ''); return; }
        setCoords(lat, lon);
        mapLink.href = 'https://www.google.com/maps/search/?api=1&query=' + lat.toFixed(6) + ',' + lon.toFixed(6);
        mapBox.classList.remove('hidden');
        if (pinStatus) {
            pinStatus.innerHTML = '<i class="fas fa-hand-pointer me-1 text-primary" aria-hidden="true"></i>' + t('Drag the pin or click the map to adjust the exact location.');
        }
        if (window.maplibregl) {
            if (!mlMap) {
                mlMap = new maplibregl.Map({
                    container: 'destMap',
                    style: mapStyleUrl(),
                    center: [lon, lat],
                    zoom: 15.5,
                    attributionControl: false
                });
                mlMap.addControl(new maplibregl.NavigationControl({ showCompass: true }), 'top-right');
                mlMap.scrollZoom.disable();

                if (window.MutationObserver) {
                    new MutationObserver(function () {
                        if (mlMap) { mlMap.setStyle(mapStyleUrl()); }
                    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
                }

                var pinEl = document.createElement('div');
                pinEl.className = 'uis-map-pin';
                mlPopup = new maplibregl.Popup({ offset: 18, closeButton: false })
                    .setDOMContent(buildPopupNode(it.name || t('Destination'), t('Drag this pin to move to the exact location.')));
                mlMarker = new maplibregl.Marker({ element: pinEl, draggable: true })
                    .setLngLat([lon, lat])
                    .setPopup(mlPopup)
                    .addTo(mlMap);
                mlMarker.togglePopup();

                mlMarker.on('dragend', function () {
                    var p = mlMarker.getLngLat();
                    onPinMoved(p.lat, p.lng);
                });
                mlMap.on('click', function (e) {
                    if (mlMarker) {
                        mlMarker.setLngLat(e.lngLat);
                        onPinMoved(e.lngLat.lat, e.lngLat.lng);
                    }
                });
            } else {
                mlMap.flyTo({ center: [lon, lat], zoom: 15.5, speed: 1.4 });
                if (mlMarker) { mlMarker.setLngLat([lon, lat]); }
                if (mlPopup) {
                    mlPopup.setDOMContent(buildPopupNode(it.name || t('Destination'), t('Drag this pin to move to the exact location.')));
                    if (!mlPopup.isOpen()) { mlMarker.togglePopup(); }
                }
            }
            setTimeout(function () { if (mlMap) { mlMap.resize(); } }, 120);
        }
    }
    function dRender() {
        list.innerHTML = '';
        dItems.forEach(function (it, i) {
            var li = document.createElement('li');
            li.id = 'destOpt' + i; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
            li.className = 'cursor-pointer rounded-field px-3 py-2 text-sm hover:bg-base-200';
            var b = document.createElement('div'); b.className = 'font-medium'; b.textContent = it.name;
            var s = document.createElement('div'); s.className = 'truncate text-xs text-base-content/60'; s.textContent = it.address;
            li.appendChild(b); li.appendChild(s);
            function choose(e) { e.preventDefault(); e.stopPropagation(); dPick(i); }
            li.addEventListener('mousedown', choose);
            li.addEventListener('pointerdown', choose);
            li.addEventListener('click', choose);
            list.appendChild(li);
        });
        list.classList.remove('hidden'); dest.setAttribute('aria-expanded', 'true');
    }
    function dLookup() {
        var q = dest.value.trim();
        if (dCtrl) { dCtrl.abort(); }
        if (q.length < 3) { dItems = []; dClose(); dHint.textContent = dDefault; return; }
        dCtrl = new AbortController();
        dHint.textContent = t('Searching…');
        fetch('../api/destination_suggestions.php?q=' + encodeURIComponent(q), { signal: dCtrl.signal, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { dItems = []; dClose(); dHint.textContent = t(d.error || 'Suggestions are not available.'); return; }
                dItems = d.items || [];
                if (!dItems.length) { dClose(); dHint.textContent = t('No place found. You can still type the destination yourself.'); return; }
                dHint.textContent = t(dItems.length + ' suggestion(s). Use the arrow keys, then Enter.');
                dRender();
            })
            .catch(function (e) { if (e.name !== 'AbortError') { dClose(); dHint.textContent = t('Suggestions are not available. Type the destination manually.'); } });
    }
    dest.addEventListener('input', function () { mapBox.classList.add('hidden'); setCoords('', ''); clearTimeout(dTimer); dTimer = setTimeout(dLookup, 350); });
    dest.addEventListener('keydown', function (e) {
        var open = !list.classList.contains('hidden');
        if (e.key === 'ArrowDown' && open) { e.preventDefault(); dMark((dActive + 1) % dItems.length); }
        else if (e.key === 'ArrowUp' && open) { e.preventDefault(); dMark((dActive - 1 + dItems.length) % dItems.length); }
        else if (e.key === 'Enter' && open && dActive >= 0) { e.preventDefault(); dPick(dActive); }
        else if (e.key === 'Escape' && open) { e.preventDefault(); dClose(); }
    });
    dest.addEventListener('blur', function () { setTimeout(dClose, 250); });

    // "Find on map" for manually typed addresses when the destination name was not in the suggestions.
    // Tries the current destination first, then full address and comma-separated parts (street/area/town).
    var addrBtn = document.getElementById('addrMapBtn'), addrHint = document.getElementById('addrHint');
    function aHint(msg) { addrHint.textContent = msg ? t(msg) : ''; addrHint.classList.toggle('hidden', !msg); }
    function aQueries() {
        var dVal = dest.value.trim().replace(/\s+/g, ' ');
        var aVal = addr.value.trim().replace(/\s+/g, ' ');
        var out = [];
        if (dVal.length >= 3) { out.push(dVal); }
        if (aVal.length >= 3 && aVal !== dVal) {
            out.push(aVal);
            var parts = aVal.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
            for (var i = 1; i < parts.length; i++) {
                var sub = parts.slice(i).join(', ');
                if (sub.length >= 3 && out.indexOf(sub) < 0) { out.push(sub); }
            }
        }
        return out.slice(0, 4);
    }
    function aFind() {
        var qs = aQueries();
        if (!qs.length) { aHint('Type the address or destination first.'); return; }
        addrBtn.disabled = true;
        aHint('Locating on map…');
        (function next(idx) {
            if (idx >= qs.length) {
                addrBtn.disabled = false;
                aHint('Could not pin this address on OpenStreetMap. You can still submit the request.');
                return;
            }
            fetch('../api/destination_suggestions.php?q=' + encodeURIComponent(qs[idx]), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    var items = (d && d.ok && d.items) || [];
                    if (items.length) {
                        resolveItem(items[0], function (res) {
                            if (res && res.lat != null && res.lon != null) {
                                addrBtn.disabled = false;
                                dMap(res);
                                addr.value = dFilled = res.address.slice(0, 255);
                                aHint(idx === 0 ? 'Pinned: ' + res.name : 'Pinned nearby area: ' + res.name);
                            } else {
                                next(idx + 1);
                            }
                        });
                        return;
                    }
                    next(idx + 1);
                })
                .catch(function () {
                    addrBtn.disabled = false;
                    aHint('Map lookup is not available right now. You can still submit the request.');
                });
        })(0);
    }
    addrBtn.addEventListener('click', aFind);
    // Back from a failed submit with a pin: show it again
    if (latIn.value !== '' && lngIn.value !== '') { dMap({ lat: latIn.value, lon: lngIn.value, name: dest.value }); }
    addr.addEventListener('input', function () { aHint(''); });
})();
</script>
<?php endif; ?>
<?php adminPageEnd(); ?>
