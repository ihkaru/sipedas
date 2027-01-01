# WF-01: Penugasan, Agenda Nomor Surat, & Approval WhatsApp

> **Tabel Prod Tercakup:** `nomor_surats` (18.037), `tujuan_surat_tugas` (6.981), `riwayat_pengajuans` (6.745), `penugasans` (5.933), `action_tokens` (2.123), `kegiatans` (853), `plhs` (108), `klasifikasi_surats` (0).

```mermaid
flowchart TD
    A["PJ: Buat Kegiatan\n(KegiatanResource -> kegiatans C)"] --> B["PJ: Ajukan ST Tunggal / Bersama\n(PenugasanResource -> penugasans C)"]
    B --> C["Catat Tujuan & Rute\n(tujuan_surat_tugas C)"]
    B --> D["Cek Bentrok & PLH Penandatangan\n(plhs R, NomorSuratResource -> nomor_surats R)"]
    D --> E["Terbitkan Token Approval WA\n(action_tokens C)"]
    E --> F{"Pejabat Setuju?\n(/approve/{token} | /surat-tugas/quick-approve/{grup_id})"}
    F -->|"Setuju"| G["Alokasi Nomor Surat Otomatis\n(nomor_surats C/U, klasifikasi_surats R)"]
    G --> H["Catat Riwayat Status\n(riwayat_pengajuans C)"]
    H --> I["Cetak ST & SPD\n(/cetak/penugasan/{id}, /cetak/penugasan-bersama/{id})"]
    F -->|"Tolak / Revisi"| H
```

## Invarian Transisi (Jangan Sampai Putus)
- URL `/approve/{token}` dan `/surat-tugas/quick-approve/{grup_id}` tetap hidup 100% (`action_tokens` berisi 2.123 token historis).
- Nomor surat tidak boleh lompat atau terduplikasi terhadap `nomor_surats` (18.037 baris).
- PWA hanya **membaca** status ST melalui `/api/pwa/penugasan`; pengajuan & penerbitan ST tetap di Web Filament.
