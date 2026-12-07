# Rancangan Praktik Aplikasi Terintegrasi — Modul 13

**Identitas Praktikan**
- **Nama**: Adib Farhan Sihombing
- **NIM**: 2401020090
- **Mata Kuliah**: Praktikum Pemrograman Web (INF11197) / Selasa 7.30
- **Repository**: https://github.com/AdibFarhan22/Praktikum_web_2401020090
- **Branch Baseline (dipertahankan bekerja)**: `main`
- **Rencana Branch Implementasi (Modul 14)**: `praktik/filter-buku`

> **Catatan Ruang Lingkup Modul 13**: Dokumen dan wireframe pada berkas ini merupakan **artefak rancangan** untuk acuan implementasi Modul 14 dan evaluasi Modul 15. Sesuai ketentuan Modul 13, tidak ada penambahan kode fitur filter baru pada aplikasi Laravel di branch `main` pada tahap ini.

---

## 1. Keadaan Awal (Baseline Modul 12)

Aplikasi katalog buku laboratorium pada branch `main` telah memiliki:
- Autentikasi berbasis session (`GET /login`, `POST /login`, `POST /logout`) pada `App\Http\Controllers\Auth\LoginController`.
- Otorisasi multi-peran menggunakan kolom `users.role` (`admin` dan `pembaca`), Gate `kelola-buku` di `App\Providers\AppServiceProvider`, serta pembatasan route `can:kelola-buku` pada endpoint tulis (`create`, `store`, `edit`, `update`, `destroy`) di `routes/web.php`.
- Prioritas middleware yang menempatkan `Authorize` sebelum `SubstituteBindings` di `bootstrap/app.php` untuk mencegah enumerasi ID oleh peran `pembaca`.
- Antarmuka Blade polos tanpa CSS (`resources/views/buku/index.blade.php`, `resources/views/buku/form.blade.php`, `resources/views/auth/login.blade.php`) dengan proteksi `@csrf`, `@can('kelola-buku')`, dan output escaping `{{ }}`.
- Data awal basis data `praktikum_web_2401020090`:
  - `users`: `Mahasiswa Praktikum` (`mahasiswa@example.test`, role `admin`) dan `Pembaca Uji` (`pembaca@example.test`, role `pembaca`).
  - `kategoris`: `Pemrograman` (id 1), `Basis Data` (id 2).
  - `bukus`: `BK001` (`Dasar PHP`, kategori `Pemrograman`), `BK002` (`Belajar Laravel`, kategori `Pemrograman`).

---

## 2. Lembar Kebutuhan Pengguna dan Kasus Katalog Buku Laboratorium

**Kasus**: Petugas laboratorium (`admin`) harus mengelola data buku. Mahasiswa (`pembaca`) harus dapat menemukan buku berdasarkan judul atau kategori tanpa mengubah data. Penambahan yang direncanakan pada Modul 14 ialah pencarian judul dan filter kategori berbasis `GET` pada halaman daftar buku (`GET /buku`).

| Pengguna | Masalah | Kebutuhan Terukur |
| --- | --- | --- |
| **Admin** (Petugas Laboratorium) | Daftar buku sulit ditelusuri saat koleksi bertambah. | Dapat mencari judul dan memfilter kategori melalui `GET /buku`, serta tetap dapat menambah, mengubah, dan menghapus buku. |
| **Pembaca** (Mahasiswa) | Tidak cepat menemukan buku yang dibutuhkan di laboratorium. | Dapat mencari judul dan memfilter kategori melalui `GET /buku` tanpa akses ke fungsi tulis maupun kolom Aksi. |

**Batasan Rancangan**:
1. Antarmuka menggunakan HTML dan kontrol browser standar tanpa CSS eksternal maupun framework CSS.
2. Satu aplikasi dan satu repository individu dilanjutkan dari Modul 12 (bukan proyek kelompok).
3. Tidak menambah fitur peminjaman atau tabel baru di luar `users`, `kategoris`, dan `bukus`.
4. Perubahan pada Modul 14 dibatasi pada `BukuController@index`, `resources/views/buku/index.blade.php`, serta pengujian/dokumentasi.

---

## 3. Percobaan 1 — Matriks Kebutuhan dan Hak Akses

| Fitur | Admin | Pembaca | Kriteria Penerimaan Ringkas |
| --- | --- | --- | --- |
| Login / Logout | Ya | Ya | Akun ber-hash (`Hash::make`); logout mengakhiri dan menginvalidasi sesi. |
| Daftar dan cari (`cari`) | Ya | Ya | `GET /buku?cari=Laravel` menghasilkan hanya `BK002`. |
| Filter kategori (`kategori_id`) | Ya | Ya | Filter kategori `Pemrograman` menampilkan `BK001` dan `BK002`. |
| Tambah / Ubah / Hapus | Ya | Tidak | Pembaca mendapat HTTP `403 Forbidden` walau mengetik URL tulis langsung. |

### Use Case Ringkas
- **UC-01 Autentikasi (Admin & Pembaca)**: Masuk menggunakan email dan kata sandi ter-hash, serta keluar untuk mengakhiri sesi.
- **UC-02 Lihat, Cari, dan Filter Katalog (Admin & Pembaca)**: Mengakses `GET /buku` dengan parameter opsional `cari` dan `kategori_id` untuk menyaring daftar buku.
- **UC-03 Kelola Data Buku (Khusus Admin)**: Menambah, mengubah, dan menghapus data buku melalui rute yang dilindungi `auth` dan `can:kelola-buku`.

---

## 4. Percobaan 2 — Skema Tiga Tabel, Peta Route, dan Alur MVC

### 4.1 Skema Tiga Tabel (`users–kategoris–bukus`)

| Entitas / Tabel | Atribut Pokok | Tipe & Constraint (Aktual MySQL/Migration) | Relasi / Aturan Integritas |
| --- | --- | --- | --- |
| `users` | `id`, `name`, `email`, `password`, `role` | `id` (`bigint unsigned` PK), `name` (`varchar(191)`), `email` (`varchar(191)` `UNIQUE`), `password` (`varchar(191)`), `role` (`varchar(20)` default `'pembaca'`) | Email unik; nilai peran `admin` atau `pembaca`; atribut `role` tidak masuk `$fillable`. |
| `kategoris` | `id`, `nama` | `id` (`bigint unsigned` PK), `nama` (`varchar(191)` `UNIQUE`) | Nama kategori unik; satu kategori memiliki banyak buku (`Kategori::hasMany(Buku::class)`). |
| `bukus` | `id`, `kode`, `judul`, `kategori_id` | `id` (`bigint unsigned` PK), `kode` (`varchar(10)` `UNIQUE`), `judul` (`varchar(191)`), `kategori_id` (`bigint unsigned` FK) | Kode buku unik; `kategori_id` FK ke `kategoris.id`; setiap buku milik satu kategori (`Buku::belongsTo(Kategori::class)`). |

### 4.2 Peta Route dan Rencana Perubahan Komponen

| Route / Endpoint | Middleware | Status Saat Ini (Modul 12) & Rencana Modul 14 |
| --- | --- | --- |
| `GET /buku` | `auth` | Sudah berjalan; pada Modul 14 ditambah validasi opsional `cari` dan `kategori_id` serta filter Eloquent pada `BukuController@index`. |
| `GET /buku?cari=Laravel` | `auth` | Rancangan keluaran: hanya `BK002` (`Belajar Laravel`) yang tampil; admin tetap melihat kolom Aksi, pembaca tidak. |
| `GET /buku/create` | `auth`, `can:kelola-buku` | Tetap khusus admin; pembaca ditolak HTTP `403`. |
| `POST / PUT / DELETE /buku` | `auth`, `can:kelola-buku`, CSRF | Tetap khusus admin dengan validasi dan token `@csrf`. |

### 4.3 Alur MVC Skenario Pencarian dan Pembatasan Akses

| Langkah | Aksi / Masukan | Komponen MVC & Middleware | Hasil yang Diharapkan |
| --- | --- | --- | --- |
| 1 | Pembaca memasukkan `cari=Laravel` lalu klik `Terapkan` | `GET /buku?cari=Laravel` -> middleware `auth` -> `BukuController@index` | Query `cari` (dan `kategori_id` bila ada) tervalidasi. |
| 2 | Proses penyaringan data | Model `Buku` dengan eager loading relasi `Kategori` | Hanya baris `BK002` (`Belajar Laravel`) ditemukan. |
| 3 | Render tampilan daftar | `resources/views/buku/index.blade.php` | Tabel menampilkan 1 baris (`BK002`) tanpa tautan `Tambah Buku` dan tanpa kolom `Aksi`. |
| 4 | Pembaca mencoba akses `/buku/create` langsung | `GET /buku/create` -> `auth` -> `can:kelola-buku` | Ditolak dengan HTTP `403 Forbidden` sebelum controller CRUD dijalankan. |

---

## 5. Percobaan 3 — Wireframe HTML Sederhana (Acuan Modul 14)

Wireframe statis telah disusun pada berkas [`docs/modul-13-wireframe-daftar-buku.html`](./modul-13-wireframe-daftar-buku.html) menggunakan elemen HTML polos tanpa CSS sesuai ketentuan Modul 13 Gambar 2:
- Judul halaman: `Rancangan Daftar Buku`
- Info sesi: `Masuk sebagai Pembaca Uji (pembaca)` dan tombol `Keluar`
- Form filter (`method="GET"`):
  - Label `Cari judul` + `<input type="text" name="cari" value="Laravel">`
  - Label `Kategori` + `<select name="kategori_id">` (opsi default `Semua`, serta daftar kategori seperti `Pemrograman`, `Basis Data`)
  - Tombol `<button type="submit">Terapkan</button>`
- Tabel daftar buku (`border="1"`): kolom `Kode`, `Judul`, `Kategori` dengan contoh hasil pencarian `BK002 | Belajar Laravel | Pemrograman` (tanpa kolom `Aksi` untuk pembaca; untuk admin, blok `@can('kelola-buku')` tetap menampilkan tautan `Tambah Buku` dan kolom `Aksi`).

> **Penegasan**: Wireframe tersebut adalah rancangan tampilan untuk dikodekan pada Modul 14, bukan hasil eksekusi kode aplikasi yang sudah berjalan pada Modul 13.

---

## 6. Percobaan 4 — Backlog Praktik Modul 14 dan Kriteria Penerimaan

### 6.1 Backlog Praktik Individu (5 Butir)

| Urutan | Langkah Praktik Modul 14 | Bukti Selesai |
| --- | --- | --- |
| 1 | Validasi parameter query `cari` (`nullable`, `string`, `max:100`) dan `kategori_id` (`nullable`, `integer`, `exists:kategoris,id`) pada `BukuController@index`. | Input tidak valid (mis. `cari` > 100 karakter atau `kategori_id` tidak ada) ditolak validasi; input valid dan parameter kosong diterima. |
| 2 | Pembaruan `BukuController@index` untuk memfilter data menggunakan Eloquent (`with('kategori')`, kondisi opsional `cari` dan `kategori_id`, serta mengirim `$kategoris`). | `GET /buku?cari=Laravel` hanya menghasilkan `BK002`. |
| 3 | Pembaruan `resources/views/buku/index.blade.php` untuk menampilkan form filter `GET` (menjaga nilai input aktif) serta tetap membedakan peran dengan `@can('kelola-buku')`. | Admin melihat form filter + tautan `Tambah Buku` + kolom `Aksi`; pembaca melihat form filter tanpa kontrol tulis. |
| 4 | Pengujian menyeluruh CRUD admin, larangan tulis pembaca (`403`), filter judul/kategori, kombinasi filter, input kosong, dan input tidak valid via Pest dan browser. | Seluruh test suite Pest (Modul 10–14) lulus 100% dan matriks pengujian browser terisi. |
| 5 | Commit perubahan di branch `praktik/filter-buku` dan penyusunan laporan Modul 14. | Riwayat Git pada branch `praktik/filter-buku` tercatat rapi dan bukti tangkapan layar browser asli terlampir. |

### 6.2 Kriteria Penerimaan (Format *Diberikan – Ketika – Maka*)

1. **KP-01 (Pencarian Judul oleh Pembaca)**:
   - *Diberikan* akun pembaca (`pembaca@example.test`) dan data buku `BK001` ("Dasar PHP") serta `BK002` ("Belajar Laravel");
   - *Ketika* pengguna mengakses `GET /buku?cari=Laravel`;
   - *Maka* halaman mengembalikan HTTP `200`, hanya menampilkan baris `BK002`, dan tidak menampilkan tautan `Tambah Buku` maupun kolom `Aksi`.
2. **KP-02 (Pencarian Judul oleh Admin)**:
   - *Diberikan* akun admin (`mahasiswa@example.test`) dan data buku `BK001` serta `BK002`;
   - *Ketika* pengguna mengakses `GET /buku?cari=Laravel`;
   - *Maka* halaman mengembalikan HTTP `200`, hanya menampilkan baris `BK002`, serta tetap menampilkan tautan `Tambah Buku` dan kolom `Aksi` (`Ubah` dan `Hapus`).
3. **KP-03 (Filter Berdasarkan Kategori)**:
   - *Diberikan* akun terautentikasi (admin atau pembaca) serta kategori `Pemrograman` (`BK001`, `BK002`) dan `Basis Data` (kosong/lainnya);
   - *Ketika* pengguna memilih kategori `Pemrograman` (`GET /buku?kategori_id=1`) dan memilih kategori `Basis Data` (`GET /buku?kategori_id=2`);
   - *Maka* pilihan `Pemrograman` menampilkan `BK001` dan `BK002`, sedangkan pilihan `Basis Data` hanya menampilkan buku berkategori `Basis Data` (atau daftar kosong bila belum ada data) dengan opsi terpilih tetap bertahan di `<select>`.
4. **KP-04 (Input Kosong / Reset Filter)**:
   - *Diberikan* akun terautentikasi pada halaman `/buku`;
   - *Ketika* pengguna mengirim form tanpa kata kunci dan kategori `Semua` (`GET /buku?cari=&kategori_id=`);
   - *Maka* validasi menerima parameter kosong tersebut tanpa galat dan menampilkan seluruh daftar buku (`BK001` dan `BK002`).
5. **KP-05 (Penolakan Input Filter Tidak Valid)**:
   - *Diberikan* akun terautentikasi pada halaman `/buku`;
   - *Ketika* pengguna mengirim `cari` melebihi 100 karakter atau `kategori_id` yang tidak terdaftar di tabel `kategoris` (misalnya `kategori_id=99999`);
   - *Maka* sistem menolak masukan melalui validasi Laravel tanpa memicu galat SQL atau kebocoran stack trace.
6. **KP-06 (Pembatasan URL Tulis Terlarang bagi Pembaca)**:
   - *Diberikan* akun pembaca yang terautentikasi;
   - *Ketika* pembaca mengetik langsung `GET /buku/create`, `GET /buku/1/edit`, atau mengirim `POST /buku`, `PUT /buku/1`, maupun `DELETE /buku/1`;
   - *Maka* seluruh permintaan ditolak dengan status HTTP `403 Forbidden` dan data di tabel `bukus` tidak berubah.

---

## 7. Catatan Konsultasi dan Revisi Rancangan (Dapat Ditelusuri)

| Komponen Catatan | Rincian |
| --- | --- |
| **Versi Rancangan** | `v1.0` (draf awal) -> `v1.1` (revisi pasca-konsultasi/tinjauan teknis baseline) |
| **Topik Konsultasi** | Tinjauan rancangan validasi query filter `GET /buku`, penanganan parameter kosong (`Semua` / `cari=""`), dan preservasi nilai filter pada Blade. |
| **Temuan Awal (`v1.0`)** | Pada rancangan awal, aturan validasi `kategori_id => ['exists:kategoris,id']` dan `cari => ['max:100']` tanpa `nullable` berisiko menggagalkan request saat pengguna memilih opsi dropdown `Semua` (`kategori_id=""`) atau membiarkan kolom `cari` kosong (`cari=""`). Selain itu, wireframe awal belum mencantumkan mekanisme mempertahankan nilai input (`value` dan `selected`) setelah form `GET` dikirim. |
| **Revisi Rancangan (`v1.1`)** | 1) Menetapkan aturan validasi query di `BukuController@index` secara eksplisit menggunakan `'cari' => ['nullable', 'string', 'max:100']` dan `'kategori_id' => ['nullable', 'integer', 'exists:kategoris,id']`.<br>2) Menggunakan query Eloquent kondisional `Buku::with('kategori')->when($request->filled('cari'), ...)->when($request->filled('kategori_id'), ...)->orderBy('id')->get()`.<br>3) Menambahkan opsi `<option value="">Semua</option>`, atribut `@selected((string) request('kategori_id') === (string) $kategori->id)`, serta `value="{{ request('cari') }}"` pada wireframe dan spesifikasi Blade Modul 14. |
| **Dampak pada Rancangan** | Menghilangkan risiko galat validasi pada kondisi default/reset filter dan memastikan konsistensi tampilan hasil pencarian pada Modul 14 tanpa menambah tabel atau route baru. |

---

## 8. Uji Hasil Praktik Modul 13

| Skenario Uji | Hasil yang Diharapkan | Status Verifikasi |
| --- | --- | --- |
| Dua aktor dan masalah | Admin serta pembaca dan kebutuhannya tertulis terukur. | Terpenuhi (Bagian 2) |
| Matriks izin | CRUD admin, baca/cari kedua peran, dan larangan tulis pembaca jelas. | Terpenuhi (Bagian 3) |
| Skema data | Tiga tabel (`users`, `kategoris`, `bukus`), PK, FK, dan aturan unik konsisten dengan migrasi aktual. | Terpenuhi (Bagian 4.1) |
| Wireframe dan alur | Label, keluaran `BK002`, dan alur MVC 4 langkah sesuai. | Terpenuhi (Bagian 4.3 & 5) |
| Backlog dan kriteria | 5 butir backlog dan 6 kriteria penerimaan siap diuji pada Modul 14. | Terpenuhi (Bagian 6) |
