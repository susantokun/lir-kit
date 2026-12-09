import {
    ActivityIcon, AlertTriangleIcon, BanknoteIcon, CheckCircle2Icon, PencilIcon, PlusCircleIcon, ShieldCheckIcon, ShoppingCartIcon,
    TargetIcon, Trash2Icon, TrophyIcon, type LucideIcon,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { AreaChart, BarChart, CHART_COLORS, DonutChart, Heatmap, HorizontalBars, Legend, RingGauge } from '@/lir-kit/charts';
import { ArrangeLayoutButton, DashboardGrid, type GridCard } from '@/lir-kit/dashboard-grid';
import { DateRangePicker } from '@/lir-kit/date-range-picker';
import { SummaryCard } from '@/lir-kit/summary-card';
import { SystemStatusWidget } from '@/lir-kit/system-status-widget';
import { Badge } from '@/lir-kit/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/lir-kit/ui/card';
import { ACTIVITIES, CATEGORIES, daysBetween, isoDate, rupiah, rupiahFull, salesBetween, thisMonth, type Sale } from '@/lib/dummy';
import AppLayout from '@/layouts/app-layout';
import { PageHeader } from '@/lir-kit/layouts/page-header';

/** Ikon dan warna baris aktivitas, menurut jenis aksinya. */
function tone(code: string): { icon: LucideIcon; style: string } {
    if (/^(hapus|reset|tolak)/.test(code)) {
        return { icon: Trash2Icon, style: 'bg-rose-500/15 text-rose-600 dark:text-rose-400' };
    }

    if (/^(tambah|buat|setujui)/.test(code)) {
        return { icon: PlusCircleIcon, style: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' };
    }

    if (/^(ubah|koreksi)/.test(code)) {
        return { icon: PencilIcon, style: 'bg-amber-500/15 text-amber-600 dark:text-amber-400' };
    }

    if (/(ekspor|masuk)/.test(code)) {
        return { icon: ShieldCheckIcon, style: 'bg-violet-500/15 text-violet-600 dark:text-violet-400' };
    }

    return { icon: ActivityIcon, style: 'bg-sky-500/15 text-sky-600 dark:text-sky-400' };
}

const STAGES = ['Pesanan masuk', 'Pembayaran', 'Pengemasan', 'Pengiriman', 'Selesai'];
const DAYS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const HOURS = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const STATUS_STYLE: Record<string, string> = {
    Selesai: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    Diproses: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    Dikirim: 'bg-violet-500/15 text-violet-700 dark:text-violet-400',
    Dibatalkan: 'bg-rose-500/15 text-rose-700 dark:text-rose-400',
};

/** Periode sepanjang yang dipilih, tepat sebelum periode itu: pembanding untuk persentase naik/turun. */
function previousRange(from: string, to: string) {
    const length = daysBetween(from, to).length;
    const end = new Date(`${from}T00:00:00`);
    end.setDate(end.getDate() - 1);
    const start = new Date(end);
    start.setDate(start.getDate() - (length - 1));

    return { from: isoDate(start), to: isoDate(end) };
}

const change = (now: number, before: number) => (before === 0 ? null : ((now - before) / before) * 100);

/** Beranda pengganti: angka penjualan karangan agar tampilan dan animasinya terlihat. Bagian "Status sistem" memakai data nyata. */
export default function Dashboard() {
    const [range, setRange] = useState(thisMonth);
    const [arranging, setArranging] = useState(false);
    const sales = useMemo(() => salesBetween(range.from, range.to), [range]);
    const days = useMemo(() => daysBetween(range.from, range.to), [range]);
    const before = useMemo(() => {
        const prev = previousRange(range.from, range.to);

        return { range: prev, sales: salesBetween(prev.from, prev.to), days: daysBetween(prev.from, prev.to) };
    }, [range]);
    const base = typeof window === 'undefined' ? '' : window.location.pathname.replace(/\/dashboard$/, '');

    const valid = sales.filter((s) => s.status !== 'Dibatalkan');
    const revenue = valid.reduce((sum, s) => sum + s.amount, 0);
    const validBefore = before.sales.filter((s) => s.status !== 'Dibatalkan');
    const revenueBefore = validBefore.reduce((sum, s) => sum + s.amount, 0);
    const active = sales.filter((s) => s.status === 'Diproses' || s.status === 'Dikirim').length;
    const activeBefore = before.sales.filter((s) => s.status === 'Diproses' || s.status === 'Dikirim').length;
    const cancelled = sales.filter((s) => s.status === 'Dibatalkan').length;
    const done = sales.filter((s) => s.status === 'Selesai').length;
    const doneBefore = before.sales.filter((s) => s.status === 'Selesai').length;
    const customers = new Set(sales.map((s) => s.customer)).size;
    const average = valid.length === 0 ? 0 : revenue / valid.length;
    const target = Math.max(revenueBefore * 1.1, 1);
    const reached = (revenue / target) * 100;

    const perDay = days.map((d) => {
        const rows = sales.filter((s) => s.date === d);

        return { label: `${d.slice(8)}/${d.slice(5, 7)}`, made: rows.length, done: rows.filter((s) => s.status === 'Selesai').length };
    });
    const revenuePerDay = (list: Sale[], dates: string[]) => dates.map((d) => list.filter((s) => s.date === d && s.status !== 'Dibatalkan').reduce((sum, s) => sum + s.amount, 0));
    const trend = revenuePerDay(sales, days);
    const trendBefore = revenuePerDay(before.sales, before.days).slice(0, days.length);
    const statusSlices = [
        { label: 'Selesai', color: CHART_COLORS[1], value: done },
        { label: 'Diproses', color: CHART_COLORS[0], value: sales.filter((s) => s.status === 'Diproses').length },
        { label: 'Dikirim', color: CHART_COLORS[2], value: sales.filter((s) => s.status === 'Dikirim').length },
        { label: 'Dibatalkan', color: 'var(--destructive)', value: cancelled },
    ];
    const perCategory = CATEGORIES.map((c, i) => ({
        label: c,
        value: valid.filter((s) => s.category === c).reduce((sum, s) => sum + s.amount, 0),
        color: CHART_COLORS[i % 5],
        count: valid.filter((s) => s.category === c).length,
    })).sort((a, b) => b.value - a.value);
    const stageCounts = [sales.length, Math.round(sales.length * 0.8), Math.round(sales.length * 0.62), active, done];
    const bestProducts = Object.entries(valid.reduce<Record<string, number>>((acc, s) => ({ ...acc, [s.product]: (acc[s.product] ?? 0) + s.qty }), {}))
        .sort((a, b) => b[1] - a[1])
        .slice(0, 5);
    const topCustomers = Object.entries(valid.reduce<Record<string, number>>((acc, s) => ({ ...acc, [s.customer]: (acc[s.customer] ?? 0) + s.amount }), {}))
        .sort((a, b) => b[1] - a[1])
        .slice(0, 5);
    const heat = DAYS.map((_, dow) => HOURS.map((__, hour) => sales.filter((s) => new Date(`${s.date}T00:00:00`).getDay() === dow && s.hour === hour).length));
    const latest = sales.slice(0, 6);
    const late = Math.round(active / 3);
    const attention = [
        late > 0 && { tone: 'text-amber-600 dark:text-amber-400', text: `${late} pesanan dalam pengiriman melewati estimasi.` },
        cancelled > 3 && { tone: 'text-rose-600 dark:text-rose-400', text: `${cancelled} pesanan dibatalkan; periksa penyebab yang berulang.` },
        reached < 80 && { tone: 'text-sky-600 dark:text-sky-400', text: `Pendapatan baru ${Math.round(reached)}% dari target periode ini.` },
    ].filter(Boolean) as { tone: string; text: string }[];

    const cards: GridCard[] = [
        {
            id: 'revenue',
            title: 'Pendapatan',
            size: 'xs',
            sizes: ['xs', 'sm', 'md'],
            content: (
                <SummaryCard icon={BanknoteIcon} label="Pendapatan" to={revenue} format={rupiah} delta={change(revenue, revenueBefore)} deltaLabel="vs periode lalu" hint={`${valid.length} pesanan tidak dibatalkan`} />
            ),
        },
        {
            id: 'active',
            title: 'Pesanan berjalan',
            size: 'xs',
            sizes: ['xs', 'sm', 'md'],
            content: (
                <SummaryCard icon={ShoppingCartIcon} label="Pesanan berjalan" to={active} delta={change(active, activeBefore)} deltaLabel="vs periode lalu" hint="Diproses atau sedang dikirim" color="violet" />
            ),
        },
        {
            id: 'done',
            title: 'Pesanan selesai',
            size: 'xs',
            sizes: ['xs', 'sm', 'md'],
            content: (
                <SummaryCard icon={CheckCircle2Icon} label="Pesanan selesai" to={done} delta={change(done, doneBefore)} deltaLabel="vs periode lalu" hint={`${customers} pelanggan aktif · rata-rata ${rupiah(average)}`} color="green" />
            ),
        },
        {
            id: 'cancelled',
            title: 'Dibatalkan',
            size: 'xs',
            sizes: ['xs', 'sm', 'md'],
            content: (
                <SummaryCard
                    icon={AlertTriangleIcon}
                    label="Dibatalkan"
                    to={cancelled}
                    hint={cancelled === 0 ? 'Tidak ada pembatalan' : `${((cancelled / Math.max(sales.length, 1)) * 100).toFixed(1)}% dari seluruh pesanan`}
                    color={cancelled > 3 ? 'rose' : 'amber'}
                />
            ),
        },
        {
            id: 'trend',
            title: 'Tren pendapatan',
            size: 'lg',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Tren pendapatan</CardTitle>
                        <CardDescription>Pendapatan harian dibanding periode sebelumnya yang sama panjang.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AreaChart
                            labels={perDay.map((d) => d.label)}
                            series={[
                                { name: 'Periode ini', color: CHART_COLORS[0] },
                                { name: 'Periode sebelumnya', color: CHART_COLORS[3] },
                            ]}
                            values={[trend.map((v) => Math.round(v / 1000)), trendBefore.map((v) => Math.round(v / 1000))]}
                            format={(v) => `Rp ${v.toLocaleString('id-ID')} rb`}
                        />
                        <p className="mt-2 text-xs text-muted-foreground">Dalam ribuan rupiah. Total periode ini {rupiahFull(revenue)}.</p>
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'target',
            title: 'Target periode ini',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <TargetIcon className="size-4" />
                            Target periode ini
                        </CardTitle>
                        <CardDescription>Target: 10% di atas periode sebelumnya.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col items-center gap-3">
                        <RingGauge value={reached} color={reached >= 100 ? CHART_COLORS[1] : CHART_COLORS[0]} caption="tercapai" size={150} />
                        <div className="grid w-full grid-cols-2 gap-2 text-center text-sm">
                            <div className="rounded-lg bg-muted/50 p-2">
                                <div className="text-xs text-muted-foreground">Capaian</div>
                                <div className="font-semibold tabular-nums">{rupiah(revenue)}</div>
                            </div>
                            <div className="rounded-lg bg-muted/50 p-2">
                                <div className="text-xs text-muted-foreground">Target</div>
                                <div className="font-semibold tabular-nums">{rupiah(target)}</div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'activity',
            title: 'Aktivitas harian',
            size: 'lg',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Aktivitas {days.length} hari</CardTitle>
                        <CardDescription>Pesanan yang dibuat dan yang selesai pada periode ini.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <BarChart
                            labels={perDay.map((d) => d.label)}
                            series={[
                                { name: 'Dibuat', color: CHART_COLORS[0] },
                                { name: 'Selesai', color: CHART_COLORS[1] },
                            ]}
                            values={[perDay.map((d) => d.made), perDay.map((d) => d.done)]}
                        />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'status',
            title: 'Status pesanan',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Status pesanan</CardTitle>
                        <CardDescription>Sebaran pesanan pada periode ini.</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        <DonutChart slices={statusSlices} caption="pesanan" />
                        <Legend items={statusSlices.map((s) => ({ label: s.label, color: s.color, value: s.value }))} />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'stages',
            title: 'Antrean per tahap',
            size: 'lg',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Antrean per tahap</CardTitle>
                        <CardDescription>Berapa pesanan yang sampai di tiap tahap.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul className="grid gap-3 sm:grid-cols-5">
                            {STAGES.map((label, i) => (
                                <li key={label} className="flex h-full flex-col gap-1 rounded-lg border p-3 transition-all hover:-translate-y-0.5 hover:border-primary/50 hover:bg-muted/40 hover:shadow-sm">
                                    <span className="text-xs text-muted-foreground">Tahap {i + 1}</span>
                                    <span className="text-2xl font-semibold tabular-nums" style={{ color: CHART_COLORS[i] }}>
                                        {stageCounts[i]}
                                    </span>
                                    <span className="text-sm leading-tight">{label}</span>
                                    {i === 3 && late > 0 && (
                                        <Badge variant="destructive" className="mt-1 w-fit">
                                            {late} terlambat
                                        </Badge>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'categories',
            title: 'Per kategori',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Per kategori</CardTitle>
                        <CardDescription>Pendapatan tiap kategori produk.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <HorizontalBars
                            rows={perCategory.map((c) => ({
                                label: c.label,
                                value: c.value,
                                shown: rupiah(c.value),
                                color: c.color,
                                hint: <span className="text-xs text-muted-foreground">{c.count} pesanan</span>,
                            }))}
                        />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'products',
            title: 'Produk terlaris',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <TrophyIcon className="size-4" />
                            Produk terlaris
                        </CardTitle>
                        <CardDescription>Berdasarkan jumlah unit terjual.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <HorizontalBars color={CHART_COLORS[2]} rows={bestProducts.map(([label, value]) => ({ label, value, shown: `${value} unit` }))} />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'customers',
            title: 'Pelanggan teratas',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Pelanggan teratas</CardTitle>
                        <CardDescription>Berdasarkan nilai pesanan di periode ini.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <HorizontalBars color={CHART_COLORS[4]} rows={topCustomers.map(([label, value]) => ({ label, value, shown: rupiah(value) }))} />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'heatmap',
            title: 'Jam tersibuk',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Jam tersibuk</CardTitle>
                        <CardDescription>Pesanan menurut hari dan jam.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Heatmap rows={DAYS} columns={HOURS} values={heat} color={CHART_COLORS[0]} />
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'latest',
            title: 'Pesanan terbaru',
            size: 'lg',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Pesanan terbaru</CardTitle>
                        <CardDescription>Enam pesanan terakhir pada periode ini.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul key={`${range.from}${range.to}`} className="flex flex-col divide-y">
                            {latest.map((s, i) => (
                                <li
                                    key={s.id}
                                    className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0 motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-left-2 motion-safe:fill-mode-backwards"
                                    style={{ animationDelay: `${i * 60}ms` }}
                                >
                                    <div className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate text-sm font-medium">{s.customer}</span>
                                        <span className="truncate text-xs text-muted-foreground">
                                            {s.id} · {s.product} × {s.qty}
                                        </span>
                                    </div>
                                    <span className={`rounded-md px-2 py-0.5 text-xs font-medium ${STATUS_STYLE[s.status]}`}>{s.status}</span>
                                    <span className="w-24 shrink-0 text-right text-sm font-semibold tabular-nums">{rupiah(s.amount)}</span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            ),
        },
        { id: 'system', title: 'Status sistem', size: 'sm', content: <SystemStatusWidget healthHref={`${base}/settings/system-health`} queueHref={`${base}/settings/queue-monitor`} /> },
        {
            id: 'attention',
            title: 'Perlu perhatian',
            size: 'sm',
            content: (
                <Card className="h-full">
                    <CardHeader>
                        <CardTitle>Perlu perhatian</CardTitle>
                        <CardDescription>Hal yang sebaiknya dilihat hari ini.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {attention.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Semua berjalan baik.</p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {attention.map((a) => (
                                    <li key={a.text} className={`flex gap-2 text-sm ${a.tone}`}>
                                        <AlertTriangleIcon className="mt-0.5 size-4 shrink-0" />
                                        <span className="text-foreground">{a.text}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            ),
        },
        {
            id: 'log',
            title: 'Aktivitas terbaru',
            size: 'lg',
            content: (
                                <Card>
                <CardHeader>
                    <CardTitle>Aktivitas terbaru</CardTitle>
                    <CardDescription>Apa yang dikerjakan orang di aplikasi ini.</CardDescription>
                </CardHeader>
                <CardContent>
                    <ul className="flex flex-col divide-y">
                        {ACTIVITIES.map((a) => {
                            const { icon: Icon, style } = tone(a.action);

                            return (
                                <li key={a.text} className="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                    <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${style}`}>
                                        <Icon className="size-4" />
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate text-sm font-medium">{a.text}</span>
                                        <span className="text-xs text-muted-foreground">{a.who}</span>
                                    </div>
                                    <span className="shrink-0 text-xs text-muted-foreground">{a.ago}</span>
                                </li>
                            );
                        })}
                    </ul>
                </CardContent>
                                </Card>
            ),
        },
    ];

    return (
        <AppLayout title="Dashboard">
            <PageHeader
                title="Dashboard"
                description="Ringkasan contoh penjualan: angka penjualan di sini data buatan; bagian Status sistem memakai data nyata."
                actions={
                    <>
                        <DateRangePicker from={range.from} to={range.to} apply={{ onApply: setRange, onReset: () => setRange(thisMonth()) }} />
                        <ArrangeLayoutButton editing={arranging} onEditingChange={setArranging} />
                    </>
                }
            />

            <DashboardGrid layoutKey="dashboard" cards={cards} editing={arranging} onEditingChange={setArranging} />
        </AppLayout>
    );
}
