# {MMM}. {Judul Modul}

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P{NNN}-{MMM}`
> - **Fase**: `[Fase {NNN}](README.md)`
> - **Prioritas**: `{P0/P1/P2/P3}`
> - **Status**: `PROPOSED` (`PROPOSED` | `ACCEPTED` | `IN_PROGRESS` | `BLOCKED` | `COMPLETED` | `DEPRECATED`)
> - **Dependensi**: `{ID modul prasyarat atau "Tidak ada"}`

---

## 1. Sasaran Modul

{Satu paragraf ringkas mengenai tujuan spesifik modul ini.}

---

## 2. Masalah yang Diselesaikan

{Jelaskan akar masalah, gejala di lapangan, atau keterbatasan implementasi saat ini.}

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `{path/relatif/ke/file.php}` — {peran perubahan}

### Rincian Implementasi
- {Skema DB / service / command / UI / endpoint API}

---

## 4. Aturan Bisnis & *Edge Cases*

- {Aturan otorisasi, anti-spam, fallback, validasi, dan skenario batas}

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] {Kriteria terukur 1}
- [ ] {Kriteria terukur 2}

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter={NamaTest}
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
