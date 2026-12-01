import { useState } from 'react';
import { BellRing, Calendar, CheckCircle2, FileCheck2, FileUp } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { cohortStatusLabel, formatCohortRange } from '../../../domain/cohorts';
import { laravelProgramme } from '../../../services/laravel-programme-repository';
import {
  laravelWorkspace,
  type FounderCohortOption,
  type FounderCohortsSummary,
  type Venture,
} from '../../../services/laravel-workspace-repository';
import { KenyaLocationField } from '../../../shared/KenyaLocationField';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable } from '../workspace/WorkspaceControls';
import { SectorSelect } from './MarketplaceSectors';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import {
  DecisionAction,
  errorText,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

export function VentureWorkspace({ admin }: { admin: boolean }) {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.ventures);
  const founderCohorts = useWorkspaceRecords(laravelWorkspace.myCohorts, !admin);
  const [cohortFilter, setCohortFilter] = useState('');

  const refreshAll = () => {
    reload();
    if (!admin) founderCohorts.reload();
  };

  const cohortSummary = admin ? null : founderCohorts.records;
  const availableCohorts = cohortSummary?.cohorts ?? [];
  const openCohortsCount = cohortSummary?.open_cohorts_count ?? 0;
  const eligibleCohortsCount = cohortSummary?.eligible_cohorts_count ?? 0;

  const filterOptions = Array.from(
    new Map(
      (records ?? [])
        .filter((v) => v.cohort_id && v.cohort_name)
        .map((v) => [String(v.cohort_id), v.cohort_name!]),
    ),
  );
  const hasLegacy = (records ?? []).some((v) => !v.cohort_id);

  const visibleVentures = (records ?? []).filter((venture) => {
    if (!cohortFilter) return true;
    if (cohortFilter === 'none') return !venture.cohort_id;
    return String(venture.cohort_id ?? '') === cohortFilter;
  });

  return (
    <>
      <RecordsFeedback
        error={error || (!admin ? founderCohorts.error : '')}
        loading={records === null || (!admin && founderCohorts.records === null)}
      />

      {!admin && cohortSummary && openCohortsCount === 0 && (
        <CohortIntakeClosedNotice summary={cohortSummary} onJoined={founderCohorts.reload} />
      )}

      {!admin && cohortSummary && openCohortsCount > 0 && eligibleCohortsCount === 0 && (
        <div className="cohort-intake-notice cohort-intake-notice--info" role="status">
          <CheckCircle2 size={18} aria-hidden="true" />
          <div>
            <strong>One venture per cohort limit reached</strong>
            <p>
              You have already submitted a venture for every currently open cohort at{' '}
              {cohortSummary.institution?.name ?? 'your institution'}. You will be able to add
              another venture when the next cohort intake opens.
            </p>
          </div>
        </div>
      )}

      {records && (
        <WorkspaceTable
          label="ventures"
          empty={
            !admin && openCohortsCount === 0
              ? 'No ventures submitted yet. Once your institution opens a cohort intake, you can submit your venture here.'
              : 'No ventures match the selected cohort filter.'
          }
          columns={['Venture', 'Cohort', 'Institution', 'Review', 'Action']}
          actions={
            <>
              {(filterOptions.length > 0 || hasLegacy) && (
                <label className="workspace-toolbar-filter">
                  Cohort
                  <select value={cohortFilter} onChange={(e) => setCohortFilter(e.target.value)}>
                    <option value="">All cohorts</option>
                    {filterOptions.map(([id, name]) => (
                      <option key={id} value={id}>
                        {name}
                      </option>
                    ))}
                    {hasLegacy && <option value="none">General / Legacy</option>}
                  </select>
                </label>
              )}
              {!admin && eligibleCohortsCount > 0 && (
                <VentureForm cohorts={availableCohorts} reload={refreshAll} />
              )}
            </>
          }
          rows={visibleVentures.map((venture) => ({
            id: String(venture.id),
            search: [
              venture.name,
              venture.cohort_name ?? 'General',
              venture.institution,
              venture.owner,
              venture.sector,
              venture.status,
            ].join(' '),
            cells: [
              <>
                <strong>{venture.name}</strong>
                <p>
                  {venture.sector} · {venture.location}
                </p>
                <p>{venture.description}</p>
                {venture.has_proposal_document && (
                  <ReceiptPreviewModal
                    url={laravelWorkspace.ventureProposalUrl(venture.id)}
                    label={venture.proposal_document_name || 'View innovation proposal'}
                    title={`Innovation proposal — ${venture.name}`}
                  />
                )}
              </>,
              venture.cohort_name ? (
                <div>
                  <strong>{venture.cohort_name}</strong>
                  {venture.cohort_status && (
                    <div className="users-meta-text">
                      {cohortStatusLabel(venture.cohort_status)}
                    </div>
                  )}
                </div>
              ) : (
                <span className="users-meta-text">General / Legacy</span>
              ),
              <>
                {venture.institution}
                {admin && <p>{venture.owner}</p>}
              </>,
              <>
                <StatusIndicator status={venture.status} />
                {venture.decision_note && <p>{venture.decision_note}</p>}
              </>,
              admin && venture.status === 'pending' ? (
                <DecisionAction
                  name={venture.name}
                  decide={async (decision, note) => {
                    await laravelWorkspace.review('ventures', venture.id, decision, note);
                    refreshAll();
                  }}
                />
              ) : !admin && venture.status === 'rejected' ? (
                <VentureForm venture={venture} cohorts={availableCohorts} reload={refreshAll} />
              ) : (
                '—'
              ),
            ],
          }))}
        />
      )}
    </>
  );
}

function CohortIntakeClosedNotice({
  summary,
  onJoined,
}: {
  summary: FounderCohortsSummary;
  onJoined: () => void;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [joining, setJoining] = useState(false);
  const [joinedMessage, setJoinedMessage] = useState('');
  const [joinError, setJoinError] = useState('');

  const institution = summary.institution;
  const upcoming = summary.cohorts.filter((c) => c.status === 'upcoming');
  const alreadyNotified = summary.on_waitlist || Boolean(joinedMessage);

  async function handleJoinWaitlist() {
    if (!profile || !institution) return;
    setJoining(true);
    setJoinError('');
    try {
      const result = await laravelProgramme.joinCohortWaitlist({
        cohort_key: `institution-${institution.slug}`.slice(0, 80),
        cohort_title: `${institution.name} Cohort Intake`,
        institution_slug: institution.slug,
        name: profile.name,
        email: profile.email,
      });
      setJoinedMessage(result.message);
      onJoined();
    } catch (err) {
      setJoinError(errorText(err));
    } finally {
      setJoining(false);
    }
  }

  return (
    <section className="cohort-intake-notice" aria-label="Cohort intake notice">
      <div className="cohort-intake-notice-body">
        <div className="cohort-intake-notice-head">
          <BellRing size={20} aria-hidden="true" />
          <div>
            <h3>No cohort intake is open for your institution yet</h3>
            <p>
              No cohort intake is open for{' '}
              <strong>{institution?.name ?? 'your institution'}</strong> yet — join the cohort
              notification list and we will email you as soon as your institution opens the next
              cohort so you can submit your venture.
            </p>
          </div>
        </div>

        {upcoming.length > 0 && (
          <div className="cohort-upcoming-chips">
            {upcoming.map((cohort) => (
              <span key={cohort.id} className="cohort-upcoming-chip">
                <Calendar size={14} aria-hidden="true" />
                Upcoming: <strong>{cohort.name}</strong> (
                {formatCohortRange(cohort.starts_on, cohort.ends_on)})
              </span>
            ))}
          </div>
        )}

        {joinError && (
          <p role="alert" className="account-error">
            {joinError}
          </p>
        )}

        {alreadyNotified ? (
          <p role="status" className="cohort-waitlist-confirmed">
            <CheckCircle2 size={16} aria-hidden="true" />
            {joinedMessage ||
              `You're on the cohort notification list for ${institution?.name ?? 'your institution'}. We'll notify you as soon as intake opens.`}
          </p>
        ) : (
          <div className="workspace-row-actions">
            {institution && profile && (
              <button
                type="button"
                className="button"
                disabled={joining}
                onClick={() => void handleJoinWaitlist()}
              >
                {joining ? 'Joining notification list…' : 'Join cohort notification list'}
              </button>
            )}
            <Link className="button button-outline" to="/incubation-pathway">
              View incubation pathway &amp; cohorts
            </Link>
          </div>
        )}
      </div>
    </section>
  );
}

function VentureForm({
  venture,
  cohorts,
  reload,
}: {
  venture?: Venture;
  cohorts: FounderCohortOption[];
  reload: () => void;
}) {
  const isResubmit = Boolean(venture);
  const currentCohortClosed = Boolean(
    venture?.cohort_status && !['open', 'in_progress'].includes(venture.cohort_status),
  );
  const needsCohortPicker = !isResubmit || currentCohortClosed || !venture?.cohort_id;
  const openCohorts = cohorts.filter((c) => c.status === 'open');
  const firstEligible = openCohorts.find((c) => c.accepting_submissions && !c.already_submitted);

  return (
    <WorkspaceAction
      action={venture ? 'Edit & resubmit venture' : 'Add venture'}
      title={venture?.name}
      create={!venture}
      submit="Submit for review"
      save={async (data) => {
        const cohortRaw = fieldValue(data, 'cohort_id');
        const cohortId = cohortRaw ? Number(cohortRaw) : undefined;
        if (!venture && (!cohortId || !Number.isSafeInteger(cohortId))) {
          throw new Error('Select an open cohort for your venture.');
        }
        const proposalEntry = data.get('proposal_document');
        const proposalFile =
          proposalEntry instanceof File && proposalEntry.size > 0 ? proposalEntry : null;
        if (!proposalFile && (!venture || !venture.has_proposal_document)) {
          throw new Error('Upload an innovation or venture proposal document before submitting.');
        }
        await laravelWorkspace.saveVenture(
          {
            name: fieldValue(data, 'name'),
            sector: fieldValue(data, 'sector'),
            location: fieldValue(data, 'location'),
            description: fieldValue(data, 'description'),
            ...(cohortId ? { cohort_id: cohortId } : {}),
            ...(proposalFile ? { proposal_document: proposalFile } : {}),
          },
          venture?.id,
        );
        reload();
      }}
    >
      {needsCohortPicker ? (
        <label>
          Cohort
          <select name="cohort_id" required={!isResubmit} defaultValue={firstEligible?.id ?? ''}>
            <option value="" disabled>
              Select an open cohort
            </option>
            {openCohorts.map((cohort) => {
              const disabled =
                !cohort.accepting_submissions ||
                (cohort.already_submitted && cohort.existing_venture_id !== venture?.id);
              const suffix =
                cohort.already_submitted && cohort.existing_venture_id !== venture?.id
                  ? ' (Already submitted — 1 per cohort)'
                  : !cohort.accepting_submissions
                    ? ` (${cohort.intake_reason ?? 'Closed'})`
                    : cohort.spots_remaining !== null
                      ? ` (${cohort.spots_remaining} ${cohort.spots_remaining === 1 ? 'spot' : 'spots'} left)`
                      : '';
              return (
                <option key={cohort.id} value={cohort.id} disabled={disabled}>
                  {cohort.name} · {formatCohortRange(cohort.starts_on, cohort.ends_on)}
                  {suffix}
                </option>
              );
            })}
          </select>
        </label>
      ) : (
        <p className="source-note">
          Cohort: <strong>{venture?.cohort_name}</strong> (only one venture per cohort is allowed).
        </p>
      )}
      <label>
        Name
        <input name="name" required minLength={2} maxLength={120} defaultValue={venture?.name} />
      </label>
      <label>
        Sector
        <SectorSelect value={venture?.sector} />
      </label>
      <KenyaLocationField
        name="location"
        label="Location (County, Sub-County & Constituency)"
        defaultValue={venture?.location ?? ''}
        required
        compact
      />
      <label>
        Description
        <textarea
          name="description"
          required
          minLength={10}
          maxLength={2000}
          defaultValue={venture?.description}
        />
      </label>
      <VentureProposalFileInput
        existingName={venture?.proposal_document_name}
        required={!isResubmit || !venture?.has_proposal_document}
      />
    </WorkspaceAction>
  );
}

function VentureProposalFileInput({
  existingName,
  required,
}: {
  existingName?: string | null;
  required: boolean;
}) {
  const [file, setFile] = useState<File | null>(null);
  return (
    <div className="affiliation-upload-box">
      <div className="affiliation-upload-head">
        <strong>Innovation / Venture Proposal Document</strong>
        <span className="affiliation-upload-badge">
          {required ? 'Required · ' : 'Optional replace · '}PDF, DOCX, JPG, PNG · max 5 MB
        </span>
      </div>
      <p className="affiliation-upload-copy">
        {existingName
          ? 'Your existing innovation proposal remains attached unless you upload a revised version.'
          : 'Upload a document describing your innovation or venture idea for your institution administrator to review before accepting you into incubation.'}
      </p>
      <label className="affiliation-upload-trigger">
        {file ? (
          <FileCheck2 size={18} aria-hidden="true" />
        ) : (
          <FileUp size={18} aria-hidden="true" />
        )}
        <span className="affiliation-upload-selected">
          {file
            ? `${file.name} (${Math.max(1, Math.round(file.size / 1024))} KB)`
            : existingName
              ? `Current: ${existingName} (click to replace)`
              : 'Choose concept note, pitch deck, or venture summary…'}
        </span>
        <input
          name="proposal_document"
          type="file"
          required={required}
          accept="application/pdf,.doc,.docx,image/jpeg,image/png,image/webp"
          onChange={(e) => setFile(e.currentTarget.files?.[0] ?? null)}
        />
      </label>
    </div>
  );
}
