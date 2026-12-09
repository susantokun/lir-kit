import type { ComponentProps, ReactNode } from 'react';
import { FieldLabel } from './ui/field';
import { HelpTip } from './ui/help-tip';

export { HelpTip };

/**
 * Label kolom dengan bantuan di balik ikon tanda tanya, agar form tetap ringkas. Bila kolomnya juga punya
 * FieldDescription, keduanya tampil dalam satu ikon yang sama (lihat FieldLabel).
 */
export function HelpLabel({
  help,
  ...props
}: ComponentProps<typeof FieldLabel> & { help?: ReactNode }) {
  return <FieldLabel {...props} help={help} />;
}
