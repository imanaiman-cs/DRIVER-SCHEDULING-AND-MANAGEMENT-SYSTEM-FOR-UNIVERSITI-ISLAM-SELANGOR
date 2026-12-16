# Skrip Demo: Sistem Penjadualan & Pengurusan Pemandu UIS

Anggaran masa: 12 hingga 15 minit. Teks dalam *italik* ialah apa yang disebut. Teks biasa ialah apa yang dibuat di skrin.

Akaun yang digunakan:

| Modul | Login | Kata laluan |
|---|---|---|
| Staff | `stf001` | `staff001@uis` |
| Ketua Jabatan (HoD) | `hos002` | `hos002@uis` |
| Admin (Administrative Assistant) | `3304` | `admin123` |
| Head of Admin | `1109` | `head001@uis` |
| Driver | `drv001` | `driver001@uis` |

---

## 0. Pengenalan (1 min)

*"Assalamualaikum. Sistem ini ialah Driver Scheduling & Management System untuk Seksyen Kenderaan UIS. Masalah asalnya ialah permohonan kenderaan dibuat secara manual, sukar menjejak status, dan pemilihan pemandu tidak adil. Sistem ini menyelesaikannya dengan satu aliran dalam talian, daripada permohonan hingga laporan perjalanan."*

*"Ada lima peranan: Staff, Ketua Jabatan, Admin, Head of Admin dan Pemandu. Saya tunjuk satu permohonan dari awal hingga akhir, dan setiap peranan akan saya jelaskan satu persatu."*

Tunjuk ringkas aliran:
`Staff mohon > HoD lulus > Admin assign pemandu > Head of Admin lulus akhir > Pemandu jalankan tugas dan hantar laporan`

---

## 1. Modul Staff: Permohonan Kenderaan (3 min)

Log masuk: `stf001` / `staff001@uis`

*"Ini paparan staff. Staff boleh buat permohonan baharu dan jejak status permohonan sendiri."*

1. Buka **New Request**.
2. Isi **bilangan penumpang** dahulu.
   *"Sistem cadangkan jenis kenderaan ikut bilangan penumpang. Contohnya 2 orang tak boleh minta van atau bas. Jenis yang tak sesuai dikelabukan."*
3. Pilih **tarikh dan masa bertolak serta pulang**, kemudian lihat **ketersediaan** setiap jenis kenderaan.
   *"Sistem tunjuk baki unit yang ada, jadi tiada tempahan bertindih."*
4. Pilih jenis tujuan: **Official**.
   *"Official dan Unofficial perlu surat sokongan. Personal, hanya untuk lori, dikenakan caj RM3 setiap kilometer."*
5. Pilih destinasi di **peta** dan muat naik surat sokongan.
6. Hantar permohonan.
   *"Sebaik dihantar, kenderaan terus ditempah mengikut siapa dahulu hantar, dahulu dilayan. Emel kelulusan dihantar kepada Ketua Jabatan."*
7. Buka **My Request** dan tunjuk status **Pending**.

Poin tambahan:
- Jika berlepas kurang 2 hari, permohonan ditanda **Urgent** dan keluar di atas senarai.
- Staff boleh **Cancel** dengan alasan.

---

## 2. Modul Ketua Jabatan (HoD): Kelulusan Pertama (1.5 min)

Log keluar, log masuk: `hos002` / `hos002@uis`

*"Ketua Jabatan Faculty of Education melihat permohonan dari jabatannya sahaja."*

1. Buka **Department Request**.
2. Buka permohonan `stf001`, semak butiran dan surat sokongan.
3. Tekan **Approve**. Status bertukar kepada **Approved by HoD**.

*"Jika tiada keputusan dalam masa 2 hari, permohonan akan luput (Lapsed). Sistem juga hantar satu emel peringatan selepas 1 hari. Jika ditolak, alasan wajib diisi dan disimpan dalam sejarah."*

---

## 3. Modul Admin (Administrative Assistant): Assign Pemandu (3 min)

Log keluar, log masuk: `3304` / `admin123`

*"Admin ialah pusat operasi. Dia assign kenderaan dan pemandu."*

1. Buka **Vehicle Requests** dan pilih permohonan tadi.
2. Pilih kenderaan sebenar daripada jenis yang ditempah.
3. Tunjuk **Recommend Driver**.
   *"Ini ciri utama. Sistem hanya senaraikan pemandu aktif yang lesennya sah dan sesuai dengan kenderaan: D untuk kereta, van dan MPV, GDL untuk lori, PSV untuk bas. Pemandu yang ada tugasan lain atau cuti pada hari itu dikecualikan."*
   *"Baki pemandu diberi markah: bilangan tugasan bulan ini 50 peratus, tugasan hujung minggu 30 peratus, dan tahun perkhidmatan 20 peratus. Tiga terbaik ditanda Recommended. Jadi agihan tugas adil."*
4. Pilih `drv001` dan hantar. Status bertukar kepada **Driver Assigned**.

Modul Admin yang lain, tunjuk sepintas lalu:
- **Vehicles**: tambah dan edit kenderaan. Kenderaan tidak dipadam, hanya dinyahaktifkan.
- **User Account**: urus akaun. Di sini ada **Pending Role** untuk sahkan staff yang mohon jadi HoD. Admin juga tambah pemandu (butiran log masuk dihantar).
- **Internal Tasks** (Workshop, Refuelling, Test Drive) dan **Welfare Duty** mingguan.
- **Replace Driver**: tukar pemandu, memerlukan kelulusan Head of Admin.
- **Driver Schedule**: jadual semua pemandu.
- **Reports**: Driver Workload, Driver Replacement dan Vehicle Usage, boleh dicetak atau dieksport PDF dan Excel.

---

## 4. Modul Head of Admin: Kelulusan Akhir (1 min)

Log keluar, log masuk: `1109` / `head001@uis`

*"Head of Admin membuat kelulusan akhir. Dia boleh buat semua yang Admin buat, ditambah kelulusan."*

1. Buka **Pending Approval** dan semak permohonan serta pemandu yang dipilih.
2. Tekan **Approve**. Status bertukar kepada **Approved**.

*"Jika dia tidak setuju dengan pemandu yang dipilih, dia pulangkan dengan alasan dan Admin assign semula. Dia juga meluluskan Schedule Change dan Replace Driver. Permohonan staff BPI, termasuk Admin dan pemandu, diluluskan oleh Head of Admin sebagai ketua BPI."*

---

## 5. Modul Pemandu: Tugasan dan Laporan (2.5 min)

Log keluar, log masuk: `drv001` / `driver001@uis`

*"Pemandu hanya nampak tugasan miliknya."*

1. Buka **My Task**. Tugasan sudah muncul.
2. Tunjuk butang **Google Maps** dan **Waze**.
   *"Lokasi yang dipilih staff pada peta terus boleh dibuka untuk navigasi."*
3. Buka **Task Report** dan isi: masa sebenar, bacaan odometer, tahap minyak, keadaan kenderaan.
   *"Jika ada masalah seperti tayar, lampu atau enjin, pemandu isi penerangan dan gambar. Jika kenderaan tidak boleh digunakan, status kenderaan terus bertukar kepada Under Maintenance. Bacaan odometer tidak boleh lebih rendah daripada sebelumnya."*
4. Tunjuk **Schedule Change**.
   *"Pemandu boleh mohon tarikh yang tidak boleh bertugas. Selepas diluluskan, dia tidak dicadangkan pada tarikh itu."*

*"Pemandu menerima notifikasi tugasan melalui WhatsApp dalam Bahasa Melayu. Staff dan pegawai menerima emel. Semua notifikasi juga disimpan dalam sistem."*

---

## 6. Akaun dan Keselamatan (1 min)

*"Beberapa perkara keselamatan:"*
- Staff dan HoD daftar sendiri dengan emel UIS dan kod pengesahan 6 digit (tamat dalam 15 minit).
- Kata laluan disimpan dalam bentuk bcrypt.
- Salah kata laluan 5 kali, akaun disekat 15 minit.
- Setiap halaman menyemak peranan, dan setiap borang ada token CSRF.
- Sistem tersedia dalam **Bahasa Melayu dan Bahasa Inggeris**.

---

## 7. Penutup (30 saat)

*"Sebagai ringkasan, sistem ini menggantikan proses manual dengan aliran yang jelas: satu permohonan, dua peringkat kelulusan, pemandu dipilih secara adil melalui cadangan, dan laporan lengkap. Setiap perubahan status direkodkan dengan sebab, pengguna, tarikh dan masa. Terima kasih. Ada sebarang soalan?"*

---

## Soalan yang mungkin ditanya

| Soalan | Jawapan ringkas |
|---|---|
| Bagaimana pemandu dipilih? | Penapis lesen dan jadual dahulu, kemudian markah: tugasan 50%, hujung minggu 30%, pengalaman 20%. Pemilihan akhir tetap oleh Admin. |
| Kalau dua orang mohon kenderaan sama? | Siapa hantar dahulu, dia dapat tempahan. Ketersediaan disemak sebelum hantar. |
| Kalau pemandu tak dapat hadir? | Admin guna Replace Driver, kemudian Head of Admin lulus. Pemandu lama, pemandu baharu dan pemohon dimaklumkan. |
| Kalau tiada bas mencukupi? | Bas yang kurang ditempah sebagai bas vendor, nama vendor dan nombor plat direkodkan semasa assign. |
| Data boleh dipadam? | Kenderaan dan akaun tidak dipadam, hanya dinyahaktifkan. Sejarah status permohonan tidak boleh diubah. |
| Teknologi apa digunakan? | PHP 8, MySQL, reka bentuk tiga lapisan (View, Domain, Data Access), Tailwind dan DaisyUI. |
