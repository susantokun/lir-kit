import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  Field,
  FieldDescription,
  FieldGroup,
  FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { ApiError, api, notify, t } from './adapters';
import { NoticeDialog } from './shell/notice-dialog';

type Template = {
  custom: { subject: string; body: string };
  defaults: { subject: string; body: string };
  placeholders: { key: string; label: string }[];
};

/**
 * Wording of the email that carries the sign-in code. The look (header, big code box, footer) is fixed;
 * subject and text can be rewritten, with placeholders such as {kode} and {nama}.
 */
export function LoginCodeEmailCard() {
  const [data, setData] = useState<Template | null>(null);
  const [subject, setSubject] = useState('');
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);
  const [confirmReset, setConfirmReset] = useState(false);
  const apply = (d: Template) => {
    setData(d);
    setSubject(d.custom.subject || d.defaults.subject);
    setBody(d.custom.body || d.defaults.body);
  };

  const bodyRef = useRef<HTMLTextAreaElement>(null);

  /** Puts a placeholder where the cursor is in the body (over the selection, if any). */
  const insert = (token: string) => {
    const field = bodyRef.current;
    const start = field?.selectionStart ?? body.length;
    const end = field?.selectionEnd ?? start;
    const next = body.slice(0, start) + token + body.slice(end);

    if (next.length > 3000) {
      return;
    }

    setBody(next);
    requestAnimationFrame(() => {
      field?.focus();
      field?.setSelectionRange(start + token.length, start + token.length);
    });
  };

  useEffect(() => {
    api<Template>('/login-code-email')
      .then(apply)
      .catch((e: ApiError) => notify(e.message, true));
  }, []);

  const save = async () => {
    setBusy(true);
    try {
      apply(
        await api<Template>('/login-code-email', {
          method: 'PUT',
          body: { subject, body },
        }),
      );
      notify(t('Template email kode disimpan.'), false);
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setBusy(false);
    }
  };

  const reset = async () => {
    setConfirmReset(false);
    setBusy(true);
    try {
      apply(await api<Template>('/login-code-email', { method: 'DELETE' }));
      notify(t('Template dikembalikan ke teks bawaan.'), false);
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Template email kode masuk')}</CardTitle>
        <CardDescription>
          {t(
            'Tulisan email yang membawa kode masuk. Tampilannya (header, kotak kode, footer) sudah dirapikan; subjek dan isi bisa Anda ubah. Untuk melihat hasilnya, simpan lalu pakai "Kirim email uji" di kartu Email pengirim.',
          )}
        </CardDescription>
      </CardHeader>
      <CardContent>
        {data === null ? (
          <Skeleton className="h-48 w-full" />
        ) : (
          <FieldGroup>
            <Field>
              <FieldLabel htmlFor="code-mail-subject">
                {t('Subjek email')}
              </FieldLabel>
              <Input
                id="code-mail-subject"
                maxLength={200}
                value={subject}
                onChange={(e) => setSubject(e.target.value)}
              />
            </Field>
            <Field>
              <FieldLabel htmlFor="code-mail-body">{t('Isi email')}</FieldLabel>
              <Textarea
                id="code-mail-body"
                ref={bodyRef}
                rows={8}
                maxLength={3000}
                value={body}
                onChange={(e) => setBody(e.target.value)}
              />
              {/* One plain sentence: some projects show this as a tooltip, which lays out mixed content badly. */}
              <FieldDescription>
                {t('Kotak berisi kode ditampilkan otomatis di bawah isi. Pisahkan paragraf dengan baris kosong.')}
              </FieldDescription>
              <div className="flex flex-col gap-2 rounded-lg border bg-muted/30 p-3">
                <p className="text-xs text-muted-foreground">
                  {t('Isian otomatis. Klik untuk menyisipkannya di posisi kursor pada isi email.')}
                </p>
                <ul className="grid gap-2 sm:grid-cols-2">
                  {data.placeholders.map((p) => (
                    <li key={p.key}>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-auto w-full justify-start gap-2 bg-card py-1.5 text-left whitespace-normal"
                        disabled={busy}
                        onClick={() => insert(`{${p.key}}`)}
                      >
                        <code className="shrink-0 rounded bg-muted px-1.5 py-0.5 text-xs font-medium">
                          {`{${p.key}}`}
                        </code>
                        <span className="text-xs font-normal text-muted-foreground">{p.label}</span>
                      </Button>
                    </li>
                  ))}
                </ul>
              </div>
            </Field>

            <div className="flex flex-wrap gap-2">
              <Button onClick={save} disabled={busy}>
                {busy && <Spinner data-icon="inline-start" />}
                {t('Simpan template')}
              </Button>
              <Button
                variant="outline"
                onClick={() => setConfirmReset(true)}
                disabled={busy || (!data.custom.subject && !data.custom.body)}
              >
                {t('Kembalikan ke bawaan')}
              </Button>
            </div>
          </FieldGroup>
        )}
      </CardContent>
      <NoticeDialog
        open={confirmReset}
        tone="warning"
        title={t('Kembalikan template ke bawaan?')}
        description={t('Subjek dan isi email yang sudah Anda ubah akan diganti dengan teks bawaan.')}
        confirmLabel={t('Ya, kembalikan')}
        onConfirm={reset}
        onCancel={() => setConfirmReset(false)}
      />
    </Card>
  );
}
