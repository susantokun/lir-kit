import { CrownIcon, ShieldIcon, ShieldOffIcon } from 'lucide-react';
import { Badge } from '../ui/badge';
import { Field, FieldError, FieldLabel } from '../ui/field';
import { t } from '../adapters';
import { SearchSelect } from '../search-select';

/** Peran yang bisa dipilih, dengan hak yang dipegangnya per menu (dari GET /lir-kit/users). */
export type RoleChoice = {
  id: number | string;
  key: string;
  name: string;
  description?: string | null;
  /** Superadmin: memegang semua hak. */
  all?: boolean;
  groups?: { label: string; permissions: string[] }[];
};

/** Satu peran per orang: pilihan peran dan pratinjau apa saja yang dibukanya. */
export function RolePicker({
  roles,
  value,
  onChange,
  error,
}: {
  roles: RoleChoice[];
  value: number | string | null;
  onChange: (id: number | string | null) => void;
  error?: string;
}) {
  const picked = roles.find((role) => String(role.id) === String(value ?? ''));

  return (
    <Field data-invalid={!!error}>
      <FieldLabel htmlFor="u-role">{t('Peran')}</FieldLabel>
      <SearchSelect
        id="u-role"
        ariaLabel={t('Peran')}
        searchPlaceholder={t('Cari peran…')}
        value={picked ? String(picked.id) : ''}
        onChange={(v) => onChange(roles.find((role) => String(role.id) === v)?.id ?? null)}
        options={[{ value: '', label: t('Tanpa peran') }, ...roles.map((role) => ({ value: String(role.id), label: role.name }))]}
      />
      {error && <FieldError>{error}</FieldError>}
      <RolePreview role={picked} />
    </Field>
  );
}

function RolePreview({ role }: { role?: RoleChoice }) {
  const count = role?.groups?.reduce((sum, group) => sum + group.permissions.length, 0) ?? 0;
  const Icon = !role ? ShieldOffIcon : role.all ? CrownIcon : ShieldIcon;

  return (
    <div className="flex flex-col gap-3 rounded-lg border bg-muted/20 p-3">
      <div className="flex items-start gap-3">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
          <Icon className="size-4" />
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <div className="flex items-center justify-between gap-2">
            <span className="text-sm font-medium">{role ? role.name : t('Tanpa peran')}</span>
            {role && (
              <Badge variant="secondary" className="shrink-0">
                {role.all ? t('Semua hak akses') : t('{n} hak akses', { n: count })}
              </Badge>
            )}
          </div>
          <span className="text-xs text-muted-foreground">
            {!role
              ? t('Hanya membuka halaman yang terbuka untuk semua yang masuk, seperti Dashboard dan Akun.')
              : role.all
                ? t('Memegang semua hak akses, termasuk yang ditambahkan nanti.')
                : role.description || t('Peran ini belum punya keterangan.')}
          </span>
        </div>
      </div>
      {role && !role.all && (
        <div className="flex max-h-64 flex-col gap-2.5 overflow-y-auto border-t pt-3">
          {count === 0 ? (
            <span className="text-xs text-muted-foreground">{t('Peran ini belum memegang hak akses apa pun.')}</span>
          ) : (
            role.groups?.map((group) => (
              <div key={group.label} className="flex flex-col gap-1.5">
                <span className="text-xs font-medium text-muted-foreground">{group.label}</span>
                <div className="flex flex-wrap gap-1.5">
                  {group.permissions.map((permission) => (
                    <Badge key={permission} variant="outline" className="h-auto max-w-full shrink font-normal whitespace-normal">
                      {permission}
                    </Badge>
                  ))}
                </div>
              </div>
            ))
          )}
        </div>
      )}
    </div>
  );
}
