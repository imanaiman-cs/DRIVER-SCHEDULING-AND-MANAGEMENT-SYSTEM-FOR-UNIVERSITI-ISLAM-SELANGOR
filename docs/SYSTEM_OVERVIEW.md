# DSMS — Driver Scheduling and Management System (Universiti Islam Selangor)

Sistem web untuk Seksyen Kenderaan UIS: staf memohon kenderaan, Ketua Jabatan meluluskan, Pembantu Tadbir menugaskan
kenderaan dan pemandu (dengan cadangan pemandu), Ketua Pentadbiran meluluskan, dan pemandu melihat serta melaporkan tugasan.

**Teknologi:** PHP 8 (tanpa framework) · MySQL/MariaDB (PDO) · Tailwind CSS + DaisyUI · UI dwibahasa (English / Bahasa Melayu, `lang/ms.php`)
**Pangkalan data:** `dsms_db`, 19 jadual (18 jadual SDD + `filter_rule`)

---

## 1. Seni bina (3 lapisan, ikut SDD)

| Lapisan | Folder | Peranan |
|---|---|---|
| View | `admin/` `staff/` `supervisor/` `driver/`, halaman akar, `includes/ui.php` | Halaman sahaja. Tiada SQL. Memanggil Domain. |
| Domain | `app/domain/` | Logik perniagaan: `AccountController`, `VehicleController`, `RequestController`, `ApprovalController`, `AssignmentController`, `RecommendationService`, `RuleEngine`, `FactBuilder`, `PickupLocationController`, `TaskController`, `DriverTaskController`, `ReportController`, `NotificationService`, `ScheduledJob` |
| Data Access | `app/data/` | `Database` (PDO) + satu kelas bagi setiap jadual: `User`, `Driver`, `Vehicle`, `Request`, `Task`, `FilterRule`, `PickupLocation`, `Vendor`, `VendorBus`, dll. |

Tetapan (pemberat, jam, caj) ada dalam `config/settings.php`. Kelas dimuat automatik oleh `config/database.php`.

## 2. Peranan

| Peranan | Fungsi utama |
|---|---|
| Staff | Daftar akaun, buat permohonan (UC018), lihat permohonan sendiri, batalkan |
| Head of Department | Lulus / tolak permohonan jabatan, dan semua yang staf boleh buat |
| Driver | Lihat tugasan, laporan tugasan, permohonan tukar jadual / cuti (UC022); boleh memohon kenderaan (Self Drive lori) |
| Administrative Assistant (AA) | Urus akaun, kenderaan, lokasi pickup (UC034, AA sahaja), tugasan permohonan (UC003), tugasan dalaman, welfare duty, laporan |
| Head of Admin (HoA) | Semua yang AA boleh buat, ditambah kelulusan akhir dan kelulusan tukar jadual |

Staf dan Ketua Jabatan mendaftar sendiri (e-mel UIS + kod pengesahan). Pemandu dicipta oleh AA. Akaun AA dan HoA datang dengan `database.sql`.

## 3. Aliran permohonan (UC018 → UC025 → UC003 → UC026)

```
With Driver      Pending ─HoD─► Approved by HoD ─AA─► Driver Assigned ─HoA─► Approved ─► Completed
Pay and Claim /  Pending ─HoD─► Approved by HoD ─HoA─► Approved
Self Drive
Personal (lori)  Pending ─AA─► Driver Assigned ─HoA─► Approved
Pending ─► Rejected | Lapsed        status aktif ─► Cancelled
```

**UC018 — Permohonan baharu**
- Pop-up *Important Instructions* dipaparkan dahulu.
- Semak ketersediaan: tarikh/masa, kemudian jenis kenderaan (Car, MPV, Van, Bus, Lorry) dengan unit yang tinggal. Bilangan penumpang menentukan jenis yang dibenarkan.
- **Pickup Location:** dropdown lokasi Active + pilihan *Other* (teks bebas).
- **Document Type** (Official/Unofficial): Minuted Invitation Letter, Minuted Instruction, Meeting Minutes, Working Paper with Budget. Muat naik PDF/JPG/PNG sehingga 5 MB. Disembunyikan untuk Personal.
- **Urgent** automatik jika berlepas dalam 48 jam. **Outstation** boleh ditanda (juga automatik jika tarikh pulang selepas tarikh pergi).
- **Tempahan FCFS:** unit dikhaskan semasa hantar permohonan (pertama hantar, pertama dilayan), dari waktu berlepas hingga 1 jam selepas pulang. Dilepaskan jika ditolak, dibatalkan atau Lapsed.

**UC003 — Tugasan oleh AA**
- Senarai menunggu: Urgent dahulu, kemudian FCFS.
- Pilih kenderaan dan pemandu dengan cadangan UC009; memilih pemandu di luar cadangan perlu pengesahan.
- **Select Management Driver** untuk permohonan pengurusan atasan (jabatan pemohon tiada jabatan induk).
- **Vendor Bus** apabila bas tidak mencukupi: muat naik geran, permit dan lesen pemandu; disimpan dalam `vendor_bus` dan dipaut ke `task.vendor_bus_id`. AA dan HoA boleh melihat dokumen itu.
- Semakan pertindihan untuk kenderaan DAN pemandu.

## 4. UC009 — Cadangan pemandu (dua peringkat)

**Peringkat 1 — penapisan berasaskan peraturan (`RuleEngine`)**
Peraturan disimpan sebagai data dalam jadual `filter_rule` (fact, operator, value, sequence_no, is_active). Jika syarat BENAR, pemandu DISINGKIRKAN. Enjin memuat peraturan aktif ikut `sequence_no`, menilai setiap satu terhadap fakta daripada `FactBuilder`, menyingkir pada peraturan benar yang pertama dan mencatatnya dalam log (`logs/rule_engine.log`). Fakta atau operator yang tidak dikenali ditolak.

| Kod | Fakta | Op | Nilai | Maksud |
|---|---|---|---|---|
| R01_ACTIVE | `driver.status` | `!=` | Active | Singkir akaun tidak aktif |
| R02_LICENCE | `has_required_licence` | `=` | false | Singkir yang tiada kelas lesen diperlukan **atau** lesen tamat sebelum tarikh akhir perjalanan |
| R03_MANAGEMENT | `driver.driver_category` | `=` | Management | Singkir pemandu Management (dilangkau dalam Select Management Driver) |
| R04_LEAVE | `on_approved_leave` | `=` | true | Singkir yang ada cuti diluluskan dalam tempoh perjalanan |
| R05_OVERLAP | `has_overlap` | `=` | true | Singkir yang ada tugasan bertindih (`start1 < end2 AND start2 < end1`) |

Operator dibenarkan: `=`, `!=`, `<`, `<=`, `>`, `>=`, `IN`, `NOT IN`.

**Peringkat 2 — pemarkahan SAW (`RecommendationService`)**
`skor = 0.5 × (1 − tugasan/maxTugasan) + 0.3 × (1 − hujungMinggu/maxHujungMinggu) + 0.2 × (tahun/maxTahun)`
Tugasan bulan itu 50%, tugasan hujung minggu 30%, tahun perkhidmatan (dari `join_date`) 20%. Tiga teratas ditanda *Recommended*. Pemandu welfare duty dan yang *baru pulang* (dalam 24 jam) ditandakan tetapi kekal dalam senarai.

## 5. Modul lain

| Use case | Ringkasan |
|---|---|
| UC001A/C | Urus akaun; pemandu ada Join Date dan Driver Category (Carpool / Management) |
| UC002 | Urus kenderaan |
| UC004 | Tugasan dalaman (workshop dll.) |
| UC034 | Urus Pickup Location (AA sahaja): tambah, ubah, nyahaktif; tidak pernah dipadam |
| UC022 / UC027 | Pemandu memohon tukar jadual (cuti); HoA meluluskan |
| UC023 / UC024 | Tugasan pemandu dan laporan tugasan |
| Pengganti pemandu | AA menggantikan pemandu pada tugasan |
| Welfare duty | Pemandu bertugas kebajikan, dikira dalam bilangan tugasan |
| Laporan | `admin/reports.php` |
| Pemberitahuan | Dalam sistem, e-mel (PHPMailer) dan WhatsApp (OpenWA) |

## 6. Job setiap jam (`cron/run_jobs.php`)

- **Lapsed:** permohonan yang belum diluluskan 2 hari sebelum berlepas. Permohonan Urgent dikecualikan, dan Lapsed hanya pada waktu berlepas.
- **Peringatan:** e-mel peringatan dihantar sekali (`reminder_sent`).
- **Completed:** permohonan Approved ditandakan selesai selepas tarikh pulang.
- **Cuba semula** e-mel yang gagal.

## 7. Pangkalan data (19 jadual)

`department`, `user`, `driver`, `driver_licence`, `vehicle`, `vendor`, `pickup_location`, `vendor_bus`, **`filter_rule`**, `request`, `vehicle_reservation`, `welfare_duty`, `task`, `task_report`, `task_report_change`, `schedule_change`, `driver_replacement`, `notification`, `request_status_history`.

Lajur penting yang ditambah (SRS/SDD Dis 2026): `driver.join_date`, `driver.driver_category`; `request.pickup_location_id`, `pickup_location_other`, `document_type`, `document_path`, `is_outstation`, `is_urgent`; `task.vendor_bus_id` (`vehicle_id` dan `driver_id` kini boleh NULL).

`database.sql` mencipta semuanya (dengan data demo). Pangkalan data sedia ada dikemas kini dengan `database/migrations/2026-12-10-sdd-18-tables.sql` (selamat dijalankan dua kali).

## 8. Struktur folder

```
admin/ staff/ supervisor/ driver/   halaman mengikut peranan
app/domain/  app/data/              Domain dan Data Access
ajax/                               paparan dokumen, notifikasi, keepalive
cron/run_jobs.php                   job setiap jam
config/                             database.php, settings.php, local.php (rahsia, tidak dalam git)
database.sql  database/migrations/  skema, data asas, migrasi
lang/ms.php                         terjemahan Bahasa Melayu
tests/                              ujian unit (run.php) dan e2e (e2e_flow.py)
docs/                               SRS/SDD, VPS_SETUP, OPENWA_SETUP, SRS_TRACEABILITY
uploads/                            gambar kenderaan/pemandu, dokumen (peribadi)
```

## 9. Ujian dan penerimaan

- `php tests/run.php` — 52 ujian unit, setiap satu dalam transaksi (tidak mengubah data sebenar).
- `python3 tests/e2e_flow.py` — 335 semakan hujung-ke-hujung (memerlukan `php -S` dan `config/local.php` setempat).

## 10. Penempatan (VPS)

Ubuntu 24.04 · Apache · PHP · MariaDB · `/var/www/dsms`. Pangkalan data `dsms_db`, pengguna `dsms`. phpMyAdmin dihadkan kepada IP tertentu (`Require ip`). Jadualkan `cron/run_jobs.php` setiap jam. Rujuk `docs/VPS_SETUP.md`.

## 11. Perkara yang belum selesai / perlu diberi perhatian

- Tiada halaman UI untuk melihat atau mengubah `filter_rule`; ia diubah dalam pangkalan data (phpMyAdmin).
- ERD dan SDD perlu dikemas kini kepada 19 jadual (tambah `filter_rule`); README masih menyebut 15/18 jadual.
- `local.php` di akar repo mengandungi kata laluan DB lama: buang dari repo dan tukar kata laluan.
- Peraturan baharu hanya boleh guna 5 fakta sedia ada; fakta baharu memerlukan tambahan dalam `FactBuilder`.
