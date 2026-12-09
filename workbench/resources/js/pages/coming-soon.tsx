import { ConstructionIcon } from 'lucide-react';
import { Card, CardContent } from '@/lir-kit/ui/card';
import AppLayout from '@/layouts/app-layout';
import { PageHeader } from '@/lir-kit/layouts/page-header';

/** Halaman yang akan diisi starter di tahap berikutnya (pengguna, peran) atau dibangun aplikasi sendiri (laporan). */
export default function ComingSoon({ title, description }: { title: string; description?: string }) {
    return (
        <AppLayout title={title}>
            <PageHeader title={title} description={description} />
            <Card>
                <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
                    <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <ConstructionIcon className="size-6" />
                    </span>
                    <p className="font-medium">Halaman ini belum ada</p>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        Entri menunya hanya contoh agar sidebar tiga level, breadcrumb, dan pencarian bisa dicoba.
                    </p>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
