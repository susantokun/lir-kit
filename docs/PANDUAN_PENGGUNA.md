# Panduan pengguna

Panduan ini untuk **admin dan pengguna aplikasi**, bukan untuk pengembang. Menu yang Anda lihat bisa berbeda dari yang tertulis di sini,
karena menu mengikuti **peran dan hak akses** Anda: menu yang tidak boleh Anda buka memang tidak ditampilkan.

## Masuk dan keluar

Alamat masuk ada di `/login`. Tergantung pengaturan aplikasi, Anda bisa masuk dengan:

- **Email atau username dan kata sandi.**
- **Kode email (OTP):** isi email, lalu masukkan kode 6 angka yang dikirim ke kotak masuk Anda. Kode berlaku beberapa menit dan hanya bisa dipakai sekali.
- **SSO** (mis. akun Google atau Microsoft kantor): tekan tombol "Masuk dengan ...".

Lupa kata sandi? Tekan **Lupa kata sandi** di halaman masuk. Tautan atur ulang dikirim ke email yang terdaftar.
Bila aplikasi menerapkan **satu sesi per akun**, masuk di perangkat kedua akan menanyakan apakah sesi pertama diakhiri.

**Verifikasi email.** Bila email Anda belum diverifikasi, setelah masuk Anda diarahkan ke halaman verifikasi. Buka tautan yang dikirim ke email Anda;
belum menerimanya, tekan **Kirim ulang email verifikasi**. Tautan berlaku sekitar satu jam; bila sudah kedaluwarsa, halaman verifikasi
memberi tahu Anda, dan cukup kirim ulang dari sana. Alamatnya salah ketik? Tekan **Salah alamat? Ganti email**, isi alamat yang benar, lalu buka
tautan konfirmasi yang dikirim ke sana: email akun diganti dan langsung terverifikasi. Masuk dengan kode email atau SSO, menerima undangan, dan mengatur ulang kata sandi lewat tautan email juga langsung memverifikasi email.

**Email "Ada yang masuk ke akun Anda".** Email ini dikirim saat akun Anda dipakai masuk lagi setelah lama tidak dipakai, atau dari perangkat yang
belum pernah dipakai. Isinya waktu, perangkat, dan alamat IP. Bila itu Anda, abaikan saja. Bila bukan, segera atur ulang kata sandi lewat tombol
di email itu (atau hubungi admin bila aplikasi tidak memakai kata sandi), lalu periksa riwayat login di Akun > Keamanan.

## Akun Anda

Menu **Akun** ada di bawah Lainnya.

| Menu | Gunanya |
|---|---|
| Profil | Nama, email, foto, dan username |
| Keamanan | Ganti kata sandi, autentikasi dua langkah (2FA), dan riwayat login |
| Tampilan | Tema terang atau gelap, pilihan **Kurangi animasi** (gerakan diganti pudar yang singkat dan lembut), dan bahasa |

**Mengganti email** di Profil: kami mengirim tautan konfirmasi ke email baru, dan email akun baru diganti setelah tautan itu dibuka. Sampai itu Anda tetap masuk dengan email lama; status menunggunya tampil di Profil (bisa dikirim ulang atau dibatalkan). Setelah diganti, email lama menerima pemberitahuan. Bila bukan Anda yang menggantinya, tekan **Bukan saya, batalkan penggantian** di email itu (berlaku 7 hari): email lama dipulihkan, semua yang sedang masuk dikeluarkan, lalu segera ganti kata sandi.

**Mengatur dashboard:** tekan tombol ikon kotak-kotak (**Atur tata letak**) di samping pilihan tanggal. Susunannya milik Anda sendiri; pengguna lain tidak terpengaruh. Seret kartu ke tempat yang diinginkan (di HP pakai tombol panah naik/turun), ubah lebarnya lewat tombol penggaris, atau sembunyikan kartu yang tidak dipakai; kartu tersembunyi bisa ditampilkan lagi dari daftar di bawah. Susunan tersimpan otomatis ke akun Anda, jadi sama di perangkat lain. **Kembalikan bawaan** mengembalikan susunan awal. Lalu tekan **Selesai**.

Aktifkan **2FA** di Keamanan: pindai kode QR dengan aplikasi authenticator, lalu simpan kode pemulihan di tempat aman.

## Pengguna, peran, dan hak akses

Menu **Akses**.

- **Pengguna:** tambah orang, pilih **satu peran** untuknya, kirim ulang undangan, nonaktifkan akun, dan atur ulang kata sandi. Email yang belum
  diverifikasi ditandai **Belum verifikasi** (tampilkan semuanya lewat filter status); kirim ulang email verifikasinya dari menu baris. Akun yang **dinonaktifkan** tidak bisa masuk, tetapi riwayatnya tetap ada.
- **Peran & Hak Akses:** peran adalah kumpulan hak. Centang hak yang boleh dilakukan peran itu, lalu beri peran ke pengguna.
  Hak dikelompokkan sesuai menunya (Akses, Pengaturan, Integrasi, Sistem, lalu menu aplikasi); tiap kelompok punya tombol **Pilih semua** dan **Kosongkan**.
  - **Superadmin** memegang semua hak dan tidak bisa diubah. <!-- superadmin -->
  - Hak bertanda *khusus superadmin* (mis. melihat daftar perintah artisan) hanya terlihat dan bisa diberikan oleh Superadmin. <!-- superadmin -->
  - **Antrean & Jadwal** dan **Dokumentasi** punya hak sendiri, jadi bisa diberikan tanpa memberi hak lain.
  - **Integrasi** punya satu hak per fitur: token API, webhook, WhatsApp, Telegram, dan pembayaran.
  - Semua hak hanya datang dari peran. Status **Pemilik** atau **Admin** perusahaan hanya untuk mengatur anggota dan profil perusahaan; pemilik dan
    admin baru otomatis diberi peran **Admin** (tanpa hak Peran & Hak Akses), yang isinya bisa Anda ubah di sini. Hak Peran & Hak Akses tidak bisa dicabut dari orang terakhir yang
    memegangnya, agar perusahaan tidak terkunci.
  - Dokumentasi untuk pengembang (cara pakai, penerapan, daftar pengaturan `.env`) memakai hak terpisah yang hanya bisa diberikan superadmin. Admin yang boleh membaca dokumentasi hanya melihat panduan ini dan riwayat perubahan. <!-- superadmin -->
- **Metode Masuk:** pilih kata sandi, kode email, atau keduanya; atur SSO, aturan sesi, dan email peringatan saat akun dipakai masuk setelah lama tidak dipakai atau dari perangkat baru.
- **Log Audit:** catatan siapa mengubah apa dan kapan. Catatannya saling terkait (rantai hash) sehingga perubahan diam-diam bisa terdeteksi. Bisa diekspor ke CSV.

## Pengaturan

| Menu | Gunanya |
|---|---|
| Perusahaan / Langganan | Bila aplikasi dipakai banyak perusahaan: anggota, undangan, masa langganan |
| Email | Server dan alamat pengirim email, kirim email uji, dan CC |
| Desain | Tema siap pakai (termasuk tema bidang usaha seperti Kesehatan, Keuangan, Pendidikan, Konstruksi, Kuliner, Logistik, dan Kreatif, serta Hacker, Programmer, dan SAP Signature untuk tim teknis), warna, huruf, bentuk sudut, sidebar, latar isi, gaya kartu, dan tampilan halaman masuk |
| Menu | Ubah judul, ikon, urutan, dan sembunyikan menu; tambah tautan sendiri |
| Situs | Nama aplikasi, deskripsi, logo, dan favicon |

## Integrasi

Menu **Pengaturan > Integrasi** menghubungkan aplikasi dengan layanan lain. Pengaturannya **milik tiap perusahaan**: WhatsApp, Telegram, dan pembayaran perusahaan
yang satu tidak terlihat dan tidak terpakai oleh perusahaan lain. Hanya fitur yang boleh Anda atur (lewat peran Anda) yang tampil di menu; bila yang Anda cari
tidak ada, minta pengelola peran memberi hak fitur itu. Semua token dan kunci **disimpan terenkripsi dan tidak pernah ditampilkan lagi**:
kolom yang sudah terisi menampilkan "Tersimpan"; kosongkan bila tidak ingin mengganti.

### Notifikasi: WhatsApp dan Telegram

Halaman **Notifikasi** berisi kanal yang dipakai aplikasi untuk mengirim notifikasi. Tiap kanal berupa bagian yang bisa dilipat dan tertutup sejak awal;
judulnya sudah menunjukkan penyedia atau tujuan dan statusnya (Aktif/Nonaktif). Klik judulnya untuk membuka pengaturannya (hanya satu yang terbuka sekaligus).

Di sebelah kanan ada **pratinjau** pesan kanal yang sedang dibuka. **Template pesan** menentukan bentuk setiap pesan yang dikirim aplikasi:
`{app}` diganti nama aplikasi, `{pesan}` isi pesannya (wajib ada), dan `{waktu}` tanggal dan jam kirim. Pratinjau langsung berubah saat template diketik; simpan agar berlaku.

#### WhatsApp

1. Daftar di penyedia gateway: **Fonnte**, **WhatsApp Cloud API (Meta)**, atau gateway Anda sendiri (harus `https`).
2. Pilih penyedia, tempel token, lalu **Simpan**.
3. Isi nomor Anda di "Nomor untuk uji" dan tekan **Kirim pesan uji**.

#### Telegram

1. Di Telegram buka **@BotFather**, kirim `/newbot`, lalu salin token yang diberikan.
2. Kirim satu pesan ke bot Anda (atau tambahkan ke grup). Chat ID grup biasanya diawali tanda minus.
3. Isi token dan Chat ID, **Simpan**, lalu **Kirim pesan uji**.

### Pembayaran (Midtrans atau Xendit)

1. Pilih penyedia dan tempel kunci. **Mode uji (sandbox)** menyala secara bawaan: aman untuk mencoba, tidak ada uang sungguhan.
2. Tekan **Uji kunci** untuk memastikan kunci diterima.
3. Salin **alamat notifikasi pembayaran** dan daftarkan di dashboard Midtrans atau Xendit agar aplikasi diberi tahu saat pembayaran lunas. Tiap perusahaan punya alamatnya sendiri (berakhiran nama perusahaan), jadi daftarkan alamat yang tampil di perusahaan itu.
   Alamat itu harus bisa dijangkau dari internet (`https`).
4. Matikan mode uji **hanya** setelah semua berjalan dan kunci production sudah dipasang.

### API & Webhook

Dipakai pengembang untuk menghubungkan aplikasi lain: **token API** (dengan hak terbatas) dan **webhook** (aplikasi memberi tahu sistem lain saat ada kejadian).
Token hanya tampil sekali saat dibuat; simpan di tempat aman.

## Memantau sistem

Menu **Pengaturan > Sistem**.

- **Kesiapan Sistem:** daftar pemeriksaan (konfigurasi, antrean, penjadwal, log audit). Hijau berarti siap; kuning dan merah menjelaskan apa yang perlu diperbaiki.
- **Antrean & Jadwal:** data langsung dari server.
  - *Worker* adalah proses yang mengerjakan tugas di latar belakang (kirim email, webhook). Bila mati, tugas menumpuk.
  - *Penjadwal* menjalankan tugas berkala. Bila mati, pengingat dan pembersihan otomatis tidak jalan.
  - Tab **Jadwal** menjelaskan guna tiap tugas (klik tanda tanya untuk penjelasan lengkap). **Jalankan** mengerjakannya saat itu juga; **Nonaktifkan** menghentikannya sampai diaktifkan lagi. Keduanya meminta konfirmasi dulu.
  - **Job gagal** bisa diulang atau dihapus; setiap tindakan tercatat di Log Audit.
- **Perintah Artisan** (khusus superadmin): daftar perintah terminal beserta kapan dipakai. Halaman ini hanya menjelaskan; perintah dijalankan pengembang di server. <!-- superadmin -->
- **Dokumentasi:** halaman ini dan riwayat perubahan.
  Superadmin juga melihat dokumentasi pengembang, termasuk daftar pengaturan `.env`. <!-- superadmin -->
- **License:** status lisensi aplikasi, bila aplikasi dijual dengan lisensi.

## Pertanyaan yang sering muncul

**Menu yang saya cari tidak ada.** Menu mengikuti hak akses. Minta admin menambahkan hak yang sesuai di **Akses > Peran & Hak Akses**.

**Kode masuk tidak sampai.** Cek folder spam, lalu pastikan email pengirim sudah diatur dan diuji di **Pengaturan > Email**. Kode baru bisa diminta setelah beberapa detik.

**Akun saya terkunci.** Hubungi admin untuk mengaktifkan kembali atau mengatur ulang kata sandi.

**Apa yang berubah di versi terbaru?** Buka **Dokumentasi > Riwayat perubahan**.
