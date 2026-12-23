# Dokter-V BPS Sync v2.0 (Chrome Extension MV3)

Satu ekstensi Chrome untuk menyinkronkan:
1. **Manajemen Mitra** (`manajemen-mitra.bps.go.id`) — kegiatan aktif, rangkaian survei, dan roster peserta non-PII.
2. **POK Backoffice** (`backoffice.bps.go.id/#/anggaran/report-pok`) — snapshot read-only hierarki anggaran (`Pagu Awal`, `Pagu`, `Self Blocking`, `Booked`, `Realisasi`, `Sisa`, `Kode IB`, `Volume`, `Satuan`, `Harga`).

## Prinsip Keamanan
- **Zero-JWT BPS di server**: Token SSO Manmit & Backoffice hanya disimpan sementara di memori browser (`chrome.storage.session`).
- **Read-only & non-destruktif**: Tidak menimpa record legacy `kegiatan_manmits`, tidak menyentuh `kegiatans` (Surat Tugas), tidak membuat `alokasi_honors` otomatis, dan tidak mengubah `sp_pengajuan`.

## Cara Install
1. Ekstrak file zip dari menu **Integrasi & API → Sinkronisasi Data BPS → Setup Ekstensi**.
2. Buka `chrome://extensions`, aktifkan **Developer mode**, klik **Load unpacked**, pilih folder hasil ekstrak.
3. Masukkan **API Key** (`spk_...`) di pengaturan popup ekstensi.
4. Aktifkan VPN & buka tab `manajemen-mitra.bps.go.id` atau `backoffice.bps.go.id/#/anggaran/report-pok`, lalu klik **Preview Diff** → **Sync**.
