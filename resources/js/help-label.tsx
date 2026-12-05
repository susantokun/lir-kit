import type { ComponentProps, ReactNode } from 'react';
import { FieldLabel } from './ui/field';
import { HelpTip } from './ui/help-tip';

export { HelpTip };

/** A field label with its help behind a question-mark icon, so the form stays short. */
export function HelpLabel({
  help,
  ...props
}: ComponentProps<typeof FieldLabel> & { help?: ReactNode }) {
  return (
    <div className="flex items-center gap-1">
      <FieldLabel {...props} />
      {help && <HelpTip className="-my-0.5">{help}</HelpTip>}
    </div>
  );
}
