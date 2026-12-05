import { useState } from 'react';
import { Copy, ExternalLink, Mail, RefreshCw, School, ShieldCheck } from 'lucide-react';
import { Link } from 'react-router-dom';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import { ActivityTable } from './WorkspaceOverview';
import { InstitutionAgreements } from './InstitutionAgreements';
import {
  laravelWorkspace,
  type InstitutionRecord,
  type IomadConfig,
  type IomadProvisionResult,
} from '../../../services/laravel-workspace-repository';
import {
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

const schoolLevelLabel = (kind: string) =>
  kind === 'primary-school' ? 'Primary school' : 'High school';

const iomadStatusLabel = (status?: string | null) => {
  switch (status) {
    case 'provisioned':
      return 'Provisioned';
    case 'suspended':
      return 'Suspended';
    case 'error':
      return 'Sync error';
    default:
      return 'Not provisioned';
  }
};

export function InviteSchoolAction({
  baseDomain,
  onSent,
}: {
  baseDomain: string;
  onSent: (created: {
    schoolName: string;
    email: string;
    inviteUrl: string;
    portalUrl: string;
  }) => void;
}) {
  return (
    <WorkspaceAction
      action="Invite school"
      create
      title="Send school onboarding invitation"
      submit="Send email invitation"
      save={async (data) => {
        const schoolName = fieldValue(data, 'school_name');
        const email = fieldValue(data, 'email');
        const res = await laravelWorkspace.sendSchoolInvitation({
          school_name: schoolName,
          kind: fieldValue(data, 'kind') as 'primary-school' | 'high-school',
          email,
          contact_name: fieldValue(data, 'contact_name') || undefined,
          contact_phone: fieldValue(data, 'contact_phone') || undefined,
          preferred_subdomain: fieldValue(data, 'preferred_subdomain') || undefined,
          note: fieldValue(data, 'note') || undefined,
        });
        onSent({
          schoolName,
          email,
          inviteUrl: res.data.invite_url,
          portalUrl: res.data.proposed_portal_url,
        });
      }}
    >
      <label>
        School name
        <input
          name="school_name"
          required
          minLength={2}
          maxLength={160}
          placeholder="e.g. Alliance High School"
        />
      </label>
      <label>
        School level
        <select name="kind" defaultValue="high-school">
          <option value="primary-school">Primary school</option>
          <option value="high-school">High school</option>
        </select>
      </label>
      <label>
        Official school / Principal email
        <input
          name="email"
          type="email"
          required
          maxLength={254}
          placeholder="principal@school.sc.ke"
        />
      </label>
      <label>
        Principal / Headteacher name (optional)
        <input name="contact_name" maxLength={120} placeholder="e.g. Mr. James Mwangi" />
      </label>
      <label>
        School phone number (optional)
        <input name="contact_phone" maxLength={40} placeholder="0712345678" />
      </label>
      <label>
        Proposed subdomain (optional — defaults from school name)
        <input
          name="preferred_subdomain"
          maxLength={50}
          placeholder={`e.g. alliance (→ alliance.${baseDomain})`}
        />
      </label>
      <label>
        Personal note to school (optional)
        <textarea
          name="note"
          rows={3}
          maxLength={1500}
          placeholder="Optional note about MOU terms, holiday homework rollout, or timeline..."
        />
      </label>
    </WorkspaceAction>
  );
}

export function SchoolInvitationsTable({
  baseDomain,
  reloadKey,
}: {
  baseDomain: string;
  reloadKey: number;
}) {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.schoolInvitations);
  const [recentInvite, setRecentInvite] = useState<{
    schoolName: string;
    email: string;
    inviteUrl: string;
    portalUrl: string;
  } | null>(null);
  const [copied, setCopied] = useState(false);

  return (
    <div key={reloadKey}>
      {recentInvite && (
        <div className="account-status" role="status" style={{ marginBottom: '1rem' }}>
          <p style={{ margin: '0 0 0.5rem' }}>
            <Mail size={15} aria-hidden="true" /> Invitation emailed to{' '}
            <strong>{recentInvite.email}</strong> for <strong>{recentInvite.schoolName}</strong>{' '}
            (proposed portal: <code>{recentInvite.portalUrl}</code>).
          </p>
          <div className="workspace-row-actions">
            <code style={{ wordBreak: 'break-all' }}>{recentInvite.inviteUrl}</code>
            <button
              type="button"
              className="button button-outline"
              onClick={() => {
                void navigator.clipboard?.writeText(recentInvite.inviteUrl).then(() => {
                  setCopied(true);
                  window.setTimeout(() => setCopied(false), 2000);
                });
              }}
            >
              <Copy size={14} aria-hidden="true" /> {copied ? 'Copied' : 'Copy invite link'}
            </button>
          </div>
        </div>
      )}
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <WorkspaceTable
          label="school onboarding invitations"
          columns={['School', 'Level', 'Invited email', 'Proposed subdomain', 'Status', 'Action']}
          empty="No school email invitations sent yet."
          actions={
            <InviteSchoolAction
              baseDomain={baseDomain}
              onSent={(created) => {
                setRecentInvite(created);
                reload();
              }}
            />
          }
          rows={records.map((inv) => ({
            id: String(inv.id),
            search: [
              inv.school_name,
              inv.kind,
              inv.email,
              inv.contact_name ?? '',
              inv.preferred_subdomain ?? '',
              inv.status,
            ].join(' '),
            cells: [
              <>
                <strong>{inv.school_name}</strong>
                {inv.contact_name && (
                  <div className="workspace-detail-copy">{inv.contact_name}</div>
                )}
              </>,
              schoolLevelLabel(inv.kind),
              inv.email,
              inv.preferred_subdomain ? (
                <code>
                  {inv.preferred_subdomain}.{baseDomain}
                </code>
              ) : (
                '—'
              ),
              <StatusIndicator status={inv.status} />,
              inv.institution_slug ? (
                <Link
                  to={
                    '/dashboard/workspace?tab=institutions&record=' +
                    encodeURIComponent(inv.institution_slug)
                  }
                >
                  Manage school
                </Link>
              ) : inv.application_id ? (
                <Link to="/dashboard/workspace?tab=approvals&view=institutions">
                  Review application
                </Link>
              ) : inv.status === 'pending' ? (
                <WorkspaceAction
                  action="Revoke"
                  title={inv.school_name}
                  submit="Revoke invite"
                  save={async () => {
                    await laravelWorkspace.revokeSchoolInvitation(inv.id);
                    reload();
                  }}
                >
                  <p>
                    Revoke the pending onboarding invitation sent to <strong>{inv.email}</strong>?
                  </p>
                </WorkspaceAction>
              ) : (
                '—'
              ),
            ],
          }))}
        />
      )}
    </div>
  );
}

export function K12SchoolRecordView({
  entry,
  iomadConfig,
  reload,
}: {
  entry: InstitutionRecord;
  iomadConfig: IomadConfig | null;
  reload: () => void;
}) {
  const [provisionResult, setProvisionResult] = useState<IomadProvisionResult | null>(null);
  const [copiedPwd, setCopiedPwd] = useState(false);

  const baseDomain = iomadConfig?.base_domain || 'feiso.me';
  const iomadConfigured = Boolean(iomadConfig?.configured);
  const provisioned = Boolean(entry.iomad_company_id);
  const portalUrl = provisionResult?.portal_url || entry.iomad_portal_url || null;

  const summaryRows = [
    ['School name', entry.name],
    ['Level', schoolLevelLabel(entry.kind)],
    ['YERH status', entry.status],
    ['IOMAD sync status', iomadStatusLabel(entry.iomad_status)],
    [
      'School portal subdomain',
      portalUrl ? (
        <a href={portalUrl} target="_blank" rel="noreferrer">
          {portalUrl} <ExternalLink size={13} aria-hidden="true" />
        </a>
      ) : (
        entry.iomad_hostname || `${entry.iomad_subdomain || entry.slug}.${baseDomain}`
      ),
    ],
    [
      'IOMAD company ID',
      entry.iomad_company_id ? `#${entry.iomad_company_id}` : 'Not provisioned yet',
    ],
    ['Principal / Headteacher', entry.principal_name || 'Not added yet'],
    ['Principal email', entry.principal_email || entry.contact_email || '—'],
    ['Principal phone', entry.principal_phone || entry.contact_phone || '—'],
    ['Principal IOMAD login', entry.principal_iomad_username || '—'],
    ['MOU reference', entry.agreement_reference || '—'],
  ].map(([field, value]) => ({
    id: String(field),
    search: String(field) + ' ' + (typeof value === 'string' ? value : ''),
    cells: [
      field,
      field === 'YERH status' ? (
        <StatusIndicator status={String(value)} />
      ) : field === 'IOMAD sync status' ? (
        <StatusIndicator
          status={
            entry.iomad_status === 'provisioned'
              ? 'active'
              : entry.iomad_status === 'error'
                ? 'rejected'
                : entry.iomad_status === 'suspended'
                  ? 'suspended'
                  : 'pending'
          }
        />
      ) : (
        value
      ),
    ],
  }));

  return (
    <>
      <div className="workspace-record-title">
        <div>
          <h1>
            <School size={22} aria-hidden="true" style={{ verticalAlign: 'text-bottom' }} />{' '}
            {entry.name}
          </h1>
          <div className="workspace-row-actions">
            <StatusIndicator status={entry.status} />
            <span className="users-badge">{schoolLevelLabel(entry.kind)}</span>
            <span className="users-badge">{iomadStatusLabel(entry.iomad_status)}</span>
          </div>
        </div>
        <div className="workspace-row-actions">
          {iomadConfigured && provisioned && (
            <>
              <a
                className="button button-gold workspace-moodle-btn"
                href={laravelWorkspace.iomadLaunchUrl({ slug: entry.slug })}
                target="_blank"
                rel="noreferrer"
              >
                IOMAD Admin <ExternalLink size={15} aria-hidden="true" />
              </a>
              <a
                className="button button-outline"
                href={laravelWorkspace.iomadLaunchUrl({
                  slug: entry.slug,
                  dest: 'clone_blueprint',
                })}
                target="_blank"
                rel="noreferrer"
              >
                Apply Blueprint <ExternalLink size={15} aria-hidden="true" />
              </a>
            </>
          )}
          {portalUrl && provisioned && (
            <a className="button button-outline" href={portalUrl} target="_blank" rel="noreferrer">
              Open school portal <ExternalLink size={15} aria-hidden="true" />
            </a>
          )}
          <WorkspaceAction
            action="Edit school"
            title={entry.name}
            submit="Save changes"
            save={async (data) => {
              await laravelWorkspace.updateInstitution(entry.slug, {
                name: fieldValue(data, 'name'),
                iomad_subdomain: fieldValue(data, 'iomad_subdomain') || null,
                agreement_reference: fieldValue(data, 'agreement_reference') || null,
                contact_email: fieldValue(data, 'contact_email') || null,
                contact_phone: fieldValue(data, 'contact_phone') || null,
              });
              reload();
            }}
          >
            <label>
              School name
              <input name="name" required minLength={2} maxLength={120} defaultValue={entry.name} />
            </label>
            <label>
              School subdomain (for *.{baseDomain})
              <input
                name="iomad_subdomain"
                maxLength={50}
                defaultValue={entry.iomad_subdomain ?? entry.slug}
              />
            </label>
            <label>
              MOU reference
              <input
                name="agreement_reference"
                maxLength={180}
                defaultValue={entry.agreement_reference ?? ''}
              />
            </label>
            <label>
              Official school email
              <input
                name="contact_email"
                type="email"
                maxLength={254}
                defaultValue={entry.contact_email ?? ''}
              />
            </label>
            <label>
              Official school phone
              <input name="contact_phone" maxLength={40} defaultValue={entry.contact_phone ?? ''} />
            </label>
          </WorkspaceAction>
        </div>
      </div>

      <WorkspaceTabs
        label="School record"
        views={[
          {
            id: 'iomad',
            label: 'School & IOMAD',
            content: (
              <>
                {!iomadConfigured && (
                  <p className="account-status" role="status">
                    IOMAD API is not connected yet (<code>IOMAD_URL</code> /{' '}
                    <code>IOMAD_TOKEN</code>). You can still save Principal details and upload the
                    signed MOU now, then click <strong>Provision on IOMAD</strong> once connected
                    (or start the local IOMAD sandbox).
                  </p>
                )}

                {entry.iomad_last_error && (
                  <p className="form-error" role="alert">
                    Last IOMAD sync error: {entry.iomad_last_error}
                  </p>
                )}

                {provisionResult && (
                  <div className="account-status" role="status" style={{ marginBottom: '1rem' }}>
                    <p style={{ margin: '0 0 0.5rem' }}>
                      <ShieldCheck size={16} aria-hidden="true" />{' '}
                      <strong>
                        {provisionResult.provisioned
                          ? 'School provisioned on IOMAD!'
                          : 'Principal details saved.'}
                      </strong>
                    </p>
                    <p style={{ margin: '0 0 0.35rem' }}>
                      School login URL:{' '}
                      <a href={provisionResult.portal_url} target="_blank" rel="noreferrer">
                        {provisionResult.portal_url} <ExternalLink size={13} aria-hidden="true" />
                      </a>
                    </p>
                    {provisionResult.principal_iomad_username && (
                      <p style={{ margin: '0 0 0.35rem' }}>
                        Principal username: <code>{provisionResult.principal_iomad_username}</code>
                      </p>
                    )}
                    {provisionResult.temporary_password && (
                      <div className="workspace-row-actions">
                        <span>
                          Temporary password: <code>{provisionResult.temporary_password}</code>
                        </span>
                        <button
                          type="button"
                          className="button button-outline"
                          onClick={() => {
                            void navigator.clipboard
                              ?.writeText(provisionResult.temporary_password || '')
                              .then(() => {
                                setCopiedPwd(true);
                                window.setTimeout(() => setCopiedPwd(false), 2000);
                              });
                          }}
                        >
                          <Copy size={14} aria-hidden="true" />{' '}
                          {copiedPwd ? 'Copied' : 'Copy password'}
                        </button>
                      </div>
                    )}
                    {provisionResult.welcome_email_sent && (
                      <p className="workspace-detail-copy" style={{ marginTop: '0.4rem' }}>
                        Welcome email with sign-in instructions was sent to{' '}
                        <strong>{provisionResult.principal_email}</strong>.
                      </p>
                    )}
                  </div>
                )}

                <WorkspaceTable
                  label="school overview and IOMAD provisioning"
                  columns={['Field', 'Value']}
                  actions={
                    <>
                      <WorkspaceAction
                        action={
                          provisioned
                            ? 'Update Principal & Sync IOMAD'
                            : 'Add Principal & Provision IOMAD'
                        }
                        create={!provisioned}
                        title={`${entry.name} · Principal & IOMAD setup`}
                        submit={provisioned ? 'Save & sync IOMAD' : 'Save & provision school'}
                        save={async (data) => {
                          const res = await laravelWorkspace.provisionSchoolIomad(entry.slug, {
                            principal_name: fieldValue(data, 'principal_name'),
                            principal_email: fieldValue(data, 'principal_email'),
                            principal_phone: fieldValue(data, 'principal_phone'),
                            subdomain: fieldValue(data, 'subdomain') || undefined,
                            provision: data.get('provision') === 'on',
                            send_welcome_email: data.get('send_welcome_email') === 'on',
                            reset_password: data.get('reset_password') === 'on',
                          });
                          setProvisionResult(res.data);
                          reload();
                        }}
                      >
                        <label>
                          Principal / Headteacher full name
                          <input
                            name="principal_name"
                            required
                            minLength={2}
                            maxLength={120}
                            defaultValue={entry.principal_name ?? ''}
                            placeholder="e.g. Mrs. Grace Njeri"
                          />
                        </label>
                        <label>
                          Principal email (IOMAD login username)
                          <input
                            name="principal_email"
                            type="email"
                            required
                            maxLength={254}
                            defaultValue={entry.principal_email ?? entry.contact_email ?? ''}
                            placeholder="principal@school.sc.ke"
                          />
                        </label>
                        <label>
                          Principal phone number
                          <input
                            name="principal_phone"
                            required
                            minLength={6}
                            maxLength={40}
                            defaultValue={entry.principal_phone ?? entry.contact_phone ?? ''}
                            placeholder="0712345678"
                          />
                        </label>
                        <label>
                          School subdomain (→ *.{baseDomain})
                          <input
                            name="subdomain"
                            required
                            minLength={2}
                            maxLength={50}
                            defaultValue={entry.iomad_subdomain ?? entry.slug}
                          />
                        </label>
                        <label className="inline-checkbox">
                          <input
                            type="checkbox"
                            name="provision"
                            defaultChecked={iomadConfigured}
                          />{' '}
                          Provision / sync Company &amp; Principal on IOMAD now
                        </label>
                        <label className="inline-checkbox">
                          <input type="checkbox" name="send_welcome_email" defaultChecked /> Email
                          school portal link &amp; login credentials to Principal
                        </label>
                        {provisioned && (
                          <label className="inline-checkbox">
                            <input type="checkbox" name="reset_password" /> Generate a fresh
                            temporary password for the Principal
                          </label>
                        )}
                      </WorkspaceAction>

                      {entry.status !== 'active' ? (
                        <WorkspaceAction
                          action="Activate school"
                          title={entry.name}
                          submit="Activate"
                          save={async () => {
                            await laravelWorkspace.activate(entry.slug);
                            reload();
                          }}
                        >
                          <p>
                            Activate <strong>{entry.name}</strong>? If provisioned on IOMAD, its
                            school portal will be unsuspended immediately.
                          </p>
                        </WorkspaceAction>
                      ) : (
                        <WorkspaceAction
                          action="Suspend school"
                          title={entry.name}
                          submit="Suspend"
                          save={async () => {
                            await laravelWorkspace.deactivate(entry.slug);
                            reload();
                          }}
                        >
                          <p>
                            Suspend <strong>{entry.name}</strong>? Its IOMAD school company will
                            also be suspended until reactivated.
                          </p>
                        </WorkspaceAction>
                      )}
                    </>
                  }
                  rows={summaryRows}
                />

                <p className="workspace-detail-copy" style={{ marginTop: '0.75rem' }}>
                  <RefreshCw size={14} aria-hidden="true" /> All classes/departments, HODs,
                  teachers, holiday homework assignments, student Admission No. + Parent Phone
                  accounts, and marking are managed directly inside IOMAD at{' '}
                  <code>
                    {entry.iomad_hostname || `${entry.iomad_subdomain || entry.slug}.${baseDomain}`}
                  </code>
                  .
                </p>
              </>
            ),
          },
          {
            id: 'agreements',
            label: 'Signed MOU',
            count: entry.agreements,
            content: (
              <InstitutionAgreements
                school={entry}
                slug={entry.slug}
                reference={entry.agreement_reference}
                admin
              />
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
