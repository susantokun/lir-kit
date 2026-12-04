import type { ApiError } from '../adapters';
import { t } from '../adapters';

export type Level = 'owner' | 'admin' | 'member';

export type Company = {
  id: string;
  name: string;
  slug: string;
  is_active: boolean;
  is_main: boolean;
  level: Level | null;
  members_count: number;
  can_manage: boolean;
  can_own: boolean;
  can_delete: boolean;
};

export type Listing = { data: Company[]; current: string | null; can_create: boolean };

export type SubscriptionStatus = 'valid' | 'grace' | 'expired';

export type Renewal = {
  id: string;
  company?: string;
  months: number;
  status: 'pending' | 'approved' | 'rejected';
  note: string | null;
  decision_note: string | null;
  requested_at: string;
  decided_at: string | null;
};

export const LEVELS: Level[] = ['owner', 'admin', 'member'];

export const levelLabel = (level: Level) => ({ owner: t('Pemilik'), admin: t('Admin'), member: t('Anggota') })[level];

export const errorText = (e: unknown) => {
  const error = e as ApiError;

  return error.errors ? Object.values(error.errors).flat().join(' ') : error.message;
};

/** "3 bulan", "1 tahun". */
export const termLabel = (months: number) =>
  months % 12 === 0 ? t('{n} tahun', { n: months / 12 }) : t('{n} bulan', { n: months });
