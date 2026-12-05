import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { api, notify, t } from '../adapters';
import { type Level, errorText, levelLabel } from './shared';

type Found = { id: string; name: string; email: string };

/** Looks an ordinary member up on the server, so a company with thousands of people never lists them all. */
export function PromoteMember({
  companyId,
  levels,
  busy,
  title,
  onPromote,
}: {
  companyId: string;
  levels: readonly Level[];
  busy: boolean;
  title: string;
  onPromote: (member: Found, level: Level) => Promise<boolean>;
}) {
  const [query, setQuery] = useState('');
  const [found, setFound] = useState<Found[] | null>(null);
  const search = query.trim();

  useEffect(() => {
    setFound(null);

    if (search.length < 2) {
      return;
    }

    let stale = false;
    const wait = setTimeout(() => {
      api<{ data: Found[] }>(`/tenants/${companyId}/members?search=${encodeURIComponent(search)}`)
        .then((result) => {
          if (!stale) {
            setFound(result.data);
          }
        })
        .catch((e) => notify(errorText(e), true));
    }, 300);

    return () => {
      stale = true;
      clearTimeout(wait);
    };
  }, [companyId, search]);

  return (
    <div className="flex flex-col gap-3 border-t pt-3">
      <Field>
        <FieldLabel htmlFor="promote-search">{title}</FieldLabel>
        <Input
          id="promote-search"
          type="search"
          autoComplete="off"
          maxLength={100}
          placeholder={t('Cari nama atau email anggota…')}
          value={query}
          onChange={(e) => setQuery(e.target.value)}
        />
        {found?.length === 0 && <FieldDescription>{t('Tidak ada anggota biasa yang cocok.')}</FieldDescription>}
      </Field>
      {!!found?.length && (
        <ul className="flex flex-col gap-2">
          {found.map((member) => (
            <li key={member.id} className="flex flex-wrap items-center gap-2">
              <div className="grid min-w-0 flex-1 leading-tight">
                <span className="truncate text-sm font-medium">{member.name}</span>
                <span className="truncate text-xs text-muted-foreground">{member.email}</span>
              </div>
              {levels
                .filter((level) => level !== 'member')
                .map((level) => (
                  <Button
                    key={level}
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={busy}
                    onClick={() => void onPromote(member, level).then((ok) => ok && setQuery(''))}
                  >
                    {t('Jadikan {level}', { level: levelLabel(level) })}
                  </Button>
                ))}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
