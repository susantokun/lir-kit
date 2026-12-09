import { CheckIcon } from 'lucide-react';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '../ui/card';
import { Switch } from '../ui/switch';
import { t } from '../adapters';
import { useAppearance } from '../hooks/use-appearance';
import { useReducedMotion } from '../motion';
import { APPEARANCES, askForAppearance } from './theme-toggle';

const HINT: Record<string, string> = {
  light: t('Latar terang, cocok untuk ruangan yang terang.'),
  dark: t('Latar gelap, nyaman untuk mata di ruangan redup.'),
  system: t('Mengikuti pengaturan perangkat Anda secara otomatis.'),
};

/** Pemilih tema (terang, gelap, sistem) dalam tiga kartu, dan pilihan "Kurangi animasi". Disimpan di browser ini dan di akun. */
export function AppearanceCard() {
  const { appearance, update } = useAppearance();

  return (
    <>
      <Card>
        <CardHeader>
          <CardTitle>{t('Tema')}</CardTitle>
          <CardDescription>{t('Berlaku untuk seluruh halaman aplikasi.')}</CardDescription>
        </CardHeader>
        <CardContent>
          <div
            role="radiogroup"
            aria-label={t('Tema')}
            className="grid gap-3 sm:grid-cols-3"
          >
            {APPEARANCES.map(({ value, label, icon: Icon }) => {
              const active = appearance === value;

              return (
                <button
                  key={value}
                  type="button"
                  role="radio"
                  aria-checked={active}
                  onClick={() => askForAppearance(value, appearance, update)}
                  className={`flex flex-col gap-3 rounded-lg border p-4 text-left transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${active ? 'border-primary ring-1 ring-primary' : ''}`}
                >
                  <span className="flex items-center gap-2 font-medium">
                    <Icon className="size-4" />
                    {label}
                    {active && <CheckIcon className="ml-auto size-4 text-primary" />}
                  </span>
                  <span className="text-sm text-muted-foreground">
                    {HINT[value]}
                  </span>
                </button>
              );
            })}
          </div>
        </CardContent>
      </Card>
      <MotionCard />
    </>
  );
}

/** Saklar "Kurangi animasi": mematikan animasi dan transisi aplikasi untuk orang ini, di perangkat mana pun ia masuk. */
function MotionCard() {
  const { reduce, update } = useReducedMotion();
  const device = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Animasi')}</CardTitle>
        <CardDescription>{t('Gerakan saat halaman dibuka, tema berganti, dan kartu disorot.')}</CardDescription>
      </CardHeader>
      <CardContent>
        <label className="flex cursor-pointer items-start justify-between gap-4">
          <span className="flex flex-col gap-1">
            <span className="font-medium">{t('Kurangi animasi')}</span>
            <span className="text-sm text-muted-foreground">
              {device
                ? t('Perangkat Anda sudah meminta gerakan dikurangi, jadi animasi aplikasi sudah mati.')
                : t('Cocok bila gerakan di layar membuat pusing atau perangkat terasa lambat.')}
            </span>
          </span>
          <Switch checked={reduce || device} disabled={device} onCheckedChange={(checked) => update(checked)} />
        </label>
      </CardContent>
    </Card>
  );
}

