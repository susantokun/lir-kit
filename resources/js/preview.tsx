import { EyeIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * How the kit marks anything that is only a preview, so it is never mistaken for the real or saved thing. The colour
 * is none of the ready-made theme colours. Every preview takes it from here: change it once, and they all follow.
 */
export const PREVIEW_TONE = {
  /** A dashed outline with a faint wash, for a whole area. */
  frame: 'border-2 border-dashed border-fuchsia-500/60 bg-fuchsia-500/5',
  /** The outline alone, for something small such as a picture. */
  outline: 'border-2 border-dashed border-fuchsia-500',
  badge: 'border-transparent bg-fuchsia-600 text-white',
  dot: 'bg-fuchsia-500',
};

export function PreviewBadge({ className }: { className?: string }) {
  return (
    <Badge className={cn(PREVIEW_TONE.badge, className)}>
      <EyeIcon data-icon="inline-start" />
      {t('Pratinjau')}
    </Badge>
  );
}

/** A card that shows how something will look. What goes inside keeps its real colours. */
export function PreviewCard({
  title,
  description,
  children,
}: {
  title: string;
  description?: string;
  children: ReactNode;
}) {
  return (
    <Card className={cn('ring-0', PREVIEW_TONE.frame)}>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2">
          {title}
          <PreviewBadge />
        </CardTitle>
        {description && <CardDescription>{description}</CardDescription>}
      </CardHeader>
      <CardContent className="flex flex-col gap-4">{children}</CardContent>
    </Card>
  );
}
