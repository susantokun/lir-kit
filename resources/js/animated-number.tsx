import { useTween } from './use-tween';
import { pageLocale } from './time-ago';

/**
 * Angka yang menghitung naik atau turun ke nilai barunya (dari yang tampil sekarang), dan langsung berganti bagi yang
 * memilih gerakan dikurangi. `format` mengubah angka bulat menjadi teks; bawaannya mengikuti bahasa halaman.
 */
export function AnimatedNumber({
  value,
  format,
  decimals = 0,
  duration = 700,
  initial = 'zero',
}: {
  value: number;
  format?: (n: number) => string;
  decimals?: number;
  duration?: number;
  initial?: 'zero' | 'target';
}) {
  const [shown] = useTween([value], duration, initial);
  const rounded = decimals === 0 ? Math.round(shown) : Number(shown.toFixed(decimals));

  return <>{format ? format(rounded) : rounded.toLocaleString(pageLocale(), { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}</>;
}
