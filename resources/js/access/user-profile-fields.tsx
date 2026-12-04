import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { KIT_API, notify, t } from '../adapters';
import { HelpLabel } from '../help-label';
import { SearchSelect } from '../search-select';
import { UserAvatar } from '../shell/user-menu';

export type UserStatus = 'active' | 'inactive' | 'suspended' | 'banned';

/** Which profile fields this application keeps (config 'lir-kit.profile.enabled' and the columns it has). */
export type ProfileSupport = {
  avatar: boolean;
  birthday: boolean;
  gender: boolean;
  position: boolean;
  biodata: boolean;
  status_reason: boolean;
  suspension: boolean;
};

export type PositionRef = { id: string; name: string; is_active: boolean };

export type ProfileValues = {
  password: string;
  password_confirmation: string;
  birthday: string;
  gender: string;
  position: string;
  biodata: string;
  status_reason: string;
  suspended_until: string;
};

export const EMPTY_PROFILE: ProfileValues = {
  password: '',
  password_confirmation: '',
  birthday: '',
  gender: '',
  position: '',
  biodata: '',
  status_reason: '',
  suspended_until: '',
};

export const statusName = (status: UserStatus) =>
  ({
    active: t('Diaktifkan'),
    inactive: t('Dinonaktifkan'),
    suspended: t('Ditangguhkan'),
    banned: t('Dilarang'),
  })[status];

/** The profile part of the request body: only what this application keeps. */
export function profileBody(values: ProfileValues, support: ProfileSupport, status: UserStatus) {
  return {
    ...(values.password ? { password: values.password, password_confirmation: values.password_confirmation } : {}),
    ...(support.birthday ? { birthday: values.birthday || null } : {}),
    ...(support.gender ? { gender: values.gender || null } : {}),
    ...(support.position ? { position: values.position || null } : {}),
    ...(support.biodata ? { biodata: values.biodata.trim() || null } : {}),
    ...(support.status_reason && status !== 'active' ? { status_reason: values.status_reason.trim() || null } : {}),
    ...(support.suspension && status === 'suspended' ? { suspended_until: values.suspended_until || null } : {}),
  };
}

const xsrf = () => {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

  return match ? decodeURIComponent(match[1]) : '';
};

/** Another person's photo: saved as soon as it is chosen. The file goes as a form, not as JSON. */
export function AvatarField({
  userId,
  name,
  avatar,
  onChanged,
}: {
  userId: string;
  name: string;
  avatar: string | null;
  onChanged: () => void;
}) {
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);

  const send = async (file: File | null) => {
    setBusy(true);
    const body = new FormData();

    if (file) {
      body.set('avatar', file);
    }

    try {
      const response = await fetch(`${KIT_API}/users/${userId}/avatar`, {
        method: file ? 'POST' : 'DELETE',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: file ? body : undefined,
      });
      const data = (await response.json().catch(() => ({}))) as { message?: string };

      if (response.ok) {
        notify(file ? t('Foto diperbarui.') : t('Foto dihapus.'));
        onChanged();
      } else {
        notify(data.message ?? `HTTP ${response.status}`, true);
      }
    } finally {
      setBusy(false);

      if (input.current) {
        input.current.value = '';
      }
    }
  };

  return (
    <div className="flex items-center gap-3">
      <UserAvatar user={{ name, avatar }} className="size-14" />
      <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => input.current?.click()}>
        {t('Ganti avatar')}
      </Button>
      {avatar && (
        <Button type="button" variant="ghost" size="sm" disabled={busy} onClick={() => void send(null)}>
          {t('Hapus')}
        </Button>
      )}
      <input
        ref={input}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        className="hidden"
        onChange={(e) => e.target.files?.[0] && void send(e.target.files[0])}
      />
    </div>
  );
}

type Props = {
  values: ProfileValues;
  support: ProfileSupport;
  errors: Record<string, string[]>;
  onChange: (values: Partial<ProfileValues>) => void;
};

/** Password, birth date, gender, job title and biography; sits inside the two-column grid of the user form. */
export function ProfileFields({
  values,
  support,
  errors,
  onChange,
  positions,
  editing,
  isSelf,
}: Props & { positions: PositionRef[]; editing: boolean; isSelf: boolean }) {
  const error = (key: string) => errors[key]?.[0];

  return (
    <>
      {!isSelf && (
        <>
          <Field data-invalid={!!error('password')}>
            <HelpLabel
              htmlFor="u-new-password"
              help={editing ? t('Kosongkan bila tidak ingin diganti.') : t('Kosongkan bila orangnya membuat sendiri lewat undangan.')}
            >
              {t('Password')}
            </HelpLabel>
            <Input
              id="u-new-password"
              type="password"
              autoComplete="new-password"
              value={values.password}
              aria-invalid={!!error('password')}
              onChange={(e) => onChange({ password: e.target.value })}
            />
            {error('password') && <FieldError>{error('password')}</FieldError>}
          </Field>
          <Field>
            <FieldLabel htmlFor="u-password-confirmation">{t('Konfirmasi Password')}</FieldLabel>
            <Input
              id="u-password-confirmation"
              type="password"
              autoComplete="new-password"
              value={values.password_confirmation}
              onChange={(e) => onChange({ password_confirmation: e.target.value })}
            />
          </Field>
        </>
      )}
      {support.birthday && (
        <Field data-invalid={!!error('birthday')}>
          <FieldLabel htmlFor="u-birthday">{t('Tanggal Lahir')}</FieldLabel>
          <Input
            id="u-birthday"
            type="date"
            value={values.birthday}
            aria-invalid={!!error('birthday')}
            onChange={(e) => onChange({ birthday: e.target.value })}
          />
          {error('birthday') && <FieldError>{error('birthday')}</FieldError>}
        </Field>
      )}
      {support.gender && (
        <Field data-invalid={!!error('gender')}>
          <FieldLabel htmlFor="u-gender">{t('Jenis Kelamin')}</FieldLabel>
          <SearchSelect
            id="u-gender"
            value={values.gender}
            options={[
              { value: '', label: t('Tidak diisi') },
              { value: 'male', label: t('Laki-laki') },
              { value: 'female', label: t('Perempuan') },
            ]}
            onChange={(gender) => onChange({ gender })}
          />
          {error('gender') && <FieldError>{error('gender')}</FieldError>}
        </Field>
      )}
      {support.position && (
        <Field data-invalid={!!error('position')}>
          <FieldLabel htmlFor="u-position">{t('Jabatan')}</FieldLabel>
          <SearchSelect
            id="u-position"
            value={values.position}
            options={[
              { value: '', label: t('Tidak diisi') },
              // A switched-off title stays selectable for whoever already holds it.
              ...positions.filter((p) => p.is_active || p.id === values.position).map((p) => ({ value: p.id, label: p.name })),
            ]}
            onChange={(position) => onChange({ position })}
          />
          {error('position') && <FieldError>{error('position')}</FieldError>}
        </Field>
      )}
      {support.biodata && (
        <Field className="sm:col-span-2" data-invalid={!!error('biodata')}>
          <FieldLabel htmlFor="u-biodata">{t('Biodata')}</FieldLabel>
          <Textarea
            id="u-biodata"
            rows={2}
            maxLength={2000}
            value={values.biodata}
            aria-invalid={!!error('biodata')}
            onChange={(e) => onChange({ biodata: e.target.value })}
          />
          {error('biodata') && <FieldError>{error('biodata')}</FieldError>}
        </Field>
      )}
    </>
  );
}

/** Status, and for anything but active: until when and why. */
export function StatusFields({
  status,
  statuses,
  onStatus,
  values,
  support,
  errors,
  onChange,
  disabled,
}: Props & { status: UserStatus; statuses: UserStatus[]; onStatus: (status: UserStatus) => void; disabled: boolean }) {
  const error = (key: string) => errors[key]?.[0];

  return (
    <>
      <Field data-invalid={!!error('status')}>
        <FieldLabel htmlFor="u-status">{t('Status')}</FieldLabel>
        <SearchSelect
          id="u-status"
          value={status}
          disabled={disabled}
          options={statuses.map((value) => ({ value, label: statusName(value) }))}
          onChange={(value) => onStatus(value as UserStatus)}
        />
        {error('status') && <FieldError>{error('status')}</FieldError>}
      </Field>
      {status === 'suspended' && support.suspension && (
        <Field data-invalid={!!error('suspended_until')}>
          <FieldLabel htmlFor="u-until">{t('Ditangguhkan sampai')}</FieldLabel>
          <Input
            id="u-until"
            type="datetime-local"
            value={values.suspended_until}
            aria-invalid={!!error('suspended_until')}
            onChange={(e) => onChange({ suspended_until: e.target.value })}
          />
          {error('suspended_until') && <FieldError>{error('suspended_until')}</FieldError>}
        </Field>
      )}
      {status !== 'active' && support.status_reason && (
        <Field className="sm:col-span-2" data-invalid={!!error('status_reason')}>
          <FieldLabel htmlFor="u-reason">{t('Alasan')}</FieldLabel>
          <Textarea
            id="u-reason"
            rows={2}
            maxLength={255}
            value={values.status_reason}
            aria-invalid={!!error('status_reason')}
            onChange={(e) => onChange({ status_reason: e.target.value })}
          />
          {error('status_reason') && <FieldError>{error('status_reason')}</FieldError>}
        </Field>
      )}
    </>
  );
}
