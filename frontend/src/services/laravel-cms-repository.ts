import { apiUrl, laravelRequest } from './laravel-api';

export type CmsSectionKey = 'site' | 'homepage' | 'sidebar' | 'faqs' | 'team' | 'partners';

export type CmsPublicSectionKey = CmsSectionKey | 'terms' | 'entrepreneurship' | 'lessons';

export interface CmsLiveStats {
  mentors: number;
  users: number;
  institutions: number;
  ventures: number;
}

export interface CmsSectionState {
  section: CmsSectionKey;
  draft: unknown | null;
  published: unknown | null;
  published_version: number;
  has_draft: boolean;
  draft_author: string | null;
  draft_updated_at: string | null;
  published_author: string | null;
  published_at: string | null;
}

export interface CmsRevision {
  id: number;
  section: CmsSectionKey;
  version: number;
  summary: string | null;
  created_at: string;
  author: string | null;
}

export interface CmsWorkspaceData {
  sections: Record<CmsSectionKey, CmsSectionState>;
  revisions: CmsRevision[];
  liveStats: CmsLiveStats;
}

export interface CmsMediaAsset {
  id: number;
  uuid: string;
  url: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  width?: number | null;
  height?: number | null;
  alt_text: string;
  folder: string;
  in_site_library?: boolean;
  uploaded_by?: string | null;
  created_at?: string;
}

export interface CmsDocumentPreviewBase {
  uuid: string;
  filename: string;
  extension: string;
  mimeType: string;
  sizeBytes: number;
  embedUrl: string;
  downloadUrl: string;
}

export type CmsDocumentPreviewBlock =
  | { type: 'heading' | 'paragraph' | 'list-item'; text: string }
  | { type: 'table'; rows: string[][] };

export type CmsDocumentPreview =
  | (CmsDocumentPreviewBase & { kind: 'pdf' })
  | (CmsDocumentPreviewBase & { kind: 'image' })
  | (CmsDocumentPreviewBase & {
      kind: 'document';
      blocks: CmsDocumentPreviewBlock[];
      truncated?: boolean;
    })
  | (CmsDocumentPreviewBase & {
      kind: 'slides';
      slides: { number: number; title: string; lines: string[] }[];
      truncated?: boolean;
    })
  | (CmsDocumentPreviewBase & {
      kind: 'spreadsheet';
      sheets: { name: string; rows: string[][] }[];
      truncated?: boolean;
    })
  | (CmsDocumentPreviewBase & {
      kind: 'text';
      format?: 'markdown' | 'plain';
      text: string;
      truncated?: boolean;
    })
  | (CmsDocumentPreviewBase & { kind: 'download'; message: string });

export interface CmsPublicPayload {
  documents: Partial<Record<CmsPublicSectionKey, unknown>>;
  liveStats: CmsLiveStats | null;
}

const CMS_BUST_KEY = 'yerh.cms.bust';

function markCmsPublished(): void {
  try {
    sessionStorage.setItem(CMS_BUST_KEY, String(Date.now()));
  } catch {
    // Ignore storage errors in restricted contexts.
  }
}

function cmsBustQuery(): string {
  try {
    const raw = sessionStorage.getItem(CMS_BUST_KEY);
    if (!raw) return '';
    const ts = Number(raw);
    if (Number.isFinite(ts) && Date.now() - ts < 120_000) {
      return `?_v=${ts}`;
    }
    sessionStorage.removeItem(CMS_BUST_KEY);
  } catch {
    // Ignore storage errors in restricted contexts.
  }
  return '';
}

export const cmsRepository = {
  async publicPayload(signal?: AbortSignal): Promise<CmsPublicPayload> {
    return (
      await laravelRequest<{ data: CmsPublicPayload }>(`/cms/public${cmsBustQuery()}`, { signal })
    ).data;
  },

  async workspace(signal?: AbortSignal): Promise<CmsWorkspaceData> {
    return (await laravelRequest<{ data: CmsWorkspaceData }>('/workspace/cms', { signal })).data;
  },

  async saveDraft(section: CmsSectionKey, payload: unknown) {
    return (
      await laravelRequest<{ data: { section: CmsSectionKey; saved: boolean } }>(
        `/workspace/cms/${section}/draft`,
        { method: 'PUT', data: { payload } },
      )
    ).data;
  },

  async publish(section: CmsSectionKey, payload?: unknown, summary?: string) {
    const result = (
      await laravelRequest<{ data: { section: CmsSectionKey; version: number } }>(
        `/workspace/cms/${section}/publish`,
        { method: 'POST', data: { payload, summary } },
      )
    ).data;
    markCmsPublished();
    return result;
  },

  async discardDraft(section: CmsSectionKey) {
    return (
      await laravelRequest<{ data: { discarded: boolean } }>(`/workspace/cms/${section}/discard`, {
        method: 'POST',
      })
    ).data;
  },

  async restoreRevision(id: number) {
    const result = (
      await laravelRequest<{ data: { section: CmsSectionKey; version: number } }>(
        `/workspace/cms/revisions/${id}/restore`,
        { method: 'POST' },
      )
    ).data;
    markCmsPublished();
    return result;
  },

  async media(signal?: AbortSignal): Promise<CmsMediaAsset[]> {
    return (await laravelRequest<{ data: CmsMediaAsset[] }>('/workspace/cms/media', { signal }))
      .data;
  },

  async uploadMedia(
    file: File,
    alt_text = '',
    folder = 'general',
    in_site_library = false,
  ): Promise<CmsMediaAsset> {
    const form = new FormData();
    form.append('file', file);
    if (alt_text.trim()) form.append('alt_text', alt_text.trim());
    if (folder.trim()) form.append('folder', folder.trim());
    if (in_site_library) form.append('in_site_library', '1');
    return (
      await laravelRequest<{ data: CmsMediaAsset }>('/workspace/cms/media', {
        method: 'POST',
        data: form,
      })
    ).data;
  },

  async updateMedia(
    id: number,
    data: { alt_text?: string; folder?: string; in_site_library?: boolean },
  ) {
    return (
      await laravelRequest<{ data: { id: number; in_site_library?: boolean } }>(
        `/workspace/cms/media/${id}`,
        {
          method: 'PATCH',
          data,
        },
      )
    ).data;
  },

  async deleteMedia(id: number): Promise<void> {
    await laravelRequest(`/workspace/cms/media/${id}`, { method: 'DELETE' });
  },

  mediaUrl(uuid: string): string {
    return apiUrl(`/cms/media/${uuid}`);
  },

  async mediaPreview(uuid: string, signal?: AbortSignal): Promise<CmsDocumentPreview> {
    return (
      await laravelRequest<{ data: CmsDocumentPreview }>(
        `/cms/media/${encodeURIComponent(uuid)}/preview`,
        { signal },
      )
    ).data;
  },
};
