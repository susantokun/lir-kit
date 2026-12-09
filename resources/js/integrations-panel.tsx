import { usePage } from '@inertiajs/react';
import { CopyIcon, MessageCircleIcon, PlugZapIcon, SendIcon, SmartphoneIcon } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Alert, AlertDescription } from './ui/alert';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from './ui/card';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from './ui/field';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { Spinner } from './ui/spinner';
import { Switch } from './ui/switch';
import { Textarea } from './ui/textarea';
import { ApiError, api, notify, t } from './adapters';
import { CollapsibleCard } from './collapsible-card';
import { SearchSelect } from './search-select';
import { HelpLabel } from './help-label';
import { cn } from '@/lib/utils';

type Section = 'whatsapp' | 'telegram' | 'payment';

type Payload = {
  whatsapp: { enabled: boolean; provider: string; phone_id: string; sender: string; url: string; template: string; has_token: boolean };
  telegram: { enabled: boolean; chat_id: string; template: string; has_bot_token: boolean };
  payment: { enabled: boolean; provider: string; sandbox: boolean; merchant_id: string; client_key: string; has_server_key: boolean; has_callback_token: boolean };
  providers: { whatsapp: Record<string, string>; payment: Record<string, string> };
  callbacks: Record<string, string>;
  app: string;
  templates: Record<'whatsapp' | 'telegram', string>;
};

type Errors = Record<string, string[]>;

const SYNC = 'lir-kit:integrations';

let loading: Promise<Payload> | null = null;

/** Satu permintaan untuk semua kartu yang dimuat bersamaan (mis. halaman Notifikasi). */
function loadIntegrations(): Promise<Payload> {
  loading ??= api<Payload>('/integrations').finally(() => {
    loading = null;
  });

  return loading;
}

/**
 * Memuat /lir-kit/integrations (milik perusahaan aktif). `missing` bila bagian integrasi dimatikan, atau orangnya tidak
 * berhak atas bagian ini: server hanya mengirim bagian yang boleh dibukanya. Hasil simpan dibagikan ke kartu lain di
 * halaman yang sama, tanpa menimpa isian kartu yang bagiannya tidak berubah.
 */
function useIntegrations(section: Section) {
  const [data, setData] = useState<Payload | null>(null);
  const off = usePage<{ features?: Record<string, boolean> }>().props.features?.integrations === false;
  const [missing, setMissing] = useState(off);

  useEffect(() => {
    if (off) {
      return;
    }

    loadIntegrations()
      .then((payload) => (payload[section] ? setData(payload) : setMissing(true)))
      .catch((e: ApiError) => (e.status === 404 || e.status === 403 ? setMissing(true) : notify(e.message, true)));

    const sync = (event: Event) => {
      const payload = (event as CustomEvent<Payload>).detail;

      if (payload[section]) {
        setData((prev) => (prev !== null && JSON.stringify(prev[section]) === JSON.stringify(payload[section]) ? prev : payload));
      }
    };

    window.addEventListener(SYNC, sync);

    return () => window.removeEventListener(SYNC, sync);
  }, [off, section]);

  const publish = (payload: Payload) => window.dispatchEvent(new CustomEvent(SYNC, { detail: payload }));

  return { data, setData: publish, missing };
}

/** Menyimpan dan menguji satu bagian; galat validasi dikembalikan per kolom. */
function useSection(section: Section, setData: (payload: Payload) => void) {
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState<'save' | 'test' | null>(null);

  const fail = (e: unknown) => {
    const err = e as ApiError;
    setErrors(err.errors ?? {});

    if (!err.errors) {
      notify(err.message, true);
    }
  };

  const save = async (body: Record<string, unknown>) => {
    setBusy('save');
    setErrors({});

    try {
      setData(await api<Payload>(`/integrations/${section}`, { method: 'PUT', body }));
      notify(t('Pengaturan disimpan.'));
    } catch (e) {
      fail(e);
    } finally {
      setBusy(null);
    }
  };

  const test = async (body?: Record<string, unknown>) => {
    setBusy('test');
    setErrors({});

    try {
      const result = await api<{ ok: boolean; pesan: string }>(`/integrations/${section}/test`, { method: 'POST', body: body ?? { _: 1 } });
      notify(result.pesan, !result.ok);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(null);
    }
  };

  return { errors, busy, save, test };
}

type FrameProps = {
  title: string;
  description: string;
  enabled: boolean;
  children: ReactNode;
  icon?: ReactNode;
  /** Kanal di CHANNELS: kotak ikon diberi warna merek. */
  channel?: keyof typeof CHANNELS;
  /** Ringkasan satu baris di judul kartu lipat (penyedia, tujuan, atau "Belum diatur"). */
  summary?: string;
  collapsible?: boolean;
  defaultOpen?: boolean;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
};

/**
 * Kartu satu integrasi. Dengan `collapsible`, kartunya memakai CollapsibleCard (sama dengan kartu lipat lain di kit,
 * mis. halaman Perusahaan): klik judul untuk membuka atau menutup. Bawaannya terbuka bila integrasinya sudah aktif.
 */
function Frame({ title, description, enabled, children, icon, channel, summary, collapsible = false, defaultOpen, open, onOpenChange }: FrameProps) {
  const status = <Badge variant={enabled ? 'default' : 'secondary'}>{enabled ? t('Aktif') : t('Nonaktif')}</Badge>;

  if (collapsible) {
    return (
      <CollapsibleCard
        title={title}
        description={summary ?? description}
        badge={<StatusDot on={enabled} />}
        icon={icon}
        iconClassName={channel ? cn(CHANNELS[channel].tint, CHANNELS[channel].color) : undefined}
        defaultOpen={defaultOpen ?? enabled}
        open={open}
        onOpenChange={onOpenChange}
      >
        <div className="@container flex flex-col gap-5">
          {summary !== undefined && <p className="text-sm text-muted-foreground">{description}</p>}
          <FieldGroup>{children}</FieldGroup>
        </div>
      </CollapsibleCard>
    );
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          {title}
          {status}
        </CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent className="@container">
        <FieldGroup>{children}</FieldGroup>
      </CardContent>
    </Card>
  );
}

/** Kartu integrasi yang bisa dilipat di halaman gabungan; `open` dan `onOpenChange` membukanya dari luar. */
type FoldProps = {
  collapsible?: boolean;
  defaultOpen?: boolean;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  /** Dipanggil tiap template berubah (juga sebelum disimpan), untuk pratinjau di halaman Notifikasi. */
  onPreview?: (preview: Preview) => void;
};

/** Isi pratinjau satu kanal: template yang sedang diketik, nama aplikasi, dan template bawaan untuk isian kosong. */
type Preview = { template: string; app: string; fallback: string };

/** Pratinjau yang mengikuti isian template kartu ini. */
function usePreview(form: { template: string } | null, data: Payload | null, section: 'whatsapp' | 'telegram', onPreview: FoldProps['onPreview']) {
  const app = data?.app;
  const fallback = data?.templates?.[section] ?? '{pesan}';

  useEffect(() => {
    if (form !== null && app !== undefined) {
      onPreview?.({ template: form.template, app, fallback });
    }
    // Hanya saat isian berubah; onPreview dari induk tidak perlu stabil.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [form?.template, app, fallback]);
}

/** Kolom template pesan dengan tombol penyisip isian {app}, {pesan}, {waktu}. */
function TemplateField({ id, value, onChange, error, hint }: { id: string; value: string; onChange: (value: string) => void; error?: string; hint: string }) {
  const insert = (token: string) => {
    const field = document.getElementById(id) as HTMLTextAreaElement | null;
    const start = field?.selectionStart ?? value.length;
    const end = field?.selectionEnd ?? value.length;
    onChange(value.slice(0, start) + token + value.slice(end));
    requestAnimationFrame(() => {
      field?.focus();
      field?.setSelectionRange(start + token.length, start + token.length);
    });
  };

  return (
    <Field data-invalid={!!error}>
      <FieldLabel htmlFor={id}>{t('Template pesan')}</FieldLabel>
      <Textarea id={id} rows={4} maxLength={1000} value={value} aria-invalid={!!error} onChange={(e) => onChange(e.target.value)} className="font-mono text-xs" />
      <div className="flex flex-wrap items-center gap-1.5">
        <span className="text-xs text-muted-foreground">{t('Sisipkan')}:</span>
        {(['{app}', '{pesan}', '{waktu}'] as const).map((token) => (
          <Button key={token} type="button" variant="outline" size="xs" className="font-mono" onClick={() => insert(token)}>
            {token}
          </Button>
        ))}
      </div>
      <FieldDescription>
        {t('{app} nama aplikasi, {pesan} isi pesan dari aplikasi (wajib), {waktu} tanggal dan jam kirim. Kosongkan untuk memakai template bawaan.')} {hint}
      </FieldDescription>
      {error && <FieldError>{error}</FieldError>}
    </Field>
  );
}

/** Warna merek tiap kanal notifikasi, untuk ikon di ringkasan dan kartunya. */
const CHANNELS = {
  whatsapp: { name: 'WhatsApp', icon: MessageCircleIcon, color: 'text-[#1DA851] dark:text-[#25D366]', tint: 'bg-[#25D366]/12' },
  telegram: { name: 'Telegram', icon: SendIcon, color: 'text-[#1C8ADB] dark:text-[#2AABEE]', tint: 'bg-[#2AABEE]/12' },
} as const;

/** Status integrasi: titik hijau Aktif atau abu-abu Nonaktif. */
function StatusDot({ on }: { on: boolean }) {
  return (
    <span className="flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground">
      <span className={cn('size-2 rounded-full', on ? 'bg-emerald-500 ring-3 ring-emerald-500/20' : 'bg-muted-foreground/40')} />
      {on ? t('Aktif') : t('Nonaktif')}
    </span>
  );
}

function Toggle({ id, checked, onChange, label, hint }: { id: string; checked: boolean; onChange: (on: boolean) => void; label: string; hint: string }) {
  return (
    <Field orientation="horizontal">
      <Switch id={id} checked={checked} onCheckedChange={onChange} />
      <div className="flex flex-col gap-1">
        <FieldLabel htmlFor={id}>{label}</FieldLabel>
        <FieldDescription>{hint}</FieldDescription>
      </div>
    </Field>
  );
}

function TextField({
  id, label, value, onChange, error, hint, secret = false, stored = false, placeholder, required = false,
}: {
  id: string; label: string; value: string; onChange: (value: string) => void; error?: string; hint?: ReactNode;
  secret?: boolean; stored?: boolean; placeholder?: string; required?: boolean;
}) {
  return (
    <Field data-invalid={!!error}>
      <HelpLabel htmlFor={id} help={hint}>{label}</HelpLabel>
      <Input
        id={id}
        type={secret ? 'password' : 'text'}
        autoComplete={secret ? 'new-password' : 'off'}
        spellCheck={false}
        maxLength={1000}
        aria-required={required && !stored}
        aria-invalid={!!error}
        placeholder={stored ? t('Tersimpan. Kosongkan bila tidak diganti.') : placeholder}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
      {error && <FieldError>{error}</FieldError>}
    </Field>
  );
}

function Actions({ busy, onSave, children }: { busy: 'save' | 'test' | null; onSave: () => void; children?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-end gap-2">
      <Button onClick={onSave} disabled={busy !== null}>
        {busy === 'save' && <Spinner data-icon="inline-start" />}
        {t('Simpan')}
      </Button>
      {children}
    </div>
  );
}

const copy = (text: string) =>
  navigator.clipboard
    .writeText(text)
    .then(() => notify(t('Disalin.')))
    .catch(() => notify(t('Gagal menyalin.'), true));

function useReady<T>(data: Payload | null, pick: (payload: Payload) => T) {
  const [form, setForm] = useState<T | null>(null);

  useEffect(() => {
    if (data !== null) {
      setForm(pick(data));
    }
    // Isian disegarkan tiap data baru dari server (setelah simpan).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data]);

  return [form, setForm] as const;
}

/**
 * Pengaturan > Integrasi > WhatsApp: gateway Fonnte, WhatsApp Cloud API (Meta), atau gateway sendiri lewat HTTPS.
 * Dipakai aplikasi lewat LirKit::sendWhatsApp(). Token disimpan terenkripsi dan tidak dikirim kembali.
 */
export function WhatsappCard({ collapsible = false, defaultOpen, open, onOpenChange, onPreview }: FoldProps) {
  const { data, setData, missing } = useIntegrations('whatsapp');
  const { errors, busy, save, test } = useSection('whatsapp', setData as (payload: Payload) => void);
  const [form, setForm] = useReady(data, (d) => ({ ...d.whatsapp, token: '' }));
  const [to, setTo] = useState('');
  usePreview(form, data, 'whatsapp', onPreview);

  if (missing) {
    return null;
  }

  if (data === null || form === null) {
    return <Skeleton className="h-72 w-full" />;
  }

  const set = <K extends keyof typeof form>(key: K, value: (typeof form)[K]) => setForm({ ...form, [key]: value });
  const error = (key: string) => errors[key]?.[0];

  return (
    <Frame title="WhatsApp" description={t('Kirim pesan otomatis (notifikasi pesanan, pengingat, kode) lewat gateway WhatsApp.')} enabled={data.whatsapp.enabled} icon={<MessageCircleIcon className="size-4" />} channel="whatsapp" summary={data.whatsapp.enabled ? (data.providers.whatsapp[data.whatsapp.provider] ?? data.whatsapp.provider) : data.whatsapp.has_token ? t('Tersimpan, belum aktif') : t('Belum diatur')} collapsible={collapsible} defaultOpen={defaultOpen} open={open} onOpenChange={onOpenChange}>
      <Toggle id="wa-enabled" checked={form.enabled} onChange={(on) => set('enabled', on)} label={t('Aktifkan WhatsApp')} hint={t('Aplikasi baru bisa mengirim lewat LirKit::sendWhatsApp().')} />
      <div className="grid items-start gap-4 @md:grid-cols-2">
        <Field>
          <HelpLabel htmlFor="wa-provider" help={t('Fonnte paling mudah dimulai. WhatsApp Cloud API resmi dari Meta (butuh template pesan untuk pesan pertama). Gateway sendiri menerima POST JSON {to, message}.')}>{t('Penyedia')}</HelpLabel>
          <SearchSelect
            id="wa-provider"
            value={form.provider}
            onChange={(value) => set('provider', value)}
            options={Object.entries(data.providers.whatsapp).map(([value, label]) => ({ value, label }))}
          />
        </Field>
        <TextField id="wa-token" label={form.provider === 'fonnte' ? t('Token Fonnte') : t('Token akses')} secret value={form.token} onChange={(v) => set('token', v)} error={error('token')} stored={data.whatsapp.has_token} required={form.enabled} hint={t('Disimpan terenkripsi dan tidak pernah dikirim kembali ke peramban.')} />
        {form.provider === 'meta' && (
          <TextField id="wa-phone" label="Phone number ID" value={form.phone_id} onChange={(v) => set('phone_id', v)} error={error('phone_id')} required={form.enabled} placeholder="109876543210987" hint={t('Dari Meta for Developers > WhatsApp > API Setup.')} />
        )}
        {form.provider === 'custom' && (
          <>
            <TextField id="wa-url" label={t('Alamat gateway')} value={form.url} onChange={(v) => set('url', v)} error={error('url')} required={form.enabled} placeholder="https://gateway.perusahaan.co.id/kirim" hint={t('Harus https dan beralamat publik.')} />
            <TextField id="wa-sender" label={t('Pengirim (opsional)')} value={form.sender} onChange={(v) => set('sender', v)} error={error('sender')} />
          </>
        )}
      </div>
      <TemplateField id="wa-template" value={form.template} onChange={(v) => set('template', v)} error={error('template')} hint={t('Format WhatsApp berlaku: *tebal*, _miring_, ~coret~.')} />
      <Actions busy={busy} onSave={() => void save(form)}>
        <Field className="w-full @md:w-64">
          <FieldLabel htmlFor="wa-to">{t('Nomor untuk uji')}</FieldLabel>
          <Input id="wa-to" inputMode="tel" placeholder="0812 3456 7890" value={to} onChange={(e) => setTo(e.target.value)} />
        </Field>
        <Button type="button" variant="outline" disabled={busy !== null || !to || !data.whatsapp.enabled} onClick={() => void test({ to })}>
          {busy === 'test' ? <Spinner data-icon="inline-start" /> : <SendIcon data-icon="inline-start" />}
          {t('Kirim pesan uji')}
        </Button>
      </Actions>
      <FieldDescription>{t('Simpan dulu, lalu kirim pesan uji. Nomor Indonesia boleh ditulis 08..., +62..., atau 62...')}</FieldDescription>
    </Frame>
  );
}

/**
 * Pengaturan > Integrasi > Telegram: bot untuk notifikasi ke chat atau grup. Dipakai lewat LirKit::sendTelegram().
 */
export function TelegramCard({ collapsible = false, defaultOpen, open, onOpenChange, onPreview }: FoldProps) {
  const { data, setData, missing } = useIntegrations('telegram');
  const { errors, busy, save, test } = useSection('telegram', setData as (payload: Payload) => void);
  const [form, setForm] = useReady(data, (d) => ({ ...d.telegram, bot_token: '' }));
  usePreview(form, data, 'telegram', onPreview);

  if (missing) {
    return null;
  }

  if (data === null || form === null) {
    return <Skeleton className="h-64 w-full" />;
  }

  const error = (key: string) => errors[key]?.[0];

  return (
    <Frame title="Telegram" description={t('Kirim notifikasi ke chat pribadi, grup, atau channel lewat bot Telegram.')} enabled={data.telegram.enabled} icon={<SendIcon className="size-4" />} channel="telegram" summary={data.telegram.enabled ? `Chat ${data.telegram.chat_id}` : data.telegram.has_bot_token ? t('Tersimpan, belum aktif') : t('Belum diatur')} collapsible={collapsible} defaultOpen={defaultOpen} open={open} onOpenChange={onOpenChange}>
      <Toggle id="tg-enabled" checked={form.enabled} onChange={(on) => setForm({ ...form, enabled: on })} label={t('Aktifkan Telegram')} hint={t('Aplikasi bisa mengirim lewat LirKit::sendTelegram().')} />
      <Alert>
        <AlertDescription>
          {t('Cara membuat bot: buka @BotFather di Telegram, kirim /newbot, lalu salin token yang diberikan. Kirim satu pesan ke bot (atau tambahkan ke grup), lalu isi Chat ID tujuannya.')}
        </AlertDescription>
      </Alert>
      <div className="grid items-start gap-4 @md:grid-cols-2">
        <TextField id="tg-token" label={t('Token bot')} secret value={form.bot_token} onChange={(v) => setForm({ ...form, bot_token: v })} error={error('bot_token')} stored={data.telegram.has_bot_token} required={form.enabled} placeholder="123456789:ABC..." hint={t('Disimpan terenkripsi dan tidak pernah dikirim kembali ke peramban.')} />
        <TextField id="tg-chat" label="Chat ID" value={form.chat_id} onChange={(v) => setForm({ ...form, chat_id: v })} error={error('chat_id')} required={form.enabled} placeholder="-1001234567890" hint={t('Angka (grup biasanya diawali minus) atau @namachannel.')} />
      </div>
      <TemplateField id="tg-template" value={form.template} onChange={(v) => setForm({ ...form, template: v })} error={error('template')} hint={t('Dikirim sebagai teks biasa.')} />
      <Actions busy={busy} onSave={() => void save(form)}>
        <Button type="button" variant="outline" disabled={busy !== null || !data.telegram.enabled} onClick={() => void test()}>
          {busy === 'test' ? <Spinner data-icon="inline-start" /> : <SendIcon data-icon="inline-start" />}
          {t('Kirim pesan uji')}
        </Button>
      </Actions>
    </Frame>
  );
}

/**
 * Pengaturan > Integrasi > Pembayaran: Midtrans atau Xendit. Membuat tautan bayar lewat LirKit::createPayment(), dan
 * menerima kabar status di alamat notifikasi yang ditampilkan (diperiksa tanda tangannya).
 */
export function PaymentCard() {
  const { data, setData, missing } = useIntegrations('payment');
  const { errors, busy, save, test } = useSection('payment', setData as (payload: Payload) => void);
  const [form, setForm] = useReady(data, (d) => ({ ...d.payment, server_key: '', callback_token: '' }));

  if (missing) {
    return null;
  }

  if (data === null || form === null) {
    return <Skeleton className="h-96 w-full" />;
  }

  const set = <K extends keyof typeof form>(key: K, value: (typeof form)[K]) => setForm({ ...form, [key]: value });
  const error = (key: string) => errors[key]?.[0];
  const callback = data.callbacks[form.provider] ?? '';

  return (
    <Frame title={t('Pembayaran')} description={t('Terima pembayaran online (VA, e-wallet, QRIS, kartu) lewat Midtrans atau Xendit.')} enabled={data.payment.enabled}>
      <Toggle id="pay-enabled" checked={form.enabled} onChange={(on) => set('enabled', on)} label={t('Aktifkan payment gateway')} hint={t('Aplikasi bisa membuat tautan bayar lewat LirKit::createPayment().')} />
      <div className="grid items-start gap-4 @md:grid-cols-2">
        <Field>
          <FieldLabel htmlFor="pay-provider">{t('Penyedia')}</FieldLabel>
          <SearchSelect
            id="pay-provider"
            value={form.provider}
            onChange={(value) => set('provider', value)}
            options={Object.entries(data.providers.payment).map(([value, label]) => ({ value, label }))}
          />
        </Field>
        <Toggle id="pay-sandbox" checked={form.sandbox} onChange={(on) => set('sandbox', on)} label={t('Mode uji (sandbox)')} hint={t('Matikan hanya saat kunci production sudah dipasang dan siap menerima uang sungguhan.')} />
      </div>
      {!form.sandbox && (
        <Alert variant="destructive">
          <AlertDescription>{t('Mode production: transaksi memakai uang sungguhan. Pastikan kunci benar dan alamat notifikasi sudah didaftarkan di dashboard penyedia.')}</AlertDescription>
        </Alert>
      )}
      <div className="grid items-start gap-4 @md:grid-cols-2">
        <TextField id="pay-server" label={form.provider === 'xendit' ? 'Secret API key' : 'Server key'} secret value={form.server_key} onChange={(v) => set('server_key', v)} error={error('server_key')} stored={data.payment.has_server_key} required={form.enabled} hint={t('Disimpan terenkripsi dan tidak pernah dikirim kembali ke peramban.')} />
        {form.provider === 'xendit' ? (
          <TextField id="pay-callback" label="Callback verification token" secret value={form.callback_token} onChange={(v) => set('callback_token', v)} error={error('callback_token')} stored={data.payment.has_callback_token} required={form.enabled} hint={t('Dari dashboard Xendit > Settings > Callbacks. Dipakai memastikan kabar benar dari Xendit.')} />
        ) : (
          <TextField id="pay-client" label="Client key" value={form.client_key} onChange={(v) => set('client_key', v)} error={error('client_key')} hint={t('Untuk Snap di halaman Anda sendiri; tidak rahasia.')} />
        )}
      </div>
      {form.provider === 'midtrans' && <TextField id="pay-merchant" label="Merchant ID" value={form.merchant_id} onChange={(v) => set('merchant_id', v)} error={error('merchant_id')} />}
      <Field>
        <HelpLabel htmlFor="pay-notify" help={t('Daftarkan alamat ini di dashboard penyedia (Midtrans: Settings > Configuration > Payment Notification URL; Xendit: Settings > Callbacks > Invoices paid). Hanya kabar bertanda tangan benar yang diterima.')}>{t('Alamat notifikasi pembayaran')}</HelpLabel>
        <div className="flex gap-2">
          <Input id="pay-notify" readOnly className="font-mono text-xs" value={callback} />
          <Button type="button" variant="outline" size="icon" aria-label={t('Salin')} onClick={() => void copy(callback)}>
            <CopyIcon />
          </Button>
        </div>
        {!callback.startsWith('https://') && <FieldDescription>{t('Penyedia butuh alamat https yang bisa dijangkau dari internet; saat pengembangan pakai tunnel (ngrok, Cloudflare Tunnel).')}</FieldDescription>}
      </Field>
      <Actions busy={busy} onSave={() => void save(form)}>
        <Button type="button" variant="outline" disabled={busy !== null || !data.payment.has_server_key} onClick={() => void test()}>
          {busy === 'test' ? <Spinner data-icon="inline-start" /> : <PlugZapIcon data-icon="inline-start" />}
          {t('Uji kunci')}
        </Button>
      </Actions>
    </Frame>
  );
}

/** Isi pratinjau: template dengan contoh pesan. Sama dengan IntegrationSettings::compose() di server. */
function composePreview(template: string, app: string, fallback: string): string {
  const now = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  const waktu = `${pad(now.getDate())}/${pad(now.getMonth() + 1)}/${now.getFullYear()} ${pad(now.getHours())}:${pad(now.getMinutes())}`;
  const values: Record<string, string> = { '{app}': app, '{pesan}': t('Pesanan INV-001 sudah dikirim dan akan tiba besok. Terima kasih telah berbelanja.'), '{waktu}': waktu };

  return (template.trim() === '' ? fallback : template).replace(/\{app\}|\{pesan\}|\{waktu\}/g, (token) => values[token] ?? token);
}

/** Format teks WhatsApp (*tebal*, _miring_, ~coret~, ```kode```) menjadi elemen, tanpa HTML mentah. */
function whatsappText(text: string): ReactNode[] {
  return text.split(/(```[\s\S]+?```|\*[^*\n]+\*|_[^_\n]+_|~[^~\n]+~)/g).map((part, index) => {
    if (part.startsWith('```') && part.endsWith('```') && part.length > 6) {
      return <code key={index} className="font-mono text-[0.85em]">{part.slice(3, -3)}</code>;
    }

    const inner = part.slice(1, -1);

    if (part.length > 2 && part.startsWith('*') && part.endsWith('*')) {
      return <strong key={index}>{inner}</strong>;
    }

    if (part.length > 2 && part.startsWith('_') && part.endsWith('_')) {
      return <em key={index}>{inner}</em>;
    }

    if (part.length > 2 && part.startsWith('~') && part.endsWith('~')) {
      return <s key={index}>{inner}</s>;
    }

    return part;
  });
}

/** Tampilan ponsel sederhana dengan satu pesan masuk, bergaya WhatsApp atau Telegram. */
function MessagePreview({ channel, template, app, fallback }: { channel: Channel; template: string; app: string; fallback: string }) {
  const text = composePreview(template, app, fallback);
  const now = new Date();
  const time = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  const initial = (app.trim()[0] ?? 'A').toUpperCase();
  const whatsapp = channel === 'whatsapp';
  const Icon = CHANNELS[channel].icon;

  return (
    <div className="flex w-full max-w-sm flex-col gap-3">
      <div className="flex items-center gap-2 text-sm font-medium">
        <Icon className={cn('size-4', CHANNELS[channel].color)} />
        {t('Pratinjau {kanal}', { kanal: CHANNELS[channel].name })}
      </div>
      <div className="overflow-hidden rounded-[1.75rem] border-[6px] border-foreground/85 bg-background shadow-xl">
        <div className={cn('flex items-center gap-2.5 px-3 py-2.5 text-white', whatsapp ? 'bg-[#075E54]' : 'bg-[#517DA2]')}>
          <span className={cn('flex size-8 items-center justify-center rounded-full text-sm font-semibold', whatsapp ? 'bg-[#25D366]' : 'bg-[#2AABEE]')}>{initial}</span>
          <span className="flex min-w-0 flex-col leading-tight">
            <span className="truncate text-sm font-medium">{app}</span>
            <span className="text-[11px] text-white/75">{whatsapp ? t('Akun bisnis') : t('bot')}</span>
          </span>
        </div>
        <div className={cn('flex min-h-96 flex-col justify-end gap-2 p-3', whatsapp ? 'bg-[#ECE5DD] dark:bg-[#0B141A]' : 'bg-[#C9DAB9] dark:bg-[#0E1621]')}>
          <span className="mx-auto rounded-md bg-white/80 px-2 py-0.5 text-[10px] text-neutral-600 shadow-sm dark:bg-white/10 dark:text-neutral-300">{t('Hari ini')}</span>
          <div
            className={cn(
              'relative max-w-[88%] px-2.5 pt-1.5 pb-4 text-[13px] leading-snug whitespace-pre-wrap text-neutral-900 shadow-sm dark:text-neutral-100',
              whatsapp ? 'rounded-lg rounded-tl-none bg-white dark:bg-[#202C33]' : 'rounded-2xl rounded-bl-md bg-white dark:bg-[#182533]',
            )}
          >
            {whatsapp ? whatsappText(text) : text}
            <span className="absolute right-2 bottom-1 text-[10px] text-neutral-500">{time}</span>
          </div>
        </div>
        <div className="flex items-center gap-2 border-t bg-muted/40 px-3 py-2">
          <span className="h-7 flex-1 rounded-full bg-background" />
          <span className={cn('size-7 rounded-full', whatsapp ? 'bg-[#25D366]' : 'bg-[#2AABEE]')} />
        </div>
      </div>
      <p className="text-xs text-muted-foreground">{t('Contoh pesan; {pesan} diganti isi pesan dari aplikasi. Belum disimpan pun langsung terlihat di sini.')}</p>
    </div>
  );
}

type Channel = keyof typeof CHANNELS;

/**
 * Pengaturan > Integrasi > Notifikasi: kanal yang dipakai aplikasi untuk mengirim notifikasi (kini WhatsApp dan Telegram).
 * Tiap kanal satu kartu lipat yang tertutup sejak awal, dan hanya satu yang terbuka sekaligus. Di kanan ada pratinjau
 * pesan kanal yang terakhir dibuka, mengikuti template yang sedang diketik. Hanya kanal yang dinyalakan di server
 * (hak 'lir-kit.whatsapp' dan 'lir-kit.telegram' di perusahaan aktif) yang tampil.
 */
export function NotificationChannelsPanel() {
  const whatsapp = useIntegrations('whatsapp');
  const telegram = useIntegrations('telegram');
  const [open, setOpen] = useState<Channel | null>(null);
  const [previews, setPreviews] = useState<Partial<Record<Channel, Preview>>>({});
  // Kanal yang boleh dibuka orang ini di perusahaan aktif (server hanya mengirim yang boleh).
  const shown = (['whatsapp', 'telegram'] as const).filter((channel) => !(channel === 'whatsapp' ? whatsapp : telegram).missing);

  if (shown.length === 0) {
    return (
      <p className="rounded-xl border border-dashed px-6 py-10 text-center text-sm text-muted-foreground">
        {t('Belum ada kanal notifikasi yang boleh Anda atur di perusahaan ini.')}
      </p>
    );
  }

  // Pratinjau milik kanal yang sedang terbuka saja.
  const preview = open === null ? undefined : previews[open];
  const toggle = (channel: Channel) => (next: boolean) => setOpen(next ? channel : null);
  const remember = (channel: Channel) => (value: Preview) =>
    setPreviews((all) => {
      const known = all[channel];

      return known && known.template === value.template && known.app === value.app && known.fallback === value.fallback ? all : { ...all, [channel]: value };
    });

  return (
    <div className="grid items-start gap-6 lg:grid-cols-2">
      <div className="flex flex-col gap-4">
        {shown.includes('whatsapp') && (
          <WhatsappCard collapsible open={open === 'whatsapp'} onOpenChange={toggle('whatsapp')} onPreview={remember('whatsapp')} />
        )}
        {shown.includes('telegram') && (
          <TelegramCard collapsible open={open === 'telegram'} onOpenChange={toggle('telegram')} onPreview={remember('telegram')} />
        )}
      </div>
      <aside className="flex justify-center lg:sticky lg:top-20">
        {open !== null && preview ? (
          <MessagePreview channel={open} template={preview.template} app={preview.app} fallback={preview.fallback} />
        ) : (
          <div className="flex w-full max-w-sm flex-col items-center gap-2 rounded-2xl border border-dashed px-6 py-12 text-center text-muted-foreground">
            <SmartphoneIcon className="size-6" />
            <p className="text-sm">{t('Buka salah satu kanal untuk melihat pratinjau pesannya.')}</p>
          </div>
        )}
      </aside>
    </div>
  );
}
