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
  ArrowLeft,
  ArrowRight,
  ArrowUpRight,
  BarChart3,
  Briefcase,
  CalendarDays,
  CheckCircle2,
  Download,
  ExternalLink,
  ImagePlus,
  MapPin,
  MousePointerClick,
  Paperclip,
  RefreshCw,
  Send,
  Trash2,
  TrendingUp,
  UploadCloud,
} from 'lucide-react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { cmsRepository } from '../../../services/laravel-cms-repository';
import {
  engagementRepository,
  type OpportunityAnalyticsQuery,
  type OpportunityRecord,
} from '../../../services/laravel-engagement-repository';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { triggerCardErrorFeedback } from '../../../shared/error-feedback';
import { PageIntro } from '../../../shared/PageIntro';
import { SmartImage } from '../../../shared/SmartImage';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { usePageTitle } from '../../../shared/usePageTitle';
import { AccountLink } from '../../accounts/AccountLink';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import {
  errorText,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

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

const opportunityPath = (slug: string) => '/opportunities/' + encodeURIComponent(slug);
const deadline = (item: OpportunityRecord) =>
  item.deadline ? item.deadline.replace('T', ' ') + ' EAT' : 'Rolling';
const shortDeadline = (item: OpportunityRecord) => {
  if (!item.deadline) return 'Rolling deadline';
  const parsed = Date.parse(item.deadline + '+03:00');
  if (!Number.isFinite(parsed)) return item.deadline.slice(0, 10);
  return new Date(parsed).toLocaleDateString('en-KE', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Africa/Nairobi',
  });
};
const formatMode = (mode?: string | null) =>
  mode === 'in_person'
    ? 'In person'
    : mode === 'hybrid'
      ? 'Hybrid'
      : mode === 'online'
        ? 'Online'
        : '';
const publicStatus = (item: OpportunityRecord) =>
  item.open
    ? 'Open'
    : item.opens_at && Date.parse(item.opens_at + '+03:00') > Date.now()
      ? 'Opening soon'
      : 'Closed';

function OpportunityCatalogue() {
  const { records, error } = useWorkspaceRecords(engagementRepository.opportunities);
  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {records && (
        <WorkspaceTable
          label="opportunities"
          columns={[
            'Opportunity',
            'Organiser',
            'Sector',
            'Category',
            'Deadline',
            'Status',
            'Action',
          ]}
          rows={records.map((item) => ({
            id: String(item.id),
            search: [
              item.title,
              item.organiser,
              item.sector,
              item.category,
              publicStatus(item),
            ].join(' '),
            cells: [
              item.title,
              item.organiser,
              item.sector || 'General',
              item.category,
              deadline(item),
              <StatusIndicator status={publicStatus(item)} />,
              <Link
                to={opportunityPath(item.slug)}
                onClick={() => void engagementRepository.trackOpportunity(item.slug, 'card_click')}
              >
                View &amp; apply
              </Link>,
            ],
          }))}
        />
      )}
    </>
  );
}

function PublicOpportunityCatalogue() {
  const { records, error } = useWorkspaceRecords(engagementRepository.opportunities);
  const [params, setParams] = useSearchParams();
  const q = params.get('q') ?? '';
  const sector = params.get('sector') ?? '';
  const category = params.get('category') ?? '';
  const status = params.get('status') ?? 'Open';
  const sort = params.get('sort') ?? 'featured';

  const update = (key: string, value: string) =>
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        if (value) next.set(key, value);
        else next.delete(key);
        return next;
      },
      { replace: key === 'q' },
    );

  const sectors = useMemo(
    () => [...new Set((records ?? []).map((item) => item.sector || 'General'))].sort(),
    [records],
  );
  const categories = useMemo(
    () => [...new Set((records ?? []).map((item) => item.category))].sort(),
    [records],
  );

  const matches = useMemo(() => {
    if (!records) return null;
    const query = q.trim().toLowerCase();
    const filtered = records.filter(
      (item) =>
        (!sector || (item.sector || 'General') === sector) &&
        (!category || item.category === category) &&
        (status === 'all' || publicStatus(item) === status) &&
        (!query ||
          [
            item.title,
            item.organiser,
            item.sector,
            item.category,
            item.description,
            item.location ?? '',
          ]
            .join(' ')
            .toLowerCase()
            .includes(query)),
    );
    return [...filtered].sort((a, b) => {
      if (sort === 'deadline') {
        return (a.deadline ?? '9999').localeCompare(b.deadline ?? '9999');
      }
      if (sort === 'title') {
        return a.title.localeCompare(b.title);
      }
      return (
        Number(b.featured) - Number(a.featured) ||
        (a.deadline ?? '9999').localeCompare(b.deadline ?? '9999')
      );
    });
  }, [records, sector, category, status, sort, q]);

  function handleCardOpen(slug: string) {
    void engagementRepository.trackOpportunity(slug, 'card_click');
  }

  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {records && (
        <div className="benefit-toolbar opportunity-toolbar">
          <label>
            Search
            <input
              type="search"
              placeholder="Search title, organiser, sector…"
              value={q}
              onChange={(event) => update('q', event.target.value)}
            />
          </label>
          <label>
            Sector
            <select value={sector} onChange={(event) => update('sector', event.target.value)}>
              <option value="">All sectors</option>
              {sectors.map((value) => (
                <option key={value}>{value}</option>
              ))}
            </select>
          </label>
          <label>
            Category
            <select value={category} onChange={(event) => update('category', event.target.value)}>
              <option value="">All categories</option>
              {categories.map((value) => (
                <option key={value}>{value}</option>
              ))}
            </select>
          </label>
          <label>
            Status
            <select value={status} onChange={(event) => update('status', event.target.value)}>
              <option value="all">All statuses</option>
              <option>Open</option>
              <option>Opening soon</option>
              <option>Closed</option>
            </select>
          </label>
          <label>
            Sort by
            <select value={sort} onChange={(event) => update('sort', event.target.value)}>
              <option value="featured">Recommended</option>
              <option value="deadline">Nearest deadline</option>
              <option value="title">Title A–Z</option>
            </select>
          </label>
          <button type="button" className="text-link" onClick={() => setParams({})}>
            Reset
          </button>
        </div>
      )}
      {matches && (
        <>
          <p className="result-count" role="status">
            {matches.length} {matches.length === 1 ? 'opportunity' : 'opportunities'}
          </p>
          {matches.length ? (
            <div className="benefit-grid opportunity-compact-grid">
              {matches.map((item) => {
                const path = opportunityPath(item.slug);
                const stateLabel = publicStatus(item);
                const closed = stateLabel === 'Closed';
                const modeLabel = formatMode(item.mode);
                return (
                  <article
                    className={`benefit-card opportunity-compact-card${item.featured ? ' benefit-featured' : ''}${closed ? ' is-closed' : ''}`}
                    key={item.id}
                  >
                    <Link
                      to={path}
                      tabIndex={-1}
                      aria-hidden="true"
                      className="opportunity-compact-media"
                      onClick={() => handleCardOpen(item.slug)}
                    >
                      <SmartImage
                        src={item.image || '/media/be-part-of-the-team-3382b8d1.webp'}
                        alt=""
                        targetWidth={480}
                      />
                    </Link>
                    <div className="opportunity-compact-body">
                      <div className="tag-list">
                        <span
                          className={
                            stateLabel === 'Open'
                              ? 'opportunity-pill-open'
                              : stateLabel === 'Opening soon'
                                ? 'opportunity-pill-soon'
                                : 'opportunity-pill-closed'
                          }
                        >
                          {stateLabel}
                        </span>
                        <span>{item.sector || 'General'}</span>
                        <span>{item.category}</span>
                      </div>
                      <p className="eyebrow">{item.organiser}</p>
                      <h3>
                        <Link to={path} onClick={() => handleCardOpen(item.slug)}>
                          {item.title}
                        </Link>
                      </h3>
                      <p className="opportunity-summary">{item.description}</p>
                      <div className="opportunity-meta">
                        <span>
                          <CalendarDays size={13} aria-hidden="true" />
                          {shortDeadline(item)}
                        </span>
                        {(modeLabel || item.location) && (
                          <span>
                            <MapPin size={13} aria-hidden="true" />
                            {[modeLabel, item.location].filter(Boolean).join(' · ')}
                          </span>
                        )}
                      </div>
                      <Link
                        className="text-link opportunity-card-cta"
                        to={path}
                        onClick={() => handleCardOpen(item.slug)}
                      >
                        View &amp; apply <ArrowUpRight size={14} aria-hidden="true" />
                      </Link>
                    </div>
                  </article>
                );
              })}
            </div>
          ) : (
            <p className="empty-state">No opportunities match these filters.</p>
          )}
        </>
      )}
    </>
  );
}

function StandaloneOpportunityApplicationForm({
  slug,
  onApplied,
}: {
  slug: string;
  onApplied: () => void;
}) {
  const { records, error } = useWorkspaceRecords(laravelWorkspace.ventures);
  const ventures = records?.filter((venture) => venture.status === 'approved');
  const [ventureId, setVentureId] = useState('');
  const [motivation, setMotivation] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [submitError, setSubmitError] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const formRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    if (ventures && ventures.length > 0 && !ventureId) {
      setVentureId(String(ventures[0]!.id));
    }
  }, [ventures, ventureId]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitError('');
    setBusy(true);
    void engagementRepository.trackOpportunity(slug, 'apply_click');
    try {
      if (attachment && attachment.size > 0) {
        const payload = new FormData();
        payload.append('venture_id', ventureId);
        payload.append('motivation', motivation.trim());
        payload.append('attachment', attachment);
        await engagementRepository.apply(slug, payload);
      } else {
        await engagementRepository.apply(slug, {
          venture_id: Number(ventureId),
          motivation: motivation.trim(),
        });
      }
      setSubmitted(true);
      onApplied();
    } catch (cause) {
      setSubmitError(errorText(cause));
      triggerCardErrorFeedback(formRef.current);
    } finally {
      setBusy(false);
    }
  }

  if (submitted) {
    return (
      <div className="form-success" role="status">
        <strong>
          <CheckCircle2 size={17} aria-hidden="true" /> Application submitted
        </strong>
        <p>Your venture application has been sent to YERH administrators for review.</p>
        <Link
          className="button button-outline button-small"
          to="/dashboard/opportunities?view=applications"
        >
          Track my applications <ArrowRight size={15} />
        </Link>
      </div>
    );
  }

  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {ventures &&
        (ventures.length ? (
          <form
            ref={formRef}
            className="opportunity-inline-form"
            onSubmit={(e) => void handleSubmit(e)}
            onInvalidCapture={() => triggerCardErrorFeedback(formRef.current)}
          >
            <label>
              Approved venture
              <select
                name="venture_id"
                required
                value={ventureId}
                onChange={(e) => setVentureId(e.target.value)}
              >
                {ventures.map((venture) => (
                  <option key={venture.id} value={venture.id}>
                    {venture.name} ({venture.sector})
                  </option>
                ))}
              </select>
            </label>
            <label>
              Why is your venture a strong fit?
              <textarea
                name="motivation"
                required
                minLength={10}
                maxLength={5000}
                rows={5}
                value={motivation}
                onChange={(e) => setMotivation(e.target.value)}
                placeholder="Share your venture’s traction, objectives, and how this opportunity accelerates your roadmap..."
              />
            </label>
            <label>
              Pitch deck or supporting file (optional · PDF, Office, image, max 8 MB)
              <input
                name="attachment"
                type="file"
                accept=".pdf,.ppt,.pptx,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp"
                onChange={(e) => setAttachment(e.target.files?.[0] ?? null)}
              />
            </label>
            {submitError && (
              <p role="alert" className="form-error">
                {submitError}
              </p>
            )}
            <button type="submit" className="button button-gold" disabled={busy}>
              <Send size={15} aria-hidden="true" />
              {busy ? 'Submitting application…' : 'Apply & Submit Application'}
            </button>
          </form>
        ) : (
          <div className="opportunity-apply-callout">
            <p>
              You need an approved venture before submitting an internal opportunity application.
            </p>
            <Link className="button" to="/dashboard/workspace?tab=ventures">
              Submit a venture for approval <ArrowRight size={15} />
            </Link>
          </div>
        ))}
    </>
  );
}

function OpportunityDetails({ slug }: { slug: string }) {
  const session = useLaravelSession();
  const load = useCallback(
    (signal: AbortSignal) => engagementRepository.opportunity(slug, signal),
    [slug],
  );
  const { records, error, reload } = useWorkspaceRecords(load);
  usePageTitle(records?.title ? `${records.title} — Opportunity` : 'Opportunity', {
    description: records?.description,
    canonicalPath: `/opportunities/${encodeURIComponent(slug)}`,
  });

  const statusLabel = records ? publicStatus(records) : '';
  const modeLabel = formatMode(records?.mode);

  return (
    <>
      <PageIntro
        eyebrow={records ? `${records.sector || 'General'} · ${records.category}` : 'Opportunities'}
        title={records?.title ?? 'Opportunity'}
        description={
          records
            ? `Hosted by ${records.organiser}${records.location ? ` · ${records.location}` : ''}`
            : ''
        }
      />
      <section className="container section">
        <Link
          className="text-link opportunity-back-link"
          to={
            session?.profile?.role === 'entrepreneur'
              ? '/dashboard/opportunities'
              : '/opportunities'
          }
        >
          <ArrowLeft size={15} aria-hidden="true" /> All opportunities
        </Link>
        <RecordsFeedback loading={records === null} error={error} />
        {records && (
          <div className="benefit-detail opportunity-standalone-layout">
            <article className="benefit-prose opportunity-standalone-main">
              {records.image && (
                <SmartImage
                  className="article-image opportunity-detail-cover"
                  src={records.image}
                  alt={records.title}
                  priority
                  targetWidth={1100}
                />
              )}

              <div className="opportunity-facts-bar">
                <div>
                  <span>Organiser</span>
                  <strong>{records.organiser}</strong>
                </div>
                <div>
                  <span>Sector</span>
                  <strong>{records.sector || 'General'}</strong>
                </div>
                <div>
                  <span>Category</span>
                  <strong>{records.category}</strong>
                </div>
                <div>
                  <span>Deadline</span>
                  <strong>{deadline(records)}</strong>
                </div>
                {(modeLabel || records.location) && (
                  <div>
                    <span>Format / Location</span>
                    <strong>{[modeLabel, records.location].filter(Boolean).join(' · ')}</strong>
                  </div>
                )}
              </div>

              <h2>About this opportunity</h2>
              <p>{records.description}</p>

              {records.benefits && (
                <>
                  <h2>Benefits &amp; value</h2>
                  <p>{records.benefits}</p>
                </>
              )}

              {records.eligibility && (
                <>
                  <h2>Eligibility criteria</h2>
                  <p>{records.eligibility}</p>
                </>
              )}
            </article>

            <aside
              className="profile-panel opportunity-apply-panel"
              aria-label="Apply for this opportunity"
            >
              <div className="opportunity-apply-panel-head">
                <p className="eyebrow">APPLICATION DESK</p>
                <StatusIndicator status={statusLabel} />
              </div>
              <h2>Apply for this opportunity</h2>
              <p className="opportunity-panel-deadline">
                <CalendarDays size={15} aria-hidden="true" />
                {records.deadline ? `Closes ${deadline(records)}` : 'Rolling applications'}
              </p>

              {!records.open ? (
                <p className="form-note">
                  {statusLabel === 'Opening soon' && records.opens_at
                    ? `Applications open on ${records.opens_at.replace('T', ' ')} EAT.`
                    : 'Applications for this opportunity are currently closed.'}
                </p>
              ) : records.external_url ? (
                <div className="opportunity-apply-callout">
                  <p>
                    Applications for this opportunity are hosted directly on{' '}
                    <strong>{records.organiser}</strong>’s portal.
                  </p>
                  <a
                    className="button button-gold"
                    href={records.external_url}
                    target="_blank"
                    rel="noreferrer"
                    onClick={() => void engagementRepository.trackOpportunity(slug, 'apply_click')}
                  >
                    Apply now <ExternalLink size={15} aria-hidden="true" />
                  </a>
                </div>
              ) : records.existing_application ? (
                <div className="form-success" role="status">
                  <strong>
                    <CheckCircle2 size={17} aria-hidden="true" /> Application on file
                  </strong>
                  <p>
                    Venture: <strong>{records.existing_application.venture}</strong> · Status:{' '}
                    <strong>{records.existing_application.status}</strong>
                  </p>
                  <Link
                    className="button button-outline button-small"
                    to="/dashboard/opportunities?view=applications"
                  >
                    Track applications <ArrowRight size={15} />
                  </Link>
                </div>
              ) : session?.profile?.role === 'entrepreneur' ? (
                <StandaloneOpportunityApplicationForm slug={slug} onApplied={reload} />
              ) : session?.profile ? (
                <div className="opportunity-apply-callout">
                  <p>
                    Internal opportunity applications require an approved Youth Entrepreneur account
                    with a verified venture.
                  </p>
                  <Link
                    className="button button-gold"
                    to="/account"
                    onClick={() => void engagementRepository.trackOpportunity(slug, 'apply_click')}
                  >
                    Apply for entrepreneur access <ArrowRight size={15} />
                  </Link>
                </div>
              ) : (
                <div className="opportunity-apply-callout">
                  <p>Sign in with your YERH entrepreneur account to submit your application.</p>
                  <AccountLink
                    className="button button-gold"
                    search={`?${new URLSearchParams({ redirect: opportunityPath(slug) })}`}
                    onClick={() => void engagementRepository.trackOpportunity(slug, 'apply_click')}
                  >
                    Sign in to apply <ArrowRight size={15} />
                  </AccountLink>
                </div>
              )}
            </aside>
          </div>
        )}
      </section>
    </>
  );
}

export function LaravelOpportunitiesPage() {
  const { slug } = useParams();
  usePageTitle('Opportunities — Funding, Grants & Market Access', {
    description:
      'Explore funding, grants, fellowships, and market access opportunities for youth entrepreneurs on YERH.',
    canonicalPath: slug ? `/opportunities/${encodeURIComponent(slug)}` : '/opportunities',
  });
  return slug ? (
    <OpportunityDetails key={slug} slug={slug} />
  ) : (
    <>
      <PageIntro
        eyebrow="Benefits · Opportunities"
        title="Your next opportunity starts here."
        description="Explore curated funding, grants, training, and market access opportunities across high-growth sectors."
      />
      <section className="container section">
        <PublicOpportunityCatalogue />
      </section>
    </>
  );
}

function OpportunityCoverPhotoField({
  initialImage,
  titleHint,
}: {
  initialImage?: string | null;
  titleHint?: string;
}) {
  const [photoUrl, setPhotoUrl] = useState(initialImage ?? '');
  const [localPreviewUrl, setLocalPreviewUrl] = useState<string | null>(null);
  const [fileName, setFileName] = useState('');
  const [uploading, setUploading] = useState(false);
  const [dragging, setDragging] = useState(false);
  const [uploadError, setUploadError] = useState('');
  const objectUrlsRef = useRef<string[]>([]);

  useEffect(() => {
    const urls = objectUrlsRef.current;
    return () => {
      urls.forEach((url) => URL.revokeObjectURL(url));
    };
  }, []);

  async function handleFile(file: File | undefined) {
    if (!file) return;
    if (!file.type.startsWith('image/')) {
      setUploadError('Please choose an image file (JPG, PNG, WebP, or GIF).');
      return;
    }
    const preview = URL.createObjectURL(file);
    objectUrlsRef.current.push(preview);
    setLocalPreviewUrl(preview);
    setFileName(file.name);
    setUploading(true);
    setUploadError('');
    try {
      const asset = await cmsRepository.uploadMedia(
        file,
        titleHint?.trim() || file.name.replace(/\.[^.]+$/, '') || 'Opportunity cover photo',
        'opportunities',
      );
      setPhotoUrl(asset.url);
    } catch (cause) {
      setUploadError(
        cause instanceof Error ? cause.message : 'Could not upload the cover photo. Try again.',
      );
      if (!photoUrl) {
        setLocalPreviewUrl(null);
      }
    } finally {
      setUploading(false);
    }
  }

  function handleDrop(event: DragEvent<HTMLLabelElement>) {
    event.preventDefault();
    setDragging(false);
    void handleFile(event.dataTransfer.files?.[0]);
  }

  const previewSrc = localPreviewUrl || photoUrl;

  return (
    <div className="opportunity-photo-field">
      <span className="opportunity-photo-label">Cover photo (optional)</span>
      <input type="hidden" name="image" value={photoUrl} />
      {uploading && <input type="hidden" name="image_uploading" value="1" />}

      {previewSrc ? (
        <div className="opportunity-photo-preview-card">
          <div className="opportunity-photo-preview-frame">
            <img src={previewSrc} alt={titleHint || 'Opportunity cover preview'} />
            {uploading && (
              <div className="opportunity-photo-overlay" role="status">
                <UploadCloud size={18} aria-hidden="true" />
                <span>Optimising &amp; uploading photo…</span>
              </div>
            )}
          </div>
          <div className="opportunity-photo-preview-bar">
            <div className="opportunity-photo-preview-meta">
              <strong>{fileName || 'Cover photo ready'}</strong>
              <small>
                {uploading
                  ? 'Uploading to YERH media library…'
                  : 'Preview of how this cover appears on Opportunity cards & detail page'}
              </small>
            </div>
            <div className="workspace-row-actions">
              <label className="button button-outline button-small" style={{ cursor: 'pointer' }}>
                <ImagePlus size={14} aria-hidden="true" />
                Replace photo
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  hidden
                  disabled={uploading}
                  onChange={(event) => {
                    const file = event.target.files?.[0];
                    event.target.value = '';
                    void handleFile(file);
                  }}
                />
              </label>
              <button
                type="button"
                className="button button-outline button-small"
                disabled={uploading}
                onClick={() => {
                  setPhotoUrl('');
                  setLocalPreviewUrl(null);
                  setFileName('');
                  setUploadError('');
                }}
              >
                <Trash2 size={14} aria-hidden="true" />
                Remove
              </button>
            </div>
          </div>
        </div>
      ) : (
        <label
          className={`opportunity-photo-dropzone${dragging ? ' is-dragging' : ''}`}
          onDragOver={(event) => {
            event.preventDefault();
            setDragging(true);
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={handleDrop}
        >
          <ImagePlus size={24} aria-hidden="true" />
          <strong>Choose a photo file or drag &amp; drop here</strong>
          <small>JPG, PNG, WebP, or GIF · Instant live preview appears before you save</small>
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp,image/gif"
            hidden
            disabled={uploading}
            onChange={(event) => {
              const file = event.target.files?.[0];
              event.target.value = '';
              void handleFile(file);
            }}
          />
        </label>
      )}

      {uploadError && (
        <p role="alert" className="form-error" style={{ margin: 0 }}>
          {uploadError}
        </p>
      )}
    </div>
  );
}

function OpportunityEditor({
  item,
  sectors,
  reload,
}: {
  item?: OpportunityRecord;
  sectors: string[];
  reload: () => void;
}) {
  return (
    <WorkspaceAction
      action={item ? 'Edit' : 'Add opportunity'}
      title={item?.title}
      create={!item}
      save={async (form) => {
        if (form.get('image_uploading') === '1') {
          throw new Error('Please wait for the cover photo upload to finish before saving.');
        }
        await engagementRepository.saveOpportunity(
          {
            title: fieldValue(form, 'title'),
            organiser: fieldValue(form, 'organiser'),
            sector: fieldValue(form, 'sector') || 'General',
            category: fieldValue(form, 'category'),
            mode: fieldValue(form, 'mode') || null,
            location: fieldValue(form, 'location') || null,
            description: fieldValue(form, 'description'),
            benefits: fieldValue(form, 'benefits') || null,
            eligibility: fieldValue(form, 'eligibility') || null,
            opens_at: fieldValue(form, 'opens_at') || null,
            deadline: fieldValue(form, 'deadline') || null,
            external_url: fieldValue(form, 'external_url') || null,
            image: fieldValue(form, 'image') || null,
            featured: form.get('featured') === 'on',
            status: fieldValue(form, 'status'),
          },
          item?.id,
        );
        reload();
      }}
    >
      <label>
        Title
        <input name="title" defaultValue={item?.title} maxLength={140} required />
      </label>
      <div className="workspace-form-grid">
        <label>
          Organiser
          <input name="organiser" defaultValue={item?.organiser} maxLength={140} required />
        </label>
        <label>
          Category
          <input
            name="category"
            defaultValue={item?.category}
            placeholder="e.g. Grant, Seed Fund, Fellowship"
            maxLength={80}
            required
          />
        </label>
      </div>
      <div className="workspace-form-grid">
        <label>
          Sector (for analytics &amp; filtering)
          <input
            name="sector"
            list="opportunity-sector-suggestions"
            defaultValue={item?.sector ?? 'General'}
            placeholder="e.g. Agribusiness, Technology"
            maxLength={100}
            required
          />
          <datalist id="opportunity-sector-suggestions">
            {sectors.map((s) => (
              <option key={s} value={s} />
            ))}
          </datalist>
        </label>
        <label>
          Delivery mode
          <select name="mode" defaultValue={item?.mode ?? ''}>
            <option value="">Not specified</option>
            <option value="online">Online</option>
            <option value="in_person">In person</option>
            <option value="hybrid">Hybrid</option>
          </select>
        </label>
      </div>
      <label>
        Location (optional)
        <input
          name="location"
          defaultValue={item?.location ?? ''}
          placeholder="e.g. Nairobi / Nationwide"
          maxLength={120}
        />
      </label>
      <label>
        Description
        <textarea
          name="description"
          defaultValue={item?.description}
          rows={4}
          maxLength={5000}
          required
        />
      </label>
      <label>
        Benefits &amp; value (optional)
        <textarea
          name="benefits"
          defaultValue={item?.benefits ?? ''}
          rows={3}
          maxLength={3000}
          placeholder="Funding amount, mentorship, market access, or technical support..."
        />
      </label>
      <label>
        Eligibility criteria (optional)
        <textarea
          name="eligibility"
          defaultValue={item?.eligibility ?? ''}
          rows={3}
          maxLength={3000}
          placeholder="Stage, age range, registration, or sector requirements..."
        />
      </label>
      <div className="workspace-form-grid">
        <label>
          Opens (EAT)
          <input name="opens_at" type="datetime-local" defaultValue={item?.opens_at ?? undefined} />
        </label>
        <label>
          Deadline (EAT)
          <input name="deadline" type="datetime-local" defaultValue={item?.deadline ?? undefined} />
        </label>
      </div>
      <label>
        External application URL (optional)
        <input
          name="external_url"
          type="url"
          defaultValue={item?.external_url ?? undefined}
          maxLength={500}
        />
      </label>
      <OpportunityCoverPhotoField initialImage={item?.image} titleHint={item?.title} />
      <label className="inline-checkbox">
        <input type="checkbox" name="featured" defaultChecked={Boolean(item?.featured)} />{' '}
        Prioritize at top of Opportunities directory (no &ldquo;Featured&rdquo; label banner shown)
      </label>
      <label>
        Publication
        <select name="status" defaultValue={item?.status ?? 'draft'}>
          <option value="draft">Draft</option>
          <option value="published">Published</option>
          <option value="closed">Closed</option>
        </select>
      </label>
    </WorkspaceAction>
  );
}

function OpportunityRegistry() {
  const { records, error, reload } = useWorkspaceRecords(engagementRepository.manageOpportunities);
  const sectorSuggestions = useMemo(() => {
    const names = [...DEFAULT_SECTORS, ...(records ?? []).map((r) => r.sector).filter(Boolean)];
    return [...new Set(names)].sort();
  }, [records]);

  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {records && (
        <WorkspaceTable
          label="managed opportunities"
          columns={[
            'Opportunity',
            'Sector',
            'Category',
            'Deadline',
            'Card clicks',
            'Apply clicks',
            'Status',
            'Action',
          ]}
          actions={<OpportunityEditor sectors={sectorSuggestions} reload={reload} />}
          rows={records.map((item) => ({
            id: String(item.id),
            search: [item.title, item.organiser, item.sector, item.category, item.status].join(' '),
            cells: [
              <div className="opportunity-table-title">
                {item.image && (
                  <SmartImage
                    className="opportunity-table-thumb"
                    src={item.image}
                    alt=""
                    targetWidth={160}
                  />
                )}
                <div>
                  <strong>{item.title}</strong>
                  <div>
                    <small>{item.organiser}</small>
                  </div>
                </div>
              </div>,
              item.sector || 'General',
              item.category,
              deadline(item),
              item.card_clicks ?? 0,
              item.apply_clicks ?? 0,
              <StatusIndicator status={item.status} />,
              <OpportunityEditor item={item} sectors={sectorSuggestions} reload={reload} />,
            ],
          }))}
        />
      )}
    </>
  );
}

function OpportunityAnalyticsPanel() {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [sector, setSector] = useState('');
  const [category, setCategory] = useState('');

  const query = useMemo<OpportunityAnalyticsQuery>(
    () => ({
      ...(from ? { from } : {}),
      ...(to ? { to } : {}),
      ...(sector ? { sector } : {}),
      ...(category ? { category } : {}),
    }),
    [from, to, sector, category],
  );

  const load = useCallback(
    (signal: AbortSignal) => engagementRepository.opportunityAnalytics(query, signal),
    [query],
  );
  const { records, error, reload } = useWorkspaceRecords(load);

  const maxSectorInteractions = useMemo(() => {
    if (!records?.by_sector.length) return 1;
    return Math.max(1, ...records.by_sector.map((row) => row.card_clicks + row.apply_clicks));
  }, [records]);

  return (
    <div className="opportunity-analytics-wrap">
      <div className="profile-panel opportunity-analytics-filters">
        <div className="opportunity-analytics-filter-fields">
          <label>
            From date
            <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
          </label>
          <label>
            To date
            <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
          </label>
          <label>
            Sector
            <select value={sector} onChange={(e) => setSector(e.target.value)}>
              <option value="">All sectors</option>
              {(records?.available_sectors ?? []).map((s) => (
                <option key={s} value={s}>
                  {s}
                </option>
              ))}
            </select>
          </label>
          <label>
            Category
            <select value={category} onChange={(e) => setCategory(e.target.value)}>
              <option value="">All categories</option>
              {(records?.available_categories ?? []).map((c) => (
                <option key={c} value={c}>
                  {c}
                </option>
              ))}
            </select>
          </label>
        </div>
        <div className="opportunity-analytics-actions">
          <button type="button" className="button button-outline button-small" onClick={reload}>
            <RefreshCw size={14} aria-hidden="true" /> Refresh
          </button>
          <a
            className="button button-outline button-small"
            href={engagementRepository.opportunityAnalyticsExportUrl('sectors', query)}
            download
          >
            <Download size={14} aria-hidden="true" /> Export Sector Analytics CSV
          </a>
          <a
            className="button button-small"
            href={engagementRepository.opportunityAnalyticsExportUrl('opportunities', query)}
            download
          >
            <Download size={14} aria-hidden="true" /> Export Opportunities CSV
          </a>
        </div>
      </div>

      <RecordsFeedback loading={records === null} error={error} />

      {records && (
        <>
          <div
            className="workspace-stats opportunity-kpi-grid"
            aria-label="Opportunities engagement KPIs"
          >
            <div>
              <strong>{records.summary.total_card_clicks.toLocaleString('en-KE')}</strong>
              <span>
                <MousePointerClick size={13} aria-hidden="true" /> Total card clicks
              </span>
            </div>
            <div>
              <strong>{records.summary.total_apply_clicks.toLocaleString('en-KE')}</strong>
              <span>
                <Send size={13} aria-hidden="true" /> Actual Apply clicks
              </span>
            </div>
            <div>
              <strong>{records.summary.total_submissions.toLocaleString('en-KE')}</strong>
              <span>
                <Briefcase size={13} aria-hidden="true" /> Submitted applications
              </span>
            </div>
            <div>
              <strong>{records.summary.click_to_apply_rate}%</strong>
              <span>
                <TrendingUp size={13} aria-hidden="true" /> Click-to-Apply rate
              </span>
            </div>
            <div>
              <strong>{records.summary.top_sector ?? '—'}</strong>
              <span>
                <BarChart3 size={13} aria-hidden="true" /> Top traction sector
              </span>
            </div>
          </div>

          <section
            className="profile-panel opportunity-sector-panel"
            aria-labelledby="sector-traction-heading"
          >
            <div className="opportunity-section-heading">
              <h2 id="sector-traction-heading">
                <BarChart3 size={18} aria-hidden="true" /> Sector Traction Analytics
              </h2>
              <span>Ranked by total card &amp; Apply engagement</span>
            </div>

            {records.by_sector.length === 0 ? (
              <p className="empty-state">
                No sector analytics recorded for the selected filters yet.
              </p>
            ) : (
              <div className="opportunity-sector-bars">
                {records.by_sector.map((row) => {
                  const total = row.card_clicks + row.apply_clicks;
                  const widthPct =
                    total > 0 ? Math.max(4, Math.round((total / maxSectorInteractions) * 100)) : 0;
                  return (
                    <div className="opportunity-sector-bar-row" key={row.sector}>
                      <div className="opportunity-sector-meta">
                        <strong>{row.sector}</strong>
                        <span>
                          {row.card_clicks} card clicks · {row.apply_clicks} Apply clicks ·{' '}
                          {row.submissions} submissions ({row.traction_share_pct}% share)
                        </span>
                      </div>
                      <div className="opportunity-sector-track" aria-hidden="true">
                        <div
                          className="opportunity-sector-fill"
                          style={{ width: `${widthPct}%` }}
                        />
                      </div>
                    </div>
                  );
                })}
              </div>
            )}

            <WorkspaceTable
              label="sector engagement breakdown"
              columns={[
                'Sector',
                'Opportunities',
                'Card clicks',
                'Apply clicks',
                'Applications',
                'Apply rate',
                'Traction share',
              ]}
              exportName="yerh-opportunity-sectors.csv"
              exportLabel="Export table CSV"
              rows={records.by_sector.map((row) => ({
                id: row.sector,
                search: row.sector,
                csv: [
                  row.sector,
                  row.opportunities_count,
                  row.card_clicks,
                  row.apply_clicks,
                  row.submissions,
                  `${row.apply_rate}%`,
                  `${row.traction_share_pct}%`,
                ],
                cells: [
                  row.sector,
                  row.opportunities_count,
                  row.card_clicks,
                  row.apply_clicks,
                  row.submissions,
                  `${row.apply_rate}%`,
                  `${row.traction_share_pct}%`,
                ],
              }))}
            />
          </section>

          <section
            className="profile-panel opportunity-sector-panel"
            aria-labelledby="opp-engagement-heading"
          >
            <div className="opportunity-section-heading">
              <h2 id="opp-engagement-heading">Per-Opportunity Engagement</h2>
              <span>{records.by_opportunity.length} opportunities</span>
            </div>

            <WorkspaceTable
              label="opportunity engagement metrics"
              columns={[
                'Opportunity',
                'Sector',
                'Category',
                'Status',
                'Card clicks',
                'Apply clicks',
                'Applications',
                'Apply rate',
              ]}
              exportName="yerh-opportunities-engagement.csv"
              exportLabel="Export table CSV"
              rows={records.by_opportunity.map((row) => ({
                id: String(row.id),
                search: [row.title, row.organiser, row.sector, row.category, row.status].join(' '),
                csv: [
                  row.title,
                  row.sector,
                  row.category,
                  row.status,
                  row.card_clicks,
                  row.apply_clicks,
                  row.submissions,
                  `${row.apply_rate}%`,
                ],
                cells: [
                  <>
                    <strong>{row.title}</strong>
                    <div>
                      <small>{row.organiser}</small>
                    </div>
                  </>,
                  row.sector,
                  row.category,
                  <StatusIndicator status={row.status} />,
                  row.card_clicks,
                  row.apply_clicks,
                  row.submissions,
                  `${row.apply_rate}%`,
                ],
              }))}
            />
          </section>
        </>
      )}
    </div>
  );
}

function Applications({ admin }: { admin: boolean }) {
  const { records, error, reload } = useWorkspaceRecords(engagementRepository.applications);
  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {records && (
        <WorkspaceTable
          label="opportunity applications"
          columns={[
            'Opportunity',
            'Venture',
            ...(admin ? ['Applicant'] : []),
            'Application',
            'Decision',
            'Action',
          ]}
          rows={records.map((item) => {
            const actionable = ['submitted', 'shortlisted'].includes(item.status);
            return {
              id: String(item.id),
              search: [item.opportunity, item.applicant, item.venture, item.status].join(' '),
              cells: [
                item.opportunity,
                item.venture,
                ...(admin ? [item.applicant] : []),
                <>
                  <div>{item.motivation}</div>
                  {item.has_attachment && (
                    <p>
                      <a
                        className="workspace-attachment-link"
                        href={engagementRepository.applicationAttachmentUrl(item.id)}
                        target="_blank"
                        rel="noreferrer"
                      >
                        <Paperclip size={14} aria-hidden="true" />{' '}
                        {item.attachment_name || 'Download attached file'}
                      </a>
                    </p>
                  )}
                </>,
                <>
                  <StatusIndicator status={item.status} />
                  {item.review_notes && <div>{item.review_notes}</div>}
                </>,
                actionable && (
                  <WorkspaceAction
                    action={admin ? 'Review' : 'Withdraw'}
                    title={item.opportunity}
                    save={async (form) => {
                      await engagementRepository.decide(
                        item.id,
                        admin ? fieldValue(form, 'decision') : 'withdrawn',
                        fieldValue(form, 'note'),
                      );
                      reload();
                    }}
                  >
                    {admin ? (
                      <>
                        <label>
                          Decision
                          <select name="decision">
                            <option value="shortlisted">Shortlist</option>
                            <option value="accepted">Accept</option>
                            <option value="rejected">Reject</option>
                          </select>
                        </label>
                        <label>
                          Note (required to reject)
                          <textarea name="note" maxLength={1500} />
                        </label>
                      </>
                    ) : (
                      <p>Withdraw the application for {item.venture}?</p>
                    )}
                  </WorkspaceAction>
                ),
              ],
            };
          })}
        />
      )}
    </>
  );
}

export function OpportunityWorkspace({
  admin,
  canReviewSubmissions = admin,
}: {
  admin: boolean;
  canReviewSubmissions?: boolean;
}) {
  if (admin && !canReviewSubmissions) {
    return <OpportunityRegistry />;
  }
  return (
    <WorkspaceTabs
      label="Opportunity sections"
      views={[
        {
          id: 'directory',
          label: admin ? 'Manage opportunities' : 'Browse opportunities',
          content: admin ? <OpportunityRegistry /> : <OpportunityCatalogue />,
        },
        { id: 'applications', label: 'Applications', content: <Applications admin={admin} /> },
        ...(admin && canReviewSubmissions
          ? [
              {
                id: 'analytics',
                label: 'Engagement & Analytics',
                content: <OpportunityAnalyticsPanel />,
              },
            ]
          : []),
      ]}
    />
  );
}
