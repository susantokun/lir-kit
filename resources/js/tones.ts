/**
 * The soft colours the kit uses to say what something means, on badges and icon tiles. Take them from here, so one
 * meaning looks the same on every screen.
 */
export const TONES = {
  success: 'border-transparent bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
  warning: 'border-transparent bg-amber-500/10 text-amber-700 dark:text-amber-400',
  danger: 'border-transparent bg-destructive/10 text-destructive',
  neutral: 'border-transparent bg-muted text-muted-foreground',
  primary: 'border-transparent bg-primary/10 text-primary',
  accent: 'border-violet-500/30 bg-violet-500/10 text-violet-700 dark:text-violet-300',
} as const;

export type Tone = keyof typeof TONES;
