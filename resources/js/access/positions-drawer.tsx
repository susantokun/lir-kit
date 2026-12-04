import { PencilIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { ApiError, api, notify, t } from '../adapters';
import { FormDrawer } from '../form-drawer';

type Position = { id: string; code: string | null; name: string; description: string | null; level: number | null; is_active: boolean };
type Form = { id: string | null; name: string; code: string; level: string; is_active: boolean };

const EMPTY: Form = { id: null, name: '', code: '', level: '', is_active: true };

/** The job titles offered on the Pengguna screen. Talks to /lir-kit/positions. */
export function PositionsDrawer({ open, onClose, onChanged }: { open: boolean; onClose: () => void; onChanged: () => void }) {
  const [positions, setPositions] = useState<Position[] | null>(null);
  const [form, setForm] = useState<Form>(EMPTY);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!open) {
      return;
    }

    setForm(EMPTY);
    setErrors({});
    api<{ data: Position[] }>('/positions')
      .then((res) => setPositions(res.data))
      .catch((e: ApiError) => notify(e.message, true));
  }, [open]);

  const send = async (url: string, method: string, body?: unknown) => {
    setBusy(true);
    setErrors({});

    try {
      setPositions((await api<{ data: Position[] }>(url, { method, body })).data);
      setForm(EMPTY);
      onChanged();
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});

      if (!error.errors) {
        notify(error.message, true);
      }
    } finally {
      setBusy(false);
    }
  };

  const save = () => {
    if (form.id === null && form.name.trim() === '') {
      onClose();

      return;
    }

    void send(form.id ? `/positions/${form.id}` : '/positions', form.id ? 'PUT' : 'POST', {
      name: form.name,
      code: form.code.trim() || null,
      level: form.level === '' ? null : Number(form.level),
      is_active: form.is_active,
    });
  };

  return (
    <FormDrawer
      open={open}
      onClose={onClose}
      title={t('Jabatan')}
      description={t('Pilihan jabatan di profil pengguna.')}
      submitLabel={form.id ? t('Simpan') : form.name.trim() === '' ? t('Tutup') : t('Tambah jabatan')}
      busy={busy}
      onSubmit={save}
    >
      {positions === null && <Skeleton className="h-20 w-full" />}
      {positions?.length === 0 && <p className="text-sm text-muted-foreground">{t('Belum ada jabatan.')}</p>}
      <ul className="flex flex-col gap-2">
        {positions?.map((position) => (
          <li key={position.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate text-sm font-medium">{position.name}</span>
            {!position.is_active && <Badge variant="outline">{t('Nonaktif')}</Badge>}
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label={t('Ubah')}
              onClick={() =>
                setForm({
                  id: position.id,
                  name: position.name,
                  code: position.code ?? '',
                  level: position.level?.toString() ?? '',
                  is_active: position.is_active,
                })
              }
            >
              <PencilIcon />
            </Button>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label={t('Hapus')}
              disabled={busy}
              onClick={() => void send(`/positions/${position.id}`, 'DELETE')}
            >
              <Trash2Icon />
            </Button>
          </li>
        ))}
      </ul>
      <Field data-invalid={!!errors.name}>
        <FieldLabel htmlFor="p-name">{form.id ? t('Ubah jabatan') : t('Jabatan baru')}</FieldLabel>
        <Input id="p-name" value={form.name} aria-invalid={!!errors.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
        {errors.name && <FieldError>{errors.name[0]}</FieldError>}
      </Field>
      <div className="grid grid-cols-2 gap-4">
        <Field data-invalid={!!errors.code}>
          <FieldLabel htmlFor="p-code">{t('Kode')}</FieldLabel>
          <Input id="p-code" value={form.code} aria-invalid={!!errors.code} onChange={(e) => setForm({ ...form, code: e.target.value })} />
          {errors.code && <FieldError>{errors.code[0]}</FieldError>}
        </Field>
        <Field data-invalid={!!errors.level}>
          <FieldLabel htmlFor="p-level">{t('Level (1 = tertinggi)')}</FieldLabel>
          <Input
            id="p-level"
            type="number"
            min={1}
            value={form.level}
            aria-invalid={!!errors.level}
            onChange={(e) => setForm({ ...form, level: e.target.value })}
          />
          {errors.level && <FieldError>{errors.level[0]}</FieldError>}
        </Field>
      </div>
      <label className="flex items-center gap-2 text-sm">
        <Checkbox checked={form.is_active} onCheckedChange={(v) => setForm({ ...form, is_active: v === true })} />
        {t('Aktif')}
      </label>
    </FormDrawer>
  );
}
