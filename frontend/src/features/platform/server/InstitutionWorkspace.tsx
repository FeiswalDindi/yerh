import { ExistingUserPicker } from './ExistingUserPicker';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { useCallback, useState } from 'react';
import { ExternalLink } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import { type SchoolStage } from '../../../services/laravel-school-repository';
import { ActivityTable } from './WorkspaceOverview';
import { InstitutionAgreements } from './InstitutionAgreements';
import { InstitutionCohortManager } from './InstitutionCohortManager';
import { InviteSchoolAction, K12SchoolRecordView, SchoolInvitationsTable } from './K12SchoolAdmin';
import {
  laravelWorkspace,
  type InstitutionRecord,
} from '../../../services/laravel-workspace-repository';
import { localInstitution } from '../../../services/local-institution-repository';
import {
  isK12School,
  type InstitutionChoice,
  type InstitutionKind,
} from '../../../services/laravel-identity-repository';
import {
  DecisionAction,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

const kindLabels: Record<InstitutionKind, string> = {
  'primary-school': 'Primary school',
  'high-school': 'High school',
  university: 'University',
  hub: 'Hub',
};
const programmeStageTitles = {
  'getting-started': 'Getting Started',
  advanced: 'Intermediate / Advanced',
  funding: 'Funding (Aid)',
};

function parseDomainInput(value: string): string[] {
  return value
    .split(/[\s,;]+/)
    .map((entry) => entry.trim().replace(/^@+/, '').toLowerCase())
    .filter(Boolean);
}

export function InstitutionDirectory({ record }: { record?: string }) {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.institutions);
  const { records: iomadConfig } = useWorkspaceRecords(laravelWorkspace.iomadConfig);
  const [status, setStatus] = useState('');
  const [typeFilter, setTypeFilter] = useState<'all' | 'schools' | 'tertiary'>('all');
  const [createKind, setCreateKind] = useState<InstitutionKind>('high-school');
  const [inviteReloadKey, setInviteReloadKey] = useState(0);
  const [inviteNotice, setInviteNotice] = useState<{
    schoolName: string;
    email: string;
    inviteUrl: string;
  } | null>(null);
  const current = records?.find((entry) => entry.slug === record);
  const href = '/dashboard/workspace?tab=institutions';
  const baseDomain = iomadConfig?.base_domain || 'feiso.me';

  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {records && record && !current && (
        <p role="status">
          Institution not found. <Link to={href}>Back to institution directory</Link>
        </p>
      )}
      {current &&
        (isK12School(current.kind) ? (
          <K12SchoolRecordView
            key={current.slug}
            entry={current}
            iomadConfig={iomadConfig}
            reload={reload}
          />
        ) : (
          <InstitutionRecordView key={current.slug} entry={current} reload={reload} />
        ))}
      {records && !record && (
        <>
          <h1 className="sr-only">Institution directory</h1>
          {iomadConfig?.configured && (
            <div className="workspace-admin-topbar">
              <a
                className="button button-outline"
                href={laravelWorkspace.iomadLaunchUrl({ dest: 'clone_blueprint' })}
                target="_blank"
                rel="noreferrer"
              >
                School Blueprints <ExternalLink size={15} aria-hidden="true" />
              </a>
              <a
                className="button button-gold workspace-moodle-btn"
                href={laravelWorkspace.iomadLaunchUrl()}
                target="_blank"
                rel="noreferrer"
              >
                IOMAD <ExternalLink size={16} aria-hidden="true" />
              </a>
            </div>
          )}
          {inviteNotice && (
            <div className="account-status" role="status" style={{ marginBottom: '1rem' }}>
              Invitation sent to <strong>{inviteNotice.email}</strong> for{' '}
              <strong>{inviteNotice.schoolName}</strong>. Link:{' '}
              <code style={{ wordBreak: 'break-all' }}>{inviteNotice.inviteUrl}</code>
            </div>
          )}
          <WorkspaceTabs
            label="Institutions and school invitations"
            views={[
              {
                id: 'directory',
                label: 'Directory',
                count: records.length,
                content: (
                  <WorkspaceTable
                    label="institutions"
                    columns={[
                      'Institution',
                      'Type',
                      'Principal / Coordinator',
                      'Portal / MOU',
                      'Status',
                      'Action',
                    ]}
                    actions={
                      <>
                        <label className="workspace-status-filter">
                          <span className="sr-only">Filter by type</span>
                          <select
                            aria-label="Filter by type"
                            value={typeFilter}
                            onChange={(e) =>
                              setTypeFilter(e.target.value as 'all' | 'schools' | 'tertiary')
                            }
                          >
                            <option value="all">All types</option>
                            <option value="schools">Primary &amp; High schools (IOMAD)</option>
                            <option value="tertiary">Universities &amp; Hubs</option>
                          </select>
                        </label>
                        <label className="workspace-status-filter">
                          <span className="sr-only">Filter by status</span>
                          <select
                            aria-label="Filter by status"
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                          >
                            <option value="">All statuses</option>
                            {Array.from(new Set(records.map((entry) => entry.status))).map(
                              (value) => (
                                <option key={value} value={value}>
                                  {value}
                                </option>
                              ),
                            )}
                          </select>
                        </label>
                        <Link
                          className="button button-outline workspace-action"
                          to="/dashboard/workspace?tab=approvals&view=institutions"
                        >
                          Onboarding applications
                        </Link>
                        <InviteSchoolAction
                          baseDomain={baseDomain}
                          onSent={(created) => {
                            setInviteNotice(created);
                            setInviteReloadKey((k) => k + 1);
                          }}
                        />
                        <WorkspaceAction
                          action="Add institution"
                          create
                          submit="Create institution"
                          save={async (data) => {
                            const kind = fieldValue(data, 'kind') as InstitutionKind;
                            const k12 = isK12School(kind);
                            const domains = k12
                              ? []
                              : parseDomainInput(fieldValue(data, 'allowed_domains'));
                            await laravelWorkspace.addInstitution({
                              name: fieldValue(data, 'name'),
                              kind,
                              agreement_reference:
                                fieldValue(data, 'agreement_reference') || undefined,
                              contact_email: fieldValue(data, 'contact_email') || undefined,
                              contact_phone: fieldValue(data, 'contact_phone') || undefined,
                              allowed_domains: domains.length ? domains : undefined,
                              ...(k12
                                ? {
                                    iomad_subdomain:
                                      fieldValue(data, 'iomad_subdomain') || undefined,
                                    principal_name: fieldValue(data, 'principal_name') || undefined,
                                    principal_email:
                                      fieldValue(data, 'principal_email') || undefined,
                                    principal_phone:
                                      fieldValue(data, 'principal_phone') || undefined,
                                  }
                                : {}),
                            });
                            reload();
                          }}
                        >
                          <label>
                            Name <input name="name" required minLength={2} maxLength={120} />
                          </label>
                          <label>
                            Type
                            <select
                              name="kind"
                              value={createKind}
                              onChange={(e) => setCreateKind(e.target.value as InstitutionKind)}
                            >
                              {Object.entries(kindLabels).map(([id, title]) => (
                                <option key={id} value={id}>
                                  {title}
                                </option>
                              ))}
                            </select>
                          </label>
                          {isK12School(createKind) ? (
                            <>
                              <label>
                                School subdomain (optional — defaults from school name)
                                <input
                                  name="iomad_subdomain"
                                  maxLength={50}
                                  placeholder={`e.g. alliance (→ alliance.${baseDomain})`}
                                />
                              </label>
                              <label>
                                Principal / Headteacher name (optional)
                                <input name="principal_name" maxLength={120} />
                              </label>
                              <label>
                                Principal email (optional)
                                <input name="principal_email" type="email" maxLength={254} />
                              </label>
                              <label>
                                Principal phone (optional)
                                <input
                                  name="principal_phone"
                                  maxLength={40}
                                  placeholder="0712345678"
                                />
                              </label>
                            </>
                          ) : (
                            <label>
                              Verified student email domains (optional, comma-separated)
                              <input
                                name="allowed_domains"
                                placeholder="e.g. students.kcau.ac.ke, kcau.ac.ke"
                              />
                            </label>
                          )}
                          <label>
                            MOU / Agreement reference (optional)
                            <input name="agreement_reference" maxLength={180} />
                          </label>
                          {!isK12School(createKind) && (
                            <>
                              <label>
                                Contact email (optional)
                                <input name="contact_email" type="email" maxLength={254} />
                              </label>
                              <label>
                                Contact phone (optional)
                                <input name="contact_phone" maxLength={40} />
                              </label>
                            </>
                          )}
                        </WorkspaceAction>
                      </>
                    }
                    rows={records
                      .filter((entry) => !status || entry.status === status)
                      .filter((entry) => {
                        if (typeFilter === 'schools') return isK12School(entry.kind);
                        if (typeFilter === 'tertiary') return !isK12School(entry.kind);
                        return true;
                      })
                      .map((entry) => {
                        const k12 = isK12School(entry.kind);
                        return {
                          id: entry.slug,
                          search: [
                            entry.name,
                            kindLabels[entry.kind],
                            entry.status,
                            entry.administrator,
                            entry.principal_name,
                            entry.iomad_hostname,
                          ]
                            .filter(Boolean)
                            .join(' '),
                          cells: [
                            entry.name,
                            kindLabels[entry.kind],
                            k12
                              ? entry.principal_name || 'Not added yet'
                              : (entry.administrator ?? 'Unassigned'),
                            k12 ? (
                              <>
                                {entry.iomad_portal_url && entry.iomad_company_id ? (
                                  <div>
                                    <a
                                      href={entry.iomad_portal_url}
                                      target="_blank"
                                      rel="noreferrer"
                                    >
                                      {entry.iomad_hostname || entry.iomad_subdomain}{' '}
                                      <ExternalLink size={12} aria-hidden="true" />
                                    </a>
                                  </div>
                                ) : (
                                  <div className="workspace-detail-copy">
                                    {entry.iomad_hostname || 'Not provisioned'}
                                  </div>
                                )}
                                <div className="workspace-detail-copy">
                                  MOU PDFs: {entry.agreements}
                                </div>
                              </>
                            ) : (
                              `${entry.agreements} agreement${entry.agreements === 1 ? '' : 's'}`
                            ),
                            <InstitutionStatus status={entry.status} />,
                            <Link to={href + '&record=' + encodeURIComponent(entry.slug)}>
                              {k12 ? 'Manage school' : 'Manage institution'}
                            </Link>,
                          ],
                        };
                      })}
                  />
                ),
              },
              {
                id: 'school-invites',
                label: 'School invitations',
                content: (
                  <SchoolInvitationsTable baseDomain={baseDomain} reloadKey={inviteReloadKey} />
                ),
              },
            ]}
          />
        </>
      )}
    </>
  );
}

function InstitutionStaff({ slug, changed }: { slug: string; changed: () => void }) {
  const load = useCallback((signal: AbortSignal) => laravelWorkspace.staff(slug, signal), [slug]);
  const candidates = useCallback(
    (query: string, signal: AbortSignal) => laravelWorkspace.staffCandidates(slug, query, signal),
    [slug],
  );
  const { records, error, reload } = useWorkspaceRecords(load);
  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <WorkspaceTable
          label="institution staff"
          columns={['Name', 'Access', 'Status', 'Action']}
          actions={
            <WorkspaceAction
              action="Assign staff"
              submit="Save access"
              save={async (data) => {
                const userId = Number(fieldValue(data, 'user_id'));
                if (!Number.isSafeInteger(userId) || userId < 1) {
                  throw new Error('Select an eligible account from the search results.');
                }
                await laravelWorkspace.assignStaff(slug, userId, fieldValue(data, 'access'));
                reload();
                changed();
              }}
            >
              <ExistingUserPicker label="Eligible staff account" load={candidates} />
              <label>
                Access{' '}
                <select name="access">
                  <option value="manage">Manage — full portal, approvals &amp; invitations</option>
                  <option value="view">View — read-only overview (hub staff can invite)</option>
                </select>
              </label>
            </WorkspaceAction>
          }
          rows={records.map((staff) => {
            const nextAccess = staff.access === 'manage' ? 'view' : 'manage';
            return {
              id: String(staff.id),
              search: staff.name,
              cells: [
                staff.name,
                staff.access,
                staff.suspended_at ? 'Suspended' : 'Active',
                <div className="workspace-row-actions">
                  <WorkspaceAction
                    action={`Switch to ${nextAccess}`}
                    title={staff.name}
                    submit={`Set ${nextAccess} access`}
                    save={async () => {
                      await laravelWorkspace.assignStaff(slug, staff.id, nextAccess);
                      reload();
                      changed();
                    }}
                  >
                    <p>
                      Change {staff.name}’s portal access from <strong>{staff.access}</strong> to{' '}
                      <strong>{nextAccess}</strong>?
                    </p>
                  </WorkspaceAction>
                  <WorkspaceAction
                    action="Remove"
                    title={staff.name}
                    submit="Remove staff"
                    save={async () => {
                      await laravelWorkspace.removeStaff(slug, staff.id);
                      reload();
                      changed();
                    }}
                  >
                    <p>Revoke {staff.name}’s portal access for this institution?</p>
                  </WorkspaceAction>
                </div>,
              ],
            };
          })}
        />
      )}
    </>
  );
}

function InstitutionRecordView({
  entry,
  reload,
}: {
  entry: InstitutionRecord;
  reload: () => void;
}) {
  const reference = entry.agreement_reference;
  const load = useCallback(
    (signal: AbortSignal) => laravelWorkspace.institution(entry.slug, signal),
    [entry.slug],
  );
  const {
    records,
    error,
    reload: reloadPortal,
  } = useWorkspaceRecords(load, entry.status === 'active');
  const [recordCohortFilter, setRecordCohortFilter] = useState('');
  const noData = <p>Available once this institution is active.</p>;
  const feedback = <RecordsFeedback error={error} loading={records === null} />;
  const rows = (entries: string[][]) =>
    entries.map(([field = '', value = '']) => ({
      id: field,
      search: field + ' ' + value,
      cells: [field, field === 'Status' ? <InstitutionStatus status={value} /> : value],
    }));

  return (
    <>
      <div className="workspace-record-title">
        <div>
          <h1>{entry.name}</h1>
          <InstitutionStatus status={entry.status} />
        </div>
        <WorkspaceAction
          action="Edit institution"
          title={entry.name}
          submit="Save changes"
          save={async (data) => {
            await laravelWorkspace.updateInstitution(entry.slug, {
              name: fieldValue(data, 'name'),
              allowed_domains: parseDomainInput(fieldValue(data, 'allowed_domains')),
              agreement_reference: fieldValue(data, 'agreement_reference') || null,
              contact_email: fieldValue(data, 'contact_email') || null,
              contact_phone: fieldValue(data, 'contact_phone') || null,
            });
            reload();
          }}
        >
          <label>
            Name{' '}
            <input name="name" required minLength={2} maxLength={120} defaultValue={entry.name} />
          </label>
          <label>
            Verified student email domains (comma-separated)
            <input
              name="allowed_domains"
              defaultValue={(entry.allowed_domains ?? []).join(', ')}
              placeholder="e.g. students.kcau.ac.ke, kcau.ac.ke"
            />
          </label>
          <label>
            Agreement reference
            <input
              name="agreement_reference"
              maxLength={180}
              defaultValue={entry.agreement_reference ?? ''}
            />
          </label>
          <label>
            Contact email
            <input
              name="contact_email"
              type="email"
              maxLength={254}
              defaultValue={entry.contact_email ?? ''}
            />
          </label>
          <label>
            Contact phone
            <input name="contact_phone" maxLength={40} defaultValue={entry.contact_phone ?? ''} />
          </label>
        </WorkspaceAction>
      </div>
      <WorkspaceTabs
        label="Institution record"
        views={[
          {
            id: 'intake',
            label: 'Intake',
            content: (
              <>
                <WorkspaceTable
                  label="intake details"
                  columns={['Field', 'Value']}
                  rows={rows([
                    ['Institution name', entry.name],
                    ['Type', kindLabels[entry.kind]],
                    ['Status', entry.status],
                    [
                      'Verified email domains',
                      entry.allowed_domains?.length ? entry.allowed_domains.join(', ') : '—',
                    ],
                    ['Agreement reference', entry.agreement_reference ?? '—'],
                    ['Contact email', entry.contact_email ?? '—'],
                    ['Contact phone', entry.contact_phone ?? '—'],
                  ])}
                />
                {entry.status !== 'active' ? (
                  <WorkspaceAction
                    action="Activate institution"
                    title={entry.name}
                    submit="Activate"
                    save={async () => {
                      await laravelWorkspace.activate(entry.slug);
                      reload();
                    }}
                  >
                    <p>Make {entry.name} available for sign-in and affiliation?</p>
                  </WorkspaceAction>
                ) : (
                  <WorkspaceAction
                    action="Suspend institution"
                    title={entry.name}
                    submit="Suspend"
                    save={async () => {
                      await laravelWorkspace.deactivate(entry.slug);
                      reload();
                    }}
                  >
                    <p>
                      Suspend {entry.name}? New student affiliations and marketplace visibility for
                      this institution will pause until reactivated.
                    </p>
                  </WorkspaceAction>
                )}
              </>
            ),
          },
          {
            id: 'staff-contacts',
            label: 'Staff & contacts',
            count: entry.staff_count,
            content: <InstitutionStaff slug={entry.slug} changed={reload} />,
          },
          {
            id: 'agreements',
            label: 'Agreements',
            count: entry.agreements,
            content: (
              <InstitutionAgreements school={entry} slug={entry.slug} reference={reference} admin />
            ),
          },
          {
            id: 'cohorts',
            label: 'Cohorts',
            count: records?.cohorts?.length,
            content:
              entry.status !== 'active' ? (
                noData
              ) : (
                <InstitutionCohortManager
                  slug={entry.slug}
                  onChanged={() => {
                    reloadPortal();
                    reload();
                  }}
                />
              ),
          },
          {
            id: 'students',
            label: 'Students',
            count: records ? records.members.length : entry.students_count,
            content: (
              <>
                {entry.status !== 'active' ? (
                  noData
                ) : records ? (
                  <WorkspaceTable
                    label="students"
                    columns={['Name', 'Location']}
                    rows={records.members.map((member) => ({
                      id: String(member.id),
                      search: member.name + ' ' + member.location,
                      cells: [member.name, member.location],
                    }))}
                  />
                ) : (
                  feedback
                )}
              </>
            ),
          },
          {
            id: 'ventures-products',
            label: 'Ventures & products',
            count: records ? records.ventures.length : entry.ventures_count,
            content: (
              <>
                {entry.status !== 'active' ? (
                  noData
                ) : records ? (
                  <WorkspaceTable
                    label="ventures"
                    columns={['Venture', 'Cohort', 'Sector', 'Status']}
                    actions={
                      (records.cohorts?.length ?? 0) > 0 ? (
                        <label className="workspace-toolbar-filter">
                          Cohort
                          <select
                            value={recordCohortFilter}
                            onChange={(e) => setRecordCohortFilter(e.target.value)}
                          >
                            <option value="">All cohorts</option>
                            {(records.cohorts ?? []).map((c) => (
                              <option key={c.id} value={String(c.id)}>
                                {c.name}
                              </option>
                            ))}
                            <option value="none">General / Legacy</option>
                          </select>
                        </label>
                      ) : undefined
                    }
                    rows={records.ventures
                      .filter((venture) => {
                        if (!recordCohortFilter) return true;
                        if (recordCohortFilter === 'none') return !venture.cohort_id;
                        return String(venture.cohort_id ?? '') === recordCohortFilter;
                      })
                      .map((venture) => ({
                        id: String(venture.id),
                        search: [
                          venture.name,
                          venture.cohort_name ?? 'General',
                          venture.sector,
                          venture.status,
                        ].join(' '),
                        cells: [
                          venture.name,
                          venture.cohort_name ?? 'General / Legacy',
                          venture.sector,
                          <StatusIndicator status={venture.status} />,
                        ],
                      }))}
                  />
                ) : (
                  feedback
                )}
              </>
            ),
          },
          {
            id: 'results-certificates',
            label: 'Results & Certificates',
            count: records ? records.credentials.length : entry.results_count,
            content: (
              <>
                {entry.status !== 'active' ? (
                  noData
                ) : records ? (
                  <WorkspaceTable
                    label="issued credentials"
                    columns={['Credential', 'Issued']}
                    rows={records.credentials.map((credential, index) => ({
                      id: String(index),
                      search: credential.kind,
                      cells: [credential.kind, new Date(credential.issued_at).toLocaleDateString()],
                    }))}
                  />
                ) : (
                  feedback
                )}
              </>
            ),
          },
          {
            id: 'activity',
            label: 'Activity log',
            content: <ActivityTable institution={entry.slug} />,
          },
        ]}
      />
    </>
  );
}

export function InstitutionPortal({
  institution,
  admin,
}: {
  institution: InstitutionChoice;
  admin: boolean;
}) {
  const { slug, name, kind } = institution;
  const [params] = useSearchParams();
  const [inviteSummary, setInviteSummary] = useState<string | null>(null);
  const [portalCohortFilter, setPortalCohortFilter] = useState('');
  const candidates = useCallback(
    (query: string, signal: AbortSignal) => localInstitution.candidates(slug, query, signal),
    [slug],
  );
  const load = useCallback(
    (signal: AbortSignal) => laravelWorkspace.institution(slug, signal),
    [slug],
  );
  const { records, error, reload } = useWorkspaceRecords(load);
  const canInvite = Boolean(
    records &&
    (records.can_invite ??
      (records.access === 'manage' || (kind === 'hub' && records.access === 'view'))),
  );
  return (
    <>
      <h2>{name}</h2>
      <RecordsFeedback error={error} loading={records === null} />
      {records && isK12School(kind) && (
        <div className="profile-panel" style={{ marginBottom: '1rem' }}>
          <p>
            <strong>{name}</strong> operates on its dedicated IOMAD school portal for holiday
            homework, teachers, department managers, and student Admission No. + Parent Phone
            logins.
          </p>
          {admin && (
            <p>
              <Link
                className="button"
                to={'/dashboard/workspace?tab=institutions&record=' + encodeURIComponent(slug)}
              >
                Manage school, MOU &amp; IOMAD setup
              </Link>
            </p>
          )}
        </div>
      )}
      {records && !isK12School(kind) && params.get('view') === 'finance' && (
        <WorkspaceTable
          label="venture payments and certificates"
          columns={['Member', 'Venture', 'Certificate fees', 'Certificates issued']}
          exportName={slug + '-payments-certificates.csv'}
          rows={records.paths.map((path) => {
            const venture = records.ventures.find((v) => v.id === path.venture_id);
            const member = records.members.find((m) => m.id === venture?.owner_id);
            const fees = records.payments
              .filter((p) => p.path_id === path.id)
              .map((p) => p.purpose + ' / ' + p.status)
              .join(', ');
            const issued = records.credentials
              .filter((c) => c.path_id === path.id)
              .map((c) => c.kind)
              .join(', ');
            return {
              id: String(path.id),
              search: [member?.name, venture?.name, issued, fees].join(' '),
              cells: [member?.name, venture?.name, fees || '—', issued || '—'],
            };
          })}
        />
      )}
      {records && !isK12School(kind) && params.get('view') !== 'finance' && (
        <WorkspaceTabs
          label="Institution portal"
          views={[
            {
              id: 'cohorts',
              label: 'Cohorts',
              count: records.cohorts?.length,
              content: <InstitutionCohortManager slug={slug} onChanged={reload} />,
            },
            {
              id: 'members',
              label: 'Members',
              count: records.members.length,
              content: (
                <WorkspaceTable
                  label="members"
                  columns={['Member', 'Location', 'Ventures & Cohorts']}
                  actions={
                    (records.cohorts?.length ?? 0) > 0 ? (
                      <label className="workspace-toolbar-filter">
                        Cohort
                        <select
                          value={portalCohortFilter}
                          onChange={(e) => setPortalCohortFilter(e.target.value)}
                        >
                          <option value="">All cohorts</option>
                          {(records.cohorts ?? []).map((c) => (
                            <option key={c.id} value={String(c.id)}>
                              {c.name}
                            </option>
                          ))}
                          <option value="none">No cohort yet</option>
                        </select>
                      </label>
                    ) : undefined
                  }
                  rows={records.members
                    .filter((member) => {
                      if (!portalCohortFilter) return true;
                      const memberVentures = records.ventures.filter(
                        (v) => v.owner_id === member.id,
                      );
                      if (portalCohortFilter === 'none') {
                        return (
                          memberVentures.length === 0 || memberVentures.every((v) => !v.cohort_id)
                        );
                      }
                      return memberVentures.some(
                        (v) => String(v.cohort_id ?? '') === portalCohortFilter,
                      );
                    })
                    .map((member) => {
                      const memberVentures = records.ventures.filter(
                        (venture) => venture.owner_id === member.id,
                      );
                      const ventureText = memberVentures
                        .map(
                          (venture) =>
                            venture.name + (venture.cohort_name ? ` (${venture.cohort_name})` : ''),
                        )
                        .join(', ');
                      return {
                        id: String(member.id),
                        search: [member.name, member.location, ventureText].join(' '),
                        cells: [member.name, member.location, ventureText || '—'],
                      };
                    })}
                />
              ),
            },
            {
              id: 'progress',
              label: 'Pathway progress',
              count: records.paths.length,
              content: (
                <WorkspaceTable
                  label="pathway progress"
                  columns={[
                    'Member',
                    'Venture',
                    'Cohort',
                    'Moodle progress',
                    'Certificate fees',
                    'Certificates issued',
                  ]}
                  exportName={slug + '-pathway-progress.csv'}
                  actions={
                    (records.cohorts?.length ?? 0) > 0 ? (
                      <label className="workspace-toolbar-filter">
                        Cohort
                        <select
                          value={portalCohortFilter}
                          onChange={(e) => setPortalCohortFilter(e.target.value)}
                        >
                          <option value="">All cohorts</option>
                          {(records.cohorts ?? []).map((c) => (
                            <option key={c.id} value={String(c.id)}>
                              {c.name}
                            </option>
                          ))}
                          <option value="none">General / Legacy</option>
                        </select>
                      </label>
                    ) : undefined
                  }
                  rows={records.paths
                    .filter((path) => {
                      if (!portalCohortFilter) return true;
                      const venture = records.ventures.find((item) => item.id === path.venture_id);
                      if (portalCohortFilter === 'none') return !venture?.cohort_id;
                      return String(venture?.cohort_id ?? '') === portalCohortFilter;
                    })
                    .map((path) => {
                      const venture = records.ventures.find((item) => item.id === path.venture_id);
                      const member = records.members.find((item) => item.id === venture?.owner_id);
                      const fees = records.payments
                        .filter((item) => item.path_id === path.id)
                        .map(
                          (item) =>
                            (programmeStageTitles[item.purpose as SchoolStage] ?? item.purpose) +
                            ' · ' +
                            item.status,
                        )
                        .join(', ');
                      const issued = records.credentials.filter(
                        (item) => item.path_id === path.id,
                      ).length;
                      const progressLabel = path.graduated_at
                        ? 'Graduated (100%)'
                        : path.moodle_progress !== null && path.moodle_progress !== undefined
                          ? `${path.moodle_progress}%${path.moodle_score !== null && path.moodle_score !== undefined ? ` · Score ${path.moodle_score}%` : ''}`
                          : 'In Moodle';
                      const cohortLabel = venture?.cohort_name ?? 'General / Legacy';
                      return {
                        id: String(path.id),
                        search: [member?.name, venture?.name, cohortLabel, progressLabel].join(' '),
                        cells: [
                          member?.name,
                          venture?.name,
                          cohortLabel,
                          progressLabel,
                          fees || '—',
                          issued,
                        ],
                      };
                    })}
                />
              ),
            },
            {
              id: 'requests',
              label: 'Affiliation requests',
              count: (records.applications ?? []).filter((a) => a.status === 'pending').length,
              content: (
                <WorkspaceTable
                  label="affiliation requests"
                  columns={['Applicant', 'Email', 'Proof & location', 'Status', 'Action']}
                  empty="No student affiliation requests for this institution yet."
                  rows={(records.applications ?? []).map((application) => ({
                    id: String(application.id),
                    search: [
                      application.applicant,
                      application.applicant_email,
                      application.status,
                      application.location,
                    ].join(' '),
                    cells: [
                      application.applicant,
                      application.applicant_email,
                      <>
                        {application.has_document ? (
                          <ReceiptPreviewModal
                            url={laravelWorkspace.applicationDocumentUrl(application.id)}
                            label={application.document_name || 'View proof document'}
                            title={`Institutional proof — ${application.applicant}`}
                          />
                        ) : (
                          <p>{application.details}</p>
                        )}
                        <p>{application.location}</p>
                      </>,
                      <>
                        <StatusIndicator status={application.status} />
                        {application.decision_note && <p>{application.decision_note}</p>}
                      </>,
                      records.access === 'manage' && application.status === 'pending' ? (
                        <DecisionAction
                          name={application.applicant}
                          decide={async (decision, note) => {
                            await laravelWorkspace.review(
                              'applications',
                              application.id,
                              decision,
                              note,
                            );
                            reload();
                          }}
                        />
                      ) : (
                        '—'
                      ),
                    ],
                  }))}
                />
              ),
            },
            {
              id: 'agreements',
              label: 'Agreements',
              content: (
                <InstitutionAgreements
                  school={{ name, kind }}
                  slug={slug}
                  reference={records.agreement}
                  admin={admin}
                />
              ),
            },
            ...(canInvite
              ? [
                  {
                    id: 'invitations',
                    label: 'Invitations',
                    count: records.invitations.length,
                    content: (
                      <>
                        {inviteSummary && (
                          <p role="status" className="account-status">
                            {inviteSummary}
                          </p>
                        )}
                        <WorkspaceTable
                          label="invitations"
                          columns={['Name', 'Email', 'Invitation', 'Action']}
                          actions={
                            <>
                              <WorkspaceAction
                                action="Invite members"
                                create
                                submit="Send invitations"
                                save={async (data) => {
                                  const memberIds = data
                                    .getAll('members')
                                    .map(Number)
                                    .filter((id) => Number.isSafeInteger(id) && id > 0);
                                  if (!memberIds.length) {
                                    throw new Error('Select at least one eligible guest account.');
                                  }
                                  await localInstitution.inviteMembers(slug, memberIds);
                                  setInviteSummary(
                                    `Sent ${memberIds.length} member invitation${memberIds.length === 1 ? '' : 's'}.`,
                                  );
                                  reload();
                                }}
                              >
                                <ExistingUserPicker
                                  multiple
                                  name="members"
                                  label="Eligible guests"
                                  load={candidates}
                                />
                              </WorkspaceAction>
                              <WorkspaceAction
                                action="Invite by email"
                                create
                                submit="Send invitations"
                                save={async (data) => {
                                  const result = await localInstitution.issueBulkEmails(
                                    slug,
                                    fieldValue(data, 'emails'),
                                  );
                                  const skippedNote =
                                    result.skipped.length > 0
                                      ? ` Skipped: ${result.skipped.map((s) => `${s.email} (${s.reason})`).join('; ')}.`
                                      : '';
                                  setInviteSummary(
                                    `Sent ${result.sent_count} invitation${result.sent_count === 1 ? '' : 's'}.${skippedNote}`,
                                  );
                                  reload();
                                }}
                              >
                                <label>
                                  Email addresses
                                  <textarea
                                    name="emails"
                                    rows={4}
                                    required
                                    placeholder={
                                      'alice@example.com, bob@example.com\nJane Doe <jane@example.com>'
                                    }
                                  />
                                </label>
                                <p className="source-note">
                                  Enter one or multiple emails (up to 50) separated by commas,
                                  semicolons, or new lines. Optionally include names as{' '}
                                  <code>Full Name &lt;email@domain.com&gt;</code>.
                                </p>
                              </WorkspaceAction>
                            </>
                          }
                          rows={records.invitations.map((invite) => {
                            const status = invite.accepted_at
                              ? 'Accepted'
                              : invite.revoked_at
                                ? 'Revoked'
                                : Date.parse(invite.expires_at.replace(' ', 'T') + 'Z') < Date.now()
                                  ? 'Expired'
                                  : 'Pending';
                            return {
                              id: String(invite.id),
                              search: [invite.name, invite.email, status].join(' '),
                              cells: [
                                invite.name,
                                invite.email,
                                <StatusIndicator status={status} />,
                                status === 'Pending' ? (
                                  <WorkspaceAction
                                    action="Revoke invitation"
                                    title={invite.name}
                                    submit="Revoke"
                                    save={async () => {
                                      await localInstitution.revoke(slug, String(invite.id));
                                      reload();
                                    }}
                                  >
                                    <p>The invitation code will stop working.</p>
                                  </WorkspaceAction>
                                ) : (
                                  '—'
                                ),
                              ],
                            };
                          })}
                        />
                      </>
                    ),
                  },
                ]
              : []),
          ]}
        />
      )}
    </>
  );
}

function InstitutionStatus({ status }: { status: string }) {
  return <StatusIndicator status={status} />;
}
