import { RegistryReview } from './RegistryReview';
import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { cohortStatusLabel, cohortTermLabel, formatCohortRange } from '../../../domain/cohorts';
import { laravelWorkspace, type Venture } from '../../../services/laravel-workspace-repository';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { AdminInvestorInterests } from './InvestorWorkspace';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import { RecordsFeedback, useWorkspaceRecords } from './WorkspaceActions';

const registry = '/dashboard/workspace?tab=ventures';

export function AdminVentures() {
  const individual = useWorkspaceRecords(laravelWorkspace.ventures);
  const teams = useWorkspaceRecords(laravelWorkspace.institutionVentures);
  const cohorts = useWorkspaceRecords(laravelWorkspace.allCohorts);
  const [params] = useSearchParams();
  const [status, setStatus] = useState('');
  const [institutionFilter, setInstitutionFilter] = useState('');
  const [cohortFilter, setCohortFilter] = useState('');
  const [schoolInstitution, setSchoolInstitution] = useState('');
  const [cohortOverviewInstitution, setCohortOverviewInstitution] = useState('');
  const [cohortOverviewStatus, setCohortOverviewStatus] = useState('');

  const ventureId = params.get('venture') ?? params.get('record');
  const selected = individual.records?.find((v) => String(v.id) === ventureId);
  const individuals = individual.records ?? [];
  const schoolTeams = teams.records ?? [];
  const allCohorts = cohorts.records ?? [];

  const individualInstitutions = Array.from(
    new Map(
      individuals
        .filter((v) => v.institution_slug || v.institution)
        .map((v) => [v.institution_slug || v.institution, v.institution]),
    ),
  ).sort((a, b) => a[1].localeCompare(b[1]));

  const cohortFilterOptions = allCohorts.filter(
    (c) => !institutionFilter || (c.institution_slug || c.institution_name) === institutionFilter,
  );
  const hasLegacyVentures = individuals.some((v) => !v.cohort_id);

  const filteredIndividuals = individuals.filter((v) => {
    if (status && v.status !== status) return false;
    if (institutionFilter && (v.institution_slug || v.institution) !== institutionFilter) {
      return false;
    }
    if (cohortFilter === 'none') {
      if (v.cohort_id) return false;
    } else if (cohortFilter && String(v.cohort_id ?? '') !== cohortFilter) {
      return false;
    }
    return true;
  });

  const cohortInstitutions = Array.from(
    new Map(
      allCohorts
        .filter((c) => c.institution_slug && c.institution_name)
        .map((c) => [c.institution_slug!, c.institution_name!]),
    ),
  ).sort((a, b) => a[1].localeCompare(b[1]));

  const filteredCohorts = allCohorts.filter((c) => {
    if (cohortOverviewInstitution && c.institution_slug !== cohortOverviewInstitution) return false;
    if (cohortOverviewStatus && c.status !== cohortOverviewStatus) return false;
    return true;
  });

  const feedback = (
    <RecordsFeedback
      loading={!individual.records || !teams.records || !cohorts.records}
      error={individual.error || teams.error || cohorts.error}
    />
  );

  if (ventureId) {
    return (
      <>
        {feedback}
        <Link to={registry}>Back to ventures</Link>
        {selected ? (
          <article className="profile-panel">
            <h2>{selected.name}</h2>
            <p>{selected.description}</p>
            <dl>
              {Object.entries({
                Founder: selected.owner,
                Institution: selected.institution,
                Cohort: selected.cohort_name
                  ? `${selected.cohort_name} (${cohortStatusLabel(selected.cohort_status)})`
                  : 'General / Legacy',
                Sector: selected.sector,
                Location: selected.location,
                Status: selected.status,
              }).map(([label, value]) => (
                <div key={label}>
                  <dt>{label}</dt>
                  <dd>{value}</dd>
                </div>
              ))}
            </dl>
            {selected.has_proposal_document && (
              <p>
                <ReceiptPreviewModal
                  url={laravelWorkspace.ventureProposalUrl(selected.id)}
                  label={selected.proposal_document_name || 'View innovation proposal document'}
                  title={`Innovation proposal — ${selected.name}`}
                />
              </p>
            )}
            {selected.decision_note && <p>{selected.decision_note}</p>}
            <ReviewVenture venture={selected} reload={individual.reload} />
          </article>
        ) : (
          individual.records && <p>Venture unavailable.</p>
        )}
      </>
    );
  }

  return (
    <>
      {feedback}
      <WorkspaceTabs
        label="Venture ownership"
        views={[
          {
            id: 'individuals',
            label: 'Individual ventures',
            count: individual.records?.length,
            content: (
              <WorkspaceTable
                label="individual ventures"
                columns={[
                  'Venture',
                  'Founder',
                  'Institution & Cohort',
                  'Sector',
                  'Status',
                  'Actions',
                ]}
                exportName="individual-ventures.csv"
                actions={
                  <>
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
                        {individualInstitutions.map(([key, name]) => (
                          <option key={key} value={key}>
                            {name}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label className="workspace-toolbar-filter">
                      Cohort
                      <select
                        value={cohortFilter}
                        onChange={(e) => setCohortFilter(e.target.value)}
                      >
                        <option value="">All cohorts</option>
                        {cohortFilterOptions.map((c) => (
                          <option key={c.id} value={String(c.id)}>
                            {institutionFilter ? c.name : `${c.institution_name} · ${c.name}`}
                          </option>
                        ))}
                        {hasLegacyVentures && <option value="none">General / Legacy</option>}
                      </select>
                    </label>
                    <label className="workspace-status-filter">
                      Status{' '}
                      <select value={status} onChange={(e) => setStatus(e.target.value)}>
                        <option value="">All statuses</option>
                        {['Approved', 'Pending', 'Rejected'].map((s) => (
                          <option key={s} value={s.toLowerCase()}>
                            {s}
                          </option>
                        ))}
                      </select>
                    </label>
                  </>
                }
                rows={filteredIndividuals.map((v) => ({
                  id: String(v.id),
                  search: [
                    v.name,
                    v.owner,
                    v.sector,
                    v.institution,
                    v.cohort_name ?? 'General',
                    v.status,
                  ].join(' '),
                  csv: [
                    v.name,
                    v.owner,
                    `${v.institution}${v.cohort_name ? ' · ' + v.cohort_name : ''}`,
                    v.sector,
                    v.status,
                  ],
                  cells: [
                    v.name,
                    v.owner,
                    <div>
                      <strong>{v.institution}</strong>
                      <div className="users-meta-text">{v.cohort_name ?? 'General / Legacy'}</div>
                    </div>,
                    v.sector,
                    <StatusIndicator status={v.status} />,
                    <div className="workspace-row-actions">
                      <Link to={registry + '&venture=' + v.id}>View</Link>
                      <ReviewVenture venture={v} reload={individual.reload} />
                    </div>,
                  ],
                }))}
              />
            ),
          },
          {
            id: 'cohorts',
            label: 'University & Hub cohorts',
            count: allCohorts.length,
            content: (
              <WorkspaceTable
                label="university and hub cohorts"
                empty="No University or Hub cohorts created yet. Open any University or Hub in Institution directory to configure its cohorts."
                columns={[
                  'Institution',
                  'Cohort',
                  'Period',
                  'Status',
                  'Ventures & Incubation',
                  'Action',
                ]}
                exportName="university-hub-cohorts.csv"
                actions={
                  <>
                    <label className="workspace-toolbar-filter">
                      Institution
                      <select
                        value={cohortOverviewInstitution}
                        onChange={(e) => setCohortOverviewInstitution(e.target.value)}
                      >
                        <option value="">All institutions</option>
                        {cohortInstitutions.map(([slug, name]) => (
                          <option key={slug} value={slug}>
                            {name}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label className="workspace-status-filter">
                      Status
                      <select
                        value={cohortOverviewStatus}
                        onChange={(e) => setCohortOverviewStatus(e.target.value)}
                      >
                        <option value="">All statuses</option>
                        <option value="open">Open</option>
                        <option value="upcoming">Upcoming</option>
                        <option value="in_progress">In progress</option>
                        <option value="completed">Completed</option>
                        <option value="archived">Archived</option>
                      </select>
                    </label>
                  </>
                }
                rows={filteredCohorts.map((c) => ({
                  id: String(c.id),
                  search: [
                    c.institution_name ?? '',
                    c.name,
                    cohortTermLabel(c.term_code),
                    cohortStatusLabel(c.status),
                  ].join(' '),
                  csv: [
                    c.institution_name ?? '',
                    c.name,
                    formatCohortRange(c.starts_on, c.ends_on),
                    cohortStatusLabel(c.status),
                    `${c.ventures_count} ventures (${c.approved_ventures_count} approved), ${c.graduated_count} graduated`,
                  ],
                  cells: [
                    c.institution_name ?? '—',
                    <div>
                      <strong>{c.name}</strong>
                      <div className="users-meta-text">{cohortTermLabel(c.term_code)}</div>
                    </div>,
                    formatCohortRange(c.starts_on, c.ends_on),
                    <StatusIndicator status={cohortStatusLabel(c.status)} />,
                    <div>
                      <strong>
                        {c.active_ventures_count}
                        {c.capacity ? ` / ${c.capacity}` : ''} active
                      </strong>
                      <div className="users-meta-text">
                        {c.approved_ventures_count} approved · {c.pathways_count} incubating ·{' '}
                        {c.graduated_count} graduated
                      </div>
                    </div>,
                    c.institution_slug ? (
                      <Link
                        to={
                          '/dashboard/workspace?tab=institutions&record=' +
                          encodeURIComponent(c.institution_slug) +
                          '&view=cohorts'
                        }
                      >
                        Manage cohorts
                      </Link>
                    ) : (
                      '—'
                    ),
                  ],
                }))}
              />
            ),
          },
          {
            id: 'institutions',
            label: 'High school teams',
            count: teams.records?.length,
            content: (
              <WorkspaceTable
                label="high school ventures"
                columns={['Venture', 'Institution', 'Cohort', 'Sector', 'Action']}
                exportName="institution-ventures.csv"
                actions={
                  <label className="workspace-toolbar-filter">
                    Institution
                    <select
                      value={schoolInstitution}
                      onChange={(e) => setSchoolInstitution(e.target.value)}
                    >
                      <option value="">All institutions</option>
                      {Array.from(new Map(schoolTeams.map((v) => [v.slug, v.institution]))).map(
                        ([slug, name]) => (
                          <option key={slug} value={slug}>
                            {name}
                          </option>
                        ),
                      )}
                    </select>
                  </label>
                }
                rows={schoolTeams
                  .filter((v) => !schoolInstitution || v.slug === schoolInstitution)
                  .map((v) => ({
                    id: String(v.id),
                    search: [v.name, v.institution, v.cohort, v.sector].join(' '),
                    cells: [
                      v.name,
                      v.institution,
                      v.cohort,
                      v.sector,
                      <Link
                        to={
                          '/dashboard/workspace?tab=school&institution=' +
                          encodeURIComponent(v.slug) +
                          '&cohort=' +
                          v.cohort_id +
                          '&section=teams'
                        }
                      >
                        View
                      </Link>,
                    ],
                  }))}
              />
            ),
          },
          {
            id: 'investor-interests',
            label: 'Investor interests',
            content: <AdminInvestorInterests />,
          },
        ]}
      />
    </>
  );
}

function ReviewVenture({ venture, reload }: { venture: Venture; reload: () => void }) {
  return (
    <RegistryReview
      current={venture.status}
      name={venture.name}
      description={venture.description}
      note={venture.decision_note}
      platformHold={Boolean(venture.platform_hold)}
      decide={async (d, n, hold) => {
        await laravelWorkspace.setVentureStatus(venture, d, n, hold);
        reload();
      }}
    />
  );
}
