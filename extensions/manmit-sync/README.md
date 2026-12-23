# Dokter-V Manmit Sync (Chrome Extension MV3)

Extension ini menjembatani data dari `manajemen-mitra.bps.go.id` (di belakang VPN) ke Dokter-V secara **one-click** dan **aman**.

## Prinsip Keamanan & Integritas
- **Zero-JWT BPS di server**: Token SSO BPS hanya ditangkap di memori browser (`chrome.storage.session`) dan tidak pernah dikirim ke server Dokter-V.
- **Record lama tetap utuh**: Sinkronisasi tidak mengubah atau menghapus `kegiatan_manmits` lama maupun `honors` / `alokasi_honors`.
- **Diterima ≠ Dialokasikan Honor**: Roster peserta disimpan terpisah di `manmit_pesertas` (tanpa NIK penuh, foto KTP, ijazah, atau nomor rekening).
- **Kegiatan Surat Tugas independen**: Tabel `kegiatans` tidak disentuh.

## Cara Install
1. Ekstrak file `dokterv-manmit-sync-extension.zip`.
2. Buka `chrome://extensions`, aktifkan **Developer mode**.
3. Klik **Load unpacked** dan pilih folder hasil ekstrak.
4. Login normal ke `manajemen-mitra.bps.go.id` saat VPN aktif (refresh sekali agar token sesi terbaca).
5. Buka popup extension, tempel **API Key** (`spk_...`) dari menu **Integrasi & API → Integrasi Manmit** di Dokter-V, lalu klik **Preview Diff** atau **Sync ke Dokter-V**.
