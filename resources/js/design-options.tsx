/**
 * Pilihan di halaman desain: tema siap pakai, pilihan tiap pengaturan dengan gambar kecilnya, dan kontrol yang
 * menampilkannya. Nilainya sama dengan DesignSettings.php.
 */
import { CheckIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { t } from './adapters';
import { FONTS, motif, type Design } from './design';

export type DesignKey = keyof Design;

/** Isi form: semua pengaturan, '' berarti "ikuti instalasi". */
export type DesignForm = Record<DesignKey, string>;

export const DESIGN_KEYS: DesignKey[] = [
  'color',
  'font',
  'font_size',
  'radius',
  'appearance',
  'sidebar_style',
  'sidebar_variant',
  'content_width',
  'background',
  'card_style',
  'auth_layout',
  'auth_background',
];

/** Tampilan siap pakai. Memilih satu mengisi semua pengaturan; tiap pengaturan masih bisa diubah sesudahnya. */
export const DESIGN_THEMES: {
  name: string;
  description: string;
  swatch: string[];
  values: Partial<DesignForm>;
}[] = [
  {
    name: t('Korporat'),
    description: t('Tegas dan rapi untuk aplikasi kantor.'),
    swatch: ['#1d4ed8', '#111317', '#eef2fb'],
    values: {
      color: 'blue',
      font: 'inter',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'dark',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'tinted',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'grid',
    },
  },
  {
    name: t('Modern'),
    description: t('Ungu tegas di atas putih bersih dengan cahaya lembut, gaya aplikasi masa kini.'),
    swatch: ['#6d28d9', '#db2777', '#f7f5fd'],
    values: {
      color: 'violet',
      font: 'outfit',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'plain',
      sidebar_variant: 'inset',
      content_width: 'full',
      background: 'gradient',
      card_style: 'elevated',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Kuliner'),
    description: t('Merah tomat dan krem yang menggugah selera, untuk restoran, kafe, dan katering.'),
    swatch: ['#b42318', '#fed7aa', '#fdf4ef'],
    values: {
      color: 'culinary',
      font: 'poppins',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'brand',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'dots',
      card_style: 'elevated',
      auth_layout: 'split',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Elegan'),
    description: t('Abu kebiruan yang tenang, isi yang menonjol.'),
    swatch: ['#334155', '#94a3b8', '#f8fafc'],
    values: {
      color: 'slate',
      font: 'manrope',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'plain',
      sidebar_variant: 'inset',
      content_width: 'full',
      background: 'tinted',
      card_style: 'bordered',
      auth_layout: 'centered',
      auth_background: 'grid',
    },
  },
  {
    name: t('Logistik'),
    description: t('Jingga sigap dengan menu gelap, untuk ekspedisi, gudang, dan distribusi.'),
    swatch: ['#c2410c', '#0284c7', '#fbf3ee'],
    values: {
      color: 'logistics',
      font: 'manrope',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'dark',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'grid',
      card_style: 'bordered',
      auth_layout: 'split-right',
      auth_background: 'grid',
    },
  },
  {
    name: t('Hutan'),
    description: t('Hijau teduh dengan menu gelap yang mengambang.'),
    swatch: ['#15803d', '#111317', '#eef6f0'],
    values: {
      color: 'green',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'dark',
      sidebar_variant: 'floating',
      content_width: 'full',
      background: 'grid',
      card_style: 'elevated',
      auth_layout: 'split-right',
      auth_background: 'dots',
    },
  },
  {
    name: t('Grafit'),
    description: t('Gelap pekat dengan aksen hijau limau, untuk tim teknis.'),
    swatch: ['#a3e635', '#18181b', '#09090b'],
    values: {
      color: 'lime',
      font: 'space',
      font_size: 'normal',
      radius: 'small',
      appearance: 'dark',
      sidebar_style: 'plain',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'grid',
      card_style: 'bordered',
      auth_layout: 'centered',
      auth_background: 'grid',
    },
  },
  {
    name: t('Minimal'),
    description: t('Polos dan siku, tanpa hiasan.'),
    swatch: ['#262626', '#d4d4d4', '#ffffff'],
    values: {
      color: 'default',
      font: 'system',
      font_size: 'normal',
      radius: 'none',
      sidebar_style: 'plain',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'plain',
      card_style: 'bordered',
      auth_layout: 'centered',
      auth_background: 'plain',
    },
  },
  {
    name: t('Kesehatan'),
    description: t('Biru kehijauan yang bersih dan menenangkan, untuk klinik, rumah sakit, dan apotek.'),
    swatch: ['#0e7490', '#16a34a', '#effafc'],
    values: {
      color: 'health',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'plain',
      sidebar_variant: 'inset',
      content_width: 'full',
      background: 'tinted',
      card_style: 'bordered',
      auth_layout: 'split-right',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Keuangan'),
    description: t('Hijau zamrud dan emas yang meyakinkan, untuk bank, koperasi, dan fintech.'),
    swatch: ['#065f46', '#ca8a04', '#eef7f3'],
    values: {
      color: 'finance',
      font: 'sora',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'dark',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'tinted',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'grid',
    },
  },
  {
    name: t('Pendidikan'),
    description: t('Biru dan kuning yang ceria, untuk sekolah, kampus, dan lembaga kursus.'),
    swatch: ['#1e40af', '#fcd34d', '#eff4ff'],
    values: {
      color: 'education',
      font: 'poppins',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'brand',
      sidebar_variant: 'floating',
      content_width: 'full',
      background: 'dots',
      card_style: 'elevated',
      auth_layout: 'centered',
      auth_background: 'dots',
    },
  },
  {
    name: t('Konstruksi'),
    description: t('Arang dan kuning keselamatan, tegas seperti papan proyek.'),
    swatch: ['#1c1917', '#fbbf24', '#f5f5f4'],
    values: {
      color: 'construction',
      font: 'space',
      font_size: 'normal',
      radius: 'none',
      sidebar_style: 'brand',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'grid',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'grid',
    },
  },
  {
    name: t('Nusantara'),
    description: t('Cokelat sogan dengan motif batik kawung.'),
    swatch: ['#7c3a12', '#b7791f', '#f7efe7'],
    values: {
      color: 'batik',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'brand',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'kawung',
      card_style: 'bordered',
      auth_layout: 'split-right',
      auth_background: 'grid',
    },
  },
  {
    name: t('Samudra'),
    description: t('Biru laut dalam dengan kartu kaca.'),
    swatch: ['#0c4a6e', '#0d9488', '#e9f1f6'],
    values: {
      color: 'ocean',
      font: 'inter',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'dark',
      sidebar_variant: 'floating',
      content_width: 'full',
      background: 'gradient',
      card_style: 'glass',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Kreatif'),
    description: t('Fuksia berani dengan huruf berkarakter, untuk agensi, media, dan studio desain.'),
    swatch: ['#a21caf', '#f59e0b', '#fbf2fc'],
    values: {
      color: 'creative',
      font: 'bricolage',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'brand',
      sidebar_variant: 'floating',
      content_width: 'full',
      background: 'dots',
      card_style: 'elevated',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Mewah'),
    description: t('Emas tua di atas gelap, berkelas.'),
    swatch: ['#8a5a00', '#111317', '#f8f3e8'],
    values: {
      color: 'gold',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'dark',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'tinted',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'grid',
    },
  },
  {
    name: t('Keraton'),
    description: t('Biru tua dan emas, huruf berkait yang anggun.'),
    swatch: ['#1e2b58', '#e3c25a', '#f1f2f8'],
    values: {
      color: 'royal',
      font: 'lora',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'brand',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'gradient',
      card_style: 'elevated',
      auth_layout: 'split',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Galaksi'),
    description: t('Nila dan sian bercahaya di langit gelap, kartu kaca.'),
    swatch: ['#a5b4fc', '#06b6d4', '#0b0b14'],
    values: {
      color: 'galaxy',
      font: 'outfit',
      font_size: 'normal',
      radius: 'large',
      appearance: 'dark',
      sidebar_style: 'dark',
      sidebar_variant: 'floating',
      content_width: 'full',
      background: 'gradient',
      card_style: 'glass',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Hacker'),
    description: t('Hijau terminal di atas hitam dengan hujan kode biner, untuk programmer dan tim keamanan.'),
    swatch: ['#39ff6a', '#14532d', '#09090b'],
    values: {
      color: 'hacker',
      font: 'mono',
      font_size: 'normal',
      radius: 'none',
      appearance: 'dark',
      sidebar_style: 'plain',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'binary',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'binary',
    },
  },
  {
    name: t('Programmer'),
    description: t('Biru editor di atas abu gelap dengan simbol kode, seperti bekerja di dalam IDE.'),
    swatch: ['#4fc1ff', '#c586c0', '#14161c'],
    values: {
      color: 'programmer',
      font: 'mono',
      font_size: 'normal',
      radius: 'small',
      appearance: 'dark',
      sidebar_style: 'tinted',
      sidebar_variant: 'inset',
      content_width: 'full',
      background: 'code',
      card_style: 'bordered',
      auth_layout: 'split',
      auth_background: 'code',
    },
  },
  {
    name: t('SAP Signature'),
    description: t('Biru pucat, tombol kuning, dan bilah judul seperti SAP GUI, untuk tim SAP dan ABAP.'),
    swatch: ['#3759a7', '#fcdd82', '#eaf1f6'],
    values: {
      color: 'sap',
      font: 'system',
      font_size: 'normal',
      radius: 'small',
      appearance: 'light',
      sidebar_style: 'tinted',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      background: 'window',
      card_style: 'titled',
      auth_layout: 'split',
      auth_background: 'abap',
    },
  },
];

/** Gambar mini halaman: kotak sebagai persentase [kiri, atas, lebar, tinggi] dengan sebuah class. */
function Sketch({ boxes }: { boxes: [number, number, number, number, string][] }) {
  return (
    <span
      aria-hidden
      className="relative block h-14 w-full overflow-hidden rounded-md border bg-background"
    >
      {boxes.map(([left, top, width, height, className], i) => (
        <span
          key={i}
          className={`absolute ${className}`}
          style={{
            left: `${left}%`,
            top: `${top}%`,
            width: `${width}%`,
            height: `${height}%`,
          }}
        />
      ))}
    </span>
  );
}

/** Motif huruf sebagai mask, jadi warnanya ikut warna utama yang sedang dicoba. */
const TEXT_MASKS: Record<string, React.CSSProperties> = {
  binary: { maskImage: motif('binary', '#000000', 1), maskSize: '60px 80px' },
  code: { maskImage: motif('code', '#000000', 1), maskSize: '72px 72px' },
};

const LINE = 'rounded-sm bg-muted-foreground/25';

const sidebar = (className: string): ReactNode => (
  <Sketch
    boxes={[
      [0, 0, 30, 100, className],
      [38, 18, 50, 12, LINE],
      [38, 42, 54, 40, LINE],
    ]}
  />
);

const signIn = (panel: number | null): ReactNode => (
  <Sketch
    boxes={
      panel === null
        ? [
            [30, 14, 40, 72, 'rounded-sm border bg-card shadow-sm'],
            [37, 32, 26, 9, LINE],
            [37, 56, 26, 12, 'rounded-sm bg-primary'],
          ]
        : [
            [panel, 0, 50, 100, 'bg-primary'],
            [panel === 0 ? 62 : 12, 32, 26, 9, LINE],
            [panel === 0 ? 62 : 12, 56, 26, 12, 'rounded-sm bg-primary'],
          ]
    }
  />
);

const pattern = (className: string, content?: ReactNode): ReactNode => (
  <span
    aria-hidden
    className={`relative block h-14 w-full overflow-hidden rounded-md bg-primary text-primary-foreground ${className}`}
  >
    {content}
  </span>
);

/** Gambar mini jendela editor untuk latar halaman masuk: [indentasi, lebar, class] tiap baris kode dalam persen. */
const editor = (frame: string, bar: string, lines: [number, number, string][]): ReactNode => (
  <span className={`absolute inset-x-[14%] top-[16%] bottom-[-10%] flex flex-col overflow-hidden rounded-sm border ${frame}`}>
    <span className={`h-2 shrink-0 ${bar}`} />
    <span className="flex flex-col gap-1 p-1.5">
      {lines.map(([left, width, color], i) => (
        <span key={i} className={`h-1 rounded-full ${color}`} style={{ marginLeft: `${left}%`, width: `${width}%` }} />
      ))}
    </span>
  </span>
);

/** Gambar mini latar isi: warna lembut primary di bawah gradasi, titik, garis, atau motif. */
const surface = (className: string, motifName?: 'kawung' | 'geometric' | 'binary' | 'code'): ReactNode => (
  <span
    aria-hidden
    className={`relative block h-14 w-full overflow-hidden rounded-md border bg-primary/5 ${className}`}
  >
    {motifName && TEXT_MASKS[motifName] && <span className="absolute inset-0 bg-primary opacity-60" style={TEXT_MASKS[motifName]} />}
    {motifName && !TEXT_MASKS[motifName] && (
      <svg className="absolute inset-0 size-full text-primary/45" aria-hidden>
        <defs>
          <pattern id={`lir-motif-${motifName}`} width={motifName === 'kawung' ? 22 : 28} height={motifName === 'kawung' ? 22 : 28} patternUnits="userSpaceOnUse">
            {motifName === 'kawung' ? (
              <g fill="none" stroke="currentColor" strokeWidth={1}>
                <ellipse cx={11} cy={5} rx={3.2} ry={5} />
                <ellipse cx={11} cy={17} rx={3.2} ry={5} />
                <ellipse cx={5} cy={11} rx={5} ry={3.2} />
                <ellipse cx={17} cy={11} rx={5} ry={3.2} />
              </g>
            ) : (
              <g fill="none" stroke="currentColor" strokeWidth={1}>
                <rect x={8.5} y={8.5} width={11} height={11} />
                <rect x={8.5} y={8.5} width={11} height={11} transform="rotate(45 14 14)" />
              </g>
            )}
          </pattern>
        </defs>
        <rect width="100%" height="100%" fill={`url(#lir-motif-${motifName})`} />
      </svg>
    )}
    <span className="absolute top-[22%] left-[8%] h-[56%] w-[38%] rounded-sm border bg-card" />
    <span className="absolute top-[22%] left-[54%] h-[56%] w-[38%] rounded-sm border bg-card" />
  </span>
);

/** Gambar mini dua kartu dengan gaya ini di atas latar isi. */
const cards = (className: string, backdrop = ''): ReactNode => (
  <span
    aria-hidden
    className={`relative block h-14 w-full overflow-hidden rounded-md border bg-primary/5 ${backdrop}`}
  >
    <span className={`absolute top-[20%] left-[8%] h-[60%] w-[38%] rounded-md bg-card ${className}`} />
    <span className={`absolute top-[20%] left-[54%] h-[60%] w-[38%] rounded-md bg-card ${className}`} />
  </span>
);

export type Choice = {
  value: string;
  label: string;
  /** Gambar di atas label. */
  art?: ReactNode;
  /** CSS untuk label, mis. untuk menampilkan font dalam bentuknya sendiri. */
  style?: React.CSSProperties;
};

export const CHOICES: Record<Exclude<DesignKey, 'color'>, Choice[]> = {
  font: Object.entries(FONTS).map(([value, { label, family }]) => ({
    value,
    label: t(label),
    style: { fontFamily: family },
  })),
  font_size: [
    { value: 'small', label: t('Kecil') },
    { value: 'normal', label: t('Sedang') },
    { value: 'large', label: t('Besar') },
  ],
  radius: [
    ['none', t('Siku'), 'rounded-none'],
    ['small', t('Sedikit'), 'rounded-sm'],
    ['medium', t('Sedang'), 'rounded-lg'],
    ['large', t('Bulat'), 'rounded-2xl'],
  ].map(([value, label, corner]) => ({
    value,
    label,
    art: (
      <span aria-hidden className="flex h-10 items-center">
        <span
          className={`block h-8 w-full border-2 border-primary/60 bg-primary/10 ${corner}`}
          // Gambar tetap dengan sudutnya sendiri berapa pun radius yang sedang dicoba.
          style={{ borderRadius: { 'rounded-none': 0, 'rounded-sm': 4, 'rounded-lg': 10, 'rounded-2xl': 16 }[corner] }}
        />
      </span>
    ),
  })),
  appearance: [
    { value: 'light', label: t('Terang') },
    { value: 'dark', label: t('Gelap') },
    { value: 'system', label: t('Sistem') },
  ],
  sidebar_style: [
    { value: 'plain', label: t('Polos'), art: sidebar('border-r bg-background') },
    { value: 'tinted', label: t('Berwarna lembut'), art: sidebar('bg-primary/15') },
    { value: 'dark', label: t('Gelap'), art: sidebar('bg-neutral-900') },
    { value: 'brand', label: t('Warna penuh'), art: sidebar('bg-primary') },
  ],
  sidebar_variant: [
    { value: 'sidebar', label: t('Menempel'), art: sidebar('border-r bg-muted') },
    {
      value: 'floating',
      label: t('Mengambang'),
      art: (
        <Sketch
          boxes={[
            [4, 10, 28, 80, 'rounded-sm border bg-muted shadow-sm'],
            [40, 18, 50, 12, LINE],
            [40, 42, 54, 40, LINE],
          ]}
        />
      ),
    },
    {
      value: 'inset',
      label: t('Menyisip'),
      art: (
        <Sketch
          boxes={[
            [0, 0, 100, 100, 'bg-muted'],
            [32, 10, 64, 80, 'rounded-sm border bg-background shadow-sm'],
            [40, 26, 46, 12, LINE],
            [6, 18, 20, 9, LINE],
          ]}
        />
      ),
    },
  ],
  content_width: [
    {
      value: 'full',
      label: t('Penuh'),
      art: <Sketch boxes={[[6, 18, 88, 16, LINE], [6, 44, 88, 40, LINE]]} />,
    },
    {
      value: 'boxed',
      label: t('Di tengah'),
      art: <Sketch boxes={[[22, 18, 56, 16, LINE], [22, 44, 56, 40, LINE]]} />,
    },
  ],
  background: [
    { value: 'plain', label: t('Polos'), art: surface('') },
    { value: 'tinted', label: t('Berwarna lembut'), art: surface('bg-primary/8') },
    {
      value: 'gradient',
      label: t('Gradasi'),
      art: surface('[background-image:radial-gradient(circle_at_95%_0%,color-mix(in_oklab,var(--primary)_30%,transparent),transparent_60%),radial-gradient(circle_at_0%_10%,color-mix(in_oklab,var(--primary)_14%,transparent),transparent_55%)]'),
    },
    {
      value: 'dots',
      label: t('Titik'),
      art: surface('[background-image:radial-gradient(color-mix(in_oklab,var(--primary)_40%,transparent)_1px,transparent_1.6px)] [background-size:9px_9px]'),
    },
    {
      value: 'grid',
      label: t('Kotak'),
      art: surface('[background-image:linear-gradient(color-mix(in_oklab,var(--primary)_16%,transparent)_1px,transparent_1px),linear-gradient(90deg,color-mix(in_oklab,var(--primary)_16%,transparent)_1px,transparent_1px)] [background-size:12px_12px]'),
    },
    { value: 'kawung', label: t('Batik kawung'), art: surface('', 'kawung') },
    { value: 'geometric', label: t('Bintang geometris'), art: surface('', 'geometric') },
    { value: 'binary', label: t('Hujan kode'), art: surface('', 'binary') },
    { value: 'code', label: t('Simbol kode'), art: surface('', 'code') },
    {
      value: 'window',
      label: t('Jendela klasik'),
      art: surface('[background-image:linear-gradient(to_bottom,color-mix(in_oklab,var(--primary)_35%,transparent)_0_14%,color-mix(in_oklab,var(--primary)_12%,transparent)_14%)]'),
    },
  ],
  card_style: [
    { value: 'bordered', label: t('Bergaris'), art: cards('border border-foreground/25') },
    { value: 'elevated', label: t('Berbayang'), art: cards('shadow-md ring-1 ring-foreground/5') },
    {
      value: 'glass',
      label: t('Kaca buram'),
      art: cards('bg-background/60 ring-1 ring-white/60 backdrop-blur-sm', '[background-image:radial-gradient(circle_at_90%_0%,color-mix(in_oklab,var(--primary)_45%,transparent),transparent_60%)]'),
    },
    {
      value: 'titled',
      label: t('Berbilah judul'),
      art: cards('border border-primary/35 [background-image:linear-gradient(to_bottom,color-mix(in_oklab,var(--primary)_28%,transparent)_0_28%,transparent_28%)]'),
    },
  ],
  auth_layout: [
    { value: 'split', label: t('Panel di kiri'), art: signIn(0) },
    { value: 'split-right', label: t('Panel di kanan'), art: signIn(50) },
    { value: 'centered', label: t('Di tengah'), art: signIn(null) },
  ],
  auth_background: [
    {
      value: 'dots',
      label: t('Titik'),
      art: pattern('[background-image:radial-gradient(currentColor_1px,transparent_1.5px)] [background-size:10px_10px]'),
    },
    {
      value: 'grid',
      label: t('Kotak'),
      art: pattern('[background-image:linear-gradient(color-mix(in_oklab,currentColor_30%,transparent)_1px,transparent_1px),linear-gradient(90deg,color-mix(in_oklab,currentColor_30%,transparent)_1px,transparent_1px)] [background-size:14px_14px]'),
    },
    {
      value: 'aurora',
      label: t('Aurora'),
      art: pattern('[background-image:radial-gradient(circle_at_80%_10%,rgb(255_255_255/0.55),transparent_55%),radial-gradient(circle_at_10%_100%,rgb(0_0_0/0.35),transparent_60%)]'),
    },
    { value: 'binary', label: t('Hujan kode'), art: pattern('', <span className="absolute inset-0 bg-current opacity-70" style={TEXT_MASKS.binary} />) },
    {
      value: 'code',
      label: t('Editor kode'),
      art: pattern(
        '',
        editor('border-white/20 bg-[#14161c]', 'bg-white/15', [
          [0, 45, 'bg-[#7fb069]'],
          [0, 70, 'bg-[#c586c0]'],
          [10, 55, 'bg-[#ce9178]'],
          [10, 40, 'bg-[#9cdcfe]'],
        ]),
      ),
    },
    {
      value: 'abap',
      label: t('Editor ABAP'),
      art: pattern(
        '',
        editor('border-[#1c397a] bg-white', 'bg-gradient-to-b from-[#4469be] to-[#1c397a]', [
          [0, 45, 'bg-[#0000ff]/70'],
          [0, 60, 'bg-neutral-400'],
          [10, 65, 'bg-[#2f7a08]'],
          [10, 50, 'bg-[#2f7a08]'],
        ]),
      ),
    },
    { value: 'plain', label: t('Polos'), art: pattern('') },
  ],
};

/**
 * Satu pengaturan sebagai deretan pilihan. Pilihan pertama mengikuti instalasi dan menyebut nilainya saat ini.
 */
export function DesignChoices({
  label,
  options,
  value,
  installed,
  onChange,
}: {
  label: string;
  options: Choice[];
  value: string;
  installed: string | null;
  onChange: (value: string) => void;
}) {
  const installedLabel = options.find((o) => o.value === installed)?.label;
  const all: Choice[] = [
    {
      value: '',
      label: installedLabel
        ? t('Bawaan ({name})', { name: installedLabel })
        : t('Bawaan'),
      art: options.some((o) => o.art) ? (
        (options.find((o) => o.value === installed)?.art ?? (
          <span
            aria-hidden
            className="block h-14 w-full rounded-md border border-dashed"
          />
        ))
      ) : undefined,
    },
    ...options,
  ];

  // Baris selalu rata berapa pun jumlah pilihannya: 4 sebaris, 6 jadi dua baris berisi 3, 8 jadi dua baris berisi 4.
  const columns =
    all.length === 4 || all.length === 8
      ? 'grid-cols-2 @md:grid-cols-4'
      : all.length === 5
        ? 'grid-cols-2 @sm:grid-cols-3 @lg:grid-cols-5'
        : 'grid-cols-2 @sm:grid-cols-3';

  return (
    <div className="@container w-full">
      <div role="radiogroup" aria-label={label} className={`grid gap-2 ${columns}`}>
        {all.map((option) => {
        const active = value === option.value;

        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={active}
            onClick={() => onChange(option.value)}
            className={`flex flex-col justify-between gap-2 rounded-lg border p-2 text-left text-sm transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${active ? 'border-primary ring-1 ring-primary' : ''}`}
          >
            {option.art}
            <span className="flex items-center gap-1.5">
              <span className="min-w-0 leading-tight" style={option.style}>
                {option.label}
              </span>
              {active && <CheckIcon className="ml-auto size-4 shrink-0 text-primary" />}
            </span>
          </button>
        );
        })}
      </div>
    </div>
  );
}
