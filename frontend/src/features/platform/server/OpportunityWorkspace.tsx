import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Award,
  BarChart3,
  Briefcase,
  CalendarDays,
  Check,
  CheckCircle2,
  Download,
  ExternalLink,
  Eye,
  MousePointerClick,
  Paperclip,
  RefreshCw,
  Send,
  Share2,
  TrendingUp,
} from 'lucide-react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import {
  engagementRepository,
  type OpportunityAnalyticsQuery,
} from '../../../services/laravel-engagement-repository';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { triggerCardErrorFeedback } from '../../../shared/error-feedback';
import { PageIntro } from '../../../shared/PageIntro';
import { RichHtmlContent } from '../../../shared/RichTextEditor';
import { SmartImage } from '../../../shared/SmartImage';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { usePageTitle } from '../../../shared/usePageTitle';
import { AccountLink } from '../../accounts/AccountLink';
import { DocumentPreviewer } from '../../content/DocumentPreviewer';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import {
  formatOpportunityDeadline,
  formatOpportunityMode,
  OpportunityCardView,
  opportunityDetailPath,
  opportunityPublicStatus,
} from './OpportunityCardView';
import { OpportunityStudio } from './OpportunityStudio';
import {
  errorText,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

function OpportunityCatalogue({ dashboard = false }: { dashboard?: boolean }) {
  const { records, error } = useWorkspaceRecords(engagementRepository.opportunities);
  const [query, setQuery] = useState('');
  const [sector, setSector] = useState('');

  const sectors = useMemo(
    () => [...new Set((records ?? []).map((item) => item.sector || 'General'))].sort(),
    [records],
  );

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return (records ?? []).filter(
      (item) =>
        (!sector || (item.sector || 'General') === sector) &&
        (!q ||
          [item.title, item.organiser, item.sector, item.category, item.summary ?? item.description]
            .join(' ')
            .toLowerCase()
            .includes(q)),
    );
  }, [records, query, sector]);

  return (
    <>
      <RecordsFeedback loading={records === null} error={error} />
      {records && (
        <>
          <div className="benefit-toolbar opportunity-toolbar">
            <label>
              Search
              <input
                type="search"
                placeholder="Search title, organiser, sector…"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
              />
            </label>
            <label>
              Sector
              <select value={sector} onChange={(e) => setSector(e.target.value)}>
                <option value="">All sectors</option>
                {sectors.map((s) => (
                  <option key={s}>{s}</option>
                ))}
              </select>
            </label>
          </div>
          {filtered.length > 0 ? (
            <div className="benefit-grid opportunity-cards-grid">
              {filtered.map((item) => (
                <OpportunityCardView key={item.id} item={item} dashboard={dashboard} />
              ))}
            </div>
          ) : (
            <p className="empty-state">No opportunities match your search right now.</p>
          )}
        </>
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
  const closedCount = useMemo(
    () => (records ?? []).filter((item) => opportunityPublicStatus(item) === 'Closed').length,
    [records],
  );

  const matches = useMemo(() => {
    if (!records) return null;
    const query = q.trim().toLowerCase();
    const filtered = records.filter(
      (item) =>
        (!sector || (item.sector || 'General') === sector) &&
        (!category || item.category === category) &&
        (status === 'all' || opportunityPublicStatus(item) === status) &&
        (!query ||
          [
            item.title,
            item.organiser,
            item.sector,
            item.category,
            item.award_value ?? '',
            item.summary ?? '',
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
        Number(b.open) - Number(a.open) ||
        Number(b.featured) - Number(a.featured) ||
        (a.deadline ?? '9999').localeCompare(b.deadline ?? '9999')
      );
    });
  }, [records, sector, category, status, sort, q]);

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
            <div className="benefit-grid opportunity-cards-grid">
              {matches.map((item) => (
                <OpportunityCardView key={item.id} item={item} />
              ))}
            </div>
          ) : (
            <div
              className="empty-state"
              style={{ display: 'grid', gap: '0.65rem', justifyItems: 'center' }}
            >
              <p style={{ margin: 0 }}>No opportunities match these filters.</p>
              {status === 'Open' && closedCount > 0 && (
                <button
                  type="button"
                  className="button button-outline button-small"
                  onClick={() => update('status', 'all')}
                >
                  Show all opportunities ({closedCount} closed)
                </button>
              )}
            </div>
          )}
        </>
      )}
    </>
  );
}

function StandaloneOpportunityApplicationForm({
  slug,
  requireApprovedVenture,
  isEntrepreneur,
  onApplied,
}: {
  slug: string;
  requireApprovedVenture: boolean;
  isEntrepreneur: boolean;
  onApplied: () => void;
}) {
  const { records, error } = useWorkspaceRecords(laravelWorkspace.ventures, isEntrepreneur);
  const ventures = records?.filter((venture) => venture.status === 'approved') ?? [];
  const [ventureId, setVentureId] = useState('');
  const [motivation, setMotivation] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [submitError, setSubmitError] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const formRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    if (ventures.length > 0 && !ventureId) {
      setVentureId(String(ventures[0]!.id));
    }
  }, [ventures, ventureId]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitError('');
    setBusy(true);
    void engagementRepository.trackOpportunity(slug, 'apply_click');
    try {
      const selectedVenture = ventureId ? Number(ventureId) : null;
      if (attachment && attachment.size > 0) {
        const payload = new FormData();
        if (selectedVenture !== null) {
          payload.append('venture_id', String(selectedVenture));
        }
        payload.append('motivation', motivation.trim());
        payload.append('attachment', attachment);
        await engagementRepository.apply(slug, payload);
      } else {
        await engagementRepository.apply(slug, {
          ...(selectedVenture !== null ? { venture_id: selectedVenture } : {}),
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
        <p>Your application has been sent to YERH administrators for review.</p>
        <Link
          className="button button-outline button-small"
          to="/dashboard/opportunities?view=applications"
        >
          Track my applications <ArrowRight size={15} />
        </Link>
      </div>
    );
  }

  if (requireApprovedVenture && isEntrepreneur && records === null) {
    return <RecordsFeedback loading error={error} />;
  }

  if (requireApprovedVenture && ventures.length === 0) {
    return (
      <div className="opportunity-apply-callout">
        <p>This opportunity requires an approved venture before submitting an application.</p>
        <Link className="button" to="/dashboard/workspace?tab=ventures">
          Submit a venture for approval <ArrowRight size={15} />
        </Link>
      </div>
    );
  }

  return (
    <form
      ref={formRef}
      className="opportunity-inline-form"
      onSubmit={(e) => void handleSubmit(e)}
      onInvalidCapture={() => triggerCardErrorFeedback(formRef.current)}
    >
      {isEntrepreneur && ventures.length > 0 && (
        <label>
          {requireApprovedVenture ? 'Approved venture *' : 'Link an approved venture (optional)'}
          <select
            name="venture_id"
            required={requireApprovedVenture}
            value={ventureId}
            onChange={(e) => setVentureId(e.target.value)}
          >
            {!requireApprovedVenture && <option value="">Apply as an individual member</option>}
            {ventures.map((venture) => (
              <option key={venture.id} value={venture.id}>
                {venture.name} ({venture.sector})
              </option>
            ))}
          </select>
        </label>
      )}
      <label>
        Why are you a strong fit for this opportunity? *
        <textarea
          name="motivation"
          required
          minLength={10}
          maxLength={5000}
          rows={5}
          value={motivation}
          onChange={(e) => setMotivation(e.target.value)}
          placeholder="Share your background, venture or project traction, and how this opportunity accelerates your goals..."
        />
      </label>
      <label>
        Pitch deck or supporting document (optional · PDF, Office, image, max 8 MB)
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
  );
}

export function OpportunityDetails({
  slug,
  dashboard = false,
}: {
  slug: string;
  dashboard?: boolean;
}) {
  const session = useLaravelSession();
  const [copied, setCopied] = useState(false);
  const profile = session?.profile ?? null;
  const authReloadKey = `${profile?.id ?? 'anon'}:${profile?.email_verified ? '1' : '0'}:${profile?.role ?? ''}`;
  const load = useCallback(
    (signal: AbortSignal) => {
      void authReloadKey;
      return engagementRepository.opportunity(slug, signal);
    },
    [slug, authReloadKey],
  );
  const { records, error, reload } = useWorkspaceRecords(load);

  usePageTitle(records?.title ? `${records.title} — Opportunity` : 'Opportunity', {
    description: records?.summary || records?.description,
    canonicalPath: `/opportunities/${encodeURIComponent(slug)}`,
  });

  const statusLabel = records ? opportunityPublicStatus(records) : '';
  const modeLabel = formatOpportunityMode(records?.mode);
  const isStaff = profile?.role === 'admin' || profile?.role === 'content_manager';
  const isEntrepreneur = profile?.role === 'entrepreneur';
  const appMode =
    records?.application_mode === 'external'
      ? 'external'
      : records?.application_mode === 'internal'
        ? 'internal'
        : records?.external_url || records?.has_external_url
          ? 'external'
          : 'internal';
  const audience =
    records?.eligibility_audience ?? (appMode === 'external' ? 'public' : 'all_verified');

  async function copyShareLink() {
    const shareUrl = new URL(opportunityDetailPath(slug, false), window.location.origin).href;
    try {
      await navigator.clipboard.writeText(shareUrl);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      window.prompt('Copy opportunity link:', shareUrl);
    }
  }

  const content = (
    <>
      <div className="opportunity-detail-topbar">
        <Link
          className="text-link opportunity-back-link"
          to={dashboard ? '/dashboard/opportunities' : '/opportunities'}
        >
          <ArrowLeft size={15} aria-hidden="true" /> All opportunities
        </Link>
        {records && !records.is_preview && (
          <button
            type="button"
            className="button button-outline button-small"
            onClick={() => void copyShareLink()}
          >
            {copied ? (
              <Check size={14} aria-hidden="true" />
            ) : (
              <Share2 size={14} aria-hidden="true" />
            )}
            {copied ? 'Link copied' : 'Share opportunity'}
          </button>
        )}
      </div>

      <RecordsFeedback loading={records === null} error={error} />

      {records?.is_preview && (
        <div className="opportunity-preview-banner" role="status">
          <Eye size={16} aria-hidden="true" />
          <div>
            <strong>Preview mode ({records.status.replace('_', ' ')})</strong> — This opportunity is
            not publicly visible yet.
          </div>
        </div>
      )}

      {records && (
        <>
          <div className="benefit-detail opportunity-standalone-layout">
            <article className="benefit-prose opportunity-standalone-main">
              {dashboard && (
                <div style={{ marginBottom: '0.75rem' }}>
                  <p className="eyebrow">
                    {records.sector || 'General'} · {records.category}
                  </p>
                  <h1 style={{ margin: '0.25rem 0 0.35rem' }}>{records.title}</h1>
                  <p style={{ color: 'var(--yerh-muted)', margin: 0 }}>
                    Hosted by <strong>{records.organiser}</strong>
                    {records.location ? ` · ${records.location}` : ''}
                  </p>
                </div>
              )}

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
                {records.award_value && (
                  <div>
                    <span>Award / Value</span>
                    <strong className="opportunity-fact-award">
                      <Award size={14} aria-hidden="true" /> {records.award_value}
                    </strong>
                  </div>
                )}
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
                  <strong>{formatOpportunityDeadline(records)}</strong>
                </div>
                {(modeLabel || records.location) && (
                  <div>
                    <span>Format / Location</span>
                    <strong>{[modeLabel, records.location].filter(Boolean).join(' · ')}</strong>
                  </div>
                )}
              </div>

              <h2>About this opportunity</h2>
              <RichHtmlContent html={records.body_html} fallbackText={records.description} />

              {(records.benefits_html || records.benefits) && (
                <>
                  <h2>Benefits &amp; value</h2>
                  <RichHtmlContent html={records.benefits_html} fallbackText={records.benefits} />
                </>
              )}

              {(records.eligibility_html || records.eligibility) && (
                <>
                  <h2>Eligibility &amp; how to apply</h2>
                  <RichHtmlContent
                    html={records.eligibility_html}
                    fallbackText={records.eligibility}
                  />
                </>
              )}

              {records.documents && records.documents.length > 0 && (
                <section aria-label="Supporting opportunity documents">
                  <h2>Call guidelines &amp; supporting documents</h2>
                  <DocumentPreviewer downloads={records.documents} title={records.title} />
                </section>
              )}
            </article>

            <aside
              className="profile-panel opportunity-apply-panel"
              aria-label="Apply for this opportunity"
            >
              <div className="opportunity-apply-panel-head">
                <p className="eyebrow">APPLICATION DESK</p>
                <StatusIndicator status={records.is_preview ? records.status : statusLabel} />
              </div>
              <h2>Apply for this opportunity</h2>
              <p className="opportunity-panel-deadline">
                <CalendarDays size={15} aria-hidden="true" />
                {records.deadline
                  ? `Closes ${formatOpportunityDeadline(records)}`
                  : 'Rolling applications'}
              </p>

              <p className="opportunity-mode-hint">
                {appMode === 'external'
                  ? audience === 'public'
                    ? `Open to everyone · External portal (${records.organiser})`
                    : audience === 'approved_ventures'
                      ? `Approved YERH Ventures only · External portal (${records.organiser})`
                      : `Verified YERH members only · External portal (${records.organiser})`
                  : audience === 'approved_ventures'
                    ? 'Eligibility: Approved YERH Ventures · Apply on YERH'
                    : 'Eligibility: All verified YERH members · Apply on YERH'}
              </p>

              {records.is_preview ? (
                <p className="form-note">
                  Applications will open automatically once this opportunity is published live.
                </p>
              ) : !records.open ? (
                <p className="form-note">
                  {statusLabel === 'Opening soon' && records.opens_at
                    ? `Applications open on ${records.opens_at.replace('T', ' ')} EAT.`
                    : 'Applications for this opportunity are currently closed.'}
                </p>
              ) : appMode === 'external' ? (
                audience === 'public' && records.external_url ? (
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
                      onClick={() =>
                        void engagementRepository.trackOpportunity(slug, 'apply_click')
                      }
                    >
                      Apply now <ExternalLink size={15} aria-hidden="true" />
                    </a>
                  </div>
                ) : !profile ? (
                  <div className="opportunity-apply-callout">
                    <p>
                      {audience === 'approved_ventures'
                        ? 'This opportunity is exclusive to verified YERH Entrepreneurs with an approved venture. Sign in to verify eligibility and unlock the application link.'
                        : 'This opportunity is open to verified YERH members. Sign in with your verified YERH account to unlock the external application link.'}
                    </p>
                    <AccountLink
                      className="button button-gold"
                      search={`?${new URLSearchParams({ redirect: opportunityDetailPath(slug, false) })}`}
                      onClick={() =>
                        void engagementRepository.trackOpportunity(slug, 'apply_click')
                      }
                    >
                      Sign in to apply <ArrowRight size={15} />
                    </AccountLink>
                  </div>
                ) : !profile.email_verified ? (
                  <div className="opportunity-apply-callout">
                    <p>Verify your email address first to unlock the external application link.</p>
                    <Link className="button button-gold" to="/account">
                      Verify account <ArrowRight size={15} />
                    </Link>
                  </div>
                ) : isStaff ? (
                  <div className="opportunity-apply-callout">
                    <p>
                      Signed in as YERH staff. Verified eligible members unlock this external portal
                      after signing in.
                    </p>
                    <div className="workspace-row-actions">
                      {records.external_url && (
                        <a
                          className="button button-gold button-small"
                          href={records.external_url}
                          target="_blank"
                          rel="noreferrer"
                        >
                          Open external portal <ExternalLink size={14} aria-hidden="true" />
                        </a>
                      )}
                      <Link
                        className="button button-outline button-small"
                        to="/dashboard/opportunities"
                      >
                        Opportunities Studio <ArrowRight size={14} />
                      </Link>
                    </div>
                  </div>
                ) : audience === 'approved_ventures' && !records.external_url ? (
                  !isEntrepreneur ? (
                    <div className="opportunity-apply-callout">
                      <p>
                        This opportunity is restricted to verified Entrepreneurs with an approved
                        venture in an incubation cohort.
                      </p>
                      <Link
                        className="button button-gold"
                        to="/incubation-pathway"
                        onClick={() =>
                          void engagementRepository.trackOpportunity(slug, 'apply_click')
                        }
                      >
                        Explore Incubation Cohorts <ArrowRight size={15} />
                      </Link>
                    </div>
                  ) : (
                    <div className="opportunity-apply-callout">
                      <p>
                        This opportunity requires an approved venture on YERH before unlocking the
                        application link.
                      </p>
                      <Link className="button button-gold" to="/dashboard/workspace?tab=ventures">
                        Submit a venture for approval <ArrowRight size={15} />
                      </Link>
                    </div>
                  )
                ) : records.external_url ? (
                  <div className="opportunity-apply-callout">
                    <p>
                      {audience === 'approved_ventures'
                        ? `Your approved venture is eligible. Continue to ${records.organiser}’s portal to complete your application.`
                        : `Your verified YERH account is eligible. Continue to ${records.organiser}’s portal to complete your application.`}
                    </p>
                    <a
                      className="button button-gold"
                      href={records.external_url}
                      target="_blank"
                      rel="noreferrer"
                      onClick={() =>
                        void engagementRepository.trackOpportunity(slug, 'apply_click')
                      }
                    >
                      Apply now <ExternalLink size={15} aria-hidden="true" />
                    </a>
                  </div>
                ) : (
                  <p className="form-note">
                    Application link is currently unavailable for this opportunity.
                  </p>
                )
              ) : isStaff ? (
                <div className="opportunity-apply-callout">
                  <p>
                    You are signed in as YERH staff. Manage submissions or edit this opportunity
                    from the Opportunities Studio.
                  </p>
                  <Link
                    className="button button-outline button-small"
                    to="/dashboard/opportunities"
                  >
                    Open Opportunities Studio <ArrowRight size={15} />
                  </Link>
                </div>
              ) : records.existing_application ? (
                <div className="form-success" role="status">
                  <strong>
                    <CheckCircle2 size={17} aria-hidden="true" /> Application on file
                  </strong>
                  <p>
                    Submission: <strong>{records.existing_application.venture}</strong> · Status:{' '}
                    <strong>{records.existing_application.status}</strong>
                  </p>
                  <Link
                    className="button button-outline button-small"
                    to="/dashboard/opportunities?view=applications"
                  >
                    Track applications <ArrowRight size={15} />
                  </Link>
                </div>
              ) : !profile ? (
                <div className="opportunity-apply-callout">
                  <p>
                    {audience === 'approved_ventures'
                      ? 'Sign in with your YERH Entrepreneur account to apply with your approved venture.'
                      : 'Sign in with your verified YERH account to submit your application.'}
                  </p>
                  <AccountLink
                    className="button button-gold"
                    search={`?${new URLSearchParams({ redirect: opportunityDetailPath(slug, false) })}`}
                    onClick={() => void engagementRepository.trackOpportunity(slug, 'apply_click')}
                  >
                    Sign in to apply <ArrowRight size={15} />
                  </AccountLink>
                </div>
              ) : !profile.email_verified ? (
                <div className="opportunity-apply-callout">
                  <p>Verify your email address first to submit an application.</p>
                  <Link className="button button-gold" to="/account">
                    Verify account <ArrowRight size={15} />
                  </Link>
                </div>
              ) : audience === 'approved_ventures' && !isEntrepreneur ? (
                <div className="opportunity-apply-callout">
                  <p>
                    This opportunity is restricted to verified Entrepreneurs with an approved
                    venture in an incubation cohort.
                  </p>
                  <Link
                    className="button button-gold"
                    to="/incubation-pathway"
                    onClick={() => void engagementRepository.trackOpportunity(slug, 'apply_click')}
                  >
                    Explore Incubation Cohorts <ArrowRight size={15} />
                  </Link>
                </div>
              ) : (
                <StandaloneOpportunityApplicationForm
                  slug={slug}
                  requireApprovedVenture={audience === 'approved_ventures'}
                  isEntrepreneur={isEntrepreneur}
                  onApplied={reload}
                />
              )}
            </aside>
          </div>

          {records.related && records.related.length > 0 && (
            <section
              className="opportunity-related-section"
              aria-labelledby="related-opportunities-heading"
            >
              <h2 id="related-opportunities-heading">More opportunities you might like</h2>
              <div className="benefit-grid opportunity-cards-grid">
                {records.related.map((rel) => (
                  <OpportunityCardView key={rel.id} item={rel} dashboard={dashboard} />
                ))}
              </div>
            </section>
          )}
        </>
      )}
    </>
  );

  if (dashboard) {
    return <div className="dashboard-opportunity-detail">{content}</div>;
  }

  return (
    <>
      <PageIntro
        eyebrow={records ? `${records.sector || 'General'} · ${records.category}` : 'Opportunities'}
        title={records?.title ?? 'Opportunity'}
        description={
          records
            ? `Hosted by ${records.organiser}${records.award_value ? ` · ${records.award_value}` : ''}${records.location ? ` · ${records.location}` : ''}`
            : ''
        }
        heroImage={records?.image || '/media/be-part-of-the-team-3382b8d1.webp'}
        heroImageAlt={records?.title ?? 'Opportunity cover'}
        heroOverlay="navy"
      />
      <section className="container section">{content}</section>
    </>
  );
}

export function LaravelOpportunitiesPage({
  dashboard = false,
  slugOverride,
}: {
  dashboard?: boolean;
  slugOverride?: string;
} = {}) {
  const params = useParams();
  const slug = slugOverride ?? params.slug;

  usePageTitle('Opportunities — Funding, Grants & Market Access', {
    description:
      'Explore funding, grants, fellowships, and market access opportunities for youth entrepreneurs on YERH.',
    canonicalPath: slug ? `/opportunities/${encodeURIComponent(slug)}` : '/opportunities',
  });

  if (slug) {
    return <OpportunityDetails key={slug} slug={slug} dashboard={dashboard} />;
  }

  return (
    <>
      <PageIntro
        eyebrow="Benefits · Opportunities"
        title="Your next opportunity starts here."
        description="Explore curated funding, grants, fellowships, training, and market access opportunities across high-growth sectors."
        heroImage="/media/be-part-of-the-team-3382b8d1.webp"
        heroImageAlt="Youth entrepreneurs collaborating on opportunities"
        heroOverlay="navy"
      />
      <section className="container section">
        <PublicOpportunityCatalogue />
      </section>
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
                  <Link
                    to={opportunityDetailPath(row.slug, true)}
                    style={{ textDecoration: 'none', color: 'inherit' }}
                  >
                    <strong>{row.title}</strong>
                    <div>
                      <small>{row.organiser}</small>
                    </div>
                  </Link>,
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
            'Venture / Applicant Type',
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
                <Link to={opportunityDetailPath(item.slug, true)}>{item.opportunity}</Link>,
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
                      <p>Withdraw your application for {item.opportunity}?</p>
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
  partner = false,
  canReviewSubmissions = admin,
  defaultOrganiser = '',
}: {
  admin: boolean;
  partner?: boolean;
  canReviewSubmissions?: boolean;
  defaultOrganiser?: string;
}) {
  if (partner) {
    return (
      <WorkspaceTabs
        label="Partner opportunity sections"
        views={[
          {
            id: 'studio',
            label: 'My submitted opportunities',
            content: <OpportunityStudio partner defaultOrganiser={defaultOrganiser} />,
          },
          {
            id: 'directory',
            label: 'Browse opportunities',
            content: <OpportunityCatalogue dashboard />,
          },
          {
            id: 'applications',
            label: 'My applications',
            content: <Applications admin={false} />,
          },
        ]}
      />
    );
  }

  if (admin && !canReviewSubmissions) {
    return <OpportunityStudio />;
  }

  return (
    <WorkspaceTabs
      label="Opportunity sections"
      views={[
        {
          id: 'directory',
          label: admin ? 'Opportunities Studio' : 'Browse opportunities',
          content: admin ? <OpportunityStudio /> : <OpportunityCatalogue dashboard />,
        },
        {
          id: 'applications',
          label: admin ? 'Applications' : 'My applications',
          content: <Applications admin={admin} />,
        },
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
