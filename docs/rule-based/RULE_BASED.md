# Rule-Based Driver Recommendation (UC009)

## 1. Jenis sistem

**Hybrid: rule-based filtering + weighted scoring (SAW).**

| Peringkat | Kaedah | Tujuan |
|---|---|---|
| 1. Filter | Rule-based (production rules, data-driven) | Buang pemandu yang tidak layak |
| 2. Rank | Simple Additive Weighting (MCDM) | Susun pemandu yang tinggal ikut skor |

Ia bukan machine learning. Peraturan keras (kelayakan) dahulu, kemudian skor lembut (keadilan beban kerja dan pengalaman).

## 2. Peringkat 1: Rule engine

Peraturan disimpan sebagai baris dalam jadual `filter_rule` (fact, operator, value, sequence_no, is_active). Bentuk peraturan:

> JIKA `fact` `operator` `value` adalah BENAR, MAKA pemandu DIBUANG.

`RuleEngine` (`app/domain/RuleEngine.php`) muat peraturan aktif ikut `sequence_no`, nilai satu demi satu terhadap fakta yang dibina oleh `FactBuilder`, dan peraturan pertama yang benar membuang pemandu. Pembuangan dicatat dalam `logs/rule_engine.log`. Fakta atau operator di luar senarai putih ditolak.

Operator: `=`, `!=`, `<`, `<=`, `>`, `>=`, `IN`, `NOT IN`.

| Urutan | Kod | Fakta | Syarat | Sumber fakta |
|---|---|---|---|---|
| 1 | R01_ACTIVE | driver.status | != Active | `user.status` (join) |
| 2 | R02_LICENCE | has_required_licence | = false | `driver_licence` |
| 3 | R03_MANAGEMENT | driver.driver_category | = Management | `driver.driver_category` |
| 4 | R04_UNAVAILABLE | has_approved_unavailability | = true | `schedule_change` |
| 5 | R05_OVERLAP | has_overlap | = true | `task` |

Select Management Driver menghantar `skipFacts = [driver.driver_category]`, jadi R03 tidak digunakan apabila Head of Admin memilih pemandu Management.

## 3. Peringkat 2: Skor SAW

`RecommendationService` mengira skor antara 0 dan 1:

```
skor = 0.5 x (1 - tugasan / maks)
     + 0.3 x (1 - tugasan hujung minggu / maks)
     + 0.2 x (tahun pengalaman / maks)
```

Skor tertinggi dapat ranking 1. Jika sama: tugasan lebih sedikit dahulu, kemudian nama.

## 4. Kawalan serentak

`Driver::lock()` menguncikan baris pemandu (`SELECT ... FOR UPDATE`) dalam transaksi READ COMMITTED supaya dua orang tidak boleh menempah pemandu yang sama serentak.

## 5. Seni bina (keadaan semasa)

![Seni bina](rule-based-architecture.png)

Nota: jadual `driver` tiada lajur `status`. Fakta `driver.status` dibaca daripada `user.status`. Pautan antara peraturan dan jadual sumber dibuat melalui nama `fact` (teks) yang diselesaikan oleh `FactBuilder`, bukan foreign key.

## 6. Cadangan: peraturan berhubung secara relational

Belum dilaksanakan dalam kod atau `database.sql`.

- `rule_fact` (baharu): `fact_code` (PK), `source_table`, `source_column`, `data_type`. `filter_rule.fact_code` menjadi FK kepada jadual ini.
- `rule_log` (baharu): `rule_id` (FK), `driver_id` (FK), `trip_start`, `trip_end`, `logged_at`. Menggantikan fail log.

### ERD

![ERD](rule-erd.png)

### Domain model

![Domain model](rule-domain-model.png)

## 7. Arahan

```bash
php tests/run.php Rules
php tests/run.php Recommender
php tests/run.php
mysql -uroot dsms_db -e "SELECT rule_code, fact, operator, value, sequence_no, is_active FROM filter_rule ORDER BY sequence_no"
tail -n 20 logs/rule_engine.log
```
