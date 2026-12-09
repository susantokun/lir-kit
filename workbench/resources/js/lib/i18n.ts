/** Playground menampilkan teks apa adanya (Bahasa Indonesia); aplikasi sungguhan memasang terjemahannya sendiri. */
export function t(
    text: string,
    vars?: Record<string, string | number | null | undefined>,
): string {
    return vars
        ? text.replace(/\{(\w+)\}/g, (_, name: string) => String(vars[name] ?? ''))
        : text;
}
