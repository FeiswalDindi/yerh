import { ExistingUserPicker } from './ExistingUserPicker';
import { useCallback, useState } from 'react';
import { Award, Calendar, CheckCircle2, ExternalLink, RefreshCw, Users } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { cohortStatusLabel, formatCohortRange } from '../../../domain/cohorts';
import { learningRepository } from '../../../services/laravel-learning-repository';
import {
  laravelProgramme,
  type Pathway,
  type Product,
} from '../../../services/laravel-programme-repository';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable } from '../workspace/WorkspaceControls';
import {
  errorText,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

export type ProgrammeRole = 'admin' | 'entrepreneur' | 'mentor';

const incubationHref = '/dashboard/workspace?tab=incubation';

export function IncubationProgramme({ role }: { role: ProgrammeRole }) {
  const [params] = useSearchParams();
  const selected = Number(params.get('path'));
  if (Number.isSafeInteger(selected) && selected > 0) {
    return <PathwayDetail key={selected} id={selected} role={role} />;
  }
  return <PathwayDirectory role={role} />;
}

function PathwayDirectory({ role }: { role: ProgrammeRole }) {
  const paths = useWorkspaceRecords(laravelProgramme.paths);
  const [institutionFilter, setInstitutionFilter] = useState('');
  const [cohortFilter, setCohortFilter] = useState('');

  const list = paths.records ?? [];
  const institutionOptions = Array.from(
    new Map(
      list
        .filter((p) => p.institution_slug || p.institution)
        .map((p) => [p.institution_slug || p.institution!, p.institution || p.institution_slug!]),
    ),
  ).sort((a, b) => a[1].localeCompare(b[1]));

  const cohortOptions = Array.from(
    new Map(
      list
        .filter(
          (p) =>
            p.cohort_id &&
            p.cohort_name &&
            (!institutionFilter || (p.institution_slug || p.institution) === institutionFilter),
        )
        .map((p) => [
          String(p.cohort_id),
          institutionFilter || role !== 'admin'
            ? p.cohort_name!
            : `${p.institution ?? ''} · ${p.cohort_name}`.replace(/^ · /, ''),
        ]),
    ),
  );
  const hasLegacy = list.some((p) => !p.cohort_id);

  const filtered = list.filter((path) => {
    if (institutionFilter && (path.institution_slug || path.institution) !== institutionFilter) {
      return false;
    }
    if (cohortFilter === 'none') {
      if (path.cohort_id) return false;
    } else if (cohortFilter && String(path.cohort_id ?? '') !== cohortFilter) {
      return false;
    }
    return true;
  });

  return (
    <>
      <RecordsFeedback error={paths.error} loading={paths.records === null} />
      {paths.records && (
        <WorkspaceTable
          label="incubation pathways"
          empty="No incubation pathways match the selected filters."
          columns={['Venture', 'Cohort', 'Entrepreneur', 'Mentor', 'Moodle Progress', 'Actions']}
          actions={
            <>
              {role === 'admin' && institutionOptions.length > 0 && (
                <label className="workspace-toolbar-filter">
                  Institution
                  <select
                    value={institutionFilter}
                    onChange={(e) => {
                      setInstitutionFilter(e.target.value);
                      setCohortFilter('');
                    }}
                  >
                    <option value="">All institutions</option>
                    {institutionOptions.map(([key, name]) => (
                      <option key={key} value={key}>
                        {name}
                      </option>
                    ))}
                  </select>
                </label>
              )}
              {(cohortOptions.length > 0 || hasLegacy) && (
                <label className="workspace-toolbar-filter">
                  Cohort
                  <select value={cohortFilter} onChange={(e) => setCohortFilter(e.target.value)}>
                    <option value="">All cohorts</option>
                    {cohortOptions.map(([id, label]) => (
                      <option key={id} value={id}>
                        {label}
                      </option>
                    ))}
                    {hasLegacy && <option value="none">General / Legacy</option>}
                  </select>
                </label>
              )}
              {role === 'entrepreneur' && (
                <LaunchPathway paths={paths.records} reload={paths.reload} />
              )}
            </>
          }
          rows={filtered.map((path) => {
            const progressText = path.graduated_at
              ? 'Graduated (100%)'
              : path.mentor_id
                ? path.moodle_progress !== null && path.moodle_progress !== undefined
                  ? `${path.moodle_progress}% in Moodle`
                  : 'In progress (Moodle)'
                : 'Awaiting mentor';
            return {
              id: String(path.id),
              search: [
                path.venture,
                path.institution ?? '',
                path.cohort_name ?? 'General',
                path.owner,
                path.mentor ?? 'Unassigned',
                progressText,
              ].join(' '),
              cells: [
                <div>
                  <strong>{path.venture}</strong>
                  {path.institution && <div className="users-meta-text">{path.institution}</div>}
                </div>,
                path.cohort_name ? (
                  <div>
                    <strong>{path.cohort_name}</strong>
                    {path.cohort_status && (
                      <div className="users-meta-text">{cohortStatusLabel(path.cohort_status)}</div>
                    )}
                  </div>
                ) : (
                  <span className="users-meta-text">General / Legacy</span>
                ),
                path.owner,
                path.mentor ?? 'Unassigned',
                progressText,
                <div className="workspace-row-actions">
                  <Link to={incubationHref + '&path=' + path.id}>Open classroom</Link>
                  {role === 'admin' && !path.graduated_at && (
                    <MentorAssignment path={path} reload={paths.reload} />
                  )}
                </div>,
              ],
            };
          })}
        />
      )}
    </>
  );
}

function LaunchPathway({ paths, reload }: { paths: Pathway[]; reload: () => void }) {
  const [params] = useSearchParams();
  const ventures = useWorkspaceRecords(laravelWorkspace.ventures);
  const unlaunched =
    ventures.records?.filter(
      (venture) =>
        venture.status === 'approved' &&
        venture.cohort_status !== 'archived' &&
        !paths.some((path) => path.venture_id === venture.id),
    ) ?? [];

  if (unlaunched.length === 0 && !params.has('launch')) {
    return null;
  }

  return (
    <WorkspaceAction
      initialOpen={params.has('launch')}
      action="Launch venture"
      submit="Launch into incubation"
      create
      save={async (data) => {
        await laravelProgramme.launch(
          Number(fieldValue(data, 'venture_id')),
          data.getAll('product').map(Number),
        );
        reload();
        ventures.reload();
      }}
    >
      <LaunchFields
        ventures={unlaunched}
        venturesError={ventures.error}
        venturesLoading={ventures.records === null}
      />
    </WorkspaceAction>
  );
}

function LaunchFields({
  ventures,
  venturesError,
  venturesLoading,
}: {
  ventures: { id: number; name: string; cohort_name?: string | null }[];
  venturesError: string;
  venturesLoading: boolean;
}) {
  const products = useWorkspaceRecords(laravelProgramme.products);
  return (
    <LaunchSelection
      ventures={ventures}
      products={products.records ?? []}
      error={venturesError || products.error}
      loading={venturesLoading || products.records === null}
    />
  );
}

function LaunchSelection({
  ventures,
  products,
  error,
  loading,
}: {
  ventures: { id: number; name: string; cohort_name?: string | null }[];
  products: Product[];
  error: string;
  loading: boolean;
}) {
  const [params] = useSearchParams();
  const [venture, setVenture] = useState(params.get('launch') ?? '');
  const available = products.filter((product) => product.venture_id === Number(venture));
  return (
    <>
      <RecordsFeedback error={error} loading={loading} />
      <label>
        Approved venture
        <select
          name="venture_id"
          value={venture}
          onChange={(event) => setVenture(event.target.value)}
          required
        >
          <option value="" disabled>
            {ventures.length ? 'Select a venture' : 'No approved ventures ready to launch'}
          </option>
          {ventures.map((row) => (
            <option key={row.id} value={row.id}>
              {row.name}
              {row.cohort_name ? ` — ${row.cohort_name}` : ''}
            </option>
          ))}
        </select>
      </label>
      {available.length > 0 && (
        <fieldset key={venture}>
          <legend>Products to include</legend>
          {available.map((product) => (
            <label className="inline-checkbox" key={product.id}>
              <input type="checkbox" name="product" value={product.id} /> {product.name}
            </label>
          ))}
        </fieldset>
      )}
    </>
  );
}

export function MentorAssignment({ path, reload }: { path: Pathway; reload: () => void }) {
  return (
    <WorkspaceAction
      action={path.mentor ? 'Edit mentor assignment' : 'Assign mentor'}
      title={path.venture}
      submit="Save assignment"
      save={async (data) => {
        const mentorId = Number(fieldValue(data, 'mentor_id'));
        if (!Number.isSafeInteger(mentorId) || mentorId < 1) {
          throw new Error('Choose an eligible mentor account.');
        }
        await laravelProgramme.assignMentor(path.id, mentorId);
        reload();
      }}
    >
      {path.mentor && <p>Current mentor: {path.mentor}</p>}
      <ExistingUserPicker
        name="mentor_id"
        label="Verified mentor account"
        load={searchVerifiedMentors}
      />
    </WorkspaceAction>
  );
}

async function searchVerifiedMentors(query: string, signal: AbortSignal) {
  const list = await laravelProgramme.mentors(signal);
  const term = query.toLocaleLowerCase();
  return list
    .filter(
      (mentor) =>
        mentor.name.toLocaleLowerCase().includes(term) ||
        mentor.email.toLocaleLowerCase().includes(term),
    )
    .map(({ id, name, active_pathways_count }) => ({
      id,
      name:
        typeof active_pathways_count === 'number'
          ? `${name} (${active_pathways_count} active)`
          : name,
    }));
}

export function ProgrammeMentors() {
  const { records, error, reload } = useWorkspaceRecords(laravelProgramme.mentors);
  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <WorkspaceTable
          label="mentors"
          columns={['Name', 'Email', 'Active pathways']}
          actions={
            <WorkspaceAction
              action="Add mentor"
              create
              submit="Grant mentor access"
              save={async (data) => {
                const userId = Number(fieldValue(data, 'user_id'));
                if (!Number.isSafeInteger(userId) || userId < 1) {
                  throw new Error('Select an eligible account from the search results.');
                }
                await laravelProgramme.addMentor(userId);
                reload();
              }}
            >
              <ExistingUserPicker
                label="Eligible mentor account"
                hint="Only verified, unaffiliated guest accounts without a pending institution request appear here."
                load={laravelProgramme.mentorCandidates}
              />
            </WorkspaceAction>
          }
          rows={records.map((mentor) => ({
            id: String(mentor.id),
            search: mentor.name + ' ' + mentor.email,
            cells: [mentor.name, mentor.email, mentor.active_pathways_count ?? 0],
          }))}
        />
      )}
    </>
  );
}

function PathwayDetail({ id, role }: { id: number; role: ProgrammeRole }) {
  const load = useCallback((signal: AbortSignal) => laravelProgramme.path(id, signal), [id]);
  const { records, error, reload } = useWorkspaceRecords(load);
  const [syncing, setSyncing] = useState(false);
  const [syncMessage, setSyncMessage] = useState('');
  const [syncError, setSyncError] = useState('');

  async function handleSyncMoodle() {
    setSyncing(true);
    setSyncError('');
    setSyncMessage('');
    try {
      const result = await laravelProgramme.syncMoodle(id);
      setSyncMessage(
        result.graduated
          ? 'Synced from Moodle — incubation pathway graduated!'
          : `Synced from Moodle — current progress ${result.progress}%${result.score !== null ? `, score ${result.score}%` : ''}.`,
      );
      reload();
    } catch (failure) {
      setSyncError(errorText(failure));
    } finally {
      setSyncing(false);
    }
  }

  return (
    <div className="moodle-pathway-detail">
      <p>
        <Link to={incubationHref}>← Back to incubation</Link>
      </p>
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <>
          <section className="profile-panel moodle-classroom-card" aria-label="Incubation overview">
            <div className="moodle-classroom-head">
              <div>
                <p className="eyebrow">Incubation Pathway</p>
                <h2>{records.path.venture}</h2>
                <div className="cohort-meta-pills">
                  {records.path.institution && (
                    <span className="users-badge">{records.path.institution}</span>
                  )}
                  {records.path.cohort_name && (
                    <span className="users-badge">
                      <Calendar size={12} aria-hidden="true" />
                      {records.path.cohort_name}
                      {records.path.cohort_starts_on && records.path.cohort_ends_on
                        ? ` · ${formatCohortRange(records.path.cohort_starts_on, records.path.cohort_ends_on)}`
                        : ''}
                    </span>
                  )}
                  <span className="users-badge">
                    <Users size={12} aria-hidden="true" />
                    Founder: {records.path.owner}
                  </span>
                  <span className="users-badge">
                    Mentor: {records.path.mentor ?? 'Awaiting assignment'}
                  </span>
                </div>
              </div>
              <div className="workspace-row-actions">
                <StatusIndicator
                  status={
                    records.path.graduated_at
                      ? 'Graduated'
                      : records.path.mentor_id
                        ? 'In progress'
                        : 'Awaiting mentor'
                  }
                />
                {role === 'admin' && !records.path.graduated_at && (
                  <MentorAssignment path={records.path} reload={reload} />
                )}
              </div>
            </div>

            {records.path.graduated_at && (
              <p role="status" className="cohort-waitlist-confirmed">
                <CheckCircle2 size={16} aria-hidden="true" />
                Incubation pathway completed and graduated.
              </p>
            )}

            <div className="moodle-classroom-body">
              <p className="eyebrow">Moodle Incubation Classroom</p>
              {records.path.moodle_course_id ? (
                <>
                  <div className="moodle-progress-block">
                    <div className="moodle-progress-meta">
                      <span>
                        Progress:{' '}
                        <strong>
                          {records.path.graduated_at ? 100 : (records.path.moodle_progress ?? 0)}%
                        </strong>
                        {records.path.moodle_score !== null &&
                        records.path.moodle_score !== undefined
                          ? ` · Grade: ${records.path.moodle_score}%`
                          : ''}
                      </span>
                      {records.path.moodle_group_id && (
                        <span className="users-meta-text">
                          Mentor group #{records.path.moodle_group_id}
                        </span>
                      )}
                    </div>
                    <progress
                      className="moodle-progress-bar"
                      max={100}
                      value={records.path.graduated_at ? 100 : (records.path.moodle_progress ?? 0)}
                    />
                  </div>
                  <p className="source-note">
                    All incubation lessons, evidence submissions, assessments, and mentor feedback
                    are completed directly inside Moodle. Completion and graduation sync
                    automatically back to YERH.
                  </p>
                  <div className="workspace-row-actions">
                    {records.path.moodle_launch_url && (
                      <a
                        className="button"
                        href={learningRepository.toMoodleHandoffUrl(records.path.moodle_launch_url)}
                      >
                        <ExternalLink size={15} aria-hidden="true" />
                        Open classroom
                      </a>
                    )}
                    <button
                      type="button"
                      className="button button-outline"
                      disabled={syncing}
                      onClick={() => void handleSyncMoodle()}
                    >
                      <RefreshCw size={15} aria-hidden="true" />
                      {syncing ? 'Syncing from Moodle…' : 'Sync progress from Moodle'}
                    </button>
                  </div>
                  {syncMessage && (
                    <p role="status" className="account-status">
                      {syncMessage}
                    </p>
                  )}
                  {syncError && (
                    <p role="alert" className="account-error">
                      {syncError}
                    </p>
                  )}
                </>
              ) : (
                <p className="source-note">
                  {records.path.mentor_id
                    ? 'Your mentor is assigned. All incubation coursework, submissions, and assessments are managed in Moodle once the incubation course is linked.'
                    : 'Waiting for an administrator to assign your mentor. Once assigned, your Moodle Incubation Classroom and cohort group are provisioned automatically.'}
                </p>
              )}
            </div>
          </section>

          {records.credentials.length > 0 && (
            <section className="profile-panel" aria-label="Issued credentials">
              <p className="eyebrow">Verified Credentials</p>
              <ul className="moodle-credentials-list">
                {records.credentials.map((credential) => (
                  <li key={credential.document_id}>
                    <Award size={16} aria-hidden="true" />
                    <span>
                      <strong>{credential.kind}</strong> · Issued{' '}
                      {new Date(credential.issued_at).toLocaleDateString()}
                    </span>
                    <a
                      className="button button-outline"
                      href={laravelProgramme.certificateUrl(credential.document_id)}
                      target="_blank"
                      rel="noreferrer"
                    >
                      Download certificate
                    </a>
                  </li>
                ))}
              </ul>
            </section>
          )}
        </>
      )}
    </div>
  );
}
