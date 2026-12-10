<?php
// ============================================================
// help.php  -  View Layer: short guide for the signed-in role (follows the SRS use cases)
// ============================================================
$current_page = 'help.php';
require_once 'config/database.php';
require_once 'includes/ui.php';
requireLogin();
$role = currentUser()['role'] ?? User::STAFF;
$ms = uisLang() === 'ms';

$statuses = $ms ? [
    Request::PENDING         => 'Menunggu kelulusan Ketua Jabatan (atau bagi permohonan lori Peribadi, Pembantu Tadbir). Satu e-mel peringatan dihantar selepas sehari; selepas dua hari tanpa kelulusan permohonan menjadi Luput.',
    Request::APPROVED_BY_HOD   => 'Diluluskan oleh Ketua Jabatan. Dengan Pemandu: Pembantu Tadbir menugaskan pemandu. Bayar & Tuntut / Pandu Sendiri: menunggu Ketua Pentadbiran.',
    Request::DRIVER_ASSIGNED => 'Kenderaan dan pemandu telah ditugaskan. Ketua Pentadbiran menyemak dan meluluskan penugasan tersebut.',
    Request::APPROVED        => 'Muktamad. Pemohon dapat melihat pemandu dan kenderaan; pemandu dapat melihat tugasan mereka.',
    Request::REJECTED        => 'Ditolak dengan sebab. Unit kenderaan dilepaskan secara automatik.',
    Request::CANCELLED       => 'Dibatalkan sebelum perjalanan dengan sebab. Unit kenderaan dilepaskan secara automatik.',
    Request::LAPSED          => 'Tidak diluluskan dalam tempoh yang ditetapkan. Ia bukan dibatalkan oleh Seksyen Kenderaan. Unit kenderaan dilepaskan secara automatik.',
    Request::COMPLETED       => 'Perjalanan telah selesai.',
] : [
    Request::PENDING         => 'Waiting for the Head of Department (or, for a Personal lorry request, the Administrative Assistant). One reminder email is sent after one day; after two days without approval a non-Personal request becomes Lapsed.',
    Request::APPROVED_BY_HOD   => 'Approved by the Head of Department. With Driver: the Administrative Assistant assigns the drivers. Pay and Claim / Self Drive: waiting for the Head of Admin.',
    Request::DRIVER_ASSIGNED => 'The vehicle and drivers are assigned. The Head of Admin approves the assignment.',
    Request::APPROVED        => 'Final. The requester sees the drivers and vehicles; the drivers see their tasks.',
    Request::REJECTED        => 'Rejected with a reason. The held vehicle units are freed automatically.',
    Request::CANCELLED       => 'Cancelled before the trip, with a reason. The held vehicle units are freed automatically.',
    Request::LAPSED          => 'Not approved in time. It was not cancelled by the Vehicle Section. The held vehicle units are freed automatically.',
    Request::COMPLETED       => 'The trip has ended.',
];
$request = $ms ? [
    '<strong>Permohonan Baharu</strong>: masukkan tarikh dan masa bertolak serta pulang, kemudian klik <em>Semak Kekosongan</em>. Anda akan melihat setiap jenis kenderaan (kereta, MPV, van, bas, lori) berserta unit yang masih ada.',
    'Pilih jenis dan kuantiti, serta pilihan pemandu: <em>Dengan Pemandu</em>, <em>Bayar &amp; Tuntut</em> (kereta sendiri), atau <em>Pandu Sendiri</em> (lori, pemandu berlesen GDL sahaja).',
    'Pilih jenis tujuan. Rasmi dan Tidak Rasmi memerlukan surat sokongan. <em>Peribadi</em> (lori sahaja) memerlukan jarak pergi-balik; caj ialah RM3/km dan permohonan dihantar terus ke Pembantu Tadbir.',
    'Unit kenderaan diperuntukkan mengikut giliran (siapa cepat, dia dapat). Perjalanan bertarikh bertolak kurang daripada dua hari selepas tarikh permohonan ditanda Segera. Jika bas UIS tidak mencukupi, baki akan diuruskan daripada vendor.',
    'Pantau status di <strong>Permohonan Saya</strong>. Anda boleh batalkan sebelum perjalanan (sebab diperlukan). Permohonan Bayar &amp; Tuntut atau Peribadi yang diluluskan mempunyai butang <em>Cetak Surat Kelulusan</em>.',
] : [
    '<strong>New Request</strong>: enter the departure and return date and time, then <em>Check Availability</em>. You see each vehicle type (car, MPV, van, bus, lorry) with the units left.',
    'Select the type and quantity, and the driver option: <em>With Driver</em>, <em>Pay and Claim</em> (car: you use your own car), or <em>Self Drive</em> (lorry, drivers with a GDL licence only).',
    'Select the purpose type. Official and Unofficial need the supporting letter. <em>Personal</em> (lorry only) needs the round-trip distance instead; you pay RM3 per km and the request goes to the Administrative Assistant.',
    'Vehicle units are held first submitted, first served. A request whose departure date is less than two days after the submission date is Urgent. If not enough buses are left, the rest are hired from a vendor.',
    'Follow it in <strong>My Request</strong>. You can cancel it before the trip (a reason is required). An approved Pay and Claim or Personal request has a <em>Print Approval Letter</em> button.',
];
$steps = $ms ? [
    User::STAFF => $request,
    User::HOD => array_merge(['<strong>Permohonan Jabatan</strong>: luluskan atau tolak (sebab diperlukan) permohonan jabatan anda dalam tempoh dua hari. Permohonan segera berada di atas sekali. Anda juga boleh membatalkan permohonan jabatan (sebab diperlukan).',
                              'Permohonan anda sendiri akan diluluskan oleh Ketua Jabatan bagi jabatan induk.'], $request),
    User::DRIVER => array_merge(['<strong>Tugasan Saya</strong>: tugasan yang telah diluluskan (perjalanan permohonan, tugasan dalaman, tugas kebajikan) lengkap dengan kenderaan, destinasi, lokasi pengambilan dan pegawai.',
                                 'Selepas masa bertolak, buka tugasan dan klik <em>Buat Laporan</em>: masa sebenar, bacaan odometer akhir, paras minyak dan keadaan kenderaan (jenis masalah, penerangan, gambar, sama ada kenderaan masih boleh digunakan).',
                                 '<strong>Pertukaran Jadual</strong>: maklumkan tarikh anda tidak dapat bertugas kepada Seksyen Kenderaan, atau buka tugasan dan klik <em>Mohon Perubahan</em>. Ketua Pentadbiran akan membuat keputusan.'], $request),
    User::AA => ['<strong>Tugaskan Pemandu</strong>: bagi setiap kenderaan, pilih pemandu pergi dan balik. Pemandu disyorkan disusun mengikut tugasan bulan ini (50%), tugasan hujung minggu (30%) dan pengalaman (20%); memilih pemandu di luar syor memerlukan pengesahan. Masukkan butiran vendor bagi bas vendor. Bagi permohonan Peribadi, semak jarak dan caj.',
                 '<strong>Tugasan Dalaman</strong> (bengkel, isi minyak, pandu uji, operasi) dan <strong>Tugas Kebajikan</strong> (tugas 24 jam mingguan dengan kereta atau van): tambah tugasan kemudian tugaskan pemandu. Setiap penugasan diluluskan oleh Ketua Pentadbiran.',
                 '<strong>Jadual Pemandu</strong>: paparan mingguan, harian atau bulanan bagi semua pemandu. <em>Perlu ganti</em> menyenaraikan tugasan pemandu yang diluluskan pertukaran jadual; gunakan <em>Ganti Pemandu</em> (sebab diperlukan).',
                 '<strong>Akaun Pengguna</strong>: cipta akaun pemandu, kemaskini jabatan, peranan dan butiran lesen, sahkan peranan Ketua Jabatan, serta nyahaktifkan akaun. <strong>Kenderaan</strong>: tambah, kemaskini odometer, minyak dan status, serta nyahaktifkan. <strong>Lokasi Pengambilan</strong>: urus senarai lokasi pengambilan.',
                 '<strong>Laporan</strong>: Beban Kerja Pemandu, Penggantian Pemandu dan Penggunaan Kenderaan mengikut bulan, boleh dieksport ke PDF atau Excel.'],
    User::HOA => ['<strong>Permohonan BPI</strong>: sebagai ketua BPI anda meluluskan atau menolak permohonan kenderaan staf BPI, termasuk Pembantu Tadbir.',
                  '<strong>Menunggu Kelulusan</strong>: luluskan atau tolak (sebab diperlukan) penugasan pemandu, tugasan dalaman, jadual tugas kebajikan, penggantian pemandu, serta permohonan Bayar &amp; Tuntut / Pandu Sendiri. Penugasan yang ditolak akan dipulangkan kepada Pembantu Tadbir.',
                  '<strong>Pertukaran Jadual</strong>: luluskan atau tolak permohonan pemandu. Pemandu yang diluluskan tidak akan disyorkan pada tarikh tersebut dan tugasan mereka dihantar kepada Pembantu Tadbir untuk penggantian.',
                  '<strong>Tugasan Dalaman</strong> &amp; <strong>Tugas Kebajikan</strong>: tambah, lihat, kemaskini dan padam jadual (penugasan pemandu dilakukan oleh Pembantu Tadbir). <strong>Jadual Pemandu</strong> &amp; <strong>Semua Permohonan</strong>: pantau operasi harian.',
                  '<strong>Laporan</strong>: Beban Kerja Pemandu, Penggantian Pemandu dan Penggunaan Kenderaan mengikut bulan, boleh dieksport ke PDF atau Excel.'],
] : [
    User::STAFF => $request,
    User::HOD => array_merge(['<strong>Department Request</strong>: approve or reject (reason required) the requests of your department within two days. Urgent requests are at the top. You may also cancel a department request (reason required).',
                                 'Your own requests are approved by the Head of Department of the parent department.'], $request),
    User::DRIVER => array_merge(['<strong>My Task</strong>: your approved tasks (request trips, internal tasks, welfare duty) with the vehicle, destination, pickup location and officer.',
                             'After the departure time, open the task and <em>Create Report</em>: actual times, end mileage, fuel level and vehicle condition (problem type, description, photo, whether the vehicle can still be used). You can correct it later.',
                             '<strong>Schedule Change</strong>: tell the Vehicle Section the dates you cannot work, or open a task and <em>Request Change</em> to be removed from it. The Head of Admin decides.'], $request),
    User::AA => ['<strong>Assign Request Task</strong>: for each unit choose an available vehicle and the outbound and return driver. The recommended drivers are ranked by tasks this month (50%), weekend tasks (30%) and experience (20%); a driver outside the recommendation needs a confirmation. Enter vendor details for vendor buses. For Personal requests check the distance and charge.',
                '<strong>Internal Task</strong> (workshop, refuelling, test drive, operations) and <strong>Welfare Duty</strong> (weekly 24-hour duty with a car or van): add them, then assign the drivers. Every assignment is approved by the Head of Admin.',
                '<strong>Driver Schedule</strong>: the week or month of every driver. <em>Needs replacement</em> lists tasks whose driver has an approved schedule change; use <em>Replace Driver</em> (reason required).',
                '<strong>User Account</strong>: create driver accounts, edit department, role and licence details, confirm Head of Department roles, deactivate accounts. <strong>Vehicle</strong>: add, update mileage, fuel and status, deactivate. <strong>Pickup Location</strong>: manage active pickup locations.',
                '<strong>Report</strong>: Driver Workload, Driver Replacement and Vehicle Usage by month, exported as PDF or Excel.'],
    User::HOA => ['<strong>BPI requests</strong>: as head of BPI you approve or reject the vehicle requests of BPI staff, including the Administrative Assistant.',
                  '<strong>Pending Approval</strong>: approve or reject (reason required) driver assignments, internal tasks, welfare duty schedules, driver replacements, and Pay and Claim / Self Drive / Personal Self Drive requests. A rejected assignment goes back to the Administrative Assistant.',
                  '<strong>Schedule Change</strong>: approve or reject the drivers\' requests. Approved drivers are not recommended on those dates and their tasks are sent to the Administrative Assistant for replacement.',
                  '<strong>Internal Task</strong> &amp; <strong>Welfare Duty</strong>: add, view, edit and delete schedules (driver assignment is done by the Administrative Assistant). <strong>Driver Schedule</strong> &amp; <strong>All Request</strong>: monitor daily operations.',
                  '<strong>Report</strong>: Driver Workload, Driver Replacement and Vehicle Usage by month, exported as PDF or Excel.'],
];
$steps[User::AA] = array_merge($steps[User::AA], $request);
$steps[User::HOA] = array_merge($steps[User::HOA], $request);
adminPageStart('Help');
pageHeader('Help', 'circle-question', 'You are signed in as ' . $role . '.');
?>
    <div class="card mb-4 border border-base-300 bg-base-100"><div class="card-body">
        <h2 class="text-base font-bold">What you can do</h2>
        <ol class="ms-5 list-decimal"><?php foreach ($steps[$role] ?? $steps[User::STAFF] as $s): ?><li class="mb-1.5"><?= $s ?></li><?php endforeach; ?></ol>
    </div></div>
    <div class="card border border-base-300 bg-base-100"><div class="card-body">
        <h2 class="text-base font-bold">Request statuses</h2>
        <table class="table"><tbody>
        <?php foreach ($statuses as $k => $text): ?><tr><td class="whitespace-nowrap"><?= requestStatusBadge($k) ?></td><td><?= h($text) ?></td></tr><?php endforeach; ?>
        </tbody></table>
    </div></div>
<?php adminPageEnd(); ?>
