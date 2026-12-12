import { router } from '@inertiajs/react';
import {
  BellIcon,
  BellOffIcon,
  CheckCheckIcon,
  CircleCheckIcon,
  CircleXIcon,
  CreditCardIcon,
  KeyRoundIcon,
  MailIcon,
  ShieldAlertIcon,
  UsersIcon,
  type LucideIcon,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '../ui/popover';
import { cn } from '@/lib/utils';
import { api, t } from '../adapters';
import { timeAgo } from '../time-ago';
import { TONES, type Tone } from '../tones';

type Notice = {
  id: string;
  type: string;
  title: string;
  message: string | null;
  url: string | null;
  read: boolean;
  created_at: string;
};

const LOOKS: Record<string, { icon: LucideIcon; tone: Tone }> = {
  approved: { icon: CircleCheckIcon, tone: 'success' },
  rejected: { icon: CircleXIcon, tone: 'danger' },
  subscription: { icon: CreditCardIcon, tone: 'warning' },
  license: { icon: KeyRoundIcon, tone: 'warning' },
  security: { icon: ShieldAlertIcon, tone: 'danger' },
  invitation: { icon: MailIcon, tone: 'primary' },
  membership: { icon: UsersIcon, tone: 'accent' },
};

const FALLBACK = { icon: BellIcon, tone: 'neutral' as Tone };

/**
 * Bentuk minimal Laravel Echo yang dipakai lonceng. Kit tidak memasang `laravel-echo`/`pusher-js`; proyek yang
 * menyalakan realtime membuat `window.Echo` sendiri (docs/REFERENSI.md, "Notifikasi").
 */
type EchoLike = {
  private: (channel: string) => { listen: (event: string, handler: () => void) => void };
  leave: (channel: string) => void;
};

/** Nama event dari `Lir\Kit\Services\Realtime::EVENT`. Titik di depan = nama lengkap, bukan nama kelas PHP. */
const NOTICE_EVENT = '.notice.sent';

/** Seberapa sering lonceng bertanya lagi, dan berapa lama setelah tanda terakhir orangnya ada. */
const EVERY = 60_000;
const IDLE_AFTER = 5 * 60_000;

/**
 * Lonceng di bilah atas: jumlah belum dibaca dan pemberitahuan terbaru. Berikan ke `headerActions` AppShell.
 * Berhenti bertanya saat tidak ada orang di layar, agar tab yang terbuka tidak menjaga sesi hidup selamanya.
 */
export function NotificationBell() {
  const [notices, setNotices] = useState<Notice[]>([]);
  const [unread, setUnread] = useState(0);
  // Kanal privat dari server; null selama realtime mati, dan lonceng memakai polling.
  const [channel, setChannel] = useState<string | null>(null);
  const [open, setOpen] = useState(false);
  const seen = useRef(Date.now());

  const load = useCallback(async () => {
    try {
      const result = await api<{ unread: number; data: Notice[]; channel?: string | null }>('/notifications');
      setNotices(result.data);
      setUnread(result.unread);
      setChannel(result.channel ?? null);
    } catch {
      /* Pemberitahuan hanya pelengkap: tidak perlu dilaporkan bila gagal diambil. */
    }
  }, []);

  useEffect(() => {
    void load();

    const here = () => {
      seen.current = Date.now();
    };
    const signs = ['pointerdown', 'pointermove', 'keydown'] as const;
    signs.forEach((sign) => window.addEventListener(sign, here, { passive: true }));

    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible' && Date.now() - seen.current < IDLE_AFTER) {
        void load();
      }
    }, EVERY);
    // Perpindahan halaman sering memunculkan pemberitahuan baru.
    const stop = router.on('success', () => void load());

    return () => {
      signs.forEach((sign) => window.removeEventListener(sign, here));
      window.clearInterval(timer);
      stop();
    };
  }, [load]);

  /*
   * Realtime (Laravel Reverb): server hanya mengabarkan bahwa ada yang baru, daftarnya tetap diambil dari
   * /notifications supaya teksnya dalam bahasa pembaca dan status terbaca tidak basi. Tanpa `window.Echo` — atau saat
   * proyek mematikan realtime — polling di atas yang bekerja.
   */
  useEffect(() => {
    const echo = (window as unknown as { Echo?: EchoLike }).Echo;

    if (!echo || channel === null) {
      return;
    }

    echo.private(channel).listen(NOTICE_EVENT, () => void load());

    return () => echo.leave(channel);
  }, [channel, load]);

  const markAll = async () => {
    await api('/notifications/read', { method: 'POST', body: {} }).catch(() => undefined);
    await load();
  };

  const openNotice = async (notice: Notice) => {
    if (!notice.read) {
      await api(`/notifications/read/${notice.id}`, { method: 'POST', body: {} }).catch(() => undefined);
      await load();
    }

    if (!notice.url) {
      return;
    }

    setOpen(false);

    if (notice.url.startsWith('/')) {
      router.visit(notice.url);
    } else {
      window.location.assign(notice.url);
    }
  };

  return (
    <Popover
      open={open}
      onOpenChange={(next) => {
        setOpen(next);

        if (next) {
          void load();
        }
      }}
    >
      <PopoverTrigger
        render={
          <Button
            variant="ghost"
            size="icon"
            aria-label={t('Notifikasi ({unread} belum dibaca)', { unread })}
            className="relative"
          />
        }
      >
        <BellIcon />
        {unread > 0 && (
          <Badge variant="destructive" className="absolute -top-1 -right-1 h-4 min-w-4 px-1 text-[10px]">
            {unread > 99 ? '99+' : unread}
          </Badge>
        )}
      </PopoverTrigger>
      <PopoverContent align="end" className="w-[min(26rem,calc(100vw-2rem))] gap-0 p-0">
        <div className="flex items-center gap-2 border-b px-4 py-3">
          <div className="flex flex-1 flex-col">
            <span className="font-semibold">{t('Notifikasi')}</span>
            <span className="text-xs text-muted-foreground">
              {unread > 0 ? t('{unread} belum dibaca', { unread }) : t('Semua sudah dibaca')}
            </span>
          </div>
          {unread > 0 && (
            <Button variant="ghost" size="sm" onClick={() => void markAll()}>
              <CheckCheckIcon data-icon="inline-start" />
              {t('Tandai dibaca')}
            </Button>
          )}
        </div>
        <div className="max-h-96 overflow-y-auto">
          {notices.length === 0 ? (
            <div className="flex flex-col items-center gap-2 px-4 py-10 text-center text-muted-foreground">
              <BellOffIcon className="size-8" />
              <p className="text-sm">{t('Belum ada notifikasi.')}</p>
            </div>
          ) : (
            <ul className="divide-y">
              {notices.map((notice) => {
                const { icon: Icon, tone } = LOOKS[notice.type] ?? FALLBACK;

                return (
                  <li key={notice.id}>
                    <button
                      type="button"
                      onClick={() => void openNotice(notice)}
                      className={cn(
                        'flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none',
                        !notice.read && 'bg-primary/5',
                      )}
                    >
                      <span className={cn('mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg', TONES[tone])}>
                        <Icon className="size-4" />
                      </span>
                      <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span className="flex items-center gap-2">
                          <span className={cn('truncate text-sm', notice.read ? 'font-medium' : 'font-semibold')}>
                            {notice.title}
                          </span>
                          <span className="ml-auto shrink-0 text-xs text-muted-foreground">{timeAgo(notice.created_at)}</span>
                        </span>
                        {notice.message && (
                          <span className="line-clamp-3 text-sm text-muted-foreground">{notice.message}</span>
                        )}
                      </span>
                      {!notice.read && (
                        <span aria-label={t('Belum dibaca')} className="mt-2 size-2 shrink-0 rounded-full bg-primary" />
                      )}
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}
