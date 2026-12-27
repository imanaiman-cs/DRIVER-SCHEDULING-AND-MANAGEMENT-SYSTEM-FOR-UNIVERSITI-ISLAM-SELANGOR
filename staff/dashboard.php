<?php
// ============================================================
// staff/dashboard.php  -  View Layer: Staff start page (the progress of my requests)
// ============================================================
$current_page = 'dashboard.php';
require_once '../config/database.php';
require_once '../includes/ui.php';
require_once '../includes/dashboard_my.php';
requireRoles([User::STAFF]);

$me = currentUser();
$trip = dashNextTrip($me);
$say = !$trip ? 'You have no coming trip.' : ($trip['status'] === Request::APPROVED ? dashSayNext('trip', $trip['depart_datetime']) : 'Your next trip is not approved yet.');
adminPageStart('Dashboard');
echo dashHeader([['New Request', 'request_vehicle.php', 'car-side', true]], $me['department_name'] . ' · ' . date('l, j F Y'), $say, dashOver(...dashMyOver($me, $trip)));
if ($me['pending_role']) {
    echo '<div class="alert alert-soft alert-info mb-5"><i class="fas fa-hourglass-half"></i><span>Your Head of Department role is waiting for confirmation by the Administrative Assistant. Until then you use the system as Staff.</span></div>';
}
if ($trip) { echo dashTicket($trip); }
dashMyRequestsSection($me);
adminPageEnd();
