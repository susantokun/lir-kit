import {
  ArrowDownIcon,
  ArrowUpIcon,
  ChevronRightIcon,
  ChevronsDownUpIcon,
  ChevronsUpDownIcon,
  EyeIcon,
  EyeOffIcon,
  GripVerticalIcon,
  PencilIcon,
  PlusIcon,
  RotateCcwIcon,
  Trash2Icon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { FormDialog } from './form-dialog';
import { NoticeDialog } from './shell/notice-dialog';
import { PreviewCard } from './preview';
import {
  arrangeNav,
  overridesFromTree,
  visibleNav,
  type ArrGroup,
  type ArrNode,
  type KitNavGroup,
  type KitNavItem,
  type MenuOverride,
} from './menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { MENU_ICONS } from './menu-icons';
import { SaveBar } from './save-bar';
import { TONES } from './tones';
import { cn } from '@/lib/utils';
import { ApiError, api, notify, t } from './adapters';

/** Where an entry sits: the group, then the index at each level below it. */
type Path = number[];

type Draft = {
  /** The folder (or group) the entry goes into, or the entry being edited. */
  parent: Path;
  editing: Path | null;
  kind: 'link' | 'folder';
  title: string;
  url: string;
  newTab: boolean;
  iconName: string | null;
  /** A folder cannot be added on the third level. */
  allowFolder: boolean;
};

const newKey = () =>
  'custom.' +
  Array.from({ length: 8 }, () =>
    'abcdefghijklmnopqrstuvwxyz0123456789'.charAt(
      Math.floor(Math.random() * 36),
    ),
  ).join('');

/** The list of entries (or the group's items) a path points into, as a copy that can be changed. */
function editList(
  tree: ArrGroup[],
  parent: Path,
  change: (list: ArrNode[]) => ArrNode[],
): ArrGroup[] {
  const [g, ...rest] = parent;

  return tree.map((group, gi) => {
    if (gi !== g) return group;

    const apply = (nodes: ArrNode[], path: number[]): ArrNode[] => {
      if (path.length === 0) return change([...nodes]);

      return nodes.map((n, i) =>
        i === path[0]
          ? { ...n, children: apply(n.children ?? [], path.slice(1)) }
          : n,
      );
    };

    return { ...group, items: apply(group.items, rest) };
  });
}

function nodeAt(tree: ArrGroup[], path: Path): ArrNode | undefined {
  let nodes: ArrNode[] | undefined = tree[path[0]]?.items;
  let node: ArrNode | undefined;

  for (const i of path.slice(1)) {
    node = nodes?.[i];
    nodes = node?.children;
  }

  return node;
}

function IconPicker({
  value,
  fallback: Fallback,
  onChange,
}: {
  value: string | null;
  fallback: React.ComponentType<{ className?: string }>;
  onChange: (name: string | null) => void;
}) {
  const Current = value ? MENU_ICONS[value] : Fallback;

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button
            type="button"
            variant="outline"
            size="icon"
            className="size-8 shrink-0"
            aria-label={t('Pilih ikon')}
          />
        }
      >
        <Current />
      </PopoverTrigger>
      <PopoverContent className="w-72">
        <div className="grid grid-cols-8 gap-1">
          {Object.entries(MENU_ICONS).map(([name, Icon]) => (
            <button
              key={name}
              type="button"
              title={name}
              aria-label={name}
              onClick={() => onChange(name)}
              className={cn(
                'flex size-8 items-center justify-center rounded-md hover:bg-accent',
                value === name && 'bg-accent',
              )}
            >
              <Icon className="size-4" />
            </button>
          ))}
        </div>
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="mt-2 w-full"
          onClick={() => onChange(null)}
        >
          {t('Pakai ikon bawaan')}
        </Button>
      </PopoverContent>
    </Popover>
  );
}

/** Drag and drop state shared by the rows: what is being dragged and what it hovers (siblings only). */
type Dnd = {
  dragging: Path | null;
  over: Path | null;
  start: (path: Path) => void;
  enter: (path: Path) => void;
  drop: (path: Path) => void;
  end: () => void;
};

const sameList = (a: Path, b: Path) =>
  a.length === b.length && a.slice(0, -1).every((v, i) => v === b[i]);
const samePath = (a: Path | null, b: Path) =>
  a !== null && a.length === b.length && a.every((v, i) => v === b[i]);

/** The grip that starts a drag; the row only becomes draggable while it is pressed, so its inputs keep text selection. */
function Grip({ onPress }: { onPress: (on: boolean) => void }) {
  return (
    <span
      role="img"
      aria-label={t('Seret untuk mengubah urutan')}
      title={t('Seret untuk mengubah urutan')}
      className="flex size-6 shrink-0 cursor-grab items-center justify-center text-muted-foreground hover:text-foreground active:cursor-grabbing"
      onMouseDown={() => onPress(true)}
      onMouseUp={() => onPress(false)}
    >
      <GripVerticalIcon className="size-4" />
    </span>
  );
}

/** Which sections and folders are open, by key, so they stay open while entries move around. All start closed. */
type Folds = {
  isOpen: (key: string) => boolean;
  toggle: (key: string) => void;
};

/** Opens and closes a section or a folder. */
function FoldButton({
  open,
  name,
  onClick,
}: {
  open: boolean;
  name: string;
  onClick: () => void;
}) {
  return (
    <Button
      type="button"
      variant="ghost"
      size="icon"
      className="size-7 shrink-0"
      aria-expanded={open}
      aria-label={open ? t('Tutup {name}', { name }) : t('Buka {name}', { name })}
      onClick={onClick}
    >
      <ChevronRightIcon
        className={cn('transition-transform duration-200', open && 'rotate-90')}
      />
    </Button>
  );
}

/** A title that reads as text until it is pointed at or edited. */
const TITLE_INPUT =
  'h-8 border-transparent bg-transparent px-2 shadow-none hover:border-input focus-visible:border-ring focus-visible:bg-background dark:bg-transparent';

function PreviewEntry({ item }: { item: KitNavItem }) {
  const Icon = item.icon;

  return (
    <li>
      <span className="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm">
        <Icon className="size-4 shrink-0 text-muted-foreground" />
        <span className="truncate">{item.label}</span>
      </span>
      {item.children && (
        <ul className="ml-4 border-l pl-2">
          {item.children.map((child) => (
            <PreviewEntry key={child.key ?? child.href} item={child} />
          ))}
        </ul>
      )}
    </li>
  );
}

/** The sidebar as it will look once saved: hidden entries and empty folders are gone. */
function SidebarPreview({ tree }: { tree: ArrGroup[] }) {
  const groups = visibleNav(tree);

  return (
    <PreviewCard
      title={t('Menu samping')}
      description={t('Mengikuti susunan di kiri. Baru berlaku setelah disimpan.')}
    >
      <nav
        aria-label={t('Pratinjau menu samping')}
        className="max-h-[60vh] overflow-y-auto rounded-xl border bg-card p-2 @5xl:max-h-[calc(100dvh-14rem)]"
      >
        {groups.length === 0 && (
          <p className="px-2 py-4 text-center text-sm text-muted-foreground">
            {t('Tidak ada menu yang tampil.')}
          </p>
        )}
        {groups.map((group) => (
          <div key={group.key} className="py-1.5">
            <p className="truncate px-2 pb-1 text-xs font-medium text-muted-foreground">
              {group.label}
            </p>
            <ul>
              {group.items.map((item) => (
                <PreviewEntry key={item.key ?? item.href} item={item} />
              ))}
            </ul>
          </div>
        ))}
      </nav>
    </PreviewCard>
  );
}

/** Everything hidden, at every level. */
const countHidden = (nodes: ArrNode[]): number =>
  nodes.reduce((sum, node) => sum + (node.hidden ? 1 : 0) + countHidden(node.children ?? []), 0);

/** How many entries sit inside, at every level. */
const countEntries = (nodes: ArrNode[]): number =>
  nodes.reduce((sum, node) => sum + 1 + countEntries(node.children ?? []), 0);

/** The keys of everything that can be opened: every section, and every folder inside it. */
function foldableKeys(tree: ArrGroup[]): string[] {
  const folders = (nodes: ArrNode[]): string[] =>
    nodes.flatMap((node) =>
      node.children ? [node.key, ...folders(node.children)] : [],
    );

  return tree.flatMap((group) => [group.key, ...folders(group.items)]);
}

function Row({
  node,
  path,
  index,
  count,
  dnd,
  folds,
  onTitle,
  onIcon,
  onToggle,
  onMove,
  onAdd,
  onEdit,
  onRemove,
}: {
  node: ArrNode;
  path: Path;
  index: number;
  count: number;
  dnd: Dnd;
  folds: Folds;
  onTitle: (path: Path, title: string) => void;
  onIcon: (path: Path, icon: string | null) => void;
  onToggle: (path: Path) => void;
  onMove: (path: Path, delta: -1 | 1) => void;
  onAdd: (path: Path) => void;
  onEdit: (path: Path) => void;
  onRemove: (path: Path) => void;
}) {
  const isFolder = node.children !== undefined;
  const open = isFolder && folds.isOpen(node.key);
  const depth = path.length;
  const [armed, setArmed] = useState(false);
  const [confirmRemove, setConfirmRemove] = useState(false);
  const canDrop = dnd.dragging !== null && sameList(dnd.dragging, path) && !samePath(dnd.dragging, path);

  return (
    <div className="flex flex-col gap-1">
      <div
        draggable={armed}
        onDragStart={(e) => {
          e.stopPropagation();
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', node.key);
          dnd.start(path);
        }}
        onDragEnd={() => {
          setArmed(false);
          dnd.end();
        }}
        onDragOver={(e) => {
          if (canDrop) {
            e.preventDefault();
            e.stopPropagation();
            dnd.enter(path);
          }
        }}
        onDrop={(e) => {
          if (canDrop) {
            e.preventDefault();
            e.stopPropagation();
            dnd.drop(path);
          }
        }}
        className={cn(
          'group/row flex flex-wrap items-center gap-1.5 rounded-lg border bg-card py-1 pr-1.5 pl-1 transition-colors hover:border-ring/40 hover:bg-muted/30',
          node.hidden && 'border-dashed bg-muted/40',
          samePath(dnd.dragging, path) && 'opacity-40',
          canDrop && samePath(dnd.over, path) && 'ring-2 ring-primary',
        )}
      >
        <Grip onPress={setArmed} />
        {isFolder ? (
          <FoldButton
            open={open}
            name={node.label}
            onClick={() => folds.toggle(node.key)}
          />
        ) : (
          // Keeps the icons of pages and folders in one column.
          <span aria-hidden className="size-7 shrink-0" />
        )}
        <IconPicker
          value={node.iconName}
          fallback={node.icon}
          onChange={(name) => onIcon(path, name)}
        />
        <Input
          aria-label={t('Judul menu')}
          className={cn(TITLE_INPUT, 'min-w-32 flex-1', node.hidden && 'text-muted-foreground')}
          maxLength={60}
          placeholder={node.defaultLabel}
          value={node.label}
          disabled={node.custom && node.kind === 'link'}
          onChange={(e) => onTitle(path, e.target.value)}
        />
        {!isFolder && (
          <code className="hidden max-w-56 truncate rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground @2xl:inline">
            {node.href}
          </code>
        )}
        {isFolder && (
          <Badge variant="outline">
            {t('Folder')} · {countEntries(node.children ?? [])}
          </Badge>
        )}
        {node.custom && <Badge variant="secondary">{t('Buatan sendiri')}</Badge>}
        {node.hidden && (
          <Badge variant="outline" className={TONES.warning}>
            {t('Tersembunyi')}
          </Badge>
        )}
        <div className="ml-auto flex items-center text-muted-foreground">
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            aria-label={t('Naikkan')}
            title={t('Naikkan')}
            disabled={index === 0}
            onClick={() => onMove(path, -1)}
          >
            <ArrowUpIcon />
          </Button>
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            aria-label={t('Turunkan')}
            title={t('Turunkan')}
            disabled={index === count - 1}
            onClick={() => onMove(path, 1)}
          >
            <ArrowDownIcon />
          </Button>
          <span aria-hidden className="mx-1 h-4 w-px bg-border" />
          {isFolder && depth < 4 && (
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              aria-label={t('Tambah menu di dalam folder')}
              title={t('Tambah menu di dalam folder')}
              onClick={() => onAdd(path)}
            >
              <PlusIcon />
            </Button>
          )}
          {node.custom && (
            <>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                aria-label={t('Ubah')}
                title={t('Ubah')}
                onClick={() => onEdit(path)}
              >
                <PencilIcon />
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="hover:text-destructive"
                aria-label={t('Hapus')}
                title={t('Hapus')}
                onClick={() => setConfirmRemove(true)}
              >
                <Trash2Icon />
              </Button>
            </>
          )}
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            disabled={node.locked}
            title={
              node.locked
                ? t('Menu ini tidak bisa disembunyikan.')
                : node.hidden
                  ? t('Tampilkan')
                  : t('Sembunyikan')
            }
            aria-label={node.hidden ? t('Tampilkan') : t('Sembunyikan')}
            onClick={() => onToggle(path)}
          >
            {node.hidden ? <EyeOffIcon /> : <EyeIcon />}
          </Button>
        </div>
      </div>
      <NoticeDialog
        open={confirmRemove}
        tone="danger"
        icon={Trash2Icon}
        title={t('Hapus "{nama}"?', { nama: node.label })}
        description={
          isFolder && (node.children?.length ?? 0) > 0
            ? t('Folder ini dan semua menu di dalamnya akan dihapus dari susunan. Perubahan baru tersimpan saat Anda menekan Simpan.')
            : t('Menu ini akan dihapus dari susunan. Perubahan baru tersimpan saat Anda menekan Simpan.')
        }
        confirmLabel={t('Ya, hapus')}
        onConfirm={() => {
          setConfirmRemove(false);
          onRemove(path);
        }}
        onCancel={() => setConfirmRemove(false)}
      />
      {open && !!node.children?.length && (
        <div className="ml-5 flex flex-col gap-1 border-l-2 pl-3">
          {node.children.map((child, i) => (
            <Row
              key={child.key}
              node={child}
              path={[...path, i]}
              index={i}
              count={node.children!.length}
              dnd={dnd}
              folds={folds}
              onTitle={onTitle}
              onIcon={onIcon}
              onToggle={onToggle}
              onMove={onMove}
              onAdd={onAdd}
              onEdit={onEdit}
              onRemove={onRemove}
            />
          ))}
        </div>
      )}
    </div>
  );
}

/** The keys under every section and folder, in order; '' holds the sections themselves. */
function siblingLists(tree: ArrGroup[]): Map<string, string[]> {
  const lists = new Map<string, string[]>([['', tree.map((g) => g.key)]]);
  const walk = (parent: string, nodes: ArrNode[]) => {
    lists.set(parent, nodes.map((n) => n.key));
    nodes.forEach((n) => n.children && walk(n.key, n.children));
  };

  tree.forEach((g) => walk(g.key, g.items));

  return lists;
}

/** Every key of an arranged menu. */
function keysOf(tree: ArrGroup[]): Set<string> {
  return new Set([...siblingLists(tree).values()].flat());
}

/**
 * The rows to save: the editor's tree, plus what was saved for entries this editor does not show (base left them out
 * for this person), kept as it was. Saving replaces the whole menu, and must not undo what someone else arranged there.
 *
 * With `fullMenu` (the built-in menu with nothing left out), the entries left out also keep their place among the
 * ones shown: in each list, the shown entries take the places they had, in their new order, around the others.
 */
function withUnshown(
  tree: ArrGroup[],
  saved: MenuOverride[],
  base: KitNavGroup[],
  fullMenu?: KitNavGroup[],
): MenuOverride[] {
  const rows = overridesFromTree(tree);
  const shown = new Set(rows.map((row) => row.key));
  const kept = saved
    .filter(
      (o) =>
        !shown.has(o.key) &&
        // Own entries are only missing when the built-in folder or section holding them is not shown.
        (!o.key.startsWith('custom.') ||
          (!!o.parent_key && !o.parent_key.startsWith('custom.') && !shown.has(o.parent_key))),
    )
    .map((o) => ({ ...o }));

  if (!fullMenu) {
    return [...rows, ...kept];
  }

  const full = arrangeNav(fullMenu, saved);
  const offered = keysOf(arrangeNav(base, saved));
  const leftOut = new Set([...keysOf(full)].filter((key) => !offered.has(key)));
  const before = siblingLists(full);
  const rowOf = new Map([...rows, ...kept].map((row) => [row.key, row]));
  const added: MenuOverride[] = [];

  siblingLists(tree).forEach((keys, parent) => {
    const old = before.get(parent) ?? [];

    if (!old.some((key) => leftOut.has(key))) {
      return;
    }

    const next = [...keys];
    const merged: string[] = [];

    old.forEach((key) => {
      if (leftOut.has(key)) {
        merged.push(key);
      } else if (keys.includes(key)) {
        merged.push(next.shift() as string);
      }
    });
    merged.push(...next);

    merged.forEach((key, i) => {
      const row = rowOf.get(key);

      if (row) {
        row.order_column = i;
      } else {
        // Left out and never saved: written now, so it stays where it was.
        added.push({
          key,
          title: null,
          icon: null,
          is_visible: true,
          order_column: i,
          parent_key: null,
          kind: null,
          url: null,
          new_tab: false,
        });
      }
    });
  });

  return [...rows, ...kept, ...added];
}

/**
 * The sidebar editor. Pass your built-in menu (what your own nav code builds with every entry visible) as `base`,
 * and `onSaved` to refresh the menu the sidebar shows (e.g. router.reload({ only: ['menuOverrides'] })).
 * When `base` leaves out entries this person may not arrange, pass the whole built-in menu as `fullMenu`: saving then
 * keeps those entries where they were among the others.
 */
export function MenuEditor({
  base,
  fullMenu,
  onSaved,
}: {
  base: KitNavGroup[];
  fullMenu?: KitNavGroup[];
  onSaved?: () => void;
}) {
  const [overrides, setOverrides] = useState<MenuOverride[] | null>(null);
  const [tree, setTree] = useState<ArrGroup[]>([]);
  const [dirty, setDirty] = useState(false);
  const [saving, setSaving] = useState(false);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [confirmReset, setConfirmReset] = useState(false);
  /** The title typed for a new section; null while the dialog is closed. */
  const [groupTitle, setGroupTitle] = useState<string | null>(null);
  const [removingGroup, setRemovingGroup] = useState<ArrGroup | null>(null);
  const [dragging, setDragging] = useState<Path | null>(null);
  const [over, setOver] = useState<Path | null>(null);
  const [draggingGroup, setDraggingGroup] = useState<number | null>(null);
  const [armedGroup, setArmedGroup] = useState<number | null>(null);
  const [opened, setOpened] = useState<ReadonlySet<string>>(new Set());
  const [overGroup, setOverGroup] = useState<number | null>(null);

  useEffect(() => {
    api<{ items: MenuOverride[] }>('/menu')
      .then((data) => setOverrides(data.items))
      .catch((e: ApiError) => notify(e.message, true));
  }, []);

  useEffect(() => {
    if (overrides) {
      setTree(arrangeNav(base, overrides));
      setDirty(false);
    }
  }, [overrides, base]);

  const change = (next: ArrGroup[]) => {
    setTree(next);
    setDirty(true);
  };

  const open = (...keys: string[]) =>
    setOpened((current) => new Set([...current, ...keys]));
  const folds: Folds = {
    isOpen: (key) => opened.has(key),
    toggle: (key) =>
      setOpened((current) => {
        const next = new Set(current);

        if (!next.delete(key)) {
          next.add(key);
        }

        return next;
      }),
  };
  const foldable = foldableKeys(tree);
  const allOpen = foldable.every((key) => opened.has(key));

  const onTitle = (path: Path, title: string) =>
    change(
      editList(tree, path.slice(0, -1), (list) =>
        list.map((n, i) =>
          i === path[path.length - 1] ? { ...n, label: title } : n,
        ),
      ),
    );
  const onIcon = (path: Path, name: string | null) =>
    change(
      editList(tree, path.slice(0, -1), (list) =>
        list.map((n, i) =>
          i === path[path.length - 1]
            ? {
                ...n,
                iconName: name,
                icon: name ? MENU_ICONS[name] : n.icon,
              }
            : n,
        ),
      ),
    );
  const onToggle = (path: Path) =>
    change(
      editList(tree, path.slice(0, -1), (list) =>
        list.map((n, i) =>
          i === path[path.length - 1] ? { ...n, hidden: !n.hidden } : n,
        ),
      ),
    );
  const onMove = (path: Path, delta: -1 | 1) =>
    change(
      editList(tree, path.slice(0, -1), (list) => {
        const i = path[path.length - 1];
        [list[i], list[i + delta]] = [list[i + delta], list[i]];

        return list;
      }),
    );
  /** Drops the dragged entry where the target is, among the same siblings. */
  const dropOn = (target: Path) => {
    if (dragging && sameList(dragging, target)) {
      const from = dragging[dragging.length - 1];
      const to = target[target.length - 1];

      change(
        editList(tree, dragging.slice(0, -1), (list) => {
          const [moved] = list.splice(from, 1);
          list.splice(to, 0, moved);

          return list;
        }),
      );
    }

    setDragging(null);
    setOver(null);
  };

  const dnd: Dnd = {
    dragging,
    over,
    start: setDragging,
    enter: setOver,
    drop: dropOn,
    end: () => {
      setDragging(null);
      setOver(null);
    },
  };

  const dropGroup = (target: number) => {
    if (draggingGroup !== null && draggingGroup !== target) {
      const next = [...tree];
      const [moved] = next.splice(draggingGroup, 1);
      next.splice(target, 0, moved);
      change(next);
    }

    setDraggingGroup(null);
    setOverGroup(null);
    setArmedGroup(null);
  };

  const onRemove = (path: Path) =>
    change(
      editList(tree, path.slice(0, -1), (list) =>
        list.filter((_, i) => i !== path[path.length - 1]),
      ),
    );

  const submitGroup = () => {
    const title = groupTitle?.trim();

    if (!title) {
      notify(t('Bagian baru harus punya judul.'), true);

      return;
    }

    const key = newKey();

    open(key);
    change([
      ...tree,
      {
        key,
        label: title,
        defaultLabel: title,
        hidden: false,
        custom: true,
        items: [],
      },
    ]);
    setGroupTitle(null);
  };

  const openAdd = (parent: Path) => {
    const container = parent.length === 1 ? tree[parent[0]] : nodeAt(tree, parent);

    if (container) {
      open(container.key);
    }

    setDraft({
      parent,
      editing: null,
      kind: 'link',
      title: '',
      url: '',
      newTab: false,
      iconName: null,
      // The group and a first-level folder take folders; a second-level folder holds only pages.
      allowFolder: parent.length <= 2,
    });
  };

  const openEdit = (path: Path) => {
    const node = nodeAt(tree, path);

    if (!node) return;

    setDraft({
      parent: path.slice(0, -1),
      editing: path,
      kind: node.kind ?? 'link',
      title: node.label,
      url: node.url,
      newTab: node.newTab,
      iconName: node.iconName,
      allowFolder: false,
    });
  };

  const submitDraft = () => {
    if (!draft) return;

    const title = draft.title.trim();

    if (!title) {
      notify(t('Menu buatan sendiri harus punya judul.'), true);

      return;
    }

    if (draft.kind === 'link' && !draft.url.trim()) {
      notify(t('Isi alamat tautan.'), true);

      return;
    }

    const icon = draft.iconName ? MENU_ICONS[draft.iconName] : null;

    if (draft.editing) {
      const last = draft.editing[draft.editing.length - 1];

      change(
        editList(tree, draft.parent, (list) =>
          list.map((n, i) =>
            i === last
              ? {
                  ...n,
                  label: title,
                  url: draft.url.trim(),
                  href: draft.url.trim() || n.href,
                  newTab: draft.newTab,
                  iconName: draft.iconName,
                  icon: icon ?? n.icon,
                }
              : n,
          ),
        ),
      );
    } else {
      const parentNode = nodeAt(tree, draft.parent);
      const added: ArrNode = {
        key: newKey(),
        label: title,
        defaultLabel: title,
        icon: icon ?? MENU_ICONS[draft.kind === 'folder' ? 'Folder' : 'Link'],
        iconName: draft.iconName,
        href: draft.url.trim() || '#',
        custom: true,
        kind: draft.kind,
        url: draft.url.trim(),
        newTab: draft.newTab,
        hidden: false,
        locked: false,
        children: draft.kind === 'folder' ? [] : undefined,
      };

      if (draft.parent.length === 1 || parentNode) {
        if (added.children) {
          open(added.key);
        }

        change(editList(tree, draft.parent, (list) => [...list, added]));
      }
    }

    setDraft(null);
  };

  const save = async () => {
    setSaving(true);
    try {
      const saved = await api<{ items: MenuOverride[] }>('/menu', {
        method: 'PUT',
        body: { items: withUnshown(tree, overrides ?? [], base, fullMenu) },
      });
      setOverrides(saved.items);
      onSaved?.();
      notify(t('Menu disimpan.'), false);
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSaving(false);
    }
  };

  const reset = async () => {
    setSaving(true);
    try {
      const saved = await api<{ items: MenuOverride[] }>('/menu', {
        method: 'DELETE',
      });
      setOverrides(saved.items);
      onSaved?.();
      setConfirmReset(false);
      notify(t('Menu dikembalikan ke susunan bawaan.'), false);
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSaving(false);
    }
  };

  const everything = tree.flatMap((group) => group.items);
  const hiddenCount = countHidden(everything) + tree.filter((group) => group.hidden).length;

  return (
    <>
      <div className="@container">
        {overrides === null ? (
          <Skeleton className="h-96 w-full rounded-xl" />
        ) : (
          <div className="grid items-start gap-6 @5xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="@container flex min-w-0 flex-col gap-3">
              <div className="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-2 pl-3">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                  <span>
                    <strong className="font-semibold text-foreground tabular-nums">{tree.length}</strong>{' '}
                    {t('bagian')}
                  </span>
                  <span>
                    <strong className="font-semibold text-foreground tabular-nums">
                      {countEntries(everything)}
                    </strong>{' '}
                    {t('menu')}
                  </span>
                  <span>
                    <strong className="font-semibold text-foreground tabular-nums">{hiddenCount}</strong>{' '}
                    {t('tersembunyi')}
                  </span>
                </div>
                <div className="ml-auto flex flex-wrap gap-2">
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setOpened(new Set(allOpen ? [] : foldable))}
                  >
                    {allOpen ? (
                      <ChevronsDownUpIcon data-icon="inline-start" />
                    ) : (
                      <ChevronsUpDownIcon data-icon="inline-start" />
                    )}
                    {allOpen ? t('Tutup semua') : t('Buka semua')}
                  </Button>
                  <Button type="button" variant="outline" size="sm" onClick={() => setGroupTitle('')}>
                    <PlusIcon data-icon="inline-start" />
                    {t('Tambah bagian')}
                  </Button>
                </div>
              </div>

              {tree.map((group, g) => {
                const expanded = folds.isOpen(group.key);

                return (
                  <Card
                    key={group.key}
                    draggable={armedGroup === g}
                    onDragStart={() => setDraggingGroup(g)}
                    onDragEnd={() => {
                      setDraggingGroup(null);
                      setOverGroup(null);
                      setArmedGroup(null);
                    }}
                    onDragOver={(e) => {
                      if (draggingGroup !== null && draggingGroup !== g) {
                        e.preventDefault();
                        setOverGroup(g);
                      }
                    }}
                    onDrop={(e) => {
                      if (draggingGroup !== null) {
                        e.preventDefault();
                        dropGroup(g);
                      }
                    }}
                    className={cn(
                      'gap-0 overflow-hidden py-0',
                      draggingGroup === g && 'opacity-40',
                      draggingGroup !== null && overGroup === g && draggingGroup !== g && 'ring-2 ring-primary',
                    )}
                  >
                    <div className={cn('flex flex-wrap items-center gap-1.5 py-2 pr-2.5 pl-2', expanded && 'border-b bg-muted/40')}>
                      <Grip onPress={(on) => setArmedGroup(on ? g : null)} />
                      <FoldButton
                        open={expanded}
                        name={group.label}
                        onClick={() => folds.toggle(group.key)}
                      />
                      <Input
                        aria-label={t('Judul bagian')}
                        className={cn(TITLE_INPUT, 'max-w-56 min-w-32 flex-1 font-semibold')}
                        maxLength={60}
                        placeholder={group.defaultLabel}
                        value={group.label}
                        onChange={(e) =>
                          change(tree.map((x, i) => (i === g ? { ...x, label: e.target.value } : x)))
                        }
                      />
                      <Badge variant="secondary" className="tabular-nums">
                        {t('{count} menu', { count: countEntries(group.items) })}
                      </Badge>
                      {group.custom && <Badge variant="outline">{t('Buatan sendiri')}</Badge>}
                      {group.hidden && (
                        <Badge variant="outline" className={TONES.warning}>
                          {t('Tersembunyi')}
                        </Badge>
                      )}
                      <div className="ml-auto flex items-center text-muted-foreground">
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          aria-label={t('Naikkan')}
                          title={t('Naikkan')}
                          disabled={g === 0}
                          onClick={() => {
                            const next = [...tree];
                            [next[g], next[g - 1]] = [next[g - 1], next[g]];
                            change(next);
                          }}
                        >
                          <ArrowUpIcon />
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          aria-label={t('Turunkan')}
                          title={t('Turunkan')}
                          disabled={g === tree.length - 1}
                          onClick={() => {
                            const next = [...tree];
                            [next[g], next[g + 1]] = [next[g + 1], next[g]];
                            change(next);
                          }}
                        >
                          <ArrowDownIcon />
                        </Button>
                        <span aria-hidden className="mx-1 h-4 w-px bg-border" />
                        {group.custom && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            className="hover:text-destructive"
                            aria-label={t('Hapus bagian')}
                            title={t('Hapus bagian')}
                            onClick={() => setRemovingGroup(group)}
                          >
                            <Trash2Icon />
                          </Button>
                        )}
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          aria-label={group.hidden ? t('Tampilkan') : t('Sembunyikan')}
                          title={group.hidden ? t('Tampilkan') : t('Sembunyikan')}
                          onClick={() =>
                            change(tree.map((x, i) => (i === g ? { ...x, hidden: !x.hidden } : x)))
                          }
                        >
                          {group.hidden ? <EyeOffIcon /> : <EyeIcon />}
                        </Button>
                      </div>
                      {/* Closed: what is inside, at a glance; a click opens the section. */}
                      {!expanded && (
                        <button
                          type="button"
                          className="flex w-full flex-wrap items-center gap-1.5 rounded-md pt-1 pr-1 pb-0.5 pl-16 text-left"
                          aria-label={t('Buka {name}', { name: group.label })}
                          onClick={() => folds.toggle(group.key)}
                        >
                          {group.items.map((item) => {
                            const Icon = item.icon;

                            return (
                              <span
                                key={item.key}
                                className={cn(
                                  'flex items-center gap-1.5 rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground',
                                  item.hidden && 'line-through opacity-60',
                                )}
                              >
                                <Icon className="size-3.5" />
                                {item.label}
                              </span>
                            );
                          })}
                          {group.items.length === 0 && (
                            <span className="text-xs text-muted-foreground">
                              {t('Bagian kosong tidak tampil di sidebar.')}
                            </span>
                          )}
                        </button>
                      )}
                    </div>
                    {expanded && (
                      <div className="flex flex-col gap-1 p-3">
                        {group.items.map((item, i) => (
                          <Row
                            key={item.key}
                            node={item}
                            path={[g, i]}
                            index={i}
                            count={group.items.length}
                            dnd={dnd}
                            folds={folds}
                            onTitle={onTitle}
                            onIcon={onIcon}
                            onToggle={onToggle}
                            onMove={onMove}
                            onAdd={openAdd}
                            onEdit={openEdit}
                            onRemove={onRemove}
                          />
                        ))}
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="mt-1 w-full border border-dashed text-muted-foreground"
                          onClick={() => openAdd([g])}
                        >
                          <PlusIcon data-icon="inline-start" />
                          {t('Tambah menu')}
                        </Button>
                      </div>
                    )}
                  </Card>
                );
              })}

              <SaveBar dirty={dirty}>
                <Button
                  variant="outline"
                  disabled={saving}
                  onClick={() => setConfirmReset(true)}
                >
                  <RotateCcwIcon data-icon="inline-start" />
                  {t('Kembalikan ke bawaan')}
                </Button>
                <Button onClick={save} disabled={saving || !dirty}>
                  {saving && <Spinner data-icon="inline-start" />}
                  {t('Simpan menu')}
                </Button>
              </SaveBar>
            </div>

            <div className="@5xl:sticky @5xl:top-18">
              <SidebarPreview tree={tree} />
            </div>
          </div>
        )}
      </div>

      <FormDialog
        open={draft !== null}
        onClose={() => setDraft(null)}
        title={draft?.editing ? t('Ubah menu') : t('Tambah menu')}
        description={t(
          'Menu buatan sendiri tidak terikat hak akses: siapa pun yang melihat menunya bisa membukanya.',
        )}
        submitLabel={draft?.editing ? t('Simpan') : t('Tambah')}
        onSubmit={submitDraft}
      >
        {draft && (
          <>
            {!draft.editing && draft.allowFolder && (
              <Field>
                <FieldLabel>{t('Jenis')}</FieldLabel>
                <div className="flex gap-2">
                  {(['link', 'folder'] as const).map((k) => (
                    <Button
                      key={k}
                      type="button"
                      variant={draft.kind === k ? 'default' : 'outline'}
                      onClick={() => setDraft({ ...draft, kind: k })}
                    >
                      {k === 'link' ? t('Tautan') : t('Folder')}
                    </Button>
                  ))}
                </div>
              </Field>
            )}
            <Field>
              <FieldLabel htmlFor="menu-title">{t('Judul')}</FieldLabel>
              <div className="flex gap-2">
                <IconPicker
                  value={draft.iconName}
                  fallback={
                    MENU_ICONS[draft.kind === 'folder' ? 'Folder' : 'Link']
                  }
                  onChange={(iconName) => setDraft({ ...draft, iconName })}
                />
                <Input
                  id="menu-title"
                  aria-required
                  maxLength={60}
                  autoFocus
                  value={draft.title}
                  onChange={(e) =>
                    setDraft({
                      ...draft,
                      title: e.target.value,
                    })
                  }
                />
              </div>
            </Field>
            {draft.kind === 'link' && (
              <>
                <Field>
                  <FieldLabel htmlFor="menu-url">{t('Alamat')}</FieldLabel>
                  <Input
                    id="menu-url"
                    aria-required
                    placeholder="https://… atau /bundles"
                    value={draft.url}
                    onChange={(e) =>
                      setDraft({
                        ...draft,
                        url: e.target.value,
                      })
                    }
                  />
                </Field>
                <Field orientation="horizontal">
                  <Switch
                    id="menu-new-tab"
                    checked={draft.newTab}
                    onCheckedChange={(newTab) => setDraft({ ...draft, newTab })}
                  />
                  <FieldLabel htmlFor="menu-new-tab">
                    {t('Buka di tab baru')}
                  </FieldLabel>
                </Field>
              </>
            )}
          </>
        )}
      </FormDialog>

      <FormDialog
        open={groupTitle !== null}
        onClose={() => setGroupTitle(null)}
        title={t('Tambah bagian')}
        description={t(
          'Bagian baru diisi dengan tautan dan folder buatan sendiri. Menu bawaan tetap di bagian asalnya.',
        )}
        submitLabel={t('Tambah')}
        onSubmit={submitGroup}
      >
        <Field>
          <FieldLabel htmlFor="menu-group-title">{t('Judul bagian')}</FieldLabel>
          <Input
            id="menu-group-title"
            aria-required
            maxLength={60}
            autoFocus
            value={groupTitle ?? ''}
            onChange={(e) => setGroupTitle(e.target.value)}
          />
        </Field>
      </FormDialog>

      <NoticeDialog
        open={removingGroup !== null}
        tone="danger"
        icon={Trash2Icon}
        title={t('Hapus "{nama}"?', { nama: removingGroup?.label })}
        description={
          (removingGroup?.items.length ?? 0) > 0
            ? t('Bagian ini dan semua menu di dalamnya akan dihapus dari susunan. Perubahan baru tersimpan saat Anda menekan Simpan.')
            : t('Bagian ini akan dihapus dari susunan. Perubahan baru tersimpan saat Anda menekan Simpan.')
        }
        confirmLabel={t('Ya, hapus')}
        onConfirm={() => {
          change(tree.filter((g) => g.key !== removingGroup?.key));
          setRemovingGroup(null);
        }}
        onCancel={() => setRemovingGroup(null)}
      />

      <FormDialog
        open={confirmReset}
        onClose={() => setConfirmReset(false)}
        title={t('Kembalikan menu ke bawaan?')}
        description={t(
          'Semua perubahan judul, ikon, urutan, serta bagian dan menu buatan sendiri akan dihapus.',
        )}
        submitLabel={t('Kembalikan')}
        busy={saving}

        onSubmit={reset}
      >
        <span />
      </FormDialog>
    </>
  );
}
