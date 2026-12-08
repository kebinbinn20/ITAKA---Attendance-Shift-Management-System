# ITAKA HRIS — Attendance & Shift Management

Aplikasi Laravel 10 untuk absensi, pengaturan shift, koreksi kehadiran, dan rekap HR.

## Menjalankan aplikasi

1. Pastikan PHP 8.1+ dan Composer tersedia, lalu siapkan database pada `.env`.
2. Atur `APP_TIMEZONE=Asia/Jakarta` dan sesuaikan `APP_URL`.
3. Jalankan `php artisan key:generate`.
4. Jalankan `php artisan migrate --seed`.
5. Buka aplikasi melalui Laragon atau `php artisan serve`.

Seeder membuat akun simulasi berikut. Ganti kata sandi sebelum aplikasi dipakai sungguhan.

| Peran | Email | Kata sandi awal |
|---|---|---|
| HR | `hr@itaka.co.id` | `password` |
| Karyawan | `karyawan@itaka.co.id` | `password` |

Setelah masuk sebagai HR, periksa titik peta Kantor Pusat, kelola shift, buat akun karyawan, lalu buat jadwal untuk tanggal kerja. Akun karyawan tanpa jadwal tidak dapat melakukan Clock In. Browser perlu diberi izin lokasi dan aplikasi harus berjalan pada `localhost` atau koneksi HTTPS agar geolocation dapat dipakai.

## Modul aplikasi

- **HR:** data karyawan, jadwal, pengaturan shift, lokasi kerja, approval koreksi, rekap dan exception.
- **Karyawan:** terminal absensi, riwayat, pengajuan koreksi.
- **Peran:** hanya `hr` dan `employee`; setiap route HR dilindungi middleware.
- **Peta:** pratinjau OpenStreetMap; koordinat dan radius geofence dikelola HR tanpa API key.

## Aturan bisnis

- Shift awal: Pagi 08.00–17.00, Siang 14.00–23.00, Malam 22.00–06.00. HR dapat mengubah jam, istirahat, toleransi keterlambatan, titik kantor, dan radius geofence.
- Minggu adalah libur rutin dan tidak dapat dijadwalkan. Hari Senin–Sabtu tanpa shift berarti belum dijadwalkan, bukan otomatis libur resmi; tanggal tanpa jadwal tidak membuka absensi dan tidak dihitung sebagai absensi.
- Satu jadwal per karyawan per tanggal kerja. Shift lintas hari menyimpan tanggal pulang H+1 pada kolom `DATETIME`.
- Snapshot shift dan lokasi pada jadwal menjaga perubahan konfigurasi berikutnya agar tidak mengubah histori jadwal.
- Absensi mengikuti urutan Clock In → Break In → Break Out → Clock Out. Satu jadwal hanya menerima satu periode istirahat.
- Keterlambatan dibandingkan dengan jam mulai jadwal dan toleransi shift. Durasi bersih dihitung dari waktu aktual, dikurangi durasi istirahat aktual yang tercatat.
- Koreksi absensi menunggu persetujuan HR. Nilai lama, permintaan, alasan, pemeriksa, waktu keputusan, dan catatan tersimpan sebagai audit trail.
- Rekap menyediakan ringkasan absensi, rekap per karyawan, keterlambatan, dan absensi tidak lengkap; laporan dapat difilter berdasarkan rentang tanggal dan rekap dapat diekspor sebagai CSV.

**Catatan durasi:** Shift Malam 22.00–06.00 hanya memiliki rentang 8 jam. Dengan istirahat 1 jam, durasi bersihnya 7 jam. Jika semua shift harus menyediakan 9 jam rentang kerja, HR perlu menyesuaikan waktu pulang Shift Malam.

## Pengujian

Jalankan `php artisan test` untuk memeriksa aturan tanggal shift lintas hari, state machine, geofence, koreksi, dan tampilan modul.
