import { BookOpenIcon, HistoryIcon, WrenchIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Card, CardContent } from './ui/card';
import { Skeleton } from './ui/skeleton';
import { ApiError, api, notify, t } from './adapters';
import { cn } from '@/lib/utils';

type Topic = { slug: string; title: string; description: string };
type Page = { slug: string; title: string; html: string; toc: { id: string; text: string; level: number }[] };

const ICONS: Record<string, typeof BookOpenIcon> = { panduan: BookOpenIcon, changelog: HistoryIcon };

/** Gaya isi dokumen (tanpa plugin typography): judul, daftar, tabel, kode. */
const PROSE = cn(
  'text-sm leading-relaxed [&_a]:text-primary [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground',
  '[&_code]:rounded [&_code]:bg-muted [&_code]:px-1 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-[0.85em]',
  '[&_h1]:mb-3 [&_h1]:text-2xl [&_h1]:font-semibold [&_h2]:mt-8 [&_h2]:mb-3 [&_h2]:scroll-mt-20 [&_h2]:border-b [&_h2]:pb-1 [&_h2]:text-lg [&_h2]:font-semibold',
  '[&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:scroll-mt-20 [&_h3]:text-base [&_h3]:font-semibold [&_hr]:my-6',
  '[&_li]:my-1 [&_ol]:ml-5 [&_ol]:list-decimal [&_p]:my-3 [&_pre]:my-3 [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-muted [&_pre]:p-3',
  '[&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_table]:my-3 [&_table]:block [&_table]:max-w-full [&_table]:overflow-x-auto [&_table]:text-left [&_td]:border [&_td]:px-2 [&_td]:py-1.5 [&_th]:border [&_th]:bg-muted/50 [&_th]:px-2 [&_th]:py-1.5',
  '[&_ul]:ml-5 [&_ul]:list-disc',
);

/**
 * Pengaturan > Sistem > Dokumentasi: panduan pengguna dan riwayat perubahan yang ikut dalam paket, agar klien bisa
 * membacanya langsung di aplikasi. HTML dibuat server dari berkas markdown paket (tanpa HTML mentah).
 */
export function DocsPanel() {
  const [topics, setTopics] = useState<Topic[] | null>(null);
  const [version, setVersion] = useState('');
  const [slug, setSlug] = useState<string | null>(null);
  const [page, setPage] = useState<Page | null>(null);

  useEffect(() => {
    api<{ version: string; topics: Topic[] }>('/docs')
      .then((payload) => {
        setTopics(payload.topics);
        setVersion(payload.version);
        setSlug(payload.topics[0]?.slug ?? null);
      })
      .catch((e: ApiError) => {
        notify(e.message, true);
        setTopics([]);
      });
  }, []);

  useEffect(() => {
    if (slug === null) {
      return;
    }

    setPage(null);
    api<Page>(`/docs/${slug}`)
      .then(setPage)
      .catch((e: ApiError) => notify(e.message, true));
  }, [slug]);

  if (topics === null) {
    return <Skeleton className="h-96 w-full" />;
  }

  return (
    <div className="grid items-start gap-6 lg:grid-cols-[16rem_1fr]">
      <nav aria-label={t('Dokumentasi')} className="flex flex-col gap-2 lg:sticky lg:top-20 lg:max-h-[calc(100svh-6rem)] lg:overflow-y-auto">
        {version && (
          <div className="flex items-center gap-2 px-1 text-xs text-muted-foreground">
            {t('Versi terpasang')}
            <Badge variant="secondary">{version}</Badge>
          </div>
        )}
        {topics.map((topic) => {
          const Icon = ICONS[topic.slug] ?? WrenchIcon;

          return (
            <Button
              key={topic.slug}
              variant={slug === topic.slug ? 'secondary' : 'ghost'}
              className="h-auto justify-start gap-3 py-2 text-left whitespace-normal"
              aria-current={slug === topic.slug ? 'page' : undefined}
              onClick={() => setSlug(topic.slug)}
            >
              <Icon data-icon="inline-start" />
              <span className="flex flex-col">
                <span className="font-medium">{topic.title}</span>
                <span className="text-xs font-normal text-muted-foreground">{topic.description}</span>
              </span>
            </Button>
          );
        })}
        {page && page.toc.length > 0 && (
          <div className="mt-2 hidden flex-col gap-1 border-l pl-3 lg:flex">
            {page.toc.filter((item) => item.level === 2).map((item) => (
              <a key={item.id} href={`#${item.id}`} className="truncate text-xs text-muted-foreground hover:text-foreground">
                {item.text}
              </a>
            ))}
          </div>
        )}
      </nav>
      <Card>
        <CardContent>
          {page === null ? <Skeleton className="h-96 w-full" /> : <article className={PROSE} dangerouslySetInnerHTML={{ __html: page.html }} />}
        </CardContent>
      </Card>
    </div>
  );
}
