import { router } from '@inertiajs/react';
import { LogOutIcon, type LucideIcon } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '../ui/avatar';
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuSeparator,
} from '../ui/dropdown-menu';
import { t } from '../adapters';
import { LanguageMenuItems, useLanguage } from './language';
import { NoticeDialog } from './notice-dialog';

/** Orang yang masuk, sesuai kebutuhan shell. */
export type ShellUser = {
  name: string;
  email: string;
  avatar?: string | null;
  /** Diisi bila email sudah diverifikasi (bagikan `email_verified_at` di auth.user); kosong = tanpa tanda. */
  email_verified_at?: string | null;
};

/** Tautan di menu akun (Profil, Keamanan, ...). */
export type UserMenuLink = { label: string; href: string; icon: LucideIcon };

export const initials = (name: string) =>
  name
    .split(' ')
    .map((p) => p[0])
    .slice(0, 2)
    .join('')
    .toUpperCase();

/** Baris ringkas untuk menu akun, sama dengan menu lain di aplikasi. */
const ITEM = 'gap-2 rounded-md px-2 py-1.5';

/** Menu akun meminta keluar lewat event ini; LogoutConfirm (dipasang sekali di shell) menampilkan dialognya. */
export const LOGOUT_EVENT = 'lir-kit:confirm-logout';

/** Foto pengguna, atau inisialnya bila tidak ada. */
export function UserAvatar({
  user,
  className,
}: {
  user: Pick<ShellUser, 'name' | 'avatar'> | null;
  className?: string;
}) {
  return (
    <Avatar className={className}>
      {user?.avatar && <AvatarImage src={user.avatar} alt={user.name} />}
      <AvatarFallback className="bg-primary/10 text-primary">
        {initials(user?.name ?? '?')}
      </AvatarFallback>
    </Avatar>
  );
}

/**
 * Isi menu akun, dipakai footer sidebar dan bilah atas agar selalu sama: siapa Anda, halaman Anda (`links`),
 * tambahan (`children`, mis. pengganti bahasa), dan keluar.
 */
export function UserMenuItems({
  user,
  links = [],
  children,
}: {
  user: ShellUser | null;
  links?: UserMenuLink[];
  children?: ReactNode;
}) {
  const hasLanguages = useLanguage().locales.length > 0;

  return (
    <>
      <div className="flex items-center gap-2 px-1 py-1.5">
        <UserAvatar user={user} className="size-8 rounded-lg" />
        <div className="grid min-w-0 flex-1 text-left text-sm leading-tight">
          <span className="truncate font-medium text-foreground">
            {user?.name}
          </span>
          <span className="truncate text-xs text-muted-foreground">
            {user?.email}
          </span>
        </div>
      </div>
      {links.length > 0 && (
        <>
          <DropdownMenuSeparator className="-mx-1" />
          <DropdownMenuGroup>
            {links.map(({ label, href, icon: Icon }) => (
              <DropdownMenuItem
                key={href}
                className={ITEM}
                onClick={() => router.visit(href)}
              >
                <Icon className="text-muted-foreground" />
                {label}
              </DropdownMenuItem>
            ))}
          </DropdownMenuGroup>
        </>
      )}
      {hasLanguages && (
        <>
          <DropdownMenuSeparator className="-mx-1" />
          <DropdownMenuGroup>
            <LanguageMenuItems className={ITEM} />
          </DropdownMenuGroup>
        </>
      )}
      {children && (
        <>
          <DropdownMenuSeparator className="-mx-1" />
          {children}
        </>
      )}
      <DropdownMenuSeparator className="-mx-1" />
      <DropdownMenuItem
        className={ITEM}
        variant="destructive"
        onClick={() => window.dispatchEvent(new Event(LOGOUT_EVENT))}
      >
        <LogOutIcon />
        {t('Keluar')}
      </DropdownMenuItem>
    </>
  );
}

/** Bertanya "keluar?" sebelum mengakhiri sesi, agar klik tak sengaja tidak mengeluarkan siapa pun. */
export function LogoutConfirm({
  appName,
  onLogout = () => router.post('/logout'),
}: {
  appName?: string;
  onLogout?: () => void;
}) {
  const [open, setOpen] = useState(false);

  useEffect(() => {
    const show = () => setOpen(true);
    window.addEventListener(LOGOUT_EVENT, show);

    return () => window.removeEventListener(LOGOUT_EVENT, show);
  }, []);

  return (
    <NoticeDialog
      open={open}
      tone="danger"
      title={appName ? t('Keluar dari {app}?', { app: appName }) : t('Keluar?')}
      description={t(
        'Sesi Anda di perangkat ini akan diakhiri dan Anda perlu masuk lagi.',
      )}
      confirmLabel={t('Ya, keluar')}
      onConfirm={() => {
        setOpen(false);
        onLogout();
      }}
      onCancel={() => setOpen(false)}
      dismissible
    />
  );
}
