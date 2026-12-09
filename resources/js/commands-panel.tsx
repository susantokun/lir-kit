import { CheckIcon, ChevronRightIcon, CopyIcon, SearchIcon, ShieldAlertIcon, TerminalIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Alert, AlertDescription } from './ui/alert';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from './ui/collapsible';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from './ui/table';
import { ApiError, api, notify, t } from './adapters';
import { cn } from '@/lib/utils';

type Command = {
  name: string;
  summary: string;
  level: 'aman' | 'ubah' | 'darurat';
  when: string | null;
  example: string;
  arguments: { name: string; description: string; required: boolean; default: string | null }[];
  options: { name: string; description: string; takes_value: boolean; default: string | null }[];
};

type Group = { label: string; commands: Command[] };

const LEVELS: Record<Command['level'], { label: () => string; short: () => string; style: string }> = {
  aman: { label: () => t('Hanya membaca / aman'), short: () => t('Aman'), style: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' },
  ubah: { label: () => t('Mengubah data atau berkas'), short: () => t('Mengubah'), style: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400' },
  darurat: { label: () => t('Darurat'), short: () => t('Darurat'), style: 'border-destructive/30 bg-destructive/10 text-destructive' },
};

function CopyButton({ text, label }: { text: string; label: string }) {
  const [done, setDone] = useState(false);

  return (
    <Button
      type="button"
      variant="ghost"
      size="icon-sm"
      aria-label={label}
      onClick={() =>
        navigator.clipboard
          .writeText(text)
          .then(() => {
            setDone(true);
            setTimeout(() => setDone(false), 1500);
          })
          .catch(() => notify(t('Gagal menyalin.'), true))
      }
    >
      {done ? <CheckIcon /> : <CopyIcon />}
    </Button>
  );
}

function Row({ command }: { command: Command }) {
  const level = LEVELS[command.level] ?? LEVELS.aman;
  const extras = command.arguments.length + command.options.length;

  return (
    <Collapsible>
      <div className="flex items-center gap-1 pr-1.5">
        <CollapsibleTrigger
          nativeButton={false}
          render={<div />}
          className="group/trigger flex min-w-0 flex-1 cursor-pointer items-center gap-3 px-4 py-2.5 text-left outline-none hover:bg-muted/50 focus-visible:bg-muted/50"
        >
          <ChevronRightIcon className="size-4 shrink-0 text-muted-foreground transition-transform duration-200 group-data-[panel-open]/trigger:rotate-90" />
          <code className="shrink-0 rounded-md bg-muted px-1.5 py-0.5 font-mono text-xs font-medium">{command.name}</code>
          <span className="hidden min-w-0 flex-1 truncate text-sm text-muted-foreground sm:block">{command.summary}</span>
          <Badge variant="outline" title={level.label()} className={cn('ml-auto shrink-0 font-normal sm:ml-0', level.style)}>{level.short()}</Badge>
        </CollapsibleTrigger>
        <CopyButton text={command.example} label={t('Salin perintah')} />
      </div>
      <CollapsibleContent>
        <div className="flex flex-col gap-3 border-t bg-muted/20 py-3 pr-4 pl-11 text-sm">
          <p>{command.summary}</p>
          {command.when && (
            <p>
              <span className="font-medium">{t('Kapan dipakai')}: </span>
              <span className="text-muted-foreground">{command.when}</span>
            </p>
          )}
          <div className="flex items-center justify-between gap-2 rounded-md border bg-background py-1 pr-1 pl-3">
            <code className="min-w-0 truncate font-mono text-xs">{command.example}</code>
            <CopyButton text={command.example} label={t('Salin perintah')} />
          </div>
          {extras > 0 && (
            <div className="overflow-x-auto rounded-md border bg-background">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t('Nama')}</TableHead>
                    <TableHead>{t('Keterangan')}</TableHead>
                    <TableHead>{t('Bawaan')}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {command.arguments.map((argument) => (
                    <TableRow key={`a-${argument.name}`}>
                      <TableCell className="font-mono text-xs">
                        {argument.name} <span className="font-sans text-muted-foreground">({argument.required ? t('wajib') : t('argumen')})</span>
                      </TableCell>
                      <TableCell className="whitespace-normal">{argument.description}</TableCell>
                      <TableCell className="font-mono text-xs">{argument.default ?? '-'}</TableCell>
                    </TableRow>
                  ))}
                  {command.options.map((option) => (
                    <TableRow key={`o-${option.name}`}>
                      <TableCell className="font-mono text-xs">
                        {option.name}
                        {option.takes_value && '=...'}
                      </TableCell>
                      <TableCell className="whitespace-normal">{option.description}</TableCell>
                      <TableCell className="font-mono text-xs">{option.default ?? '-'}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </div>
      </CollapsibleContent>
    </Collapsible>
  );
}

/**
 * Pengaturan > Sistem > Perintah Artisan: daftar perintah kit (dan aplikasi) beserta kapan dipakai, contoh, opsi, dan
 * tingkat risikonya. Satu baris per perintah; klik untuk membuka rinciannya. Hanya menjelaskan; tidak ada perintah yang
 * dijalankan dari sini. Khusus superadmin.
 */
export function CommandsPanel() {
  const [groups, setGroups] = useState<Group[] | null>(null);
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState<'semua' | Command['level']>('semua');

  useEffect(() => {
    api<{ groups: Group[] }>('/commands')
      .then((payload) => setGroups(payload.groups))
      .catch((e: ApiError) => {
        notify(e.message, true);
        setGroups([]);
      });
  }, []);

  const shown = useMemo(() => {
    const needle = query.trim().toLowerCase();

    return (groups ?? [])
      .map((group) => ({
        ...group,
        commands: group.commands.filter(
          (c) => (filter === 'semua' || c.level === filter) && (needle === '' || `${c.name} ${c.summary} ${c.when ?? ''}`.toLowerCase().includes(needle)),
        ),
      }))
      .filter((group) => group.commands.length > 0);
  }, [groups, query, filter]);

  if (groups === null) {
    return <Skeleton className="h-96 w-full" />;
  }

  const total = shown.reduce((sum, group) => sum + group.commands.length, 0);

  return (
    <div className="flex flex-col gap-4">
      <Alert>
        <ShieldAlertIcon />
        <AlertDescription>
          {t('Perintah dijalankan di terminal server, bukan dari halaman ini. Halaman ini hanya terlihat oleh superadmin atau peran yang diberi hak oleh superadmin.')}
        </AlertDescription>
      </Alert>
      <div className="flex flex-wrap items-center gap-3">
        <div className="relative min-w-56 flex-1 sm:max-w-xs">
          <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input className="pl-9" placeholder={t('Cari perintah...')} value={query} onChange={(e) => setQuery(e.target.value)} aria-label={t('Cari perintah')} />
        </div>
        <div className="flex flex-wrap gap-1.5" role="group" aria-label={t('Tingkat risiko')}>
          {(['semua', 'aman', 'ubah', 'darurat'] as const).map((item) => (
            <Button key={item} type="button" size="sm" variant={filter === item ? 'secondary' : 'outline'} aria-pressed={filter === item} onClick={() => setFilter(item)}>
              {item === 'semua' ? t('Semua') : LEVELS[item].short()}
            </Button>
          ))}
        </div>
        <span className="text-xs text-muted-foreground sm:ml-auto">{total} {t('perintah')}</span>
      </div>
      {shown.length === 0 && <p className="text-sm text-muted-foreground">{t('Tidak ada perintah yang cocok.')}</p>}
      {shown.map((group) => (
        <section key={group.label} className="overflow-hidden rounded-xl border bg-card">
          <h2 className="flex items-center gap-2 border-b bg-muted/30 px-4 py-2 text-sm font-medium">
            <TerminalIcon className="size-4 text-muted-foreground" />
            {group.label}
            <span className="text-xs font-normal text-muted-foreground">{group.commands.length}</span>
          </h2>
          <div className="divide-y">
            {group.commands.map((command) => (
              <Row key={command.name} command={command} />
            ))}
          </div>
        </section>
      ))}
    </div>
  );
}
