## lir-kit: tampilan aplikasi ini (wajib diikuti)

Aplikasi ini dibangun di atas `susantokun/lir-kit`. **Apa pun yang diminta dibuat (halaman, daftar, formulir, dashboard, dialog) harus memakai bingkai, posisi, komponen, dan gaya di bawah ini.** Pengguna menginginkan semua layar terlihat satu keluarga. Jangan merancang gaya sendiri.

### Aturan tetap

- Pakai komponen yang ada di `resources/js/lir-kit` dan `@/components/ui` sebelum menulis sendiri. **Jangan memasang pustaka UI, grafik, tabel, ikon, atau toast lain.** Ikon dari `lucide-react`.
- Jangan membuat tata letak, sidebar, header, atau kartu tiruan sendiri. Jangan menetapkan warna, huruf, bayangan, atau sudut sendiri: pakai warna tema (`bg-card`, `text-muted-foreground`, `bg-primary`) supaya Pengaturan > Desain dan mode gelap tetap berlaku.
- Jangan mengubah berkas di `resources/js/lir-kit` selain `adapters.ts` (tertimpa saat kit diperbarui). Bila perlu berbeda, bungkus di berkas aplikasi.
- shadcn di sini berbasis **Base UI**, bukan Radix: pakai prop `render`, bukan `asChild`; `DropdownMenuItem` memakai `onClick`; tombol kirim diberi `type="submit"`.
- Teks antarmuka berbahasa Indonesia lewat `t()` dari `@/lir-kit/adapters`.
- Bila tidak ada contoh yang cocok, tiru layar kit yang paling mirip (`resources/js/lir-kit/access/users-panel.tsx` untuk daftar) alih-alih mengarang.

### Posisi

| Bagian | Letak |
|---|---|
| Judul dan satu kalimat penjelasan | paling atas, lewat `PageHeader` atau `SettingsPage` |
| Tombol utama halaman ("Tambah ...") | kanan judul |
| Pemilih rentang tanggal dashboard | kanan judul |
| Kartu ringkasan | satu baris di bawah judul |
| Pencarian | kiri bilah atas di dalam kartu tabel; filter dan "Hapus filter" di kanannya |
| Aksi per baris | menu titik tiga di kolom paling kanan; aksi berbahaya dipisah di bawah |
| Jumlah data dan halaman | kaki kartu tabel |
| Tombol formulir | kanan bawah; tombol utama paling ujung |
| Simpan pada halaman pengaturan panjang | `SaveBar` mengambang di bawah |

`AppLayout` sudah memberi jarak antar bagian; jangan menambah `padding` atau `max-width` di pembungkus halaman.

### Bingkai halaman

Halaman biasa:

@verbatim
```tsx
import { t } from '@/lir-kit/adapters';
import { PageActions, PageActionsSlot } from '@/lir-kit/layouts/page-actions';
import { PageHeader } from '@/lir-kit/layouts/page-header';
import AppLayout from '@/layouts/app-layout';

export default function Produk() {
  return (
    <AppLayout title={t('Produk')}>
      <PageHeader title={t('Produk')} description={t('Kelola daftar produk.')} actions={<PageActionsSlot />} />
      <PageActions>
        <Button>
          <PlusIcon data-icon="inline-start" />
          {t('Tambah produk')}
        </Button>
      </PageActions>
      {/* isi */}
    </AppLayout>
  );
}

Produk.layout = [] as never[];
```
@endverbatim

Halaman di dalam folder menu Akses, Pengaturan, atau Akun memakai `SettingsPage` dari `@/layouts/settings-page` (`title`, `description`); tombolnya tetap lewat `PageActions`. Daftarkan halaman baru di `resources/js/config/nav.ts` dan rutenya di `routes/web.php`.

### Daftar (CRUD)

@verbatim
```tsx
<Card className="gap-0 overflow-hidden py-0">
  <div className="flex flex-col gap-2 border-b p-3 sm:flex-row sm:items-center">
    <div className="relative flex-1 sm:max-w-sm">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input className="pl-9" placeholder={t('Cari nama…')} />
    </div>
    <div className="flex flex-wrap items-center gap-2 sm:ml-auto">{/* filter: SearchSelect */}</div>
  </div>
  <Table>
    <TableHeader className="bg-muted/50">
      <TableRow>
        <TableHead className="pl-4">{t('Nama')}</TableHead>
        <TableHead className="w-16" />
      </TableRow>
    </TableHeader>
    <TableBody>{/* baris; sel pertama className="py-3 pl-4"; kolom kurang penting hidden md:table-cell */}</TableBody>
  </Table>
  <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-sm">
    <span className="text-muted-foreground">{t('Menampilkan {dari}-{sampai} dari {total}', { dari: 1, sampai: 15, total: 40 })}</span>
    {/* tombol Sebelumnya / Berikutnya, variant="outline" size="sm" */}
  </div>
</Card>
```
@endverbatim

- Tambah dan ubah data: `FormDrawer` (`@/lir-kit/form-drawer`); isian sangat sedikit boleh `FormDialog` (`@/lir-kit/form-dialog`).
- Konfirmasi hapus, nonaktif, atau kirim: `NoticeDialog` (`@/lir-kit/shell/notice-dialog`, `tone="danger"` untuk hapus). Jangan `window.confirm`.
- Daftar kosong: `EmptyState` (`@/lir-kit/empty-state`) di dalam satu baris tabel. Memuat: `Skeleton`.
- Status: `<Badge variant="outline" className={TONES.success}>` (`@/lir-kit/tones`: `success`, `warning`, `danger`, `neutral`, `primary`, `accent`).
- Pesan berhasil atau gagal: `notify()` dari `@/lir-kit/adapters`.
- Angka di atas daftar (bisa jadi filter): `StatCard` (`@/lir-kit/stat-card`) dalam `grid grid-cols-1 gap-3 sm:grid-cols-3`.

### Dashboard dan laporan

| Kebutuhan | Komponen | Impor |
|---|---|---|
| Angka utama berwarna | `SummaryCard` (`icon`, `label`, `value`, `hint`, `color`: blue, violet, green, rose, amber) | `@/lir-kit/summary-card` |
| Grafik batang berkelompok | `BarChart` (`labels`, `series`, `values`) | `@/lir-kit/charts` |
| Grafik cincin dengan total | `DonutChart` (`slices`, `center`, `caption`) | `@/lir-kit/charts` |
| Peringkat per kategori | `HorizontalBars` (`rows`) | `@/lir-kit/charts` |
| Keterangan warna | `Legend`, warna dari `CHART_COLORS` | `@/lir-kit/charts` |
| Rentang tanggal | `DateRangePicker` (`from`, `to`, `apply`) | `@/lir-kit/date-range-picker` |

Susunannya: `PageHeader`, lalu baris ringkasan, lalu baris grafik tiga kolom (grafik utama dua kolom, pendamping satu).

@verbatim
```tsx
<section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <SummaryCard icon={BanknoteIcon} label="Pendapatan" value="Rp 133,6 jt" hint="51 pesanan" />
</section>
<section className="grid gap-4 lg:grid-cols-3">
  <Card className="lg:col-span-2">
    <CardHeader>
      <CardTitle>Aktivitas 14 hari</CardTitle>
      <CardDescription>Pesanan yang dibuat dan selesai.</CardDescription>
    </CardHeader>
    <CardContent>
      <BarChart labels={['01/12', '02/12']} series={[{ name: 'Dibuat', color: CHART_COLORS[0] }]} values={[[3, 5]]} />
    </CardContent>
  </Card>
  <Card>
    <CardHeader>
      <CardTitle>Status pesanan</CardTitle>
    </CardHeader>
    <CardContent className="flex flex-col gap-5">
      <DonutChart slices={slices} caption="pesanan" />
      <Legend items={slices.map((s) => ({ label: s.label, color: s.color, value: s.value }))} />
    </CardContent>
  </Card>
</section>
```
@endverbatim

`values` berisi satu larik per seri, urutannya sama dengan `series`; tiap larik sepanjang `labels`.

### Formulir halaman

`FormCard` (`title`, `onSubmit`, `busy`) dengan `FormGrid` (`columns`) dari `@/lir-kit/layouts/form-card`; tiap isian `Field`, `FieldLabel` (atau `HelpLabel`, lihat di bawah), `FieldError`. Halaman panjang memakai `SaveBar` (`@/lir-kit/save-bar`). Unggah gambar: `ImagePicker` (`@/lir-kit/image-picker`).

**Bantuan pada isian** tidak ditulis sebagai teks di bawah input. Pakai `HelpLabel` (`@/lir-kit/help-label`) menggantikan `FieldLabel`; teksnya muncul dari ikon "?" di sebelah label. `FieldError` tetap di bawah input. Keterangan sakelar, pilihan, dan unggah berkas tetap `FieldDescription`.

@verbatim
```tsx
<Field data-invalid={!!error}>
  <HelpLabel htmlFor="kode" help={t('Huruf besar dan angka, harus unik.')}>
    {t('Kode')}
  </HelpLabel>
  <Input id="kode" value={kode} onChange={(e) => setKode(e.target.value)} />
  {error && <FieldError>{error}</FieldError>}
</Field>
```
@endverbatim

Untuk ikon "?" di tempat selain label, pakai `HelpTip` dari berkas yang sama.

Baca tipe prop di berkas komponennya sebelum memakai yang belum dicontohkan.
