# Rule-Based Driver Recommendation (UC009)

## 1. Jenis sistem

**Hybrid: rule-based filtering + weighted scoring (SAW).**

| Peringkat | Kaedah | Tujuan |
|---|---|---|
| 1. Filter | Rule-based (production rules, data-driven) | Buang pemandu yang tidak layak |
| 2. Rank | Simple Additive Weighting (MCDM) | Susun pemandu yang tinggal ikut skor |

Ia bukan machine learning. Peraturan keras (kelayakan) dinilai dahulu, kemudian skor lembut (keadilan beban kerja dan pengalaman).

## 2. Peringkat 1: Rule engine

Peraturan disimpan sebagai baris dalam jadual `filter_rule` (rule_code, fact, operator, value, sequence_no, is_active). Bentuk peraturan:

> JIKA `fact` `operator` `value` adalah BENAR, MAKA pemandu DIBUANG.

`RuleEngine` (`app/domain/RuleEngine.php`) memuat peraturan aktif ikut `sequence_no` dan menilainya satu demi satu terhadap fakta yang dibina oleh `FactBuilder`. Peraturan pertama yang benar membuang pemandu. Pembuangan dicatat dalam `logs/rule_engine.log`. Fakta atau operator di luar senarai putih ditolak.

Operator: `=`, `!=`, `<`, `<=`, `>`, `>=`, `IN`, `NOT IN`.

| Urutan | Kod | Fakta | Syarat buang | Sumber fakta |
|---|---|---|---|---|
| 1 | R01_ACTIVE | driver.status | != Active | `user.status` (join) |
| 2 | R02_LICENCE | has_required_licence | = false | `driver_licence`, `vehicle.licence_required` |
| 3 | R03_MANAGEMENT | driver.driver_category | = Management | `driver.driver_category` |
| 4 | R04_UNAVAILABLE | has_approved_unavailability | = true | `schedule_change` (status Approved) |
| 5 | R05_OVERLAP | has_overlap | = true | `task` |

Butiran fakta:

- **has_required_licence** benar hanya jika pemandu ada kelas lesen yang diperlukan oleh kenderaan (`vehicle.licence_required`) **dan** `driver_licence.licence_expiry` untuk kelas itu tidak lebih awal daripada tarikh tamat trip.
- **has_approved_unavailability** benar jika pemandu ada schedule change berstatus Approved yang bertindih dengan mana-mana hari dalam trip. DSMS tidak bersambung dengan sistem cuti UIS. Pemandu yang tidak dapat bekerja memohon melalui UC022 Request Schedule Change, dan Head of Admin meluluskannya melalui UC027.
- **has_overlap** benar jika pemandu ada tugasan lain yang masanya bertindih dengan trip.

Semasa Select Management Driver, `skipFacts = [driver.driver_category]` dihantar. Jadi R03 tidak digunakan apabila pemandu Management dipilih.

## 3. Peringkat 2: Skor SAW

`RecommendationService` mengira skor antara 0 dan 1:

```
skor = 0.5 x (1 - tugasan / maks tugasan)
     + 0.3 x (1 - tugasan hujung minggu / maks tugasan hujung minggu)
     + 0.2 x (tahun pengalaman / maks tahun pengalaman)
```

| Kriteria | Pemberat | Jenis | Sebab |
|---|---|---|---|
| Bilangan tugasan | 0.5 | Cost | Masalah utama ialah beban kerja tidak sekata |
| Tugasan hujung minggu | 0.3 | Cost | Kerja Sabtu dan Ahad dikongsi secara adil |
| Pengalaman (dari `driver.join_date`) | 0.2 | Benefit | Pemecah seri |

Jika nilai maks bagi satu kriteria ialah 0, nilai ternormal kriteria cost dikira sebagai 1 dan kriteria pengalaman sebagai 0. Ini mengelakkan pembahagian dengan sifar.

Skor tertinggi mendapat ranking 1. Jika skor sama, pemandu dengan tugasan lebih sedikit didahulukan, kemudian ikut nama. Administrative Assistant masih boleh memilih pemandu lain daripada senarai.

## 4. Kawalan serentak

`Driver::lock()` mengunci baris pemandu (`SELECT ... FOR UPDATE`) dalam transaksi READ COMMITTED. Ini menghalang dua pengguna daripada menugaskan pemandu yang sama pada masa yang sama.

## 5. Seni bina

![Seni bina](rule-based-architecture.png)

| Komponen | Tanggungjawab |
|---|---|
| `FactBuilder` | Membaca jadual operasi dan membina fakta bagi setiap pemandu |
| `RuleEngine` | Memuat peraturan aktif dan menilai fakta |
| `RecommendationService` | Mengira skor SAW dan menyusun pemandu yang layak |

Jadual `driver` tiada lajur `status`. Fakta `driver.status` dibaca daripada `user.status`.

## 6. Kenapa `filter_rule` tiada relationship

Jadual `filter_rule` tiada foreign key kepada jadual lain. Ini keputusan reka bentuk yang disengajakan.

1. **Jadual konfigurasi.** Peraturan ialah kekangan umum yang tidak dimiliki oleh mana-mana pemandu, tugasan atau kenderaan. Sebahagian peraturan bergantung pada konteks pemilihan, contohnya R03 dilangkau semasa Select Management Driver. Tiada rekod khusus untuk dirujuk oleh foreign key.
2. **Pautan berlaku semasa runtime.** Lajur `fact` hanya menyimpan nama fakta sebagai teks. `RuleEngine` dan `FactBuilder` menghubungkan peraturan dengan data pemandu dalam lapisan aplikasi, bukan dalam pangkalan data.
3. **Keputusan tidak disimpan dalam pangkalan data.** Senarai pemandu layak dikira semula setiap kali cadangan diminta, supaya tugasan terkini dan schedule change yang baru diluluskan sentiasa diambil kira. Sebab pembuangan hanya dicatat dalam fail log. Oleh itu, jadual perantara antara `filter_rule` dan `driver` tidak diperlukan.

Peraturan boleh diaktifkan, dinyahaktifkan atau disusun semula terus dalam pangkalan data oleh pentadbir sistem tanpa mengubah kod, selagi peraturan itu menggunakan fakta dan operator yang disokong oleh `RuleEngine`. Tiada skrin pengurusan peraturan dalam sistem, kerana tiada use case untuknya.

ERD dan domain class diagram kekal dengan 18 jadual. `filter_rule` dan `FilterRule` berdiri sendiri dalam kedua-duanya.

## 7. Cadangan masa depan (belum dilaksanakan)

- Skrin Manage Filter Rule supaya Administrative Assistant boleh mengurus peraturan tanpa akses pangkalan data.
- Jadual `rule_log` (rule_id, driver_id, trip_start, trip_end, logged_at) untuk menyimpan sebab pembuangan dalam pangkalan data, menggantikan fail log. Jika dilaksanakan, ia menjadi jadual perantara antara `filter_rule` dan `driver`, dan ERD akan menjadi 19 jadual.

## 8. Arahan

```bash
php tests/run.php Rules
php tests/run.php Recommender
php tests/run.php
mysql -uroot dsms_db -e "SELECT rule_code, fact, operator, value, sequence_no, is_active FROM filter_rule ORDER BY sequence_no"
tail -n 20 logs/rule_engine.log
```
