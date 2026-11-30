import { usePage } from '@inertiajs/react';
import { CheckIcon, LanguagesIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { ApiError, api, notify, t } from '../adapters';
import type { KitLocale } from '../i18n';
import { askToSwitch } from './switch-confirm';

/**
 * The language choice: what is on offer and how to change it. `locales` is empty when the app does not share
 * `lirLocale` or there is nothing to choose, and every control below then renders nothing.
 */
export function useLanguage() {
  const { lirLocale } = usePage<{ lirLocale?: KitLocale }>().props;
  const [saving, setSaving] = useState<string | null>(null);
  const available = lirLocale?.available ?? [];

  const apply = async (code: string) => {
    setSaving(code);

    try {
      await api('/locale', { method: 'PUT', body: { locale: code } });
      window.location.reload();
    } catch (e) {
      setSaving(null);
      notify((e as ApiError).message, true);
    }
  };

  const choose = (code: string) => {
    if (code === lirLocale?.current || saving !== null) {
      return;
    }

    askToSwitch({
      title: t('Ganti bahasa ke {name}?', {
        name: available.find((l) => l.code === code)?.label ?? code,
      }),
      description: t(
        'Halaman dimuat ulang. Isian yang belum disimpan akan hilang.',
      ),
      run: () => apply(code),
    });
  };

  return {
    current: lirLocale?.current,
    locales: available.length > 1 ? available : [],
    saving,
    choose,
  };
}

/** The language picker as cards, for the appearance page. The choice is saved on the person's account. */
export function LanguageCard() {
  const { current, locales, saving, choose } = useLanguage();

  if (locales.length === 0) {
    return null;
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Bahasa')}</CardTitle>
        <CardDescription>
          {t('Disimpan di akun Anda dan berlaku di perangkat mana pun Anda masuk.')}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <div
          role="radiogroup"
          aria-label={t('Bahasa')}
          className="grid gap-3 sm:grid-cols-2"
        >
          {locales.map(({ code, label }) => {
            const active = current === code;

            return (
              <button
                key={code}
                type="button"
                role="radio"
                aria-checked={active}
                disabled={saving !== null}
                onClick={() => choose(code)}
                className={`flex items-center gap-2 rounded-lg border p-4 text-left font-medium transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-70 ${active ? 'border-primary ring-1 ring-primary' : ''}`}
              >
                <span lang={code}>{label}</span>
                {saving === code ? (
                  <Spinner className="ml-auto" />
                ) : (
                  active && <CheckIcon className="ml-auto size-4 text-primary" />
                )}
              </button>
            );
          })}
        </div>
      </CardContent>
    </Card>
  );
}

/** A small language button with a menu, for pages without an account menu such as the sign-in pages. */
export function LanguageSwitch({ className }: { className?: string }) {
  const { current, locales, saving, choose } = useLanguage();

  if (locales.length === 0) {
    return null;
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        render={
          <Button
            variant="ghost"
            size="sm"
            aria-label={t('Bahasa')}
            className={className}
          />
        }
      >
        {saving ? <Spinner /> : <LanguagesIcon />}
        {locales.find((l) => l.code === current)?.label ?? t('Bahasa')}
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="min-w-44 p-1">
        {locales.map(({ code, label }) => (
          <DropdownMenuItem key={code} onClick={() => choose(code)}>
            <span lang={code}>{label}</span>
            {code === current && <CheckIcon className="ml-auto" />}
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

/** The same choice as rows of the account menu. */
export function LanguageMenuItems({ className }: { className?: string }) {
  const { current, locales, choose } = useLanguage();

  return (
    <>
      {locales.map(({ code, label }) => (
        <DropdownMenuItem
          key={code}
          className={className}
          onClick={() => choose(code)}
        >
          <LanguagesIcon className="text-muted-foreground" />
          <span lang={code}>{label}</span>
          {code === current && <CheckIcon className="ml-auto text-primary" />}
        </DropdownMenuItem>
      ))}
    </>
  );
}
