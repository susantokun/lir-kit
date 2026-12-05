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
  /** The following come with the list, for companies the person may manage. */
  owners?: string[];
  contact_email?: string | null;
  logo?: string | null;
  created_at?: string | null;
  subscription?: { expires_at: string | null; status: SubscriptionStatus };
};

export type Listing = { data: Company[]; current: string | null; can_create: boolean };

export type SubscriptionStatus = 'valid' | 'grace' | 'expired';

export type Renewal = {
  id: string;
  company?: string;
  /** The next three come with the requests waiting for a decision. */
  expires_at?: string | null;
  extends_to?: string;
  requester?: string | null;
  months: number;
  status: 'pending' | 'approved' | 'rejected';
  note: string | null;
  decision_note: string | null;
  proof?: { url: string; is_image: boolean } | null;
  requested_at: string;
  decided_at: string | null;
};

export const LEVELS: Level[] = ['owner', 'admin', 'member'];

export const levelLabel = (level: Level) => ({ owner: t('Pemilik'), admin: t('Admin'), member: t('Anggota') })[level];

/** What each level may do with the company; what a person may do in the application follows their roles. */
export const levelHint = (level: Level, withOwners = true) =>
  ({
    owner: t('Semua hak Admin, ditambah menetapkan Pemilik, mengganti slug URL, dan menonaktifkan perusahaan.'),
    admin: withOwners
      ? t('Mengurus data perusahaan, pengguna, dan undangan. Tidak bisa mengubah Pemilik.')
      : t('Mengurus data perusahaan, pengguna, dan undangan.'),
    member: t('Hanya memakai aplikasi di perusahaan ini; menu yang bisa dibuka mengikuti perannya.'),
  })[level];

export const errorText = (e: unknown) => {
  const error = e as ApiError;

  return error.errors ? Object.values(error.errors).flat().join(' ') : error.message;
};

/** "3 bulan", "1 tahun". */
export const termLabel = (months: number) =>
  months % 12 === 0 ? t('{n} tahun', { n: months / 12 }) : t('{n} bulan', { n: months });
