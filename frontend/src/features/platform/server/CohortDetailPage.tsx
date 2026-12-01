import { useCallback, useState, type FormEvent } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  BellRing,
  Building2,
  Calendar,
  CheckCircle2,
  Clock,
  FileCheck2,
  FileUp,
  GraduationCap,
  Rocket,
  ShieldCheck,
  Users,
} from 'lucide-react';
import { Link, useParams } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { cohortStatusLabel, cohortTermLabel, formatCohortRange } from '../../../domain/cohorts';
import { localLaravelIdentity } from '../../../services/laravel-identity-repository';
import {
  laravelProgramme,
  type PublicCohort,
} from '../../../services/laravel-programme-repository';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { KenyaLocationField } from '../../../shared/KenyaLocationField';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { usePageTitle } from '../../../shared/usePageTitle';
import { AccountLink } from '../../accounts/AccountLink';
import { WorkspaceDialog } from '../workspace/WorkspaceControls';
import { SectorSelect } from './MarketplaceSectors';
import { errorText, fieldValue, RecordsFeedback, useWorkspaceRecords } from './WorkspaceActions';
import './incubation-pathway.css';

export function CohortDetailPage() {
  const { cohortId = '' } = useParams();
  const numericId = Number(cohortId);
  const validId = Number.isSafeInteger(numericId) && numericId > 0;
  const session = useLaravelSession();
  const profile = session?.profile;

  const loadCohort = useCallback(
    (signal: AbortSignal) => laravelProgramme.publicCohort(numericId, signal),
    [numericId],
  );
  const { records: cohort, error } = useWorkspaceRecords(loadCohort, validId);
  const isMemberCandidate = Boolean(
    profile?.email_verified &&
    ['guest', 'entrepreneur'].includes(profile.role) &&
    profile.affiliation,
  );
  const myCohorts = useWorkspaceRecords(laravelWorkspace.myCohorts, isMemberCandidate);

  usePageTitle(
    cohort
      ? `${cohort.name} — ${cohort.institution_name} | YERH Incubation`
      : 'Cohort Details — YERH',
    {
      description:
        cohort?.description ??
        'Explore institutional cohort details, eligibility, schedule, and apply with your innovation or venture proposal on YERH.',
    },
  );

  if (!validId) {
    return (
      <section className="container section">
        <p className="account-error" role="alert">
          Invalid cohort identifier.
        </p>
        <Link className="button button-outline" to="/incubation-pathway">
          <ArrowLeft size={15} aria-hidden="true" /> Back to Incubation Pathway
        </Link>
      </section>
    );
  }

  const sameInstitution = Boolean(cohort && profile?.affiliation?.slug === cohort.institution_slug);
  const myCohortEntry = myCohorts.records?.cohorts.find((c) => c.id === cohort?.id);

  return (
    <div className="incubation-page">
      <section className="incubation-hero">
        <div className="container">
          <p style={{ margin: '0 0 1rem' }}>
            <Link
              to="/incubation-pathway#cohorts"
              className="learning-back-link"
              style={{ color: '#f3d76d' }}
            >
              <ArrowLeft size={15} aria-hidden="true" />
              Back to all cohorts
            </Link>
          </p>

          <RecordsFeedback loading={cohort === null && !error} error={error} />

          {cohort && (
            <div className="incubation-hero-grid">
              <div>
                <p className="eyebrow">
                  {cohort.institution_name} ·{' '}
                  {cohort.institution_kind === 'hub' ? 'Innovation Hub' : 'University'}
                </p>
                <h1>{cohort.name}</h1>
                <p className="incubation-hero-lead">
                  {cohort.description ||
                    `Structured institutional incubation intake run by ${cohort.institution_name}. Submit your innovation or venture proposal for coordinator review, unlock your Entrepreneur portal upon acceptance, and incubate in our classroom with an assigned mentor.`}
                </p>
                <div className="incubation-hero-actions">
                  {cohort.accepting_submissions ? (
                    <CohortApplyModal
                      cohort={cohort}
                      sameInstitution={sameInstitution}
                      myCohortEntry={myCohortEntry}
                      onSubmitted={() => {
                        myCohorts.reload();
                        void session?.refresh();
                      }}
                    />
                  ) : (
                    <CohortNotifyModal cohort={cohort} />
                  )}
                  <Link to="/incubation-pathway" className="button button-outline">
                    Incubation overview
                  </Link>
                </div>
              </div>

              <div className="incubation-hero-metrics" aria-label="Cohort schedule and intake">
                <div className="incubation-metric-tile">
                  <strong>
                    {cohort.accepting_submissions ? 'Open' : cohortStatusLabel(cohort.status)}
                  </strong>
                  <span>
                    {cohort.accepting_submissions
                      ? 'Accepting innovation & venture applications'
                      : (cohort.intake_reason ?? 'Intake closed')}
                  </span>
                </div>
                <div className="incubation-metric-tile">
                  <strong>{cohortTermLabel(cohort.term_code)}</strong>
                  <span>{formatCohortRange(cohort.starts_on, cohort.ends_on)}</span>
                </div>
                <div className="incubation-metric-tile">
                  <strong>
                    {cohort.spots_remaining !== null
                      ? `${cohort.spots_remaining} left`
                      : 'Open slots'}
                  </strong>
                  <span>
                    {cohort.capacity !== null
                      ? `${cohort.active_ventures_count} of ${cohort.capacity} venture slots filled`
                      : '1 venture per affiliated member'}
                  </span>
                </div>
                <div className="incubation-metric-tile">
                  <strong>
                    {cohort.application_closes_at ? cohort.application_closes_at : 'Rolling'}
                  </strong>
                  <span>Application closing date</span>
                </div>
              </div>
            </div>
          )}
        </div>
      </section>

      {cohort && (
        <section className="container section">
          <div className="incubation-stages-grid">
            <article className="incubation-stage-card" data-stage="1">
              <span className="incubation-stage-badge">
                <Building2 size={14} aria-hidden="true" /> Eligibility
              </span>
              <h3>Affiliated {cohort.institution_name} Members</h3>
              <p>
                You must be an affiliated member of <strong>{cohort.institution_name}</strong>{' '}
                (verified automatically with an institutional email domain, invitation link, or
                membership document). Each member may submit one venture per cohort.
              </p>
            </article>

            <article className="incubation-stage-card" data-stage="2">
              <span className="incubation-stage-badge">
                <Rocket size={14} aria-hidden="true" /> Proposal Review
              </span>
              <h3>Submit Your Innovation Idea</h3>
              <p>
                Share your venture name, sector, Kenya county/sub-county location, description, and
                upload a brief innovation/venture proposal document. {cohort.institution_name}{' '}
                administrators review every submission and accept qualifying ventures.
              </p>
            </article>

            <article className="incubation-stage-card" data-stage="3">
              <span className="incubation-stage-badge">
                <GraduationCap size={14} aria-hidden="true" /> Portal &amp; Classroom
              </span>
              <h3>Unlock Your Entrepreneur Portal</h3>
              <p>
                Once your application is accepted, your account is promoted to{' '}
                <strong>Entrepreneur</strong>, unlocking your YERH portal, mentor-guided classroom,
                verified credentials, and marketplace eligibility.
              </p>
            </article>
          </div>

          <div className="incubation-panel" style={{ marginTop: '2rem' }}>
            <div className="incubation-panel--row" style={{ justifyContent: 'space-between' }}>
              <div>
                <p className="eyebrow">Cohort Summary</p>
                <h2 style={{ margin: '0.2rem 0 0.4rem' }}>{cohort.name}</h2>
                <div className="incubation-cohort-meta">
                  <span>
                    <Calendar size={14} aria-hidden="true" /> Programme:{' '}
                    {formatCohortRange(cohort.starts_on, cohort.ends_on)}
                  </span>
                  {cohort.application_opens_at && (
                    <span>
                      <Clock size={14} aria-hidden="true" /> Opens: {cohort.application_opens_at}
                    </span>
                  )}
                  {cohort.application_closes_at && (
                    <span>
                      <Clock size={14} aria-hidden="true" /> Closes: {cohort.application_closes_at}
                    </span>
                  )}
                  <span>
                    <Users size={14} aria-hidden="true" /> {cohort.active_ventures_count} submitted
                    {cohort.capacity ? ` / ${cohort.capacity} capacity` : ''}
                  </span>
                </div>
              </div>
              <div className="incubation-actions">
                {myCohortEntry?.already_submitted ? (
                  <div className="incubation-actions">
                    <StatusIndicator status={myCohortEntry.existing_venture_status ?? 'pending'} />
                    <Link
                      className="button button-outline"
                      to={
                        profile?.role === 'entrepreneur'
                          ? '/dashboard/workspace?tab=ventures'
                          : '/account'
                      }
                    >
                      View my application
                    </Link>
                  </div>
                ) : cohort.accepting_submissions ? (
                  <CohortApplyModal
                    cohort={cohort}
                    sameInstitution={sameInstitution}
                    myCohortEntry={myCohortEntry}
                    onSubmitted={() => {
                      myCohorts.reload();
                      void session?.refresh();
                    }}
                  />
                ) : (
                  <CohortNotifyModal cohort={cohort} />
                )}
              </div>
            </div>
          </div>
        </section>
      )}
    </div>
  );
}

function CohortApplyModal({
  cohort,
  sameInstitution,
  myCohortEntry,
  onSubmitted,
}: {
  cohort: PublicCohort;
  sameInstitution: boolean;
  myCohortEntry?: {
    already_submitted: boolean;
    existing_venture_name: string | null;
    existing_venture_status: string | null;
  };
  onSubmitted: () => void;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;

  if (!profile) {
    return (
      <AccountLink
        search={`?redirect=${encodeURIComponent(`/incubation-pathway/cohorts/${cohort.id}`)}`}
        className="button button-gold"
      >
        Sign in to apply <ArrowRight size={15} aria-hidden="true" />
      </AccountLink>
    );
  }

  return (
    <WorkspaceDialog
      action="Apply to this cohort"
      title={`Apply · ${cohort.name}`}
      renderTrigger={(open) => (
        <button type="button" className="button button-gold" onClick={open}>
          Apply to this cohort <ArrowRight size={15} aria-hidden="true" />
        </button>
      )}
    >
      {(finish) => (
        <CohortApplyModalBody
          cohort={cohort}
          sameInstitution={sameInstitution}
          myCohortEntry={myCohortEntry}
          onSubmitted={() => {
            onSubmitted();
            finish(true);
          }}
        />
      )}
    </WorkspaceDialog>
  );
}

function CohortApplyModalBody({
  cohort,
  sameInstitution,
  myCohortEntry,
  onSubmitted,
}: {
  cohort: PublicCohort;
  sameInstitution: boolean;
  myCohortEntry?: {
    already_submitted: boolean;
    existing_venture_name: string | null;
    existing_venture_status: string | null;
  };
  onSubmitted: () => void;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [justVerified, setJustVerified] = useState(false);
  const [proposalFile, setProposalFile] = useState<File | null>(null);
  const [proofFile, setProofFile] = useState<File | null>(null);
  const choices = useWorkspaceRecords(
    localLaravelIdentity.choices,
    Boolean(profile?.email_verified && !profile.affiliation && profile.role === 'guest'),
  );

  if (!profile) return null;

  if (!profile.email_verified) {
    return (
      <div className="incubation-waitlist-form">
        <p>
          Verify your email address (<strong>{profile.email}</strong>) first to apply for{' '}
          <strong>{cohort.name}</strong>.
        </p>
        <Link className="button button-gold" to="/account">
          Go to account verification
        </Link>
      </div>
    );
  }

  if (!['guest', 'entrepreneur'].includes(profile.role)) {
    return (
      <div className="incubation-waitlist-form">
        <p>
          Cohort incubation applications are for learner accounts affiliated with{' '}
          <strong>{cohort.institution_name}</strong>.
        </p>
        <Link className="button button-outline" to="/dashboard">
          Open portal
        </Link>
      </div>
    );
  }

  if (profile.affiliation && !sameInstitution) {
    return (
      <div className="incubation-waitlist-form">
        <p>
          Your account is affiliated with <strong>{profile.affiliation.name}</strong>. This cohort
          is exclusive to members of <strong>{cohort.institution_name}</strong>.
        </p>
        <div className="incubation-actions">
          <Link className="button button-outline" to="/incubation-pathway#cohorts">
            Browse all cohorts
          </Link>
          <Link
            className="button"
            to={profile.role === 'entrepreneur' ? '/dashboard/workspace?tab=ventures' : '/account'}
          >
            View my institution cohorts
          </Link>
        </div>
      </div>
    );
  }

  if (myCohortEntry?.already_submitted) {
    return (
      <div className="incubation-waitlist-sent">
        <div className="incubation-waitlist-pill">
          <CheckCircle2 size={16} aria-hidden="true" />
          Already submitted for {cohort.name}
        </div>
        <p>
          Your venture <strong>{myCohortEntry.existing_venture_name}</strong> is currently{' '}
          <strong>{myCohortEntry.existing_venture_status}</strong>. Only one venture per cohort is
          allowed.
        </p>
        <Link
          className="button button-outline"
          to={profile.role === 'entrepreneur' ? '/dashboard/workspace?tab=ventures' : '/account'}
        >
          View application status
        </Link>
      </div>
    );
  }

  // Case A: Unaffiliated guest -> affiliate directly with THIS cohort's institution first!
  if (!profile.affiliation) {
    const instChoice = choices.records?.find((item) => item.slug === cohort.institution_slug);
    const emailDomain = profile.email.includes('@')
      ? profile.email.trim().toLowerCase().split('@').pop() || ''
      : '';
    const qualifiesInstant = Boolean(
      emailDomain && instChoice?.allowed_domains?.includes(emailDomain),
    );

    async function handleAffiliate(event: FormEvent<HTMLFormElement>) {
      event.preventDefault();
      const data = new FormData(event.currentTarget);
      setBusy(true);
      setError('');
      setNotice('');
      try {
        const form = new FormData();
        form.append('institution', cohort.institution_slug);
        form.append('location', fieldValue(data, 'location'));
        form.append('consent', data.get('consent') === 'on' ? '1' : '');
        if (proofFile) form.append('document', proofFile);
        const res = await laravelWorkspace.apply(form);
        await session?.refresh();
        if (res.data?.auto_approved) {
          setProofFile(null);
          setJustVerified(true);
        } else {
          setNotice(
            `Your membership verification request was sent to ${cohort.institution_name}. Once approved, return here to submit your cohort venture proposal.`,
          );
        }
      } catch (cause) {
        setError(errorText(cause));
      } finally {
        setBusy(false);
      }
    }

    if (notice) {
      return (
        <div className="incubation-waitlist-sent">
          <div className="incubation-waitlist-pill">
            <CheckCircle2 size={16} aria-hidden="true" />
            Membership request submitted
          </div>
          <p>{notice}</p>
          <Link className="button button-outline" to="/account">
            Track status in your account
          </Link>
        </div>
      );
    }

    return (
      <form className="incubation-waitlist-form" onSubmit={(e) => void handleAffiliate(e)}>
        <div className="incubation-waitlist-banner">
          <ShieldCheck size={20} aria-hidden="true" />
          <div>
            <strong>Step 1 of 2: Verify {cohort.institution_name} membership</strong>
            <p>
              Confirm your affiliation with {cohort.institution_name} first so you can submit your
              venture application into {cohort.name}.
            </p>
          </div>
        </div>
        {qualifiesInstant ? (
          <p className="account-status" role="status">
            Your <code>@{emailDomain}</code> email matches {cohort.institution_name}&apos;s verified
            domain — your affiliation will be verified immediately so you can proceed right away.
          </p>
        ) : (
          <div className="affiliation-upload-box">
            <div className="affiliation-upload-head">
              <strong>Institutional membership proof</strong>
              <span className="affiliation-upload-badge">PDF, JPG, PNG, WebP · max 5 MB</span>
            </div>
            <p className="affiliation-upload-copy">
              Upload proof showing you are a student or member of {cohort.institution_name} (e.g.
              Student ID, admission letter, or hub pass).
            </p>
            <label className="affiliation-upload-trigger">
              {proofFile ? (
                <FileCheck2 size={18} aria-hidden="true" />
              ) : (
                <FileUp size={18} aria-hidden="true" />
              )}
              <span className="affiliation-upload-selected">
                {proofFile
                  ? `${proofFile.name} (${Math.max(1, Math.round(proofFile.size / 1024))} KB)`
                  : 'Choose student ID, admission letter, or hub proof…'}
              </span>
              <input
                name="document"
                type="file"
                required={!qualifiesInstant}
                accept="application/pdf,image/jpeg,image/png,image/webp"
                onChange={(e) => setProofFile(e.currentTarget.files?.[0] ?? null)}
              />
            </label>
          </div>
        )}
        <KenyaLocationField
          name="location"
          label="Location (County, Sub-County & Constituency)"
          defaultValue={profile.location ?? ''}
          required
          compact
        />
        <label className="inline-checkbox">
          <input type="checkbox" name="consent" required /> I agree to share this verification with{' '}
          {cohort.institution_name} and YERH.
        </label>
        {error && (
          <p role="alert" className="account-error">
            {error}
          </p>
        )}
        <button className="button button-gold" type="submit" disabled={busy}>
          {busy
            ? 'Verifying…'
            : qualifiesInstant
              ? `Verify & continue to ${cohort.name}`
              : 'Submit membership verification'}
        </button>
      </form>
    );
  }

  // Case B: Already affiliated with cohort's institution -> direct Cohort Venture / Innovation Application!
  async function handleSubmitVenture(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError('');
    try {
      await laravelWorkspace.saveVenture({
        cohort_id: cohort.id,
        name: fieldValue(data, 'name'),
        sector: fieldValue(data, 'sector'),
        location: fieldValue(data, 'location'),
        description: fieldValue(data, 'description'),
        proposal_document: proposalFile,
      });
      onSubmitted();
    } catch (cause) {
      setError(errorText(cause));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="incubation-waitlist-form" onSubmit={(e) => void handleSubmitVenture(e)}>
      {justVerified && (
        <p role="status" className="form-success">
          Membership verified with {cohort.institution_name}! Step 2 of 2: submit your innovation
          proposal below.
        </p>
      )}
      <div className="incubation-waitlist-banner">
        <Rocket size={20} aria-hidden="true" />
        <div>
          <strong>Applying to {cohort.name}</strong>
          <p>
            Affiliated institution: <strong>{cohort.institution_name}</strong>. Your institution
            administrator will review your innovation proposal and accept or give feedback—once
            accepted, your Entrepreneur portal unlocks automatically.
          </p>
        </div>
      </div>

      <label>
        Innovation / Venture Name
        <input
          name="name"
          required
          minLength={2}
          maxLength={120}
          placeholder="e.g. Rift Solar Cold-Storage"
        />
      </label>

      <label>
        Sector
        <SectorSelect />
      </label>

      <KenyaLocationField
        name="location"
        label="Venture Location (County, Sub-County & Constituency)"
        defaultValue={profile.location ?? ''}
        required
        compact
      />

      <label>
        Describe your innovation or venture idea
        <textarea
          name="description"
          required
          minLength={10}
          maxLength={2000}
          rows={4}
          placeholder="Explain the problem you are solving, your solution, target customers, and what you aim to build during this cohort."
        />
      </label>

      <div className="affiliation-upload-box">
        <div className="affiliation-upload-head">
          <strong>Innovation / Venture Proposal Document</strong>
          <span className="affiliation-upload-badge">PDF, DOCX, JPG, PNG · max 5 MB</span>
        </div>
        <p className="affiliation-upload-copy">
          Submit a brief document outlining your innovation or venture idea (concept note, pitch
          deck, or business summary) so your {cohort.institution_name} administrator can review and
          admit you into the incubation pathway.
        </p>
        <label className="affiliation-upload-trigger">
          {proposalFile ? (
            <FileCheck2 size={18} aria-hidden="true" />
          ) : (
            <FileUp size={18} aria-hidden="true" />
          )}
          <span className="affiliation-upload-selected">
            {proposalFile
              ? `${proposalFile.name} (${Math.max(1, Math.round(proposalFile.size / 1024))} KB)`
              : 'Upload your innovation / venture proposal document…'}
          </span>
          <input
            name="proposal_document"
            type="file"
            required
            accept="application/pdf,.doc,.docx,image/jpeg,image/png,image/webp"
            onChange={(e) => setProposalFile(e.currentTarget.files?.[0] ?? null)}
          />
        </label>
      </div>

      {error && (
        <p role="alert" className="account-error">
          {error}
        </p>
      )}

      <button className="button button-gold" type="submit" disabled={busy}>
        {busy ? 'Submitting application…' : `Submit application to ${cohort.name}`}
      </button>
    </form>
  );
}

function CohortNotifyModal({ cohort }: { cohort: PublicCohort }) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [name, setName] = useState(profile?.name ?? '');
  const [email, setEmail] = useState(profile?.email ?? '');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [done, setDone] = useState('');

  async function submitWaitlist(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setErr('');
    try {
      const res = await laravelProgramme.joinCohortWaitlist({
        cohort_key: `institution-${cohort.institution_slug}`.slice(0, 80),
        cohort_title: `${cohort.institution_name} — ${cohort.name}`,
        institution_slug: cohort.institution_slug,
        name: name.trim(),
        email: email.trim(),
        notes: notes.trim() || undefined,
      });
      setDone(res.message);
    } catch (cause) {
      setErr(errorText(cause));
    } finally {
      setBusy(false);
    }
  }

  return (
    <WorkspaceDialog
      action="Notify me when intake opens"
      title={`${cohort.institution_name} — ${cohort.name}`}
      renderTrigger={(open) => (
        <button type="button" className="button button-gold" onClick={open}>
          <BellRing size={15} aria-hidden="true" /> Notify me when intake opens
        </button>
      )}
    >
      {() =>
        done ? (
          <div className="incubation-waitlist-sent">
            <div className="incubation-waitlist-pill">
              <CheckCircle2 size={16} aria-hidden="true" />
              You are on the notification list
            </div>
            <p>{done}</p>
          </div>
        ) : (
          <form className="incubation-waitlist-form" onSubmit={(e) => void submitWaitlist(e)}>
            <div className="incubation-waitlist-banner">
              <Clock size={20} aria-hidden="true" />
              <div>
                <strong>Intake is not currently open</strong>
                <p>
                  Leave your email and we will alert you automatically the moment{' '}
                  {cohort.institution_name} opens a cohort intake.
                </p>
              </div>
            </div>
            <label>
              Full name
              <input
                required
                minLength={2}
                maxLength={120}
                value={name}
                onChange={(e) => setName(e.target.value)}
              />
            </label>
            <label>
              Email address
              <input
                type="email"
                required
                maxLength={180}
                value={email}
                onChange={(e) => setEmail(e.target.value)}
              />
            </label>
            <label>
              Venture idea (optional)
              <textarea
                rows={3}
                maxLength={1000}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Briefly describe the innovation or venture you plan to submit."
              />
            </label>
            {err && (
              <p role="alert" className="account-error">
                {err}
              </p>
            )}
            <button type="submit" className="button button-gold" disabled={busy}>
              {busy ? 'Registering…' : 'Notify me when intake opens'}
            </button>
          </form>
        )
      }
    </WorkspaceDialog>
  );
}
