import { useCallback, useState, type FormEvent } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Award,
  BellRing,
  Building2,
  Calendar,
  CheckCircle2,
  Clock,
  GraduationCap,
  MailCheck,
  Rocket,
  ShieldCheck,
  Users,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { cohortStatusLabel, cohortTermLabel, formatCohortRange } from '../../../domain/cohorts';
import { engagementRepository } from '../../../services/laravel-engagement-repository';
import {
  isK12School,
  localLaravelIdentity,
  type InstitutionChoice,
} from '../../../services/laravel-identity-repository';
import {
  laravelProgramme,
  type PublicCohort,
} from '../../../services/laravel-programme-repository';
import { usePageTitle } from '../../../shared/usePageTitle';
import { WorkspaceDialog } from '../workspace/WorkspaceControls';
import { ApplyForIncubationAction } from './AffiliationWorkspace';
import { OpportunityCardView } from './OpportunityCardView';
import { errorText, useWorkspaceRecords } from './WorkspaceActions';
import './incubation-pathway.css';

function CohortWaitlistDialog({
  cohortKey,
  cohortTitle,
  defaultInstitutionSlug,
  triggerLabel = 'Join notification list',
  institutions,
}: {
  cohortKey: string;
  cohortTitle: string;
  defaultInstitutionSlug?: string;
  triggerLabel?: string;
  institutions: InstitutionChoice[];
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [name, setName] = useState(profile?.name ?? '');
  const [email, setEmail] = useState(profile?.email ?? '');
  const [institutionSlug, setInstitutionSlug] = useState(
    defaultInstitutionSlug ?? profile?.affiliation?.slug ?? '',
  );
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [confirmation, setConfirmation] = useState('');

  const matchingInstitutions = institutions.filter((item) => !isK12School(item.kind));

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      const selectedSlug = institutionSlug || defaultInstitutionSlug || '';
      const result = await laravelProgramme.joinCohortWaitlist({
        cohort_key: selectedSlug ? `institution-${selectedSlug}`.slice(0, 80) : cohortKey,
        cohort_title: cohortTitle,
        institution_slug: selectedSlug || undefined,
        name: name.trim(),
        email: email.trim(),
        notes: notes.trim() || undefined,
      });
      setConfirmation(result.message);
    } catch (failure) {
      setError(errorText(failure));
    } finally {
      setBusy(false);
    }
  }

  return (
    <WorkspaceDialog
      action={triggerLabel}
      title={cohortTitle}
      renderTrigger={(open) => (
        <button
          type="button"
          className="button button-gold"
          onClick={() => {
            setName(profile?.name ?? '');
            setEmail(profile?.email ?? '');
            setInstitutionSlug(defaultInstitutionSlug ?? profile?.affiliation?.slug ?? '');
            setError('');
            setConfirmation('');
            open();
          }}
        >
          <BellRing size={15} aria-hidden="true" />
          {triggerLabel}
        </button>
      )}
    >
      {(finish) =>
        confirmation ? (
          <div className="incubation-waitlist-sent" role="status">
            <span className="incubation-waitlist-pill">
              <MailCheck size={16} aria-hidden="true" />
              Confirmation email sent
            </span>
            <p style={{ margin: 0 }}>{confirmation}</p>
            <p className="source-note" style={{ margin: 0 }}>
              As soon as your university or innovation hub opens its next cohort intake, we will
              email you automatically so you can submit your venture from your account or portal.
            </p>
            <div className="incubation-actions">
              <button type="button" className="button" onClick={() => finish(true)}>
                Done
              </button>
            </div>
          </div>
        ) : (
          <form className="incubation-waitlist-form" onSubmit={(e) => void handleSubmit(e)}>
            <div className="incubation-waitlist-banner">
              <Clock size={18} aria-hidden="true" />
              <div>
                <strong>Get notified when intake opens</strong>
                <p>
                  Enter your details and choose your university or hub. We will send an immediate
                  confirmation email and alert you automatically the moment your institution opens a
                  cohort.
                </p>
              </div>
            </div>
            {error && (
              <p role="alert" className="form-error" style={{ margin: 0 }}>
                {error}
              </p>
            )}
            <label>
              Full name
              <input
                type="text"
                required
                minLength={2}
                maxLength={120}
                value={name}
                onChange={(e) => setName(e.target.value)}
                placeholder="Your full name"
              />
            </label>
            <label>
              Email address
              <input
                type="email"
                required
                maxLength={254}
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="you@example.com"
              />
            </label>
            {matchingInstitutions.length > 0 && (
              <label>
                University or Innovation Hub
                <select
                  value={institutionSlug}
                  onChange={(e) => setInstitutionSlug(e.target.value)}
                >
                  <option value="">Select your institution (optional)</option>
                  {matchingInstitutions.map((inst) => (
                    <option key={inst.slug} value={inst.slug}>
                      {inst.name} ({inst.kind === 'hub' ? 'Innovation Hub' : 'University'})
                    </option>
                  ))}
                </select>
              </label>
            )}
            <label>
              Venture idea (optional)
              <textarea
                rows={2}
                maxLength={500}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Briefly describe the venture you plan to submit…"
              />
            </label>
            <button type="submit" className="button button-gold" disabled={busy}>
              {busy ? 'Saving…' : 'Notify me when cohort opens'}
            </button>
          </form>
        )
      }
    </WorkspaceDialog>
  );
}

export function IncubationPathwayPage() {
  usePageTitle('Incubation Pathway & Institutional Cohorts — YERH', {
    description:
      'Affiliate with your partner university or innovation hub, submit a venture in an open cohort, and complete mentor-guided incubation inside Moodle.',
    canonicalPath: '/incubation-pathway',
  });
  const session = useLaravelSession();
  const profile = session?.profile;
  const founder = profile?.role === 'entrepreneur';
  const { records: institutions } = useWorkspaceRecords(localLaravelIdentity.choices);
  const { records: liveCohorts } = useWorkspaceRecords(laravelProgramme.publicCohorts);
  const loadIncubationOpportunities = useCallback(
    (signal: AbortSignal) => engagementRepository.opportunitiesByPlacement('incubation', signal),
    [],
  );
  const { records: incubationOpportunities } = useWorkspaceRecords(loadIncubationOpportunities);
  const openIncubationOpportunities = (incubationOpportunities ?? []).filter((item) => item.open);
  const partnerList = (institutions ?? []).filter((item) => !isK12School(item.kind));
  const activeCohorts: PublicCohort[] = liveCohorts ?? [];

  return (
    <>
      <section className="incubation-hero">
        <div className="container">
          <p style={{ margin: '0 0 1rem' }}>
            <Link
              to="/learn"
              style={{
                color: '#f3d76d',
                display: 'inline-flex',
                alignItems: 'center',
                gap: '0.4rem',
                fontWeight: 600,
              }}
            >
              <ArrowLeft size={15} aria-hidden="true" />
              Back to courses
            </Link>
          </p>
          <div className="incubation-hero-grid">
            <div>
              <p className="eyebrow">YERH Incubation</p>
              <h1>Incubation Pathway &amp; Institutional Cohorts</h1>
              <p className="incubation-hero-lead">
                Affiliate with your partner university or innovation hub, submit one venture when
                your institution opens a cohort, and complete all coursework, submissions, and
                mentor reviews inside Moodle.
              </p>
              <div className="incubation-hero-actions">
                <a href="#cohorts" className="button button-gold">
                  View institutional cohorts <ArrowRight size={15} aria-hidden="true" />
                </a>
                {founder ? (
                  <Link to="/dashboard/workspace?tab=ventures" className="button button-outline">
                    Go to my ventures
                  </Link>
                ) : (
                  <ApplyForIncubationAction />
                )}
              </div>
            </div>

            <div className="incubation-hero-metrics" aria-label="How incubation works">
              <div className="incubation-metric-tile">
                <strong>1. Affiliate</strong>
                <span>Verify your university or innovation hub membership</span>
              </div>
              <div className="incubation-metric-tile">
                <strong>2. Apply to Cohort</strong>
                <span>Submit your innovation proposal during an open cohort intake</span>
              </div>
              <div className="incubation-metric-tile">
                <strong>3. Unlock Portal</strong>
                <span>
                  Acceptance promotes you to Entrepreneur with classroom &amp; mentor access
                </span>
              </div>
              <div className="incubation-metric-tile">
                <strong>4. Graduate</strong>
                <span>Earn verified digital credentials and showcase on the YERH Shop</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="container section" aria-labelledby="how-it-works-heading">
        <header className="incubation-section-head">
          <p className="eyebrow">Simple 4-Step Flow</p>
          <h2 id="how-it-works-heading">How cohort incubation works on YERH</h2>
          <p>
            Every university and innovation hub sets its own cohort schedule (such as JAN–APR,
            MAY–AUG, or SEPT–DEC). Here is what to expect from sign-up to graduation.
          </p>
        </header>

        <div className="incubation-stages-grid">
          <article className="incubation-stage-card" data-stage="1">
            <span className="incubation-stage-badge">
              <Building2 size={14} aria-hidden="true" /> Step 01
            </span>
            <h3>Affiliate with your Institution</h3>
            <p>
              Create an account, verify your email, and affiliate with your university or innovation
              hub — instantly via a verified institutional email domain or invitation link, or by
              uploading student/member proof.
            </p>
          </article>

          <article className="incubation-stage-card" data-stage="2">
            <span className="incubation-stage-badge">
              <Rocket size={14} aria-hidden="true" /> Step 02
            </span>
            <h3>Apply to an Open Cohort</h3>
            <p>
              Select an open cohort at your institution and submit your innovation or venture
              proposal (one venture per cohort) for review by your institution administrator. Once
              accepted, your Entrepreneur portal unlocks automatically.
            </p>
          </article>

          <article className="incubation-stage-card" data-stage="3">
            <span className="incubation-stage-badge">
              <GraduationCap size={14} aria-hidden="true" /> Step 03
            </span>
            <h3>Incubate &amp; Graduate</h3>
            <p>
              Once accepted and launched, an administrator assigns a mentor and connects your
              incubation classroom and cohort group automatically. Progress and graduation sync back
              to YERH along with your certificates.
            </p>
          </article>
        </div>
      </section>

      <section id="cohorts" className="container section" aria-labelledby="cohorts-heading">
        <header className="incubation-section-head">
          <p className="eyebrow">Institutional Intakes</p>
          <h2 id="cohorts-heading">Active &amp; Upcoming Cohorts</h2>
          <p>
            Venture submissions are only open while your institution has an active cohort intake. If
            your institution has not opened a cohort yet, join the notification list below.
          </p>
        </header>

        {activeCohorts.length > 0 ? (
          <div className="incubation-cohorts-grid">
            {activeCohorts.map((cohort) => {
              const cohortUrl = `/incubation-pathway/cohorts/${cohort.id}`;
              return (
                <article className="incubation-cohort-card" key={`live-${cohort.id}`}>
                  <div>
                    <div className="incubation-cohort-top">
                      <span className="incubation-cohort-status">
                        <Clock size={12} aria-hidden="true" />{' '}
                        {cohort.accepting_submissions
                          ? 'Open for venture intake'
                          : cohortStatusLabel(cohort.status)}
                      </span>
                      <h3>
                        <Link to={cohortUrl} style={{ color: 'inherit', textDecoration: 'none' }}>
                          {cohort.name}
                        </Link>
                      </h3>
                      <p>
                        {cohort.institution_name} ·{' '}
                        {cohort.institution_kind === 'hub' ? 'Innovation Hub' : 'University'}
                      </p>
                    </div>
                    <div className="incubation-cohort-body">
                      <div className="incubation-cohort-meta">
                        <span>
                          <Calendar size={14} aria-hidden="true" />{' '}
                          {formatCohortRange(cohort.starts_on, cohort.ends_on)}
                        </span>
                        <span>
                          <Users size={14} aria-hidden="true" />{' '}
                          {cohort.spots_remaining !== null
                            ? `${cohort.spots_remaining} of ${cohort.capacity} spots left`
                            : `${cohortTermLabel(cohort.term_code)} cohort`}
                        </span>
                      </div>
                      {cohort.description && (
                        <p className="workspace-detail-copy" style={{ margin: 0 }}>
                          {cohort.description}
                        </p>
                      )}
                      {cohort.application_closes_at && cohort.accepting_submissions && (
                        <p className="source-note" style={{ margin: 0 }}>
                          Submissions close on {cohort.application_closes_at}.
                        </p>
                      )}
                    </div>
                  </div>
                  <div className="incubation-cohort-footer">
                    <span className="source-note">
                      {cohort.accepting_submissions
                        ? '1 venture per member'
                        : (cohort.intake_reason ?? 'Scheduled intake')}
                    </span>
                    <div className="incubation-actions">
                      {cohort.accepting_submissions ? (
                        <Link className="button button-gold" to={cohortUrl}>
                          View cohort &amp; apply <ArrowRight size={15} aria-hidden="true" />
                        </Link>
                      ) : (
                        <>
                          <Link className="button button-outline" to={cohortUrl}>
                            Details
                          </Link>
                          <CohortWaitlistDialog
                            cohortKey={`institution-${cohort.institution_slug}`.slice(0, 80)}
                            cohortTitle={`${cohort.institution_name} — ${cohort.name}`}
                            defaultInstitutionSlug={cohort.institution_slug}
                            triggerLabel="Notify me when open"
                            institutions={partnerList}
                          />
                        </>
                      )}
                    </div>
                  </div>
                </article>
              );
            })}
          </div>
        ) : (
          <div className="incubation-panel">
            <div>
              <p className="eyebrow">Cohort Notifications</p>
              <h3 style={{ margin: '0.25rem 0 0.35rem' }}>
                No institution has an open cohort intake right now
              </h3>
              <p className="source-note" style={{ margin: 0 }}>
                Partner universities and innovation hubs open cohorts independently (such as
                JAN–APR, MAY–AUG, or SEPT–DEC). Join the cohort notification list and we will email
                you the moment your institution opens intake.
              </p>
            </div>
            <div className="incubation-actions">
              <CohortWaitlistDialog
                cohortKey="general-cohort-intake"
                cohortTitle="YERH Institutional Cohort Intake"
                triggerLabel="Join cohort notification list"
                institutions={partnerList}
              />
              {!founder && <ApplyForIncubationAction className="button button-outline" />}
            </div>
          </div>
        )}

        <div className="incubation-governance-band" style={{ marginTop: '2rem' }}>
          <div>
            <p className="eyebrow">Partner Institutions</p>
            <h3>Managed directly by your University, Hub, or High School</h3>
            <p>
              Institutional administrators manage their own cohorts, review student ventures, and
              monitor Moodle progress from their dedicated YERH portal.
            </p>
          </div>
          <div className="incubation-governance-pills">
            <div className="incubation-governance-pill">
              <Building2 size={18} aria-hidden="true" />
              <div>
                <strong>Universities &amp; Innovation Hubs</strong>
                <span>
                  Administrators open trimester cohorts and review member ventures; approved
                  ventures run in Moodle with assigned mentors.
                </span>
              </div>
            </div>
            <div className="incubation-governance-pill">
              <ShieldCheck size={18} aria-hidden="true" />
              <div>
                <strong>High Schools</strong>
                <span>
                  High school coordinators manage offline class cohorts, student venture teams,
                  assessments, and reviewed certificates inside their School Portal.
                </span>
              </div>
            </div>
          </div>
        </div>

        {partnerList.length > 0 && (
          <div className="incubation-panel" style={{ marginTop: '1.5rem' }}>
            <p className="eyebrow">Active Partner Institutions</p>
            <h3 style={{ margin: '0.25rem 0 0.25rem' }}>
              Participating Universities &amp; Innovation Hubs
            </h3>
            <p className="source-note" style={{ margin: 0 }}>
              Select your institution when applying to affiliate, then submit your venture as soon
              as your institution opens a cohort intake.
            </p>
            <div className="incubation-partner-pills">
              {partnerList.map((inst) => (
                <span key={inst.slug} className="incubation-partner-pill">
                  <Building2 size={13} aria-hidden="true" />
                  {inst.name} · {inst.kind === 'hub' ? 'Innovation Hub' : 'University'}
                </span>
              ))}
            </div>
            <p className="source-note" style={{ margin: 0 }}>
              <CheckCircle2
                size={14}
                aria-hidden="true"
                style={{ verticalAlign: '-2px', marginRight: '0.35rem' }}
              />
              Represent a school, university, or innovation hub?{' '}
              <Link to="/institutions/apply">Apply to onboard your institution</Link>.
            </p>
          </div>
        )}
      </section>

      {openIncubationOpportunities.length > 0 && (
        <section className="container section" aria-labelledby="incubation-opportunities-heading">
          <header className="incubation-section-head">
            <p className="eyebrow">Funding &amp; Market Access</p>
            <h2 id="incubation-opportunities-heading">
              Grants, Funding &amp; Incubation Opportunities
            </h2>
            <p>
              Explore open grants, fellowships, and market-access calls selected for incubation
              cohort applicants and founders.
            </p>
          </header>
          <div className="benefit-grid opportunity-cards-grid">
            {openIncubationOpportunities.slice(0, 6).map((opp) => (
              <OpportunityCardView key={opp.id} item={opp} />
            ))}
          </div>
          <div style={{ marginTop: '1.25rem' }}>
            <Link to="/opportunities" className="button button-outline">
              Explore all opportunities <ArrowRight size={15} aria-hidden="true" />
            </Link>
          </div>
        </section>
      )}

      <section className="container section" aria-label="Certificates summary">
        <div className="incubation-panel incubation-panel--row">
          <Award size={26} aria-hidden="true" style={{ flex: '0 0 auto' }} />
          <div>
            <h3 style={{ margin: '0 0 0.25rem' }}>Digital &amp; Printed Completion Certificates</h3>
            <p className="source-note" style={{ margin: 0 }}>
              Graduating from your Moodle Incubation Classroom or completing standalone courses
              awards a verifiable soft-copy certificate plus optional printed delivery within 5–7
              business days.
            </p>
          </div>
        </div>
      </section>
    </>
  );
}
