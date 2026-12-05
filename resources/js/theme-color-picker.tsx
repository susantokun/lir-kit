import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { t } from './adapters';
import { ColorPicker } from './color-picker';
import { HEX_COLOR, THEME_PRESETS, themeShades } from './theme-color';

/** What is shown for "no color of its own": the neutral look of a fresh install. */
const NEUTRAL = '#262626';

/**
 * Chooses the main color: follow the installation (''), the application's own colors ('default'), a preset, or a
 * "#rrggbb", typed or picked. The browser's color dialog is left out on purpose.
 */
export function ThemeColorPicker({
  value,
  installed,
  invalid,
  onChange,
}: {
  value: string;
  /** The color set at installation, shown on the first choice. */
  installed: string | null;
  invalid?: boolean;
  onChange: (value: string) => void;
}) {
  const [custom, setCustom] = useState(value.startsWith('#') ? value : '');
  const swatch = (color: string | null) =>
    themeShades(color)?.light.color ?? NEUTRAL;

  const choices = [
    { value: '', label: t('Ikuti pemasangan'), color: swatch(installed) },
    { value: 'default', label: t('Netral'), color: NEUTRAL },
    ...Object.entries(THEME_PRESETS).map(([name, { label, light }]) => ({
      value: name,
      label: t(label),
      color: light.color,
    })),
  ];

  return (
    <div className="flex flex-col gap-3">
      <div
        role="radiogroup"
        aria-label={t('Warna utama')}
        className="flex flex-wrap gap-2"
      >
        {choices.map((choice) => {
          const active = value === choice.value;

          return (
            <button
              key={choice.value}
              type="button"
              role="radio"
              aria-checked={active}
              onClick={() => {
                setCustom('');
                onChange(choice.value);
              }}
              className={`flex items-center gap-2 rounded-lg border py-1.5 pr-3 pl-1.5 text-sm transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${active ? 'border-primary ring-1 ring-primary' : ''}`}
            >
              <span
                aria-hidden
                className="flex size-6 items-center justify-center rounded-md text-white"
                style={{ backgroundColor: choice.color }}
              >
                {active && <CheckIcon className="size-4" />}
              </span>
              {choice.label}
            </button>
          );
        })}
      </div>
      <div className="flex items-center gap-2">
        <ColorPicker
          value={custom}
          onChange={(hex) => {
            setCustom(hex);
            onChange(hex);
          }}
        />
        <Input
          className="max-w-48 font-mono"
          aria-label={t('Kode warna sendiri')}
          aria-invalid={invalid}
          placeholder="#1d4ed8"
          maxLength={7}
          spellCheck={false}
          value={custom}
          onChange={(e) => {
            const typed = e.target.value.trim();
            setCustom(typed);

            if (HEX_COLOR.test(typed)) {
              onChange(typed.toLowerCase());
            }
          }}
        />
        <span className="text-sm text-muted-foreground">
          {t('Kode warna sendiri')}
        </span>
      </div>
    </div>
  );
}
