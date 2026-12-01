import { useState, type FormEvent } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Award,
  Building2,
  Calendar,
  CheckCircle2,
  Clock,
  Compass,
  MailCheck,
  Rocket,
  ShieldCheck,
  Sparkles,
  Users,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import {
  localLaravelIdentity,
  type InstitutionChoice,
} from '../../../services/laravel-identity-repository';
import { cohortStatusLabel, cohortTermLabel, formatCohortRange } from '../../../domain/cohorts';
import {
  laravelProgramme,
  type PublicCohort,
} from '../../../services/laravel-programme-repository';
import { usePageTitle } from '../../../shared/usePageTitle';
import { WorkspaceDialog } from '../workspace/WorkspaceControls';
import { ApplyForIncubationAction } from './AffiliationWorkspace';
import { errorText, useWorkspaceRecords } from './WorkspaceActions';
import './incubation-pathway.css';

type CohortTrack = {
  key: string;
  title: string;
  audience: string;
  cadence: string;
  duration: string;
  seats: string;
  summary: string;
  highlights: string[];
  institutionKind: 'university' | 'hub' | 'high-school';
};

const COHORT_TRACKS: CohortTrack[] = [
  {
    key: 'campus-venture-foundations',
    title: 'University Venture Foundations Cohort',
    audience: 'University students & student founding teams',
    cadence: 'Next intake: Coming soon',
    duration: '12 weeks · 3 guided stages',
    seats: 'Institution-managed cohort seats',
    summary:
      'Turn classroom ideas into validated prototypes with campus coordinators, mentor check-ins, and verified stage credentials.',
    highlights: [
      'Enrolment opened and coordinated directly by University Administrators',
      'Weekly Moodle classroom modules paired with mentor reviews',
      'Digital & physical completion certificates upon graduation',
    ],
    institutionKind: 'university',
  },
  {
    key: 'hub-scaleup-sprint',
    title: 'Innovation Hub Scale-Up Cohort',
    audience: 'Youth hub founders & early-traction ventures',
    cadence: 'Next intake: Coming soon',
    duration: '14 weeks · Growth & investor readiness',
    seats: 'Hub-administered cohort intake',
    summary:
      'Built for innovation hub teams refining business models, unit economics, pitch decks, and live B2B marketplace listings.',
    highlights: [
      'Enrolment controlled by Hub Administrators for verified hub members',
      'Direct mentorship on traction evidence and funding readiness',
      'Priority access to YERH funding & partner showcase opportunities',
    ],
    institutionKind: 'hub',
  },
  {
    key: 'national-founder-accelerator',
    title: 'Cross-Institution Founder Accelerator',
    audience: 'Graduating founders across partner universities & hubs',
    cadence: 'Next intake: Coming soon',
    duration: '10 weeks · Demo Day & Aid readiness',
    seats: 'Nominated via institutional coordinators',
    summary:
      'Connect high-potential ventures across Kenya with sector mentors, grant opportunities, and commercial marketplace exposure.',
    highlights: [
      'Cohort nominations managed through partner institution portals',
      'Pitch clinics, financial audits, and verified venture credentials',
      'Showcase placement across the YERH Entrepreneur Marketplace',
    ],
    institutionKind: 'hub',
  },
];

function CohortWaitlistDialog({
  cohort,
  institutions,
}: {
  cohort: CohortTrack;
  institutions: InstitutionChoice[];
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [name, setName] = useState(profile?.name ?? '');
  const [email, setEmail] = useState(profile?.email ?? '');
  const [institutionSlug, setInstitutionSlug] = useState(profile?.affiliation?.slug ?? '');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [confirmation, setConfirmation] = useState('');

  const matchingInstitutions = institutions.filter((item) => item.kind !== 'high-school');

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      const result = await laravelProgramme.joinCohortWaitlist({
        cohort_key: cohort.key,
        cohort_title: cohort.title,
        institution_slug: institutionSlug || undefined,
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
      action="Enrol in cohort"
      title={cohort.title}
      renderTrigger={(open) => (
        <button
          type="button"
          className="button button-gold"
          onClick={() => {
            setName(profile?.name ?? '');
            setEmail(profile?.email ?? '');
            setInstitutionSlug(profile?.affiliation?.slug ?? '');
            setError('');
            setConfirmation('');
            open();
          }}
        >
          Enrol in cohort <ArrowRight size={15} aria-hidden="true" />
        </button>
      )}
    >
      {(finish) =>
        confirmation ? (
          <div className="incubation-waitlist-sent" role="status">
            <span className="incubation-waitlist-pill">
              <MailCheck size={16} aria-hidden="true" />
              Coming soon · Confirmation email sent
            </span>
            <p>{confirmation}</p>
            <p className="source-note">
              Institution administrators manage cohort intakes when applications open. Keep an eye
              on your inbox for your early-access invite.
            </p>
            <button type="button" className="button" onClick={() => finish(true)}>
              Done
            </button>
          </div>
        ) : (
          <form className="workspace-form" onSubmit={(e) => void handleSubmit(e)}>
            <div className="incubation-coming-banner" role="note">
              <strong>Cohort Enrolment — Coming Soon</strong>
              <p>
                Cohort applications open soon and are managed at the institution level by University
                &amp; Innovation Hub administrators. Leave your details below to receive an
                automated confirmation email now and an instant alert when this cohort opens.
              </p>
            </div>
            {error && (
              <p role="alert" className="workspace-dialog-error">
                {error}
              </p>
            )}
            <label>
              Full name
              <input
                name="name"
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
                name="email"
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
                Preferred university or innovation hub (optional)
                <select
                  name="institution_slug"
                  value={institutionSlug}
                  onChange={(e) => setInstitutionSlug(e.target.value)}
                >
                  <option value="">Any participating institution</option>
                  {matchingInstitutions.map((inst) => (
                    <option key={inst.slug} value={inst.slug}>
                      {inst.name} ({inst.kind === 'hub' ? 'Innovation Hub' : 'University'})
                    </option>
                  ))}
                </select>
              </label>
            )}
            <label>
              Venture idea or focus area (optional)
              <textarea
                name="notes"
                rows={2}
                maxLength={500}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Briefly tell us what you are building or hoping to learn…"
              />
            </label>
            <button type="submit" className="button button-gold" disabled={busy}>
              {busy ? 'Reserving your spot…' : 'Notify me when cohort opens'}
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
      'Explore the 3-stage YERH Incubation Pathway, mentor checkpoints, verified certificates, and upcoming institution-led cohorts.',
    canonicalPath: '/incubation-pathway',
  });
  const session = useLaravelSession();
  const profile = session?.profile;
  const founder = profile?.role === 'entrepreneur';
  const { records: institutions } = useWorkspaceRecords(localLaravelIdentity.choices);
  const { records: liveCohorts } = useWorkspaceRecords(laravelProgramme.publicCohorts);
  const partnerList = (institutions ?? []).filter((item) => item.kind !== 'high-school');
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
              <p className="eyebrow">YERH Venture Development</p>
              <h1>The Incubation Pathway &amp; Institutional Cohorts</h1>
              <p className="incubation-hero-lead">
                Go from raw business idea to market-ready venture through three mentor-guided
                stages, live Moodle coursework, milestone assessments, and verified credentials —
                powered by partner universities, innovation hubs, and high schools across Kenya.
              </p>
              <div className="incubation-hero-actions">
                <a href="#upcoming-cohorts" className="button button-gold">
                  <Sparkles size={16} aria-hidden="true" />
                  Explore upcoming cohorts
                </a>
                {founder ? (
                  <Link to="/dashboard/workspace?tab=incubation" className="button button-outline">
                    Open my incubation pathway
                  </Link>
                ) : (
                  <ApplyForIncubationAction />
                )}
              </div>
            </div>

            <div className="incubation-hero-metrics" aria-label="Pathway highlights">
              <div className="incubation-metric-tile">
                <strong>3 Stages</strong>
                <span>Getting Started, Intermediate / Advanced, and Funding Aid</span>
              </div>
              <div className="incubation-metric-tile">
                <strong>1-on-1 Mentors</strong>
                <span>Assigned venture mentors review evidence &amp; grade milestones</span>
              </div>
              <div className="incubation-metric-tile">
                <strong>Institution Cohorts</strong>
                <span>Run at university, hub, and high school administrator level</span>
              </div>
              <div className="incubation-metric-tile">
                <strong>Soft &amp; Print Certs</strong>
                <span>Verified digital credentials plus physical printed delivery</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="container section" aria-labelledby="stages-heading">
        <header className="incubation-section-head">
          <p className="eyebrow">Structured Progression</p>
          <h2 id="stages-heading">Three guided stages from idea to launch</h2>
          <p>
            Every founder advances sequentially through practical deliverables, Moodle learning
            checkpoints, and mentor evaluations before unlocking graduation and marketplace listing.
          </p>
        </header>

        <div className="incubation-stages-grid">
          <article className="incubation-stage-card" data-stage="1">
            <span className="incubation-stage-badge">
              <Compass size={14} aria-hidden="true" /> Stage 01
            </span>
            <h3>Getting Started</h3>
            <p>
              Validate your problem statement, define your target customer, and shape a clear value
              proposition with direct mentor feedback.
            </p>
            <ul className="incubation-stage-list">
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Customer discovery &amp; problem-solution evidence</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Core entrepreneurship modules in Moodle</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Stage 1 assessment &amp; Getting Started certificate</span>
              </li>
            </ul>
          </article>

          <article className="incubation-stage-card" data-stage="2">
            <span className="incubation-stage-badge">
              <Rocket size={14} aria-hidden="true" /> Stage 02
            </span>
            <h3>Intermediate / Advanced</h3>
            <p>
              Build your minimum viable product, test pricing with real users, and assemble
              operational and financial traction records.
            </p>
            <ul className="incubation-stage-list">
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Prototype validation, pricing &amp; go-to-market plan</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>1-on-1 mentor coaching sessions &amp; review notes</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Stage 2 exam &amp; Intermediate / Advanced certificate</span>
              </li>
            </ul>
          </article>

          <article className="incubation-stage-card" data-stage="3">
            <span className="incubation-stage-badge">
              <Award size={14} aria-hidden="true" /> Stage 03
            </span>
            <h3>Funding (Aid) &amp; Graduation</h3>
            <p>
              Prepare investor-grade documentation, pitch for funding opportunities, and publish
              your verified products on the YERH Marketplace.
            </p>
            <ul className="incubation-stage-list">
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Pitch deck, impact metrics &amp; grant readiness review</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Verified Venture Graduation credential</span>
              </li>
              <li>
                <CheckCircle2 size={15} aria-hidden="true" />
                <span>Access to YERH opportunities &amp; B2B marketplace</span>
              </li>
            </ul>
          </article>
        </div>
      </section>

      <section className="container section" aria-labelledby="governance-heading">
        <div className="incubation-governance-band">
          <div>
            <p className="eyebrow">Institution-Level Governance</p>
            <h3 id="governance-heading">How Institutional Cohorts Work on YERH</h3>
            <p>
              Cohorts are managed directly by authorized Institution Administrators — ensuring
              structured start/end dates, verified learner rosters, and dedicated institutional
              mentorship rather than open, unmoderated signups.
            </p>
          </div>
          <div className="incubation-governance-pills">
            <div className="incubation-governance-pill">
              <ShieldCheck size={18} aria-hidden="true" />
              <div>
                <strong>High School Cohorts (Live Today)</strong>
                <span>
                  High school administrators create term cohorts, enrol student teams, record class
                  assessments, and request reviewed certificates inside their School Portal.
                </span>
              </div>
            </div>
            <div className="incubation-governance-pill">
              <Building2 size={18} aria-hidden="true" />
              <div>
                <strong>University &amp; Innovation Hub Cohorts (Live)</strong>
                <span>
                  University and Hub administrators open and schedule their own trimester cohorts
                  (JAN–APR, MAY–AUG, SEPT–DEC). Affiliated founders submit one venture per open
                  cohort and progress through Moodle with assigned mentors.
                </span>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section
        id="upcoming-cohorts"
        className="container section"
        aria-labelledby="cohorts-heading"
      >
        <header className="incubation-section-head">
          <p className="eyebrow">Institutional Intakes</p>
          <h2 id="cohorts-heading">Institutional Cohorts &amp; Early Access</h2>
          <p>
            Every partner university and innovation hub schedules its own cohorts. When an intake is
            open for your institution, submit your venture directly from your dashboard — or join
            the notification list to be emailed the moment the next cohort opens.
          </p>
        </header>

        {activeCohorts.length > 0 && (
          <div className="incubation-cohorts-grid" style={{ marginBottom: '2rem' }}>
            {activeCohorts.map((cohort) => {
              const sameInstitution = profile?.affiliation?.slug === cohort.institution_slug;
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
                      <h3>{cohort.name}</h3>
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
                          Venture submissions close on {cohort.application_closes_at}.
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
                    {cohort.accepting_submissions && sameInstitution ? (
                      <Link className="button button-gold" to="/dashboard/workspace?tab=ventures">
                        Submit venture <ArrowRight size={15} aria-hidden="true" />
                      </Link>
                    ) : (
                      <CohortWaitlistDialog
                        cohort={{
                          key: `institution-${cohort.institution_slug}`.slice(0, 80),
                          title: `${cohort.institution_name} — ${cohort.name}`,
                          audience: `${cohort.institution_name} members`,
                          cadence: formatCohortRange(cohort.starts_on, cohort.ends_on),
                          duration: cohortTermLabel(cohort.term_code),
                          seats: cohort.capacity
                            ? `${cohort.capacity} ventures`
                            : 'Institution managed',
                          summary: cohort.description ?? '',
                          highlights: [],
                          institutionKind: cohort.institution_kind,
                        }}
                        institutions={partnerList}
                      />
                    )}
                  </div>
                </article>
              );
            })}
          </div>
        )}

        <div className="incubation-cohorts-grid">
          {COHORT_TRACKS.map((cohort) => (
            <article className="incubation-cohort-card" key={cohort.key}>
              <div>
                <div className="incubation-cohort-top">
                  <span className="incubation-cohort-status">
                    <Clock size={12} aria-hidden="true" /> Coming soon
                  </span>
                  <h3>{cohort.title}</h3>
                  <p>{cohort.audience}</p>
                </div>
                <div className="incubation-cohort-body">
                  <div className="incubation-cohort-meta">
                    <span>
                      <Calendar size={14} aria-hidden="true" /> {cohort.duration}
                    </span>
                    <span>
                      <Users size={14} aria-hidden="true" /> {cohort.seats}
                    </span>
                  </div>
                  <p className="workspace-detail-copy" style={{ margin: 0 }}>
                    {cohort.summary}
                  </p>
                  <ul className="incubation-stage-list">
                    {cohort.highlights.map((item, idx) => (
                      <li key={idx}>
                        <CheckCircle2 size={14} aria-hidden="true" />
                        <span>{item}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
              <div className="incubation-cohort-footer">
                <span className="source-note">{cohort.cadence}</span>
                <CohortWaitlistDialog cohort={cohort} institutions={partnerList} />
              </div>
            </article>
          ))}
        </div>

        {partnerList.length > 0 && (
          <div className="profile-panel" style={{ marginTop: '1.75rem' }}>
            <p className="eyebrow">Active Partner Institutions</p>
            <h3 style={{ margin: '0.25rem 0 0.5rem' }}>
              Participating Universities &amp; Innovation Hubs
            </h3>
            <p className="source-note" style={{ marginBottom: '0.85rem' }}>
              Already affiliated with one of these institutions? You can start your individual
              incubation pathway right away while institutional cohort windows roll out.
            </p>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '0.5rem' }}>
              {partnerList.map((inst) => (
                <span key={inst.slug} className="users-badge">
                  <Building2 size={13} aria-hidden="true" />
                  {inst.name} · {inst.kind === 'hub' ? 'Innovation Hub' : 'University'}
                </span>
              ))}
            </div>
          </div>
        )}
      </section>
    </>
  );
}
