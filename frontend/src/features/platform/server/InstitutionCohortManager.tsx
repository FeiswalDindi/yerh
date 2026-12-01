import { useCallback, useState } from 'react';
import { Calendar, Users } from 'lucide-react';
import {
  COHORT_STATUS_OPTIONS,
  COHORT_TERM_OPTIONS,
  cohortStatusLabel,
  cohortTermLabel,
  defaultCohortPreset,
  formatCohortRange,
  type CohortStatus,
  type CohortTermCode,
} from '../../../domain/cohorts';
import {
  institutionOperations,
  type CohortPayload,
} from '../../../services/laravel-institution-operations';
import type { InstitutionCohort } from '../../../services/laravel-workspace-repository';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable } from '../workspace/WorkspaceControls';
import {
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

function CohortFormFields({ cohort }: { cohort?: InstitutionCohort }) {
  const currentYear = new Date().getFullYear();
  const initialTerm: CohortTermCode = cohort?.term_code ?? 'jan-apr';
  const initialPreset = cohort
    ? { name: cohort.name, starts_on: cohort.starts_on, ends_on: cohort.ends_on }
    : defaultCohortPreset(initialTerm, currentYear);

  const [term, setTerm] = useState<CohortTermCode>(initialTerm);
  const [year, setYear] = useState<number>(
    cohort?.starts_on ? Number(cohort.starts_on.slice(0, 4)) || currentYear : currentYear,
  );
  const [name, setName] = useState(initialPreset.name);
  const [startsOn, setStartsOn] = useState(initialPreset.starts_on);
  const [endsOn, setEndsOn] = useState(initialPreset.ends_on);
  const [status, setStatus] = useState<CohortStatus>(cohort?.status ?? 'open');

  function applyPreset(nextTerm: CohortTermCode, nextYear: number) {
    setTerm(nextTerm);
    setYear(nextYear);
    if (!cohort && nextTerm !== 'custom') {
      const preset = defaultCohortPreset(nextTerm, nextYear);
      setName(preset.name);
      setStartsOn(preset.starts_on);
      setEndsOn(preset.ends_on);
    }
  }

  return (
    <>
      <div className="cohort-form-row">
        <label>
          Intake term
          <select
            name="term_code"
            value={term}
            onChange={(e) => applyPreset(e.target.value as CohortTermCode, year)}
          >
            {COHORT_TERM_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
        </label>
        {!cohort && term !== 'custom' && (
          <label>
            Year
            <select value={year} onChange={(e) => applyPreset(term, Number(e.target.value))}>
              {[currentYear - 1, currentYear, currentYear + 1, currentYear + 2].map((y) => (
                <option key={y} value={y}>
                  {y}
                </option>
              ))}
            </select>
          </label>
        )}
      </div>

      <label>
        Cohort name
        <input
          name="name"
          required
          minLength={2}
          maxLength={120}
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="e.g. JAN–APR 2027"
        />
      </label>

      <div className="cohort-form-row">
        <label>
          Cohort start date
          <input
            name="starts_on"
            type="date"
            required
            value={startsOn}
            onChange={(e) => setStartsOn(e.target.value)}
          />
        </label>
        <label>
          Cohort end date
          <input
            name="ends_on"
            type="date"
            required
            value={endsOn}
            onChange={(e) => setEndsOn(e.target.value)}
          />
        </label>
      </div>

      <div className="cohort-form-row">
        <label>
          Venture submissions open (optional)
          <input
            name="application_opens_at"
            type="date"
            defaultValue={cohort?.application_opens_at ?? ''}
          />
        </label>
        <label>
          Venture submissions close (optional)
          <input
            name="application_closes_at"
            type="date"
            defaultValue={cohort?.application_closes_at ?? ''}
          />
        </label>
      </div>

      <div className="cohort-form-row">
        <label>
          Status
          <select
            name="status"
            value={status}
            onChange={(e) => setStatus(e.target.value as CohortStatus)}
          >
            {COHORT_STATUS_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
        </label>
        <label>
          Max venture capacity (optional)
          <input
            name="capacity"
            type="number"
            min={1}
            max={5000}
            defaultValue={cohort?.capacity ?? ''}
            placeholder="Unlimited"
          />
        </label>
      </div>

      <label>
        Notes / cohort guidelines (optional)
        <textarea
          name="description"
          rows={3}
          maxLength={1000}
          defaultValue={cohort?.description ?? ''}
          placeholder="Eligibility notes, pitch day schedule, or orientation instructions for affiliated students."
        />
      </label>

      <p className="source-note">
        Setting status to <strong>Open for intake</strong> lets affiliated members select this
        cohort when adding a venture (one venture per member per cohort) and notifies waitlisted
        members once.
      </p>
    </>
  );
}

function payloadFromForm(data: FormData): CohortPayload {
  const capRaw = fieldValue(data, 'capacity');
  return {
    name: fieldValue(data, 'name'),
    term_code: fieldValue(data, 'term_code') as CohortTermCode,
    starts_on: fieldValue(data, 'starts_on'),
    ends_on: fieldValue(data, 'ends_on'),
    application_opens_at: fieldValue(data, 'application_opens_at') || null,
    application_closes_at: fieldValue(data, 'application_closes_at') || null,
    capacity: capRaw ? Number(capRaw) : null,
    status: fieldValue(data, 'status') as CohortStatus,
    description: fieldValue(data, 'description') || null,
  };
}

export function InstitutionCohortManager({
  slug,
  onChanged,
}: {
  slug: string;
  onChanged?: () => void;
}) {
  const load = useCallback(
    (signal: AbortSignal) => institutionOperations.cohorts(slug, signal),
    [slug],
  );
  const { records, error, reload } = useWorkspaceRecords(load);
  const [statusFilter, setStatusFilter] = useState('');

  const canManage = records?.access === 'manage';
  const cohorts = records?.cohorts ?? [];
  const filtered = statusFilter ? cohorts.filter((c) => c.status === statusFilter) : cohorts;

  const refreshAll = () => {
    reload();
    onChanged?.();
  };

  return (
    <div className="cohort-manager-stack">
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <>
          {records.waitlist_count > 0 && (
            <div className="cohort-waitlist-callout" role="status">
              <Users size={16} aria-hidden="true" />
              <span>
                <strong>
                  {records.waitlist_count}{' '}
                  {records.waitlist_count === 1 ? 'member is' : 'members are'}
                </strong>{' '}
                on the cohort notification list waiting for {records.institution.name} to open an
                intake. Opening a cohort automatically alerts them.
              </span>
            </div>
          )}

          <WorkspaceTable
            label="institution cohorts"
            empty="No cohorts have been created yet. Create a cohort (e.g. JAN–APR, MAY–AUG, or SEPT–DEC) and set it to Open so affiliated founders can submit ventures."
            columns={[
              'Cohort & Term',
              'Period & Intake Window',
              'Status',
              'Ventures & Pathways',
              'Actions',
            ]}
            exportName={slug + '-cohorts.csv'}
            actions={
              <>
                <label className="workspace-status-filter">
                  <span className="sr-only">Filter by status</span>
                  <select
                    aria-label="Filter cohorts by status"
                    value={statusFilter}
                    onChange={(e) => setStatusFilter(e.target.value)}
                  >
                    <option value="">All statuses</option>
                    {COHORT_STATUS_OPTIONS.map((opt) => (
                      <option key={opt.value} value={opt.value}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </label>
                {canManage && (
                  <WorkspaceAction
                    action="Add cohort"
                    title={`Create cohort — ${records.institution.name}`}
                    create
                    submit="Create cohort"
                    save={async (data) => {
                      await institutionOperations.createCohort(slug, payloadFromForm(data));
                      refreshAll();
                    }}
                  >
                    <CohortFormFields />
                  </WorkspaceAction>
                )}
              </>
            }
            rows={filtered.map((cohort) => {
              const capacityText = cohort.capacity
                ? `${cohort.active_ventures_count} / ${cohort.capacity} active`
                : `${cohort.active_ventures_count} active`;
              return {
                id: String(cohort.id),
                search: [
                  cohort.name,
                  cohortTermLabel(cohort.term_code),
                  cohortStatusLabel(cohort.status),
                  cohort.description ?? '',
                ].join(' '),
                csv: [
                  cohort.name,
                  formatCohortRange(cohort.starts_on, cohort.ends_on),
                  cohortStatusLabel(cohort.status),
                  `${cohort.ventures_count} ventures (${cohort.approved_ventures_count} approved), ${cohort.graduated_count} graduated`,
                ],
                cells: [
                  <div>
                    <strong>{cohort.name}</strong>
                    <div className="cohort-meta-pills">
                      <span className="users-badge">{cohortTermLabel(cohort.term_code)}</span>
                      {cohort.moodle_group_id && (
                        <span className="users-badge">Moodle group #{cohort.moodle_group_id}</span>
                      )}
                    </div>
                    {cohort.description && <p className="source-note">{cohort.description}</p>}
                  </div>,
                  <div>
                    <span className="cohort-date-line">
                      <Calendar size={14} aria-hidden="true" />
                      {formatCohortRange(cohort.starts_on, cohort.ends_on)}
                    </span>
                    {(cohort.application_opens_at || cohort.application_closes_at) && (
                      <small className="users-meta-text">
                        Intake:{' '}
                        {formatCohortRange(
                          cohort.application_opens_at,
                          cohort.application_closes_at,
                        )}
                      </small>
                    )}
                  </div>,
                  <div>
                    <StatusIndicator status={cohortStatusLabel(cohort.status)} />
                    {cohort.status === 'open' && !cohort.accepting_submissions && (
                      <p className="source-note">{cohort.intake_reason}</p>
                    )}
                  </div>,
                  <div>
                    <strong>{capacityText}</strong>
                    <div className="users-meta-text">
                      {cohort.approved_ventures_count} approved · {cohort.pending_ventures_count}{' '}
                      pending
                    </div>
                    <div className="users-meta-text">
                      {cohort.pathways_count} in incubation · {cohort.graduated_count} graduated
                    </div>
                  </div>,
                  canManage ? (
                    <div className="workspace-row-actions">
                      <WorkspaceAction
                        action="Edit"
                        title={`Edit cohort — ${cohort.name}`}
                        submit="Save cohort"
                        save={async (data) => {
                          await institutionOperations.updateCohort(
                            slug,
                            cohort.id,
                            payloadFromForm(data),
                          );
                          refreshAll();
                        }}
                      >
                        <CohortFormFields cohort={cohort} />
                      </WorkspaceAction>
                      {cohort.ventures_count === 0 && (
                        <WorkspaceAction
                          action="Delete"
                          title={`Delete ${cohort.name}`}
                          submit="Delete cohort"
                          save={async () => {
                            await institutionOperations.deleteCohort(slug, cohort.id);
                            refreshAll();
                          }}
                        >
                          <p>
                            Delete empty cohort <strong>{cohort.name}</strong>? This cannot be
                            undone.
                          </p>
                        </WorkspaceAction>
                      )}
                    </div>
                  ) : (
                    '—'
                  ),
                ],
              };
            })}
          />
        </>
      )}
    </div>
  );
}
