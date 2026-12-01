import { useEffect, useRef, useState, type DragEvent, type FormEvent } from 'react';
import {
  ArrowDown,
  ArrowUp,
  ChevronDown,
  ChevronUp,
  ExternalLink,
  Eye,
  EyeOff,
  FileText,
  FolderOpen,
  Link2,
  Plus,
  RotateCcw,
  Save,
  Trash2,
  UploadCloud,
} from 'lucide-react';
import {
  detectDocumentBadge,
  formatDocumentSize,
  type ContentBlock,
  type ContentDownload,
  type ContentItem,
} from '../../../../domain/content';
import { cmsRepository, type CmsMediaAsset } from '../../../../services/laravel-cms-repository';
import {
  editorialRepository,
  type EditorialRecord,
} from '../../../../services/laravel-editorial-repository';
import { ContentCard } from '../../../content/ContentCard';
import { DocumentPreviewer } from '../../../content/DocumentPreviewer';
import { PhotoFrame } from '../../../../shared/PhotoFrame';
import { StatusIndicator } from '../../../../shared/StatusIndicator';
import { ACCEPTED_DOCUMENT_TYPES } from './MediaLibraryView';
import { ImageField, MediaPickerModal } from './MediaPickerModal';

const kinds = {
  article: 'Article',
  story: 'Success Story',
  publication: 'Publication / Report',
} as const;

export type EditorialStudioIntent = {
  recordId?: number;
  createKind?: 'article' | 'story' | 'publication';
};

type DraftState = {
  id?: number;
  kind: 'article' | 'story' | 'publication';
  title: string;
  category: string;
  excerpt: string;
  image: string;
  imageAlt: string;
  status: 'draft' | 'published' | 'archived';
  featured: boolean;
  videos: string[];
  linkedinUrl: string;
  storyGroups: ('Entrepreneur' | 'Startups')[];
  displayLine1: string;
  displayLine2: string;
  blocks: ContentBlock[];
  downloads: ContentDownload[];
};

function labelFromFilename(filename: string): string {
  const withoutExt = filename.replace(/\.[^.]+$/, '');
  const clean = withoutExt.replace(/[-_]+/g, ' ').replace(/\s+/g, ' ').trim();
  return clean ? clean.slice(0, 140) : 'Publication document';
}

function assetToDownload(asset: CmsMediaAsset): ContentDownload {
  return {
    label: (asset.alt_text || '').trim() || labelFromFilename(asset.original_name),
    href: asset.url,
    availableLocally: true,
    mimeType: asset.mime_type,
    fileName: asset.original_name,
    sizeBytes: asset.size_bytes,
    mediaUuid: asset.uuid,
  };
}

function toDraft(
  record?: EditorialRecord | null,
  createKind: 'article' | 'story' | 'publication' = 'article',
): DraftState {
  if (!record) {
    return {
      kind: createKind,
      title: '',
      category: createKind === 'publication' ? 'Publications' : 'Entrepreneurship',
      excerpt: '',
      image: '',
      imageAlt: '',
      status: 'draft',
      featured: createKind === 'publication',
      videos: [''],
      linkedinUrl: '',
      storyGroups: ['Entrepreneur'],
      displayLine1: '',
      displayLine2: '',
      blocks: createKind === 'publication' ? [] : [{ type: 'paragraph', text: '' }],
      downloads: [],
    };
  }
  const c = record.content;
  const resolvedKind = (c.kind === 'story' || c.kind === 'publication' ? c.kind : 'article') as
    'article' | 'story' | 'publication';
  return {
    id: record.id,
    kind: resolvedKind,
    title: c.title,
    category: c.category,
    excerpt: c.excerpt,
    image: c.image ?? '',
    imageAlt: c.imageAlt ?? '',
    status: record.status,
    featured: record.featured,
    videos: c.videos && c.videos.length > 0 ? [...c.videos] : [''],
    linkedinUrl: c.linkedinUrl ?? '',
    storyGroups: c.storyGroups && c.storyGroups.length > 0 ? [...c.storyGroups] : ['Entrepreneur'],
    displayLine1: c.displayLines?.line1 ?? '',
    displayLine2: c.displayLines?.line2 ?? '',
    blocks: c.blocks.length
      ? c.blocks
      : resolvedKind === 'publication' && (c.downloads?.length ?? 0) > 0
        ? []
        : [{ type: 'paragraph', text: '' }],
    downloads: (c.downloads ?? []).map((dl) => ({ ...dl })),
  };
}

function move<T>(list: T[], from: number, to: number): T[] {
  if (to < 0 || to >= list.length) return list;
  const copy = [...list];
  const [item] = copy.splice(from, 1);
  if (item === undefined) return list;
  copy.splice(to, 0, item);
  return copy;
}

export function EditorialStudio({
  media,
  onUploaded,
  showPreview,
  viewport,
  initialIntent,
  onConsumedIntent,
}: {
  media: CmsMediaAsset[];
  onUploaded: (asset: CmsMediaAsset) => void;
  showPreview: boolean;
  viewport: 'desktop' | 'tablet' | 'mobile';
  initialIntent?: EditorialStudioIntent | null;
  onConsumedIntent?: () => void;
}) {
  const [records, setRecords] = useState<EditorialRecord[] | null>(null);
  const [filterKind, setFilterKind] = useState<string>('all');
  const [query, setQuery] = useState('');
  const [draft, setDraft] = useState<DraftState>(() => toDraft());
  const [baseline, setBaseline] = useState<string>(() => JSON.stringify(toDraft()));
  const [previewMode, setPreviewMode] = useState<'article' | 'card'>('article');
  const [postsOpen, setPostsOpen] = useState(false);
  const [blocksOpen, setBlocksOpen] = useState(false);
  const [docPickerOpen, setDocPickerOpen] = useState(false);
  const [inlineDocPreview, setInlineDocPreview] = useState(false);
  const [uploadingDoc, setUploadingDoc] = useState(false);
  const [draggingDoc, setDraggingDoc] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const formRef = useRef<HTMLFormElement>(null);

  async function load(selectId?: number) {
    setError('');
    try {
      const list = await editorialRepository.entries();
      setRecords(list);
      if (selectId) {
        const found = list.find((item) => item.id === selectId);
        if (found) {
          const next = toDraft(found);
          setDraft(next);
          setBaseline(JSON.stringify(next));
          setInlineDocPreview(found.content.kind === 'publication' && next.downloads.length > 0);
        }
      } else if (list.length && !draft.id && !draft.title && !initialIntent) {
        const next = toDraft(list[0]);
        setDraft(next);
        setBaseline(JSON.stringify(next));
        setInlineDocPreview(next.kind === 'publication' && next.downloads.length > 0);
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not load editorial posts.');
    }
  }

  useEffect(() => {
    void load();
    const onRefresh = () => void load();
    window.addEventListener('yerh:dashboard-refresh', onRefresh);
    return () => window.removeEventListener('yerh:dashboard-refresh', onRefresh);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    if (!initialIntent) return;
    if (initialIntent.createKind) {
      const fresh = toDraft(null, initialIntent.createKind);
      setDraft(fresh);
      setBaseline(JSON.stringify(fresh));
      setFilterKind(initialIntent.createKind);
      setNotice('');
      setError('');
      setInlineDocPreview(false);
      onConsumedIntent?.();
      return;
    }
    if (initialIntent.recordId && records) {
      const found = records.find((item) => item.id === initialIntent.recordId);
      if (found) {
        const next = toDraft(found);
        setDraft(next);
        setBaseline(JSON.stringify(next));
        setFilterKind(found.content.kind);
        setNotice('');
        setError('');
        setInlineDocPreview(found.content.kind === 'publication' && next.downloads.length > 0);
      }
      onConsumedIntent?.();
    }
  }, [initialIntent, records, onConsumedIntent]);

  async function uploadDocuments(files: FileList | null) {
    if (!files?.length) return;
    setUploadingDoc(true);
    setError('');
    setNotice('');
    try {
      const added: ContentDownload[] = [];
      for (const file of Array.from(files)) {
        const defaultLabel = labelFromFilename(file.name);
        const asset = await cmsRepository.uploadMedia(file, defaultLabel, 'publications');
        onUploaded(asset);
        added.push(assetToDownload(asset));
      }
      const firstAdded = added[0];
      if (firstAdded) {
        setDraft((cur) => ({
          ...cur,
          title: cur.title.trim() ? cur.title : firstAdded.label,
          downloads: [...cur.downloads, ...added],
        }));
        setInlineDocPreview(true);
        setNotice(
          added.length === 1
            ? `Uploaded "${firstAdded.fileName ?? firstAdded.label}". Preview is ready below — click Save or Publish live.`
            : `Uploaded ${added.length} documents. Click Save or Publish live to update the site.`,
        );
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not upload document.');
    } finally {
      setUploadingDoc(false);
    }
  }

  function handleDocDrop(event: DragEvent<HTMLLabelElement>) {
    event.preventDefault();
    setDraggingDoc(false);
    void uploadDocuments(event.dataTransfer.files);
  }

  async function saveWithStatus(targetStatus: DraftState['status']) {
    if (formRef.current && !formRef.current.reportValidity()) return;
    const validDownloads = draft.downloads
      .map((d) => ({
        ...d,
        label: d.label.trim(),
        href: d.href.trim(),
      }))
      .filter((d) => d.label && d.href);
    const cleanedBlocks = draft.blocks
      .map((b) => ({ type: b.type, text: b.text.trim() }))
      .filter((b) => b.text.length > 0);

    const hasIncompleteBlocks =
      draft.kind !== 'publication' && draft.blocks.some((b) => !b.text.trim());
    if (hasIncompleteBlocks) {
      setBlocksOpen(true);
      setError('Please complete all body blocks or remove empty blocks before saving.');
      return;
    }
    if (
      cleanedBlocks.length === 0 &&
      !(draft.kind === 'publication' && validDownloads.length > 0)
    ) {
      setBlocksOpen(true);
      setError(
        draft.kind === 'publication'
          ? 'Upload at least one publication document or add a body block before saving.'
          : 'Please add at least one body block before saving.',
      );
      return;
    }

    setBusy(true);
    setError('');
    setNotice('');
    try {
      const cleanedVideos = draft.videos.map((v) => v.trim()).filter(Boolean);
      const cleanedLine1 = draft.displayLine1.trim();
      const cleanedLine2 = draft.displayLine2.trim();
      const result = (await editorialRepository.save(
        {
          kind: draft.kind,
          title: draft.title.trim(),
          category: draft.category.trim(),
          excerpt: draft.excerpt.trim(),
          image: draft.image.trim() || null,
          imageAlt: draft.imageAlt.trim(),
          status: targetStatus,
          featured: draft.kind === 'story' || draft.kind === 'publication' ? draft.featured : false,
          videos: cleanedVideos,
          linkedinUrl: draft.linkedinUrl.trim() || null,
          ...(draft.kind === 'story'
            ? {
                storyGroups: draft.storyGroups,
                displayLines: { line1: cleanedLine1, line2: cleanedLine2 },
              }
            : {}),
          blocks: cleanedBlocks,
          downloads: validDownloads,
        },
        draft.id,
      )) as { data: { id: number } };
      await load(result.data.id);
      setNotice(
        targetStatus === 'published' ? 'Saved and published live.' : `Saved as ${targetStatus}.`,
      );
      window.dispatchEvent(new Event('yerh:editorial-updated'));
      try {
        localStorage.setItem('yerh.cms.updated_at', String(Date.now()));
      } catch {
        // Ignore storage restrictions
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not save this post.');
    } finally {
      setBusy(false);
    }
  }

  function save(event: FormEvent) {
    event.preventDefault();
    void saveWithStatus(draft.status);
  }

  async function removeCurrent() {
    if (!draft.id) return;
    if (!window.confirm(`Delete "${draft.title}" permanently?`)) return;
    setBusy(true);
    setError('');
    try {
      await editorialRepository.remove(draft.id);
      const blank = toDraft();
      setDraft(blank);
      setBaseline(JSON.stringify(blank));
      await load();
      setNotice('Post deleted.');
      window.dispatchEvent(new Event('yerh:editorial-updated'));
      try {
        localStorage.setItem('yerh.cms.updated_at', String(Date.now()));
      } catch {
        // Ignore storage restrictions
      }
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not delete this post.');
    } finally {
      setBusy(false);
    }
  }

  const hasChanges = JSON.stringify(draft) !== baseline;

  const filtered = (records ?? []).filter(
    (entry) =>
      (filterKind === 'all' || entry.content.kind === filterKind) &&
      [entry.content.title, entry.content.category, entry.status]
        .join(' ')
        .toLowerCase()
        .includes(query.trim().toLowerCase()),
  );

  const validPreviewDownloads = draft.downloads.filter((d) => d.href.trim());
  const previewItem: ContentItem = {
    id: draft.id ? `preview-${draft.id}` : 'preview-new',
    slug: 'preview-post',
    kind: draft.kind,
    title: draft.title || 'Untitled post',
    category:
      draft.category || (draft.kind === 'publication' ? 'Publications' : 'Entrepreneurship'),
    excerpt: draft.excerpt || 'Your summary appears here.',
    image: draft.image || null,
    imageAlt: draft.imageAlt || draft.title,
    publishedAt: new Date().toISOString().slice(0, 10),
    blocks: draft.blocks.filter((b) => b.text.trim()),
    downloads: validPreviewDownloads,
    videos: draft.videos.map((v) => v.trim()).filter(Boolean),
    linkedinUrl: draft.linkedinUrl.trim() || undefined,
    storyGroups: draft.kind === 'story' ? draft.storyGroups : undefined,
    displayLines:
      draft.kind === 'story' && (draft.displayLine1.trim() || draft.displayLine2.trim())
        ? {
            line1: draft.displayLine1.trim() || draft.title || 'Untitled story',
            line2: draft.displayLine2.trim() || draft.excerpt || '',
          }
        : undefined,
    source: { path: 'laravel-editorial', url: '', sha256: '' },
  };

  const showPostsList = postsOpen || query.trim().length > 0 || filterKind !== 'all';

  const documentsCard = (
    <div className="cms-item-card">
      <div className="cms-item-toolbar">
        <div>
          <strong style={{ fontSize: '0.9rem' }}>
            {draft.kind === 'publication'
              ? `Publication documents & inline preview (${draft.downloads.length})`
              : `Attached documents (${draft.downloads.length})`}
          </strong>
          <p className="cms-helper-text">
            Upload a PDF, Word (DOCX), PowerPoint (PPTX), Excel (XLSX), CSV, or text file. The first
            document automatically previews inline on the publication page.
          </p>
        </div>
        <div className="cms-icon-row">
          <button type="button" className="cms-icon-btn" onClick={() => setDocPickerOpen(true)}>
            <FolderOpen size={13} /> Media library
          </button>
          <button
            type="button"
            className="cms-icon-btn"
            onClick={() =>
              setDraft({
                ...draft,
                downloads: [
                  ...draft.downloads,
                  {
                    label: draft.title.trim() || 'Read the publication',
                    href: 'https://',
                    availableLocally: false,
                  },
                ],
              })
            }
          >
            <Link2 size={13} /> Add external URL
          </button>
          {validPreviewDownloads.length > 0 && (
            <button
              type="button"
              className={`cms-icon-btn${inlineDocPreview ? ' is-active' : ''}`}
              onClick={() => setInlineDocPreview((v) => !v)}
            >
              {inlineDocPreview ? <EyeOff size={13} /> : <Eye size={13} />}
              {inlineDocPreview ? 'Hide inline preview' : 'Preview document'}
            </button>
          )}
        </div>
      </div>

      <label
        className={`cms-media-dropzone${draggingDoc ? ' is-dragging' : ''}`}
        onDragOver={(e) => {
          e.preventDefault();
          setDraggingDoc(true);
        }}
        onDragLeave={() => setDraggingDoc(false)}
        onDrop={handleDocDrop}
      >
        <FileText size={22} aria-hidden="true" />
        <strong>
          {uploadingDoc
            ? 'Uploading document…'
            : 'Drag & drop a publication document here, or click to upload'}
        </strong>
        <small>PDF, DOCX, PPTX, XLSX, ODT, CSV, TXT, or MD up to 25 MB</small>
        <input
          type="file"
          multiple
          hidden
          disabled={uploadingDoc}
          accept={ACCEPTED_DOCUMENT_TYPES}
          onChange={(e) => {
            void uploadDocuments(e.target.files);
            e.target.value = '';
          }}
        />
      </label>

      {draft.downloads.length > 0 && (
        <div className="cms-accordion-list">
          {draft.downloads.map((doc, idx) => {
            const docBadge = detectDocumentBadge(doc);
            const sizeLabel = formatDocumentSize(doc.sizeBytes);
            return (
              <div className="cms-accordion-item" key={`${doc.href}-${idx}`}>
                <div className="cms-accordion-row">
                  <div className="cms-accordion-main">
                    <span className="cms-source-badge is-uploaded">{docBadge}</span>
                    <div className="cms-accordion-text">
                      <strong>
                        {idx === 0 ? 'Primary · ' : ''}
                        {doc.label || doc.fileName || 'Untitled document'}
                      </strong>
                      <small>
                        {doc.fileName || doc.href}
                        {sizeLabel ? ` · ${sizeLabel}` : ''}
                        {' · '}
                        {doc.availableLocally ? 'Hosted on YERH' : 'External link'}
                      </small>
                    </div>
                  </div>
                  <div className="cms-icon-row">
                    {doc.href.trim() && (
                      <a
                        className="cms-icon-btn"
                        href={doc.href}
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        <ExternalLink size={12} /> Open
                      </a>
                    )}
                    <button
                      type="button"
                      className="cms-icon-btn"
                      aria-label={`Move ${doc.label} up`}
                      disabled={idx === 0}
                      onClick={() =>
                        setDraft({ ...draft, downloads: move(draft.downloads, idx, idx - 1) })
                      }
                    >
                      <ArrowUp size={13} />
                    </button>
                    <button
                      type="button"
                      className="cms-icon-btn"
                      aria-label={`Move ${doc.label} down`}
                      disabled={idx >= draft.downloads.length - 1}
                      onClick={() =>
                        setDraft({ ...draft, downloads: move(draft.downloads, idx, idx + 1) })
                      }
                    >
                      <ArrowDown size={13} />
                    </button>
                    <button
                      type="button"
                      className="cms-icon-btn is-danger"
                      aria-label={`Remove ${doc.label}`}
                      onClick={() =>
                        setDraft({
                          ...draft,
                          downloads: draft.downloads.filter((_, i) => i !== idx),
                        })
                      }
                    >
                      <Trash2 size={13} />
                    </button>
                  </div>
                </div>
                <div className="cms-accordion-body">
                  <div className="cms-field-grid">
                    <label className="cms-field-label">
                      Document title / button label
                      <input
                        required
                        maxLength={140}
                        value={doc.label}
                        onChange={(e) =>
                          setDraft({
                            ...draft,
                            downloads: draft.downloads.map((item, i) =>
                              i === idx ? { ...item, label: e.target.value } : item,
                            ),
                          })
                        }
                        placeholder="e.g. COPYEK Final Report (PDF)"
                      />
                    </label>
                    <label className="cms-field-label">
                      Document URL
                      <input
                        required
                        maxLength={500}
                        value={doc.href}
                        onChange={(e) => {
                          const nextHref = e.target.value;
                          setDraft({
                            ...draft,
                            downloads: draft.downloads.map((item, i) =>
                              i === idx
                                ? {
                                    ...item,
                                    href: nextHref,
                                    availableLocally: nextHref.trim().startsWith('/'),
                                  }
                                : item,
                            ),
                          });
                        }}
                        placeholder="/api/v1/cms/media/... or https://..."
                      />
                    </label>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {inlineDocPreview && validPreviewDownloads.length > 0 && (
        <DocumentPreviewer
          downloads={validPreviewDownloads}
          title={draft.title || 'Publication preview'}
          compact
        />
      )}
    </div>
  );

  return (
    <div className={`cms-studio-split${showPreview ? '' : ' is-preview-hidden'}`}>
      <div className="cms-editor-stack">
        <section className="cms-card">
          <div className="cms-card-header">
            <div>
              <h2>Posts &amp; Publications ({records?.length ?? 0})</h2>
              {!showPostsList && (
                <p className="cms-helper-text">
                  Editing: <strong>{draft.title || 'New post'}</strong>
                </p>
              )}
            </div>
            <div className="cms-icon-row">
              <button
                type="button"
                className="cms-icon-btn"
                aria-expanded={postsOpen}
                onClick={() => setPostsOpen((v) => !v)}
              >
                {postsOpen ? (
                  <>
                    <ChevronUp size={14} /> Hide list
                  </>
                ) : (
                  <>
                    <ChevronDown size={14} /> Switch post ({records?.length ?? 0})
                  </>
                )}
              </button>
              <button
                type="button"
                className="cms-icon-btn"
                onClick={() => {
                  const blank = toDraft(null, 'publication');
                  setDraft(blank);
                  setBaseline(JSON.stringify(blank));
                  setNotice('');
                  setError('');
                  setInlineDocPreview(false);
                }}
              >
                <FileText size={14} /> New publication
              </button>
              <button
                type="button"
                className="button button-small"
                onClick={() => {
                  const blank = toDraft(
                    null,
                    filterKind === 'story' || filterKind === 'publication' ? filterKind : 'article',
                  );
                  setDraft(blank);
                  setBaseline(JSON.stringify(blank));
                  setNotice('');
                  setError('');
                  setInlineDocPreview(false);
                }}
              >
                <Plus size={14} /> New post
              </button>
            </div>
          </div>

          <div className="cms-filter-bar">
            <div className="cms-subtabs" role="tablist" aria-label="Filter posts by type">
              {(
                [
                  ['all', 'All'],
                  ['article', 'Articles'],
                  ['story', 'Stories'],
                  ['publication', 'Publications'],
                ] as const
              ).map(([key, label]) => (
                <button
                  key={key}
                  type="button"
                  className="cms-subtab-btn"
                  aria-pressed={filterKind === key}
                  onClick={() => setFilterKind(key)}
                >
                  {label}
                </button>
              ))}
            </div>
            <input
              type="search"
              placeholder="Search posts & publications…"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
            />
          </div>

          {showPostsList && (
            <div className="cms-editorial-list">
              {filtered.map((entry) => (
                <button
                  key={entry.id}
                  type="button"
                  className="cms-editorial-item"
                  aria-current={draft.id === entry.id ? 'true' : undefined}
                  onClick={() => {
                    const next = toDraft(entry);
                    setDraft(next);
                    setBaseline(JSON.stringify(next));
                    setNotice('');
                    setError('');
                    setPostsOpen(false);
                    setInlineDocPreview(
                      entry.content.kind === 'publication' && next.downloads.length > 0,
                    );
                  }}
                >
                  <div>
                    <strong>{entry.content.title}</strong>
                    <div style={{ fontSize: '0.8rem', color: 'var(--yerh-muted)' }}>
                      {kinds[entry.content.kind as keyof typeof kinds] ?? entry.content.kind} ·{' '}
                      {entry.content.category}
                      {entry.content.kind === 'story' && entry.featured ? ' · On My Story' : ''}
                      {entry.content.kind === 'publication' && entry.featured
                        ? ' · On Homepage'
                        : ''}
                      {(entry.content.downloads?.length ?? 0) > 0
                        ? ` · ${entry.content.downloads.length} ${entry.content.downloads.length === 1 ? 'document' : 'documents'}`
                        : ''}
                    </div>
                  </div>
                  <StatusIndicator status={entry.status} />
                </button>
              ))}
              {records && filtered.length === 0 && (
                <p className="cms-helper-text">No posts match your filter.</p>
              )}
            </div>
          )}
        </section>

        <form
          ref={formRef}
          className={`cms-card${hasChanges ? ' is-dirty' : ''}`}
          onSubmit={(e) => save(e)}
        >
          <div className="cms-card-header">
            <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '0.6rem' }}>
              <h2>
                {draft.id
                  ? `Editing: ${draft.title}`
                  : `Create new ${kinds[draft.kind].toLowerCase()}`}
              </h2>
              <StatusIndicator status={draft.status} />
            </div>
            {draft.id && (
              <button
                type="button"
                className="cms-icon-btn is-danger"
                disabled={busy}
                onClick={() => void removeCurrent()}
              >
                <Trash2 size={13} /> Delete post
              </button>
            )}
          </div>

          {error && (
            <p role="alert" className="form-error">
              {error}
            </p>
          )}
          {notice && (
            <p role="status" className="form-success">
              {notice}
            </p>
          )}

          <div className="cms-field-grid">
            {!draft.id && (
              <label className="cms-field-label">
                Type
                <select
                  value={draft.kind}
                  onChange={(e) => {
                    const nextKind = e.target.value as 'article' | 'story' | 'publication';
                    setDraft({
                      ...draft,
                      kind: nextKind,
                      category:
                        nextKind === 'publication' && draft.category === 'Entrepreneurship'
                          ? 'Publications'
                          : draft.category,
                      featured: nextKind === 'publication' ? true : draft.featured,
                    });
                  }}
                >
                  {Object.entries(kinds).map(([key, label]) => (
                    <option key={key} value={key}>
                      {label}
                    </option>
                  ))}
                </select>
              </label>
            )}
            <label className="cms-field-label">
              Category
              <input
                required
                maxLength={80}
                value={draft.category}
                onChange={(e) => setDraft({ ...draft, category: e.target.value })}
              />
            </label>
            <label className="cms-field-label">
              Publication status
              <select
                value={draft.status}
                onChange={(e) =>
                  setDraft({
                    ...draft,
                    status: e.target.value as 'draft' | 'published' | 'archived',
                  })
                }
              >
                <option value="draft">Draft (hidden)</option>
                <option value="published">Published (live)</option>
                <option value="archived">Archived</option>
              </select>
            </label>
          </div>

          <label className="cms-field-label">
            Title
            <input
              required
              maxLength={160}
              value={draft.title}
              onChange={(e) => setDraft({ ...draft, title: e.target.value })}
              placeholder="Write a clear, compelling headline"
            />
          </label>

          <label className="cms-field-label">
            Summary / excerpt
            <textarea
              required
              maxLength={500}
              rows={2}
              value={draft.excerpt}
              onChange={(e) => setDraft({ ...draft, excerpt: e.target.value })}
            />
          </label>

          {draft.kind === 'publication' && (
            <div className="cms-item-card">
              <strong style={{ fontSize: '0.88rem' }}>
                Homepage &amp; Publications page visibility
              </strong>
              <label className="inline-checkbox">
                <input
                  type="checkbox"
                  checked={draft.featured}
                  onChange={(e) => setDraft({ ...draft, featured: e.target.checked })}
                />{' '}
                Feature this publication on the front homepage (Updates / Publications) and
                highlight at the top of the Publications page
              </label>
            </div>
          )}

          {draft.kind === 'publication' && documentsCard}

          <div className="cms-item-card">
            <div className="cms-item-toolbar">
              <strong style={{ fontSize: '0.88rem' }}>Video &amp; social links</strong>
              <button
                type="button"
                className="cms-icon-btn"
                onClick={() => setDraft({ ...draft, videos: [...draft.videos, ''] })}
              >
                <Plus size={13} /> Add video link
              </button>
            </div>
            <div className="cms-field-grid">
              <label className="cms-field-label">
                YouTube video URL
                <input
                  type="url"
                  maxLength={500}
                  value={draft.videos[0] ?? ''}
                  onChange={(e) =>
                    setDraft({
                      ...draft,
                      videos: [e.target.value, ...draft.videos.slice(1)],
                    })
                  }
                  placeholder="https://www.youtube.com/watch?v=..."
                />
              </label>
              <label className="cms-field-label">
                LinkedIn profile / post URL
                <input
                  type="url"
                  maxLength={500}
                  value={draft.linkedinUrl}
                  onChange={(e) => setDraft({ ...draft, linkedinUrl: e.target.value })}
                  placeholder="https://www.linkedin.com/in/..."
                />
              </label>
            </div>
            {draft.videos.slice(1).map((vid, extraIdx) => {
              const videoIndex = extraIdx + 1;
              return (
                <div className="cms-inline-link-row" key={videoIndex}>
                  <label className="cms-field-label" style={{ flex: 1 }}>
                    Additional YouTube URL #{videoIndex + 1}
                    <input
                      type="url"
                      maxLength={500}
                      value={vid}
                      onChange={(e) =>
                        setDraft({
                          ...draft,
                          videos: draft.videos.map((v, i) =>
                            i === videoIndex ? e.target.value : v,
                          ),
                        })
                      }
                      placeholder="https://www.youtube.com/watch?v=..."
                    />
                  </label>
                  <button
                    type="button"
                    className="cms-icon-btn is-danger"
                    onClick={() =>
                      setDraft({
                        ...draft,
                        videos: draft.videos.filter((_, i) => i !== videoIndex),
                      })
                    }
                  >
                    <Trash2 size={13} />
                  </button>
                </div>
              );
            })}
          </div>

          {draft.kind === 'story' && (
            <div className="cms-item-card">
              <strong style={{ fontSize: '0.88rem' }}>
                Homepage &ldquo;My Story&rdquo; display
              </strong>
              <label className="inline-checkbox">
                <input
                  type="checkbox"
                  checked={draft.featured}
                  onChange={(e) => setDraft({ ...draft, featured: e.target.checked })}
                />{' '}
                Show this story on the front homepage under &ldquo;My Story&rdquo;
              </label>
              <div className="cms-icon-row">
                <span className="cms-helper-text">My Story filter tabs:</span>
                {(['Entrepreneur', 'Startups'] as const).map((group) => (
                  <label key={group} className="inline-checkbox">
                    <input
                      type="checkbox"
                      checked={draft.storyGroups.includes(group)}
                      onChange={(e) =>
                        setDraft({
                          ...draft,
                          storyGroups: e.target.checked
                            ? [...new Set([...draft.storyGroups, group])]
                            : draft.storyGroups.filter((g) => g !== group),
                        })
                      }
                    />{' '}
                    {group}
                  </label>
                ))}
              </div>
              <div className="cms-field-grid">
                <label className="cms-field-label">
                  Homepage card line 1 (name / role)
                  <input
                    maxLength={120}
                    value={draft.displayLine1}
                    onChange={(e) => setDraft({ ...draft, displayLine1: e.target.value })}
                    placeholder={draft.title || 'e.g. Debbie Gitonga - Entrepreneur'}
                  />
                </label>
                <label className="cms-field-label">
                  Homepage card line 2 (venture / subtitle)
                  <input
                    maxLength={160}
                    value={draft.displayLine2}
                    onChange={(e) => setDraft({ ...draft, displayLine2: e.target.value })}
                    placeholder={draft.excerpt || 'e.g. DWG Sole Proprietor'}
                  />
                </label>
              </div>
            </div>
          )}

          {draft.kind !== 'publication' && documentsCard}

          <ImageField
            label={draft.kind === 'publication' ? 'Optional cover image' : 'Cover image'}
            value={draft.image}
            onChange={(image) => setDraft({ ...draft, image })}
            alt={draft.imageAlt}
            onAltChange={(imageAlt) => setDraft({ ...draft, imageAlt })}
            folder={draft.kind === 'publication' ? 'publications' : 'editorial'}
            media={media}
            onUploaded={onUploaded}
          />

          <div className="cms-collapsible-panel">
            <div className="cms-card-header">
              <h3>
                Body blocks ({draft.blocks.length})
                {draft.kind === 'publication' && validPreviewDownloads.length > 0
                  ? ' · optional'
                  : ''}
              </h3>
              <div className="cms-icon-row">
                <button
                  type="button"
                  className="cms-icon-btn"
                  onClick={() => {
                    setDraft({
                      ...draft,
                      blocks: [...draft.blocks, { type: 'paragraph', text: '' }],
                    });
                    setBlocksOpen(true);
                  }}
                >
                  <Plus size={13} /> Paragraph
                </button>
                <button
                  type="button"
                  className="cms-icon-btn"
                  onClick={() => {
                    setDraft({
                      ...draft,
                      blocks: [...draft.blocks, { type: 'heading', text: '' }],
                    });
                    setBlocksOpen(true);
                  }}
                >
                  <Plus size={13} /> Heading
                </button>
                <button
                  type="button"
                  className="cms-icon-btn"
                  onClick={() => {
                    setDraft({
                      ...draft,
                      blocks: [...draft.blocks, { type: 'list-item', text: '' }],
                    });
                    setBlocksOpen(true);
                  }}
                >
                  <Plus size={13} /> Bullet
                </button>
                <button
                  type="button"
                  className="cms-icon-btn"
                  aria-expanded={blocksOpen}
                  onClick={() => setBlocksOpen((v) => !v)}
                >
                  {blocksOpen ? (
                    <>
                      <ChevronUp size={14} /> Collapse
                    </>
                  ) : (
                    <>
                      <ChevronDown size={14} /> Expand
                    </>
                  )}
                </button>
              </div>
            </div>

            {!blocksOpen ? (
              <div className="cms-collapse-bar">
                <div className="cms-collapse-summary">
                  {(() => {
                    const p = draft.blocks.filter((b) => b.type === 'paragraph').length;
                    const h = draft.blocks.filter((b) => b.type === 'heading').length;
                    const l = draft.blocks.filter((b) => b.type === 'list-item').length;
                    const summary = [
                      p ? `${p} ${p === 1 ? 'paragraph' : 'paragraphs'}` : '',
                      h ? `${h} ${h === 1 ? 'heading' : 'headings'}` : '',
                      l ? `${l} ${l === 1 ? 'bullet' : 'bullets'}` : '',
                    ]
                      .filter(Boolean)
                      .join(' · ');
                    return (
                      <span>
                        <strong>{summary || '0 blocks'}</strong> ·{' '}
                        {draft.kind === 'publication' && validPreviewDownloads.length > 0
                          ? 'Optional executive summary or key takeaways shown beneath the document preview.'
                          : 'Click Expand to edit article sections and paragraphs.'}
                      </span>
                    );
                  })()}
                </div>
              </div>
            ) : (
              draft.blocks.map((block, index) => (
                <div className="cms-item-card" key={index}>
                  <div className="cms-item-toolbar">
                    <select
                      aria-label={`Block ${index + 1} type`}
                      value={block.type}
                      onChange={(e) =>
                        setDraft({
                          ...draft,
                          blocks: draft.blocks.map((b, i) =>
                            i === index
                              ? { ...b, type: e.target.value as ContentBlock['type'] }
                              : b,
                          ),
                        })
                      }
                    >
                      <option value="paragraph">Paragraph</option>
                      <option value="heading">Section Heading</option>
                      <option value="list-item">Bullet List Item</option>
                    </select>
                    <div className="cms-icon-row">
                      <button
                        type="button"
                        className="cms-icon-btn"
                        disabled={index === 0}
                        onClick={() =>
                          setDraft({ ...draft, blocks: move(draft.blocks, index, index - 1) })
                        }
                      >
                        <ArrowUp size={13} />
                      </button>
                      <button
                        type="button"
                        className="cms-icon-btn"
                        disabled={index >= draft.blocks.length - 1}
                        onClick={() =>
                          setDraft({ ...draft, blocks: move(draft.blocks, index, index + 1) })
                        }
                      >
                        <ArrowDown size={13} />
                      </button>
                      {(draft.blocks.length > 1 ||
                        (draft.kind === 'publication' && validPreviewDownloads.length > 0)) && (
                        <button
                          type="button"
                          className="cms-icon-btn is-danger"
                          onClick={() =>
                            setDraft({
                              ...draft,
                              blocks: draft.blocks.filter((_, i) => i !== index),
                            })
                          }
                        >
                          <Trash2 size={13} />
                        </button>
                      )}
                    </div>
                  </div>
                  <textarea
                    required={draft.kind !== 'publication' || validPreviewDownloads.length === 0}
                    maxLength={12000}
                    rows={block.type === 'paragraph' ? 4 : 2}
                    value={block.text}
                    onChange={(e) =>
                      setDraft({
                        ...draft,
                        blocks: draft.blocks.map((b, i) =>
                          i === index ? { ...b, text: e.target.value } : b,
                        ),
                      })
                    }
                    placeholder={
                      block.type === 'heading' ? 'Section heading…' : 'Write block text…'
                    }
                  />
                </div>
              ))
            )}
          </div>

          {(hasChanges || Boolean(draft.id && draft.status === 'draft')) && (
            <div className="cms-card-actionbar">
              <span className="cms-card-actionbar-status">
                <Save size={14} aria-hidden="true" />
                {hasChanges ? 'Unsaved post changes' : 'Saved draft ready to publish'}
              </span>
              <div className="cms-icon-row">
                {hasChanges && (
                  <button
                    type="button"
                    className="cms-icon-btn is-danger"
                    disabled={busy}
                    onClick={() => {
                      setDraft(JSON.parse(baseline) as DraftState);
                      setNotice('');
                      setError('');
                    }}
                  >
                    <RotateCcw size={13} /> Reset changes
                  </button>
                )}
                {hasChanges && draft.status === 'archived' && (
                  <button
                    type="button"
                    className="button button-outline button-small"
                    disabled={busy}
                    onClick={() => void saveWithStatus('archived')}
                  >
                    <Save size={14} /> Save archived
                  </button>
                )}
                {hasChanges && (
                  <button
                    type="button"
                    className="button button-outline button-small"
                    disabled={busy}
                    onClick={() => void saveWithStatus('draft')}
                  >
                    <Save size={14} /> {busy ? 'Saving…' : 'Save draft'}
                  </button>
                )}
                <button
                  type="button"
                  className="button button-small"
                  disabled={busy}
                  onClick={() => void saveWithStatus('published')}
                >
                  <UploadCloud size={14} /> {busy ? 'Publishing…' : 'Publish live'}
                </button>
              </div>
            </div>
          )}
        </form>
      </div>

      {showPreview && (
        <aside className="cms-preview-pane" aria-label="Editorial live preview">
          <div className="cms-preview-bar">
            <strong>Live preview</strong>
            <div className="cms-icon-row">
              <button
                type="button"
                className="cms-icon-btn"
                onClick={() => setPreviewMode('article')}
              >
                Full post
              </button>
              <button type="button" className="cms-icon-btn" onClick={() => setPreviewMode('card')}>
                Card view
              </button>
            </div>
          </div>
          <div className="cms-preview-canvas">
            <div className="cms-preview-frame" data-viewport={viewport}>
              <div className="cms-preview-block">
                {previewMode === 'card' ? (
                  <ContentCard item={previewItem} />
                ) : (
                  <article>
                    <p className="eyebrow">{previewItem.category}</p>
                    <h1 style={{ marginTop: '0.25rem' }}>{previewItem.title}</h1>
                    <p style={{ color: 'var(--yerh-muted)' }}>{previewItem.excerpt}</p>
                    {previewItem.image && (
                      <PhotoFrame
                        className="cms-preview-photo-frame"
                        src={previewItem.image}
                        alt={previewItem.imageAlt}
                        downloadLabel={previewItem.title}
                        targetWidth={800}
                      />
                    )}
                    {previewItem.downloads.length > 0 && (
                      <DocumentPreviewer
                        downloads={previewItem.downloads}
                        title={previewItem.title}
                        compact
                      />
                    )}
                    {previewItem.blocks.map((b, idx) =>
                      b.type === 'heading' ? (
                        <h2 key={idx}>{b.text || 'Heading'}</h2>
                      ) : b.type === 'list-item' ? (
                        <ul key={idx}>
                          <li>{b.text || 'Bullet item'}</li>
                        </ul>
                      ) : (
                        <p key={idx}>{b.text || 'Paragraph text…'}</p>
                      ),
                    )}
                  </article>
                )}
              </div>
            </div>
          </div>
        </aside>
      )}

      {docPickerOpen && (
        <MediaPickerModal
          media={media}
          folder="publications"
          mode="document"
          onUploaded={onUploaded}
          onSelect={() => setDocPickerOpen(false)}
          onSelectAsset={(asset) => {
            const attached = assetToDownload(asset);
            setDraft((cur) => ({
              ...cur,
              title: cur.title.trim() ? cur.title : attached.label,
              downloads: [...cur.downloads, attached],
            }));
            setInlineDocPreview(true);
            setDocPickerOpen(false);
          }}
          onClose={() => setDocPickerOpen(false)}
        />
      )}
    </div>
  );
}
