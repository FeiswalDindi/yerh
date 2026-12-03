import {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
  type DragEvent,
  type FormEvent,
} from 'react';
import {
  ArrowDown,
  ArrowUp,
  Award,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Copy,
  ExternalLink,
  Eye,
  EyeOff,
  FileText,
  ImagePlus,
  LayoutGrid,
  Plus,
  RotateCcw,
  Save,
  Send,
  ShieldAlert,
  Trash2,
  UploadCloud,
  XCircle,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import {
  detectDocumentBadge,
  formatDocumentSize,
  type ContentDownload,
} from '../../../domain/content';
import { cmsRepository, type CmsMediaAsset } from '../../../services/laravel-cms-repository';
import {
  engagementRepository,
  type OpportunityApplicationMode,
  type OpportunityEligibilityAudience,
  type OpportunityPlacement,
  type OpportunityRecord,
} from '../../../services/laravel-engagement-repository';
import { KenyaLocationField } from '../../../shared/KenyaLocationField';
import {
  plainTextToRichHtml,
  RichHtmlContent,
  richHtmlToPlainText,
  RichTextEditor,
} from '../../../shared/RichTextEditor';
import { SmartImage } from '../../../shared/SmartImage';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { DocumentPreviewer } from '../../content/DocumentPreviewer';
import {
  formatOpportunityDeadline,
  formatOpportunityMode,
  OpportunityCardView,
  opportunityDetailPath,
} from './OpportunityCardView';
import { errorText, RecordsFeedback } from './WorkspaceActions';
import './cms/cms-studio.css';
import './opportunity-studio.css';

const DEFAULT_SECTORS = [
  'General',
  'Agribusiness',
  'Agritech',
  'Technology',
  'Creative enterprise',
  'Fashion & design',
  'Healthcare',
  'Services',
  'Climate & Green Tech',
  'Finance & Fintech',
  'Education',
  'Manufacturing & Retail',
];

const CATEGORY_SUGGESTIONS = [
  'Grant',
  'Seed Fund',
  'Fellowship',
  'Accelerator',
  'Competition',
  'Market Access',
  'Training',
  'Hackathon',
];

const PLACEMENT_OPTIONS: { id: OpportunityPlacement; label: string; hint: string }[] = [
  {
    id: 'opportunities',
    label: 'Opportunities Directory',
    hint: 'Always discoverable on /opportunities',
  },
  {
    id: 'homepage',
    label: 'Homepage — Featured Opportunities',
    hint: 'Displayed in the main Opportunities section on the front page',
  },
  {
    id: 'homepage_sidebar',
    label: 'Homepage Sidebar Spotlight',
    hint: 'Compact highlight card in the Homepage sidebar',
  },
  {
    id: 'incubation',
    label: 'Incubation Pathway Page',
    hint: 'Shown to founders and cohort applicants on /incubation-pathway',
  },
];

const ACCEPTED_OPP_DOCUMENTS =
  '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

type OpportunityDraft = {
  id?: number;
  slug?: string;
  title: string;
  organiser: string;
  category: string;
  award_value: string;
  sector: string;
  mode: '' | 'online' | 'in_person' | 'hybrid';
  location: string;
  summary: string;
  body_html: string;
  benefits_html: string;
  eligibility_html: string;
  opens_at: string;
  deadline: string;
  application_mode: OpportunityApplicationMode;
  eligibility_audience: OpportunityEligibilityAudience;
  external_url: string;
  image: string;
  documents: ContentDownload[];
  placements: OpportunityPlacement[];
  featured: boolean;
  status: OpportunityRecord['status'];
  organizer_id?: number | null;
  organizer_name?: string | null;
  review_notes?: string | null;
  submissions_count?: number;
};

type ResolvedShortcut = {
  id: number;
  title: string;
  slug: string;
  status: OpportunityRecord['status'];
};

function labelFromFilename(filename: string): string {
  const withoutExt = filename.replace(/\.[^.]+$/, '');
  const clean = withoutExt.replace(/[-_]+/g, ' ').replace(/\s+/g, ' ').trim();
  return clean ? clean.slice(0, 140) : 'Opportunity guide';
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

function move<T>(list: T[], from: number, to: number): T[] {
  if (to < 0 || to >= list.length) return list;
  const copy = [...list];
  const [item] = copy.splice(from, 1);
  if (item === undefined) return list;
  copy.splice(to, 0, item);
  return copy;
}

function normalizeRecordMode(record: OpportunityRecord): {
  application_mode: OpportunityApplicationMode;
  eligibility_audience: OpportunityEligibilityAudience;
} {
  const rawMode = record.application_mode as string | undefined;
  const appMode: OpportunityApplicationMode =
    rawMode === 'external'
      ? 'external'
      : rawMode === 'internal'
        ? 'internal'
        : record.external_url
          ? 'external'
          : 'internal';

  let audience: OpportunityEligibilityAudience =
    record.eligibility_audience ??
    (rawMode === 'approved_ventures'
      ? 'approved_ventures'
      : appMode === 'external'
        ? 'all_verified'
        : 'all_verified');

  if (appMode === 'internal' && audience === 'public') {
    audience = 'all_verified';
  }

  return { application_mode: appMode, eligibility_audience: audience };
}

function toDraft(record?: OpportunityRecord | null, defaultOrganiser = ''): OpportunityDraft {
  if (!record) {
    return {
      title: '',
      organiser: defaultOrganiser,
      category: 'Grant',
      award_value: '',
      sector: 'General',
      mode: 'hybrid',
      location: '',
      summary: '',
      body_html: '',
      benefits_html: '',
      eligibility_html: '',
      opens_at: '',
      deadline: '',
      application_mode: 'external',
      eligibility_audience: 'all_verified',
      external_url: '',
      image: '',
      documents: [],
      placements: ['opportunities'],
      featured: false,
      status: 'draft',
      submissions_count: 0,
    };
  }
  const { application_mode, eligibility_audience } = normalizeRecordMode(record);
  return {
    id: record.id,
    slug: record.slug,
    title: record.title,
    organiser: record.organiser,
    category: record.category,
    award_value: record.award_value ?? '',
    sector: record.sector || 'General',
    mode: record.mode ?? '',
    location: record.location ?? '',
    summary: record.summary ?? '',
    body_html: record.body_html || plainTextToRichHtml(record.description),
    benefits_html: record.benefits_html || plainTextToRichHtml(record.benefits),
    eligibility_html: record.eligibility_html || plainTextToRichHtml(record.eligibility),
    opens_at: record.opens_at ?? '',
    deadline: record.deadline ?? '',
    application_mode,
    eligibility_audience,
    external_url: record.external_url ?? '',
    image: record.image ?? '',
    documents: (record.documents ?? []).map((doc) => ({ ...doc })),
    placements:
      record.placements && record.placements.length > 0
        ? [...record.placements]
        : ['opportunities'],
    featured: Boolean(record.featured),
    status: record.status,
    organizer_id: record.organizer_id ?? null,
    organizer_name: record.organizer_name ?? null,
    review_notes: record.review_notes ?? null,
    submissions_count: record.submissions_count ?? 0,
  };
}

export function OpportunityStudio({
  partner = false,
  defaultOrganiser = '',
}: {
  partner?: boolean;
  defaultOrganiser?: string;
}) {
  const [records, setRecords] = useState<OpportunityRecord[] | null>(null);
  const [loadError, setLoadError] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [query, setQuery] = useState('');
  const [listOpen, setListOpen] = useState(true);
  const [showPreview, setShowPreview] = useState(true);
  const [previewMode, setPreviewMode] = useState<'page' | 'card'>('page');
  const [draft, setDraft] = useState<OpportunityDraft>(() => toDraft(null, defaultOrganiser));
  const [baseline, setBaseline] = useState<string>(() =>
    JSON.stringify(toDraft(null, defaultOrganiser)),
  );
  const [inlineDocPreview, setInlineDocPreview] = useState(false);

  const [uploadingImage, setUploadingImage] = useState(false);
  const [draggingImage, setDraggingImage] = useState(false);
  const [imageError, setImageError] = useState('');

  const [uploadingDoc, setUploadingDoc] = useState(false);
  const [draggingDoc, setDraggingDoc] = useState(false);

  const [reviewNote, setReviewNote] = useState('');
  const [reviewBusy, setReviewBusy] = useState(false);
  const [confirmDeleteId, setConfirmDeleteId] = useState<number | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);
  const [lastResolved, setLastResolved] = useState<ResolvedShortcut | null>(null);

  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');

  const initializedRef = useRef(false);

  const fetchRecords = useCallback(async (signal?: AbortSignal) => {
    try {
      const data = await engagementRepository.manageOpportunities(signal);
      if (!signal?.aborted) {
        setRecords(data);
        setLoadError('');
      }
      return data;
    } catch (cause) {
      if (!signal?.aborted) {
        setLoadError(errorText(cause));
      }
      return null;
    }
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    void fetchRecords(controller.signal);

    const refresh = () => {
      void fetchRecords();
    };
    const onVisible = () => {
      if (document.visibilityState === 'visible') {
        void fetchRecords();
      }
    };
    window.addEventListener('yerh:dashboard-refresh', refresh);
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      controller.abort();
      window.removeEventListener('yerh:dashboard-refresh', refresh);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, [fetchRecords]);

  useEffect(() => {
    if (!records || initializedRef.current) return;
    initializedRef.current = true;
    if (records.length > 0) {
      const next = toDraft(records[0], defaultOrganiser);
      setDraft(next);
      setBaseline(JSON.stringify(next));
      setInlineDocPreview(next.documents.length > 0);
      setReviewNote(records[0]!.review_notes ?? '');
    }
  }, [records, defaultOrganiser]);

  const sectors = useMemo(() => {
    const names = [...DEFAULT_SECTORS, ...(records ?? []).map((r) => r.sector).filter(Boolean)];
    return [...new Set(names)].sort();
  }, [records]);

  const statusCounts = useMemo(() => {
    const list = records ?? [];
    return {
      all: list.length,
      pending_review: list.filter((r) => r.status === 'pending_review').length,
      published: list.filter((r) => r.status === 'published').length,
      draft: list.filter((r) => r.status === 'draft').length,
      rejected: list.filter((r) => r.status === 'rejected').length,
      closed: list.filter((r) => r.status === 'closed').length,
    };
  }, [records]);

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return (records ?? []).filter((item) => {
      if (statusFilter !== 'all' && item.status !== statusFilter) return false;
      if (!q) return true;
      return [
        item.title,
        item.organiser,
        item.organizer_name ?? '',
        item.sector,
        item.category,
        item.status,
      ]
        .join(' ')
        .toLowerCase()
        .includes(q);
    });
  }, [records, statusFilter, query]);

  const hasChanges = JSON.stringify(draft) !== baseline;

  function canDeleteItem(item: {
    status: OpportunityRecord['status'];
    submissions_count?: number;
  }): boolean {
    if ((item.submissions_count ?? 0) > 0) return false;
    if (partner) {
      return !['published', 'closed'].includes(item.status);
    }
    return true;
  }

  function loadIntoEditor(record: OpportunityRecord | null) {
    const next = toDraft(record, defaultOrganiser);
    setDraft(next);
    setBaseline(JSON.stringify(next));
    setInlineDocPreview(next.documents.length > 0);
    setReviewNote(record?.review_notes ?? '');
    setConfirmDeleteId(null);
  }

  function selectRecord(record: OpportunityRecord) {
    loadIntoEditor(record);
    setLastResolved(null);
    setNotice('');
    setError('');
    setImageError('');
    setListOpen(false);
  }

  function createFresh() {
    loadIntoEditor(null);
    setLastResolved(null);
    setNotice('');
    setError('');
    setImageError('');
    setListOpen(false);
  }

  function discardUnsavedDraft() {
    loadIntoEditor(null);
    setLastResolved(null);
    setError('');
    setImageError('');
    setListOpen(true);
    setNotice('Unsaved draft discarded.');
  }

  function duplicateCurrent() {
    const copy: OpportunityDraft = {
      ...draft,
      id: undefined,
      slug: undefined,
      title: draft.title ? `${draft.title} (Copy)`.slice(0, 140) : '',
      status: 'draft',
      featured: false,
      review_notes: null,
      submissions_count: 0,
    };
    setDraft(copy);
    setBaseline(JSON.stringify(toDraft(null, defaultOrganiser)));
    setConfirmDeleteId(null);
    setLastResolved(null);
    setNotice('Duplicated into a fresh draft. Review details and save when ready.');
    setError('');
  }

  async function uploadCoverPhoto(file: File | undefined) {
    if (!file) return;
    if (!file.type.startsWith('image/')) {
      setImageError('Please select a JPG, PNG, WebP, or GIF image.');
      return;
    }
    setUploadingImage(true);
    setImageError('');
    try {
      const asset = await cmsRepository.uploadMedia(
        file,
        draft.title.trim() || file.name.replace(/\.[^.]+$/, '') || 'Opportunity cover',
        'opportunities',
      );
      setDraft((cur) => ({ ...cur, image: asset.url }));
    } catch (cause) {
      setImageError(errorText(cause));
    } finally {
      setUploadingImage(false);
    }
  }

  async function uploadDocuments(files: FileList | null) {
    if (!files?.length) return;
    setUploadingDoc(true);
    setError('');
    try {
      const added: ContentDownload[] = [];
      for (const file of Array.from(files)) {
        const asset = await cmsRepository.uploadMedia(
          file,
          labelFromFilename(file.name),
          'opportunities',
        );
        added.push(assetToDownload(asset));
      }
      if (added.length > 0) {
        setDraft((cur) => ({ ...cur, documents: [...cur.documents, ...added] }));
        setInlineDocPreview(true);
        setNotice(
          added.length === 1
            ? `Uploaded "${added[0]!.fileName}" and attached to this opportunity.`
            : `Uploaded ${added.length} supporting documents.`,
        );
      }
    } catch (cause) {
      setError(errorText(cause));
    } finally {
      setUploadingDoc(false);
    }
  }

  function togglePlacement(placement: OpportunityPlacement) {
    setDraft((cur) => {
      const exists = cur.placements.includes(placement);
      const next = exists
        ? cur.placements.filter((p) => p !== placement)
        : [...cur.placements, placement];
      return {
        ...cur,
        placements: next.length > 0 ? next : ['opportunities'],
      };
    });
  }

  function buildOpportunityPayload(effectiveStatus: OpportunityRecord['status']) {
    const plainBody = richHtmlToPlainText(draft.body_html);
    const audience: OpportunityEligibilityAudience =
      draft.application_mode === 'internal' && draft.eligibility_audience === 'public'
        ? 'all_verified'
        : draft.eligibility_audience;
    return {
      title: draft.title.trim(),
      organiser: draft.organiser.trim(),
      category: draft.category.trim() || 'Grant',
      award_value: draft.award_value.trim() || null,
      sector: draft.sector.trim() || 'General',
      mode: draft.mode || null,
      location: draft.location.trim() || null,
      summary: draft.summary.trim() || null,
      description: plainBody,
      body_html: draft.body_html,
      benefits_html: draft.benefits_html || null,
      eligibility_html: draft.eligibility_html || null,
      opens_at: draft.opens_at || null,
      deadline: draft.deadline || null,
      application_mode: draft.application_mode,
      eligibility_audience: audience,
      external_url:
        draft.application_mode === 'external' ? draft.external_url.trim() || null : null,
      image: draft.image.trim() || null,
      documents: draft.documents.filter((d) => d.href.trim()),
      placements: draft.placements.length > 0 ? draft.placements : ['opportunities'],
      featured: partner ? false : draft.featured,
      status: effectiveStatus,
    };
  }

  function applyMutationResult(
    refreshed: OpportunityRecord[],
    targetId: number,
    previousStatus: OpportunityRecord['status'] | null,
    baseMessage: string,
  ) {
    setRecords(refreshed);
    window.dispatchEvent(new Event('yerh:workspace-updated'));

    const updated = refreshed.find((item) => item.id === targetId);
    const leftFilteredQueue =
      updated !== undefined &&
      (statusFilter === 'pending_review' || statusFilter === 'rejected') &&
      previousStatus === statusFilter &&
      updated.status !== statusFilter;

    if (leftFilteredQueue && updated) {
      const remaining = refreshed.filter((item) => item.status === statusFilter);
      setListOpen(true);
      setLastResolved({
        id: updated.id,
        title: updated.title,
        slug: updated.slug,
        status: updated.status,
      });
      if (remaining.length > 0) {
        loadIntoEditor(remaining[0]!);
        setNotice(
          `${baseMessage} Loaded the next opportunity in ${statusFilter === 'pending_review' ? 'Pending review' : 'Needs revision'}.`,
        );
      } else {
        loadIntoEditor(null);
        setNotice(baseMessage);
      }
      return;
    }

    setLastResolved(null);
    if (updated) {
      loadIntoEditor(updated);
    }
    setNotice(baseMessage);
  }

  async function saveWithStatus(targetStatus: OpportunityRecord['status']) {
    setError('');
    setNotice('');
    setLastResolved(null);
    if (uploadingImage || uploadingDoc) {
      setError('Please wait for your file upload to finish before saving.');
      return;
    }
    if (!draft.title.trim()) {
      setError('Enter an opportunity title before saving.');
      return;
    }
    if (!draft.organiser.trim()) {
      setError('Enter the organiser name before saving.');
      return;
    }
    const plainBody = richHtmlToPlainText(draft.body_html);
    if (!plainBody) {
      setError('Write a full opportunity description before saving.');
      return;
    }

    const effectiveStatus: OpportunityRecord['status'] = partner
      ? targetStatus === 'pending_review'
        ? 'pending_review'
        : 'draft'
      : targetStatus;

    if (
      draft.application_mode === 'external' &&
      (effectiveStatus === 'published' || effectiveStatus === 'pending_review') &&
      !/^https?:\/\//i.test(draft.external_url.trim())
    ) {
      setError(
        'External application mode requires a valid https:// application URL before submitting or publishing.',
      );
      return;
    }

    const previousStatus = draft.id ? draft.status : null;
    setBusy(true);
    try {
      const saved = await engagementRepository.saveOpportunity(
        buildOpportunityPayload(effectiveStatus),
        draft.id,
      );

      const refreshed = await engagementRepository.manageOpportunities();
      const message = partner
        ? effectiveStatus === 'pending_review'
          ? 'Submitted to YERH Admins & Content Managers for approval.'
          : 'Draft saved.'
        : effectiveStatus === 'published'
          ? 'Opportunity published live across your selected placements.'
          : effectiveStatus === 'closed'
            ? 'Opportunity marked as Closed. The detail page remains viewable with an Applications Closed notice.'
            : 'Draft saved.';

      applyMutationResult(refreshed, saved.id, previousStatus, message);
    } catch (cause) {
      setError(errorText(cause));
      const latest = await fetchRecords();
      if (latest && draft.id) {
        const current = latest.find((item) => item.id === draft.id);
        if (current && current.status !== draft.status) {
          loadIntoEditor(current);
        }
      }
    } finally {
      setBusy(false);
    }
  }

  async function handleStaffReview(decision: 'published' | 'rejected') {
    if (!draft.id) return;
    if (decision === 'rejected' && !reviewNote.trim()) {
      setError('Provide a short feedback note when requesting revisions from a partner.');
      return;
    }
    if (
      decision === 'published' &&
      draft.application_mode === 'external' &&
      !/^https?:\/\//i.test(draft.external_url.trim())
    ) {
      setError(
        'Add a valid https:// external application URL below before approving and publishing.',
      );
      return;
    }

    const targetId = draft.id;
    const previousStatus = draft.status;
    setReviewBusy(true);
    setError('');
    setNotice('');
    setLastResolved(null);
    try {
      // Preserve any staff edits made in the form before approving
      if (decision === 'published' && hasChanges) {
        await engagementRepository.saveOpportunity(
          buildOpportunityPayload(previousStatus),
          targetId,
        );
      }
      await engagementRepository.reviewOpportunity(targetId, decision, reviewNote.trim(), {
        placements: draft.placements,
        featured: draft.featured,
      });
      const refreshed = await engagementRepository.manageOpportunities();
      setReviewNote('');
      applyMutationResult(
        refreshed,
        targetId,
        previousStatus,
        decision === 'published'
          ? 'Partner opportunity approved and published live! The partner has been notified.'
          : 'Revision feedback sent to the partner.',
      );
    } catch (cause) {
      setError(errorText(cause));
      const latest = await fetchRecords();
      if (latest) {
        const current = latest.find((item) => item.id === targetId);
        if (current) {
          loadIntoEditor(current);
        }
      }
    } finally {
      setReviewBusy(false);
    }
  }

  async function deleteRecordById(targetId: number, targetTitle: string) {
    setDeletingId(targetId);
    setBusy(true);
    setError('');
    setNotice('');
    setLastResolved(null);
    try {
      await engagementRepository.deleteOpportunity(targetId);
      const refreshed = await engagementRepository.manageOpportunities();
      setRecords(refreshed);
      setConfirmDeleteId(null);
      window.dispatchEvent(new Event('yerh:workspace-updated'));

      if (draft.id === targetId) {
        const nextMatch =
          statusFilter === 'all'
            ? refreshed[0]
            : refreshed.find((item) => item.status === statusFilter);
        loadIntoEditor(nextMatch ?? null);
        setListOpen(true);
      }
      setNotice(`Deleted "${targetTitle}".`);
    } catch (cause) {
      setError(errorText(cause));
      setConfirmDeleteId(null);
      const latest = await fetchRecords();
      if (latest && draft.id === targetId) {
        const current = latest.find((item) => item.id === targetId);
        if (current) {
          loadIntoEditor(current);
        }
      }
    } finally {
      setDeletingId(null);
      setBusy(false);
    }
  }

  function handleFormSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void saveWithStatus(
      partner ? 'pending_review' : draft.status === 'closed' ? 'closed' : 'published',
    );
  }

  const previewRecord: OpportunityRecord = useMemo(() => {
    const plainBody = richHtmlToPlainText(draft.body_html);
    return {
      id: draft.id ?? 0,
      slug: draft.slug || 'preview-opportunity',
      title: draft.title.trim() || 'Untitled opportunity',
      category: draft.category.trim() || 'Grant',
      award_value: draft.award_value.trim() || null,
      sector: draft.sector.trim() || 'General',
      organiser: draft.organiser.trim() || 'Organiser name',
      mode: draft.mode || null,
      location: draft.location.trim() || null,
      summary: draft.summary.trim() || plainBody.slice(0, 200),
      description: plainBody || 'Write your opportunity brief to preview it here.',
      body_html: draft.body_html,
      benefits: richHtmlToPlainText(draft.benefits_html) || null,
      benefits_html: draft.benefits_html || null,
      eligibility: richHtmlToPlainText(draft.eligibility_html) || null,
      eligibility_html: draft.eligibility_html || null,
      opens_at: draft.opens_at || null,
      deadline: draft.deadline || null,
      application_mode: draft.application_mode,
      eligibility_audience: draft.eligibility_audience,
      has_external_url: draft.application_mode === 'external' && Boolean(draft.external_url.trim()),
      can_access_external_url:
        draft.application_mode === 'external' && Boolean(draft.external_url.trim()),
      external_url:
        draft.application_mode === 'external' ? draft.external_url.trim() || null : null,
      image: draft.image.trim() || null,
      documents: draft.documents.filter((d) => d.href.trim()),
      placements: draft.placements,
      featured: draft.featured,
      status: draft.status,
      open: draft.status !== 'closed',
    };
  }, [draft]);

  const validDocs = draft.documents.filter((d) => d.href.trim());
  const previewModeLabel = formatOpportunityMode(previewRecord.mode);
  const canDeleteCurrent = Boolean(draft.id && canDeleteItem(draft));

  return (
    <div className="opp-studio-root">
      <div className="opp-studio-top">
        <div>
          <p className="eyebrow">
            {partner ? 'Partner Opportunity Submissions' : 'Opportunities Studio'}
          </p>
          <p className="cms-helper-text" style={{ margin: '0.15rem 0 0' }}>
            {partner
              ? 'Draft funding calls, fellowships, or market-access opportunities with rich formatting and submit them to YERH staff for review before publishing.'
              : 'Author rich opportunity pages, attach call guidelines, choose which front pages display each opportunity, and review Partner submissions.'}
          </p>
        </div>
        <div className="cms-icon-row">
          <button
            type="button"
            className={`button button-outline button-small${showPreview ? ' is-active' : ''}`}
            onClick={() => setShowPreview((v) => !v)}
          >
            {showPreview ? <EyeOff size={14} /> : <Eye size={14} />}
            {showPreview ? 'Hide preview' : 'Live preview'}
          </button>
          <button type="button" className="button button-small" onClick={createFresh}>
            <Plus size={14} /> New opportunity
          </button>
        </div>
      </div>

      <RecordsFeedback loading={records === null} error={loadError} />

      {error && (
        <div role="alert" className="form-error opp-studio-feedback">
          <span>{error}</span>
          <button type="button" className="cms-icon-btn" onClick={() => setError('')}>
            Dismiss
          </button>
        </div>
      )}

      {notice && (
        <div role="status" className="form-success opp-studio-feedback">
          <span>{notice}</span>
          {lastResolved && (
            <div className="cms-icon-row">
              <button
                type="button"
                className="cms-icon-btn"
                onClick={() => {
                  const found = (records ?? []).find((r) => r.id === lastResolved.id);
                  setStatusFilter(lastResolved.status);
                  if (found) selectRecord(found);
                }}
              >
                Open in {lastResolved.status.replace('_', ' ')}
              </button>
              <Link className="cms-icon-btn" to={opportunityDetailPath(lastResolved.slug, true)}>
                <ExternalLink size={12} /> View page
              </Link>
            </div>
          )}
        </div>
      )}

      <div className={`opp-studio-split${showPreview ? '' : ' is-preview-hidden'}`}>
        <div className="opp-studio-main">
          <section className="cms-card">
            <div className="cms-card-header">
              <div>
                <h2>
                  {partner ? 'My submitted opportunities' : 'All opportunities'} (
                  {records?.length ?? 0})
                </h2>
                {!listOpen && (
                  <p className="cms-helper-text">
                    Editing: <strong>{draft.title || 'New opportunity'}</strong>
                  </p>
                )}
              </div>
              <button
                type="button"
                className="cms-icon-btn"
                aria-expanded={listOpen}
                onClick={() => setListOpen((v) => !v)}
              >
                {listOpen ? (
                  <>
                    <ChevronUp size={14} /> Hide list
                  </>
                ) : (
                  <>
                    <ChevronDown size={14} /> Switch opportunity ({records?.length ?? 0})
                  </>
                )}
              </button>
            </div>

            <div className="cms-filter-bar">
              <div
                className="cms-subtabs"
                role="tablist"
                aria-label="Filter opportunities by status"
              >
                {(
                  [
                    ['all', `All (${statusCounts.all})`],
                    ['pending_review', `Pending review (${statusCounts.pending_review})`],
                    ['rejected', `Needs revision (${statusCounts.rejected})`],
                    ['draft', `Drafts (${statusCounts.draft})`],
                    ['published', `Published (${statusCounts.published})`],
                    ['closed', `Closed (${statusCounts.closed})`],
                  ] as const
                ).map(([key, label]) => (
                  <button
                    key={key}
                    type="button"
                    className={`cms-subtab-btn${
                      key === 'pending_review' && statusCounts.pending_review > 0
                        ? ' is-attention'
                        : key === 'rejected' && statusCounts.rejected > 0
                          ? ' is-revision'
                          : ''
                    }`}
                    aria-pressed={statusFilter === key}
                    onClick={() => {
                      setStatusFilter(key);
                      setConfirmDeleteId(null);
                      setListOpen(true);
                    }}
                  >
                    {label}
                  </button>
                ))}
              </div>
              <input
                type="search"
                placeholder="Search title, organiser, sector…"
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setListOpen(true);
                }}
              />
            </div>

            {listOpen && (
              <div className="cms-editorial-list">
                {filtered.map((item) => {
                  const deletable = canDeleteItem(item);
                  const confirming = confirmDeleteId === item.id;
                  return (
                    <div
                      key={item.id}
                      className={`opp-list-row${draft.id === item.id ? ' is-selected' : ''}`}
                    >
                      <button
                        type="button"
                        className="opp-list-row-main"
                        onClick={() => selectRecord(item)}
                      >
                        {item.image && (
                          <SmartImage
                            className="opportunity-table-thumb"
                            src={item.image}
                            alt=""
                            targetWidth={160}
                          />
                        )}
                        <div className="opp-list-row-text">
                          <strong>{item.title}</strong>
                          <small>
                            {item.organiser}
                            {item.organizer_name ? ` · Partner: ${item.organizer_name}` : ''} ·{' '}
                            {item.sector} · {item.category}
                            {item.award_value ? ` · ${item.award_value}` : ''}
                          </small>
                          <div className="opp-list-row-pills">
                            {(item.placements ?? ['opportunities']).map((p) => (
                              <span key={p} className="opp-placement-chip">
                                {p === 'homepage'
                                  ? 'Homepage'
                                  : p === 'homepage_sidebar'
                                    ? 'Sidebar'
                                    : p === 'incubation'
                                      ? 'Incubation'
                                      : 'Directory'}
                              </span>
                            ))}
                            {typeof item.card_clicks === 'number' && (
                              <span className="opp-metric-chip">
                                {item.card_clicks} views · {item.apply_clicks ?? 0} applies
                              </span>
                            )}
                          </div>
                        </div>
                      </button>
                      <div className="opp-list-row-side">
                        <StatusIndicator status={item.status} />
                        <Link
                          className="cms-icon-btn"
                          to={opportunityDetailPath(item.slug, true)}
                          title="Open opportunity page"
                        >
                          <ExternalLink size={12} /> Open page
                        </Link>
                        {deletable &&
                          (confirming ? (
                            <span className="opp-delete-confirm-group">
                              <button
                                type="button"
                                className="opp-delete-confirm-btn"
                                disabled={deletingId === item.id}
                                onClick={() => void deleteRecordById(item.id, item.title)}
                              >
                                {deletingId === item.id ? 'Deleting…' : 'Confirm delete'}
                              </button>
                              <button
                                type="button"
                                className="cms-icon-btn"
                                disabled={deletingId === item.id}
                                onClick={() => setConfirmDeleteId(null)}
                              >
                                Cancel
                              </button>
                            </span>
                          ) : (
                            <button
                              type="button"
                              className="cms-icon-btn is-danger"
                              title={`Delete "${item.title}"`}
                              disabled={busy}
                              onClick={() => setConfirmDeleteId(item.id)}
                            >
                              <Trash2 size={12} /> Delete
                            </button>
                          ))}
                      </div>
                    </div>
                  );
                })}
                {records && filtered.length === 0 && (
                  <p className="cms-helper-text">
                    {statusFilter === 'pending_review'
                      ? 'All caught up — no opportunities are currently awaiting review.'
                      : statusFilter === 'rejected'
                        ? 'All caught up — no opportunities currently need revisions.'
                        : statusFilter === 'draft'
                          ? 'No saved drafts right now. Click New opportunity to start one.'
                          : 'No opportunities match your filter yet. Click New opportunity to create one.'}
                  </p>
                )}
              </div>
            )}
          </section>

          {!partner &&
            draft.id &&
            (draft.status === 'pending_review' || draft.status === 'rejected') && (
              <section
                className="cms-card opp-review-banner"
                aria-label="Partner opportunity review"
              >
                <div className="opp-review-banner-head">
                  <div>
                    <p className="eyebrow">
                      {draft.status === 'pending_review'
                        ? 'Partner Submission Awaiting Approval'
                        : 'Needs Revision — Pending Resolution'}
                    </p>
                    <h3>
                      {draft.status === 'pending_review'
                        ? `Submitted by ${draft.organizer_name || draft.organiser} — review before publishing`
                        : `Revision requested from ${draft.organizer_name || draft.organiser}`}
                    </h3>
                    <p className="cms-helper-text">
                      {draft.status === 'pending_review'
                        ? 'Inspect the rich content, documents, external link, and front-page placements below, adjust anything needed, then approve to publish live or request revisions.'
                        : 'Edit any details below and click Approve & Publish Live to resolve this item immediately, or update the revision feedback note.'}
                    </p>
                    {draft.status === 'rejected' && draft.review_notes && (
                      <p className="cms-helper-text" style={{ marginTop: '0.4rem' }}>
                        <strong>Current revision note:</strong> {draft.review_notes}
                      </p>
                    )}
                  </div>
                  {draft.slug && (
                    <Link
                      className="button button-outline button-small"
                      to={opportunityDetailPath(draft.slug, true)}
                    >
                      <Eye size={14} /> Preview full page
                    </Link>
                  )}
                </div>
                <label className="cms-field-label">
                  Review feedback note (optional for approval, required if requesting revisions)
                  <textarea
                    rows={2}
                    maxLength={1500}
                    value={reviewNote}
                    onChange={(e) => setReviewNote(e.target.value)}
                    placeholder="Share approval confirmation or list changes needed before publication…"
                  />
                </label>
                <div className="cms-icon-row">
                  <button
                    type="button"
                    className="button button-gold button-small"
                    disabled={reviewBusy || busy}
                    onClick={() => void handleStaffReview('published')}
                  >
                    <CheckCircle2 size={14} />
                    {reviewBusy ? 'Publishing…' : 'Approve & Publish Live'}
                  </button>
                  <button
                    type="button"
                    className="button button-outline button-small"
                    disabled={reviewBusy || busy}
                    onClick={() => void handleStaffReview('rejected')}
                  >
                    <XCircle size={14} />{' '}
                    {draft.status === 'rejected' ? 'Update Revision Note' : 'Request Revisions'}
                  </button>
                </div>
              </section>
            )}

          {partner && draft.status === 'rejected' && draft.review_notes && (
            <div className="cms-card opp-revision-alert" role="alert">
              <ShieldAlert size={18} aria-hidden="true" />
              <div>
                <strong>Revisions requested by YERH Staff</strong>
                <p style={{ margin: '0.25rem 0 0' }}>{draft.review_notes}</p>
                <p style={{ margin: '0.35rem 0 0', fontSize: '0.82rem' }}>
                  Update the details below and click <strong>Submit for approval</strong> to resolve
                  this request and move it back into review.
                </p>
              </div>
            </div>
          )}

          <form className={`cms-card${hasChanges ? ' is-dirty' : ''}`} onSubmit={handleFormSubmit}>
            <div className="cms-card-header">
              <div
                style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '0.6rem' }}
              >
                <h2>{draft.id ? `Editing: ${draft.title}` : 'Create new opportunity'}</h2>
                <StatusIndicator status={draft.status} />
              </div>
              <div className="cms-icon-row">
                {draft.slug && (
                  <Link className="cms-icon-btn" to={opportunityDetailPath(draft.slug, true)}>
                    <ExternalLink size={13} /> Open page
                  </Link>
                )}
                {draft.id && (
                  <button
                    type="button"
                    className="cms-icon-btn"
                    disabled={busy}
                    onClick={duplicateCurrent}
                  >
                    <Copy size={13} /> Duplicate
                  </button>
                )}
                {!draft.id && hasChanges && (
                  <button
                    type="button"
                    className="cms-icon-btn is-danger"
                    disabled={busy}
                    onClick={discardUnsavedDraft}
                  >
                    <Trash2 size={13} /> Discard draft
                  </button>
                )}
                {canDeleteCurrent &&
                  draft.id &&
                  (confirmDeleteId === draft.id ? (
                    <span className="opp-delete-confirm-group">
                      <button
                        type="button"
                        className="opp-delete-confirm-btn"
                        disabled={deletingId === draft.id}
                        onClick={() => void deleteRecordById(draft.id!, draft.title || 'Draft')}
                      >
                        {deletingId === draft.id ? 'Deleting…' : 'Confirm delete'}
                      </button>
                      <button
                        type="button"
                        className="cms-icon-btn"
                        disabled={deletingId === draft.id}
                        onClick={() => setConfirmDeleteId(null)}
                      >
                        Cancel
                      </button>
                    </span>
                  ) : (
                    <button
                      type="button"
                      className="cms-icon-btn is-danger"
                      disabled={busy}
                      onClick={() => setConfirmDeleteId(draft.id!)}
                    >
                      <Trash2 size={13} /> Delete
                    </button>
                  ))}
              </div>
            </div>

            <div className="cms-field-grid">
              <label className="cms-field-label" style={{ gridColumn: '1 / -1' }}>
                Opportunity title *
                <input
                  required
                  maxLength={140}
                  value={draft.title}
                  onChange={(e) => setDraft({ ...draft, title: e.target.value })}
                  placeholder="e.g. Kenya Youth Climate & Agritech Seed Fund 2026"
                />
              </label>

              <label className="cms-field-label">
                Organiser / Funder *
                <input
                  required
                  maxLength={140}
                  value={draft.organiser}
                  onChange={(e) => setDraft({ ...draft, organiser: e.target.value })}
                  placeholder="e.g. YERH / Partner Organisation"
                />
              </label>

              <label className="cms-field-label">
                Award / Funding value (optional highlight badge)
                <input
                  maxLength={120}
                  value={draft.award_value}
                  onChange={(e) => setDraft({ ...draft, award_value: e.target.value })}
                  placeholder="e.g. Up to KES 500,000 · Equity-free"
                />
              </label>

              <label className="cms-field-label">
                Category *
                <input
                  required
                  maxLength={80}
                  list="opp-studio-categories"
                  value={draft.category}
                  onChange={(e) => setDraft({ ...draft, category: e.target.value })}
                  placeholder="Grant, Seed Fund, Fellowship…"
                />
                <datalist id="opp-studio-categories">
                  {CATEGORY_SUGGESTIONS.map((cat) => (
                    <option key={cat} value={cat} />
                  ))}
                </datalist>
              </label>

              <label className="cms-field-label">
                Sector (for filtering &amp; traction analytics) *
                <input
                  required
                  maxLength={100}
                  list="opp-studio-sectors"
                  value={draft.sector}
                  onChange={(e) => setDraft({ ...draft, sector: e.target.value })}
                  placeholder="e.g. Agribusiness, Technology"
                />
                <datalist id="opp-studio-sectors">
                  {sectors.map((s) => (
                    <option key={s} value={s} />
                  ))}
                </datalist>
              </label>

              <label className="cms-field-label">
                Delivery mode
                <select
                  value={draft.mode}
                  onChange={(e) =>
                    setDraft({
                      ...draft,
                      mode: e.target.value as OpportunityDraft['mode'],
                    })
                  }
                >
                  <option value="">Not specified</option>
                  <option value="online">Online</option>
                  <option value="in_person">In person</option>
                  <option value="hybrid">Hybrid</option>
                </select>
              </label>

              <div className="cms-field-label">
                <KenyaLocationField
                  label="Location (County / Sub-County / Nationwide)"
                  value={draft.location}
                  onChange={(formatted) => setDraft({ ...draft, location: formatted })}
                  placeholder="Select County or type Nationwide / Remote"
                />
              </div>
            </div>

            <label className="cms-field-label">
              Short card summary (shown on Homepage &amp; directory cards)
              <textarea
                rows={2}
                maxLength={320}
                value={draft.summary}
                onChange={(e) => setDraft({ ...draft, summary: e.target.value })}
                placeholder="1–2 crisp sentences summarizing what this opportunity offers (auto-filled from your description if left empty)."
              />
            </label>

            <RichTextEditor
              id="opp-body-editor"
              label="Full opportunity description"
              helperText="Use headings, bullet points, bold text, callouts, and links to structure the full opportunity page."
              required
              minHeight={210}
              value={draft.body_html}
              onChange={(html) => setDraft((cur) => ({ ...cur, body_html: html }))}
              placeholder="Describe the opportunity overview, key dates, selection process, and what makes a strong applicant…"
            />

            <RichTextEditor
              id="opp-benefits-editor"
              label="Benefits & value offered (optional)"
              helperText="Highlight funding amounts, mentorship, workspace, or market-access perks."
              minHeight={130}
              value={draft.benefits_html}
              onChange={(html) => setDraft((cur) => ({ ...cur, benefits_html: html }))}
              placeholder="List funding tranches, mentorship hours, investor demos, or technical support…"
            />

            <RichTextEditor
              id="opp-eligibility-editor"
              label="Eligibility criteria & how to apply (optional)"
              helperText="Clarify who qualifies, required documents, and evaluation criteria."
              minHeight={130}
              value={draft.eligibility_html}
              onChange={(html) => setDraft((cur) => ({ ...cur, eligibility_html: html }))}
              placeholder="Age range, venture stage, Kenyan county focus, or required supporting documents…"
            />

            {/* Cover photo upload */}
            <div className="cms-item-card">
              <strong style={{ fontSize: '0.9rem' }}>Cover photo (optional)</strong>
              {draft.image ? (
                <div className="opportunity-photo-preview-card">
                  <div className="opportunity-photo-preview-frame">
                    <img src={draft.image} alt={draft.title || 'Cover preview'} />
                    {uploadingImage && (
                      <div className="opportunity-photo-overlay" role="status">
                        <UploadCloud size={18} aria-hidden="true" />
                        <span>Optimising &amp; uploading photo…</span>
                      </div>
                    )}
                  </div>
                  <div className="opportunity-photo-preview-bar">
                    <div className="opportunity-photo-preview-meta">
                      <strong>Cover photo active</strong>
                      <small>Shown on opportunity cards, homepage showcase, and detail hero</small>
                    </div>
                    <div className="workspace-row-actions">
                      <label
                        className="button button-outline button-small"
                        style={{ cursor: 'pointer' }}
                      >
                        <ImagePlus size={14} /> Replace
                        <input
                          type="file"
                          accept="image/jpeg,image/png,image/webp,image/gif"
                          hidden
                          disabled={uploadingImage}
                          onChange={(e) => {
                            const f = e.target.files?.[0];
                            e.target.value = '';
                            void uploadCoverPhoto(f);
                          }}
                        />
                      </label>
                      <button
                        type="button"
                        className="button button-outline button-small"
                        onClick={() => setDraft({ ...draft, image: '' })}
                      >
                        <Trash2 size={14} /> Remove
                      </button>
                    </div>
                  </div>
                </div>
              ) : (
                <label
                  className={`opportunity-photo-dropzone${draggingImage ? ' is-dragging' : ''}`}
                  onDragOver={(e: DragEvent<HTMLLabelElement>) => {
                    e.preventDefault();
                    setDraggingImage(true);
                  }}
                  onDragLeave={() => setDraggingImage(false)}
                  onDrop={(e: DragEvent<HTMLLabelElement>) => {
                    e.preventDefault();
                    setDraggingImage(false);
                    void uploadCoverPhoto(e.dataTransfer.files?.[0]);
                  }}
                >
                  <ImagePlus size={22} aria-hidden="true" />
                  <strong>
                    {uploadingImage
                      ? 'Uploading & optimising cover photo…'
                      : 'Drag & drop cover photo here, or click to upload'}
                  </strong>
                  <small>
                    JPG, PNG, WebP, or GIF · Optimized automatically for fast page loads
                  </small>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    hidden
                    disabled={uploadingImage}
                    onChange={(e) => {
                      const f = e.target.files?.[0];
                      e.target.value = '';
                      void uploadCoverPhoto(f);
                    }}
                  />
                </label>
              )}
              {imageError && (
                <p role="alert" className="form-error" style={{ margin: 0 }}>
                  {imageError}
                </p>
              )}
            </div>

            {/* Supporting documents upload + inline DocumentPreviewer */}
            <div className="cms-item-card">
              <div className="cms-item-toolbar">
                <div>
                  <strong style={{ fontSize: '0.9rem' }}>
                    Supporting guidelines &amp; downloadable packs ({draft.documents.length})
                  </strong>
                  <p className="cms-helper-text">
                    Attach Call for Applications PDFs, Terms of Reference, or budget templates.
                    Applicants can preview them inline on the opportunity page.
                  </p>
                </div>
                {validDocs.length > 0 && (
                  <button
                    type="button"
                    className={`cms-icon-btn${inlineDocPreview ? ' is-active' : ''}`}
                    onClick={() => setInlineDocPreview((v) => !v)}
                  >
                    {inlineDocPreview ? <EyeOff size={13} /> : <Eye size={13} />}
                    {inlineDocPreview ? 'Hide doc preview' : 'Preview documents'}
                  </button>
                )}
              </div>

              <label
                className={`cms-media-dropzone${draggingDoc ? ' is-dragging' : ''}`}
                onDragOver={(e) => {
                  e.preventDefault();
                  setDraggingDoc(true);
                }}
                onDragLeave={() => setDraggingDoc(false)}
                onDrop={(e) => {
                  e.preventDefault();
                  setDraggingDoc(false);
                  void uploadDocuments(e.dataTransfer.files);
                }}
              >
                <FileText size={20} aria-hidden="true" />
                <strong>
                  {uploadingDoc
                    ? 'Uploading document…'
                    : 'Drag & drop PDF, DOCX, PPTX, or XLSX guidelines here, or click to upload'}
                </strong>
                <small>Max {partner ? '10 MB' : '25 MB'} per file</small>
                <input
                  type="file"
                  multiple
                  hidden
                  disabled={uploadingDoc}
                  accept={ACCEPTED_OPP_DOCUMENTS}
                  onChange={(e) => {
                    void uploadDocuments(e.target.files);
                    e.target.value = '';
                  }}
                />
              </label>

              {draft.documents.length > 0 && (
                <div className="cms-accordion-list">
                  {draft.documents.map((doc, idx) => (
                    <div className="cms-accordion-item" key={`${doc.href}-${idx}`}>
                      <div className="cms-accordion-row">
                        <div className="cms-accordion-main">
                          <span className="cms-source-badge is-uploaded">
                            {detectDocumentBadge(doc)}
                          </span>
                          <div className="cms-accordion-text">
                            <strong>{doc.label || doc.fileName || 'Document'}</strong>
                            <small>
                              {doc.fileName || doc.href}
                              {formatDocumentSize(doc.sizeBytes)
                                ? ` · ${formatDocumentSize(doc.sizeBytes)}`
                                : ''}
                            </small>
                          </div>
                        </div>
                        <div className="cms-icon-row">
                          <button
                            type="button"
                            className="cms-icon-btn"
                            disabled={idx === 0}
                            onClick={() =>
                              setDraft({ ...draft, documents: move(draft.documents, idx, idx - 1) })
                            }
                          >
                            <ArrowUp size={13} />
                          </button>
                          <button
                            type="button"
                            className="cms-icon-btn"
                            disabled={idx >= draft.documents.length - 1}
                            onClick={() =>
                              setDraft({ ...draft, documents: move(draft.documents, idx, idx + 1) })
                            }
                          >
                            <ArrowDown size={13} />
                          </button>
                          <button
                            type="button"
                            className="cms-icon-btn is-danger"
                            onClick={() =>
                              setDraft({
                                ...draft,
                                documents: draft.documents.filter((_, i) => i !== idx),
                              })
                            }
                          >
                            <Trash2 size={13} />
                          </button>
                        </div>
                      </div>
                      <div className="cms-accordion-body">
                        <label className="cms-field-label">
                          Document display title
                          <input
                            maxLength={140}
                            value={doc.label}
                            onChange={(e) =>
                              setDraft({
                                ...draft,
                                documents: draft.documents.map((item, i) =>
                                  i === idx ? { ...item, label: e.target.value } : item,
                                ),
                              })
                            }
                          />
                        </label>
                      </div>
                    </div>
                  ))}
                </div>
              )}

              {inlineDocPreview && validDocs.length > 0 && (
                <DocumentPreviewer
                  downloads={validDocs}
                  title={draft.title || 'Opportunity guidelines'}
                  compact
                />
              )}
            </div>

            {/* Schedule, Application Method & Eligibility */}
            <div className="cms-item-card">
              <strong style={{ fontSize: '0.9rem' }}>
                Application schedule, method &amp; eligibility
              </strong>
              <div className="cms-field-grid">
                <label className="cms-field-label">
                  Opens (EAT · optional)
                  <input
                    type="datetime-local"
                    value={draft.opens_at}
                    onChange={(e) => setDraft({ ...draft, opens_at: e.target.value })}
                  />
                </label>
                <label className="cms-field-label">
                  Deadline (EAT · leave blank for rolling)
                  <input
                    type="datetime-local"
                    value={draft.deadline}
                    onChange={(e) => setDraft({ ...draft, deadline: e.target.value })}
                  />
                </label>
              </div>

              <p className="opp-section-subtitle">1. How applicants apply</p>
              <div className="opp-mode-grid" role="radiogroup" aria-label="How applicants apply">
                {(
                  [
                    [
                      'external',
                      'External application link (Recommended)',
                      'Eligible applicants click Apply now to open the external portal URL (Apply clicks are tracked).',
                    ],
                    [
                      'internal',
                      'Built-in YERH application form',
                      'Applicants submit their motivation and pitch deck directly inside YERH for Admin review.',
                    ],
                  ] as const
                ).map(([value, title, desc]) => (
                  <label
                    key={value}
                    className={`opp-mode-option${draft.application_mode === value ? ' is-selected' : ''}`}
                  >
                    <input
                      type="radio"
                      name="application_mode"
                      value={value}
                      checked={draft.application_mode === value}
                      onChange={() =>
                        setDraft((cur) => ({
                          ...cur,
                          application_mode: value,
                          eligibility_audience:
                            value === 'internal' && cur.eligibility_audience === 'public'
                              ? 'all_verified'
                              : cur.eligibility_audience,
                        }))
                      }
                    />
                    <div>
                      <strong>{title}</strong>
                      <small>{desc}</small>
                    </div>
                  </label>
                ))}
              </div>

              {draft.application_mode === 'external' && (
                <label className="cms-field-label">
                  External application URL (https://) *
                  <input
                    type="url"
                    maxLength={500}
                    value={draft.external_url}
                    onChange={(e) => setDraft({ ...draft, external_url: e.target.value })}
                    placeholder="https://organiser.org/apply"
                  />
                </label>
              )}

              <p className="opp-section-subtitle">2. Who can apply (Eligibility gate)</p>
              <div className="opp-mode-grid" role="radiogroup" aria-label="Who can apply">
                {(
                  [
                    [
                      'all_verified',
                      'All verified YERH members (Recommended)',
                      draft.application_mode === 'external'
                        ? 'Users must sign in with a verified YERH account before unlocking and opening the external Apply link.'
                        : 'Any verified YERH member can submit the built-in form; entrepreneurs may optionally link an approved venture.',
                    ],
                    [
                      'approved_ventures',
                      'Approved ventures only',
                      draft.application_mode === 'external'
                        ? 'Only verified Entrepreneurs with an approved venture can unlock and open the external Apply link.'
                        : 'Restricted strictly to Entrepreneurs selecting one of their approved ventures.',
                    ],
                    ...(draft.application_mode === 'external'
                      ? ([
                          [
                            'public',
                            'Anyone (Public — no login required)',
                            'Any visitor can click Apply and open the external application portal immediately without signing in.',
                          ],
                        ] as const)
                      : []),
                  ] as const
                ).map(([value, title, desc]) => (
                  <label
                    key={value}
                    className={`opp-mode-option${draft.eligibility_audience === value ? ' is-selected' : ''}`}
                  >
                    <input
                      type="radio"
                      name="eligibility_audience"
                      value={value}
                      checked={draft.eligibility_audience === value}
                      onChange={() => setDraft({ ...draft, eligibility_audience: value })}
                    />
                    <div>
                      <strong>{title}</strong>
                      <small>{desc}</small>
                    </div>
                  </label>
                ))}
              </div>
            </div>

            {/* Front-Page Placements */}
            <div className="cms-item-card">
              <div>
                <strong style={{ fontSize: '0.9rem' }}>
                  <LayoutGrid size={15} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
                  Where should this opportunity appear on the site?
                </strong>
                <p className="cms-helper-text">
                  {partner
                    ? 'Suggest front pages where this opportunity fits best. YERH Admins & Content Managers confirm final placements on approval.'
                    : 'Choose every front page that should showcase this opportunity once published.'}
                </p>
              </div>

              <div className="opp-placements-grid">
                {PLACEMENT_OPTIONS.map((option) => {
                  const checked = draft.placements.includes(option.id);
                  return (
                    <label
                      key={option.id}
                      className={`opp-placement-option${checked ? ' is-selected' : ''}`}
                    >
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={() => togglePlacement(option.id)}
                      />
                      <div>
                        <strong>{option.label}</strong>
                        <small>{option.hint}</small>
                      </div>
                    </label>
                  );
                })}
              </div>

              {!partner && (
                <label className="inline-checkbox" style={{ marginTop: '0.35rem' }}>
                  <input
                    type="checkbox"
                    checked={draft.featured}
                    onChange={(e) => setDraft({ ...draft, featured: e.target.checked })}
                  />{' '}
                  Prioritize at top of selected pages (Featured)
                </label>
              )}
            </div>

            {/* Save / Publish Action Bar */}
            <div className="cms-card-actionbar">
              <span className="cms-card-actionbar-status">
                <Save size={14} aria-hidden="true" />
                {hasChanges
                  ? 'Unsaved opportunity changes'
                  : draft.id
                    ? `Current status: ${draft.status.replace('_', ' ')}`
                    : 'New opportunity draft'}
              </span>
              <div className="cms-icon-row">
                {hasChanges && (
                  <button
                    type="button"
                    className="cms-icon-btn is-danger"
                    disabled={busy}
                    onClick={() => {
                      setDraft(JSON.parse(baseline) as OpportunityDraft);
                      setError('');
                      setNotice('');
                    }}
                  >
                    <RotateCcw size={13} /> Reset
                  </button>
                )}

                <button
                  type="button"
                  className="button button-outline button-small"
                  disabled={busy}
                  onClick={() => void saveWithStatus('draft')}
                >
                  <Save size={14} /> {busy ? 'Saving…' : 'Save draft'}
                </button>

                {partner ? (
                  <button
                    type="button"
                    className="button button-gold button-small"
                    disabled={busy}
                    onClick={() => void saveWithStatus('pending_review')}
                  >
                    <Send size={14} /> {busy ? 'Submitting…' : 'Submit for approval'}
                  </button>
                ) : (
                  <>
                    {draft.id && draft.status !== 'closed' && (
                      <button
                        type="button"
                        className="button button-outline button-small"
                        disabled={busy}
                        onClick={() => void saveWithStatus('closed')}
                      >
                        Mark closed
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
                  </>
                )}
              </div>
            </div>
          </form>
        </div>

        {showPreview && (
          <aside
            className="cms-preview-pane opp-preview-pane"
            aria-label="Opportunity live preview"
          >
            <div className="cms-preview-bar">
              <strong>Live preview</strong>
              <div className="cms-icon-row">
                <button
                  type="button"
                  className={`cms-icon-btn${previewMode === 'page' ? ' is-active' : ''}`}
                  onClick={() => setPreviewMode('page')}
                >
                  Full page
                </button>
                <button
                  type="button"
                  className={`cms-icon-btn${previewMode === 'card' ? ' is-active' : ''}`}
                  onClick={() => setPreviewMode('card')}
                >
                  Card view
                </button>
              </div>
            </div>

            <div className="cms-preview-canvas">
              {previewMode === 'card' ? (
                <div style={{ padding: '0.5rem' }}>
                  <OpportunityCardView item={previewRecord} previewOnly />
                </div>
              ) : (
                <article className="opp-preview-article">
                  <div className="tag-list" style={{ marginBottom: '0.5rem' }}>
                    <span>{previewRecord.sector}</span>
                    <span>{previewRecord.category}</span>
                    {previewRecord.award_value && (
                      <span className="opportunity-pill-award">
                        <Award size={12} aria-hidden="true" /> {previewRecord.award_value}
                      </span>
                    )}
                  </div>
                  <h2 style={{ margin: '0.2rem 0 0.35rem', fontSize: '1.35rem' }}>
                    {previewRecord.title}
                  </h2>
                  <p className="cms-helper-text" style={{ marginBottom: '0.85rem' }}>
                    Hosted by <strong>{previewRecord.organiser}</strong>
                    {previewModeLabel || previewRecord.location
                      ? ` · ${[previewModeLabel, previewRecord.location].filter(Boolean).join(' · ')}`
                      : ''}
                    {' · '}Deadline: {formatOpportunityDeadline(previewRecord)}
                    {' · '}
                    {draft.application_mode === 'external'
                      ? draft.eligibility_audience === 'public'
                        ? 'Public external link'
                        : draft.eligibility_audience === 'approved_ventures'
                          ? 'Approved ventures → External link'
                          : 'Verified YERH members → External link'
                      : draft.eligibility_audience === 'approved_ventures'
                        ? 'Approved ventures → YERH form'
                        : 'Verified YERH members → YERH form'}
                  </p>

                  {previewRecord.image && (
                    <SmartImage
                      className="article-image opportunity-detail-cover"
                      src={previewRecord.image}
                      alt={previewRecord.title}
                      targetWidth={800}
                    />
                  )}

                  <div className="opp-preview-section">
                    <h3>About this opportunity</h3>
                    <RichHtmlContent
                      html={previewRecord.body_html}
                      fallbackText={previewRecord.description}
                    />
                  </div>

                  {previewRecord.benefits_html && (
                    <div className="opp-preview-section">
                      <h3>Benefits &amp; value</h3>
                      <RichHtmlContent html={previewRecord.benefits_html} />
                    </div>
                  )}

                  {previewRecord.eligibility_html && (
                    <div className="opp-preview-section">
                      <h3>Eligibility &amp; how to apply</h3>
                      <RichHtmlContent html={previewRecord.eligibility_html} />
                    </div>
                  )}

                  {validDocs.length > 0 && (
                    <DocumentPreviewer downloads={validDocs} title={previewRecord.title} compact />
                  )}
                </article>
              )}
            </div>
          </aside>
        )}
      </div>
    </div>
  );
}
