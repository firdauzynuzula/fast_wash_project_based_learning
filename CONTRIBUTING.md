# Panduan Kontribusi & Standar Git Fast Wash

Selamat datang di repositori **Fast Wash** (Sistem Manajemen Laundry — PBL Kelompok 5, D4 SIB 2C). Dokumen ini merupakan panduan resmi standar operasional (*SOP*) pengelolaan branch, komitmen atomic, penulisan pesan commit, dan pengajuan Pull Request agar riwayat Git selalu rapi, mudah ditelusuri (*traceable*), dan aman dari kesalahan integrasi.

---

## 1. Menyiapkan Git Hooks Lokal (Wajib Sekali Setelah Clone)

Repositori ini menggunakan Git hooks lokal terversi di folder `.githooks/` untuk melindungi branch utama, mencegah file sensitif bocor, memeriksa sintaks PHP (`php -l`), serta memvalidasi format pesan commit.

Aktifkan Git hooks dengan menjalankan salah satu perintah berikut:

- **Windows (PowerShell):**
  ```powershell
  .\scripts\install-git-hooks.ps1
  ```
- **Linux / macOS / Git Bash:**
  ```bash
  ./scripts/install-git-hooks.sh
  ```

Perintah di atas menyetel konfigurasi lokal `git config core.hooksPath .githooks`.

> **Nonaktifkan Darurat (Rollback):**
> Bila diperlukan dalam kondisi darurat, hooks dapat dinonaktifkan sementara dengan:
> ```bash
> git config --unset core.hooksPath
> ```

---

## 2. Standar Branch & Alur Rilis Coolify

### A. Penamaan Branch Fitur
Setiap pekerjaan (fitur baru, perbaikan bug, atau penghapusan berkas) **WAJIB** berada di branch terpisah yang dipotong dari `master` (atau `staging` jika diarahkan khusus) dengan pola:

```text
<add|update|delete>/<nama-fitur-kebab-case>
```

- `add/<nama-fitur>`: Penambahan modul baru, antarmuka baru, atau kemampuan fungsional baru.
- `update/<nama-fitur>`: Pembaruan logika bisnis, perbaikan bug, refactor kode/MVC, penyesuaian UI.
- `delete/<nama-fitur>`: Penghapusan modul, berkas usang, atau skema/constraint database yang ditinggalkan.

### B. Daftar Branch Terproteksi & Keterkaitannya dengan Coolify

| Branch | Status | Alur Integrasi | Dampak CI/CD Coolify |
| :--- | :--- | :--- | :--- |
| `master` | Terproteksi | Wajib via Pull Request | Branch integrasi utama kode sumber |
| `staging` | Terproteksi | Wajib via Pull Request | **Auto-deploy otomatis** ke `staging.gapunyaide.web.id` via webhook |
| `production` | Terproteksi | Rilis terkontrol | **Manual deploy** di dashboard Coolify ke `fastwash.web.id` |
| `wip/*` | Terproteksi (Lokal) | **DILARANG PUSH KE GITHUB** | Hanya untuk titik cadangan lokal sementara (*safety snapshot*) |

> [!WARNING]
> Hook `pre-commit` akan memblokir commit langsung di branch `master`, `staging`, dan `production`. Hook `pre-push` akan memblokir pengiriman branch `wip/*` maupun push langsung ke branch terproteksi tanpa Pull Request.

---

## 3. Format Pesan Commit (add / update / delete)

Fast Wash menyederhanakan konvensi commit menjadi tiga kata kunci tindakan langsung dalam Bahasa Indonesia:

### Pola Baku
```text
<add|update|delete>(<scope>): <deskripsi singkat imperatif Bahasa Indonesia>
```

### Aturan Penulisan
1. Gunakan huruf kecil untuk tipe commit (`add`, `update`, `delete`) dan `<scope>`.
2. `<scope>` menggunakan format `kebab-case` sesuai modul/lapisan domain Fast Wash.
3. Subjek imperatif Bahasa Indonesia dengan panjang **3 s/d 72 karakter**.
4. **TIDAK BOLEH** diakhiri tanda titik (`.`).
5. **DILARANG** menggunakan kata kunci lama seperti `feat`, `fix`, `chore`, `style`, dll.

### Daftar `<scope>` Domain Fast Wash
- `db`: Skema SQL di `sql/01–07`, `database/migrations/`, `sql/fast_wash_all_in_one.sql`
- `auth`: Autentikasi, login, logout, sesi, dan reset password (`auth/*`, `includes/auth*.php`)
- `pesanan`: Pembuatan, proses status, pembatalan pesanan (`pesanan/*`, `transaksi/proses_*.php`)
- `pembayaran`: Kas harian, pelunasan nota, void transaksi (`pembayaran/*`, `transaksi/bayar.php`)
- `laporan`: Rekap pendapatan, cetak PDF/print (`laporan/*`)
- `absensi`: Presensi datang/pulang karyawan (`absensi/*`)
- `log-activity`: Audit trail jejak aktivitas pengguna (`log-activity/*`)
- `dashboard`: Dashboard metrik pemilik dan operasional karyawan (`dashboard/*`)
- `nota`: Nota digital pelanggan dan token publik (`transaksi/nota.php`, `pelanggan/*`)
- `pelanggan`: Kelola master data pelanggan (`pelanggan/*`)
- `layanan`: Kelola master jenis layanan laundry (`layanan/*`)
- `pengaturan`: Konfigurasi toko dan layanan (`pengaturan/*`)
- `routing`: Pendaftaran URL di `index.php` dan rewrite `.htaccess`
- `ui`: Aset Tailwind CSS, Flowbite, JavaScript, gambar, dan header/footer (`assets/*`, `includes/header.php`)
- `helpers`: Utilitas PHP bersama (`includes/helpers.php`, `includes/bootstrap.php`)
- `git`: Konfigurasi `.githooks/`, `scripts/`, `.gitattributes`, `.gitignore`, `CONTRIBUTING.md`

### Contoh Pesan Commit
- `add(pembayaran): pencatatan transaksi lunas dan void`
- `update(log-activity): integrasikan audit trail lintas modul utama`
- `update(ui): bangun ulang tailwind css untuk halaman dashboard`
- `delete(ui): hapus berkas css usang pembayaran dan laporan`

---

## 4. Alur Memecah Working Tree Multi-Fitur Menjadi Atomic Commit

Bila Anda telah mengerjakan beberapa fitur sekaligus di satu working tree lokal sebelum sempat melakukan commit atau push:

```mermaid
flowchart TD
    A["Working Tree Menumpuk (Multi-Fitur)"] --> B["1. Simpan Safety Snapshot (wip/split-source-YYYYMMDD-HHMM)"]
    B --> C["2. Buat Branch Fitur Bersih (add/<fitur>, update/<fitur>)"]
    C --> D["3. Ambil Berkas Eksklusif & Pisahkan Hunk Berkas Bersama"]
    D --> E["4. Sinkronkan SQL & Rebuild Tailwind CSS (jika relevan)"]
    E --> F["5. Atomic Commit Berurutan (db -> model -> routing -> view)"]
    F --> G{"Masih ada fitur lain?"}
    G -->|Ya| C
    G -->|Tidak| H["6. Audit Kelengkapan vs Snapshot & Push Branch Fitur"]
    H --> I["7. Buat Pull Request ke master di GitHub"]
    I --> J["8. Hapus Branch Cadangan Lokal wip/*"]
```

### Langkah 1: Buat *Safety Snapshot* Lokal
```powershell
$stamp = Get-Date -Format "yyyyMMdd-HHmm"
git checkout -b "wip/split-source-$stamp"
git add -A
git commit -m "update(git): simpan safety snapshot sementara sebelum split fitur"
```

### Langkah 2: Buat Branch Fitur Bersih dari `master`
```powershell
git checkout master
git checkout -b add/<nama-fitur>
```

### Langkah 3: Ambil File Eksklusif & Isolasi Hunk File Bersama
- **Berkas milik fitur penuh:**
  ```powershell
  git checkout wip/split-source-<stamp> -- <path/ke/file>
  ```
- **Berkas bersama (`index.php`, `includes/header.php`, `includes/helpers.php`):**
  Terapkan hanya perubahan rute/kode milik fitur aktif (hindari membawa perubahan fitur lain).
- **Berkas terhapus:**
  ```powershell
  git rm <path/ke/file>
  ```

### Langkah 4: Sinkronisasi Skema SQL & Rebuild Tailwind CSS
- **Database:** Jika ada migrasi baru di `database/migrations/`, pastikan skrip baseline `sql/01–07` dan `sql/fast_wash_all_in_one.sql` ikut diperbarui secara konsisten.
- **Tailwind CSS:** Bila menyentuh class CSS baru pada view HTML/PHP, selalu kompilasi ulang aset:
  ```powershell
  tools\tailwindcss.exe -i assets/css/input.css -o assets/css/style.css --minify
  ```

### Langkah 5: Atomic Commit Berurutan
Lakukan commit bertahap sesuai lapisan dependensi:
1. Lapisan database: `add(db): ...` atau `update(db): ...`
2. Lapisan model/helper: `add(model): ...` atau `add(helpers): ...`
3. Lapisan routing/controller: `add(routing): ...` atau `add(controller): ...`
4. Lapisan tampilan/view: `add(view): ...` atau `update(ui): ...`

### Langkah 6: Push Branch Fitur & Ajukan Pull Request
Setelah terverifikasi bebas syntax error (`php -l`), push branch fitur ke GitHub:
```powershell
git push -u origin add/<nama-fitur>
```
Buka GitHub dan ajukan **Pull Request ke `master`**.

---

## 5. Berkas Sensitif & Terlarang

Jangan pernah men-stage atau meng-commit berkas berikut ke repositori:
- `.env`, `.env.*` (kecuali template `.env.example`)
- `vendor/` (dependensi Composer — aset statis frontend diizinkan hanya pada `assets/vendor/`)
- `node_modules/`
- `tools/` (termasuk binary `tools/tailwindcss.exe`)
- `*.log`, `*.pem`, `*.key`
- `.claude/`, `.agents/`, `openspec/`, `prompt/`
- Konfigurasi IDE: `.vscode/`, `.idea/`, `.DS_Store`, `Thumbs.db`

---

## 6. Checklist Sebelum Merge Pull Request
- [ ] Lolos verifikasi sintaks PHP: `php -l <file.php>`
- [ ] Format pesan commit mematuhi `add(...)`, `update(...)`, atau `delete(...)`
- [ ] Tidak ada berkas rahasia/lingkungan yang bocor
- [ ] Skema database di `sql/01–07`, `database/migrations/`, dan `sql/fast_wash_all_in_one.sql` sinkron
- [ ] Aset `assets/css/style.css` telah di-rebuild jika mengubah tampilan
- [ ] Merge ke `staging` telah disepakati bersama tim karena memicu auto-deploy Coolify
