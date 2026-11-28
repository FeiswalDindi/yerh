import type { Course, EntrepreneurshipTopic, Faq, HomepageContent, Lesson } from './hub';
import type { SidebarData } from './sidebar';
import type { TermsDocument } from './legal';
import type { SiteContent, TeamContent } from './site';
export type ContentKind = 'article' | 'story' | 'business' | 'event' | 'publication' | 'resource';
export interface ContentBlock {
  type: 'heading' | 'paragraph' | 'list-item';
  text: string;
}
export interface ContentDownload {
  label: string;
  href: string;
  availableLocally: boolean;
  mimeType?: string;
  fileName?: string;
  sizeBytes?: number;
  mediaUuid?: string;
}
export interface ContentItem {
  id: string;
  slug: string;
  kind: ContentKind;
  title: string;
  category: string;
  excerpt: string;
  image: string | null;
  imageAlt: string;
  publishedAt: string | null;
  authorId?: string;
  status?: 'published' | 'archived';
  storyGroups?: ('Entrepreneur' | 'Startups')[];
  displayLines?: { line1: string; line2: string };
  contactLinks?: { label: string; text: string; href: string }[];
  socialLabels?: string[];
  rating?: number;
  commentCount?: number;
  blocks: ContentBlock[];
  downloads: ContentDownload[];
  videos: string[];
  linkedinUrl?: string;
  source: { path: string; url: string; sha256: string };
}
export interface Catalog {
  site: SiteContent;
  team?: TeamContent;
  sidebar: SidebarData;
  terms: TermsDocument;
  items: ContentItem[];
  lessons: Lesson[];
  courses: Course[];
  topics: EntrepreneurshipTopic[];
  faqs: Faq[];
  homepage: HomepageContent;
  media: {
    team: string;
    developers: string;
    workshop: string;
    business: string;
    logo: string;
    wordmark: string;
    partners: { name: string; image: string; url: string }[];
  };
}
export const kindPaths: Record<ContentKind, string> = {
  article: '/publications/blogs',
  story: '/publications/stories',
  business: '/marketplace',
  event: '/events',
  publication: '/publications/reports',
  resource: '/resources',
};
export function contentPath(item: Pick<ContentItem, 'kind' | 'slug'>): string {
  return `${kindPaths[item.kind]}/${encodeURIComponent(item.slug)}`;
}
export function businessSectorPath(category: string): string {
  return `${kindPaths.business}?${new URLSearchParams({ category })}`;
}
export function filterContent(
  items: readonly ContentItem[],
  query = '',
  category = 'All',
): ContentItem[] {
  const terms = query.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
  return items.filter(
    (item) =>
      (category === 'All' || item.category === category) &&
      terms.every((term) =>
        `${item.title} ${item.excerpt} ${item.category}`.toLocaleLowerCase().includes(term),
      ),
  );
}

const CMS_MEDIA_UUID_RE = /^\/api\/v1\/cms\/media\/([0-9a-f-]{36})(?:[?#].*)?$/i;

export function extractMediaUuid(
  download: Pick<ContentDownload, 'href' | 'mediaUuid'>,
): string | null {
  if (download.mediaUuid && /^[0-9a-f-]{36}$/i.test(download.mediaUuid)) {
    return download.mediaUuid.toLowerCase();
  }
  const match = CMS_MEDIA_UUID_RE.exec((download.href ?? '').trim());
  return match?.[1]?.toLowerCase() ?? null;
}

export function detectDocumentBadge(
  download: Pick<ContentDownload, 'href' | 'mimeType' | 'fileName'>,
): string {
  const name = (download.fileName || download.href || '').split('?')[0]?.toLowerCase() ?? '';
  const mime = (download.mimeType || '').toLowerCase();
  if (mime === 'application/pdf' || name.endsWith('.pdf')) return 'PDF';
  if (mime.includes('wordprocessingml') || name.endsWith('.docx')) return 'DOCX';
  if (mime === 'application/msword' || name.endsWith('.doc')) return 'DOC';
  if (mime.includes('presentationml') || name.endsWith('.pptx')) return 'PPTX';
  if (mime === 'application/vnd.ms-powerpoint' || name.endsWith('.ppt')) return 'PPT';
  if (mime.includes('spreadsheetml') || name.endsWith('.xlsx')) return 'XLSX';
  if (mime === 'application/vnd.ms-excel' || name.endsWith('.xls')) return 'XLS';
  if (mime.includes('opendocument.text') || name.endsWith('.odt')) return 'ODT';
  if (mime.includes('opendocument.spreadsheet') || name.endsWith('.ods')) return 'ODS';
  if (mime.includes('opendocument.presentation') || name.endsWith('.odp')) return 'ODP';
  if (mime === 'text/csv' || name.endsWith('.csv')) return 'CSV';
  if (name.endsWith('.md') || name.endsWith('.markdown')) return 'MD';
  if (mime.startsWith('text/plain') || name.endsWith('.txt')) return 'TXT';
  if (mime.startsWith('image/') || /\.(png|jpe?g|webp|gif)$/i.test(name)) return 'IMG';
  return 'DOC';
}

export function formatDocumentSize(bytes?: number | null): string {
  if (!bytes || bytes <= 0) return '';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function documentDownloadHref(
  download: Pick<ContentDownload, 'href' | 'mediaUuid'>,
): string {
  const uuid = extractMediaUuid(download);
  if (uuid) return `/api/v1/cms/media/${uuid}?download=1`;
  return download.href;
}
