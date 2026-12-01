import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  laravelWorkspace,
  type InvestorInterestType,
} from '../../../services/laravel-workspace-repository';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable } from '../workspace/WorkspaceControls';
import { shillings } from './LearningWorkspace';
import {
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

const INTEREST_TYPE_LABELS: Record<InvestorInterestType, string> = {
  funding: 'Equity / Debt funding',
  grant: 'Grant / Non-dilutive',
  partnership: 'Commercial partnership',
  mentorship: 'Strategic advisory',
};

export function InvestorDealFlow({ admin = false }: { admin?: boolean }) {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.investorDealFlow);
  const [sectorFilter, setSectorFilter] = useState('');
  const [stageFilter, setStageFilter] = useState('');

  const list = records ?? [];
  const sectors = Array.from(new Set(list.map((v) => v.sector).filter(Boolean))).sort((a, b) =>
    a.localeCompare(b),
  );

  const filtered = list.filter((venture) => {
    if (sectorFilter && venture.sector !== sectorFilter) return false;
    if (stageFilter && venture.stage_status !== stageFilter) return false;
    return true;
  });

  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      <p className="source-note">
        Curated YERH ventures vetted by partner universities and innovation hubs. Express funding
        interest to request a moderated introduction through YERH administration.
      </p>
      {records && (
        <WorkspaceTable
          label="curated venture deal flow"
          empty="No curated ventures match your current filters yet."
          columns={[
            'Venture',
            'Institution & Cohort',
            'Stage & Progress',
            'Marketplace products',
            'Funding interest',
          ]}
          actions={
            <>
              {sectors.length > 0 && (
                <label className="workspace-toolbar-filter">
                  Sector
                  <select value={sectorFilter} onChange={(e) => setSectorFilter(e.target.value)}>
                    <option value="">All sectors</option>
                    {sectors.map((sector) => (
                      <option key={sector} value={sector}>
                        {sector}
                      </option>
                    ))}
                  </select>
                </label>
              )}
              <label className="workspace-status-filter">
                Stage
                <select value={stageFilter} onChange={(e) => setStageFilter(e.target.value)}>
                  <option value="">All stages</option>
                  <option value="graduated">Graduated</option>
                  <option value="incubating">Incubating</option>
                  <option value="approved">Approved</option>
                </select>
              </label>
            </>
          }
          rows={filtered.map((venture) => ({
            id: String(venture.id),
            search: [
              venture.name,
              venture.sector,
              venture.location,
              venture.institution,
              venture.cohort_name ?? '',
              venture.stage_status,
            ].join(' '),
            cells: [
              <div>
                <strong>{venture.name}</strong>
                <div className="workspace-detail-copy">{venture.description}</div>
                <div className="users-meta-text">
                  {venture.sector} · {venture.location}
                </div>
              </div>,
              <div>
                <strong>{venture.institution}</strong>
                <div className="users-meta-text">{venture.cohort_name || 'General cohort'}</div>
              </div>,
              <div>
                <StatusIndicator status={venture.stage_status} />
                {venture.moodle_progress !== null && (
                  <div className="users-meta-text">{venture.moodle_progress}% incubation</div>
                )}
              </div>,
              venture.products.length > 0 ? (
                <div className="workspace-detail-copy">
                  {venture.products.map((product) => (
                    <div key={product.id}>
                      <Link to={`/marketplace/${encodeURIComponent(product.slug)}`}>
                        {product.name}
                      </Link>{' '}
                      ({shillings(product.price)})
                    </div>
                  ))}
                </div>
              ) : (
                '—'
              ),
              venture.my_interest ? (
                <div>
                  <StatusIndicator status={venture.my_interest.status} />
                  <div className="users-meta-text">
                    {INTEREST_TYPE_LABELS[venture.my_interest.interest_type] ??
                      venture.my_interest.interest_type}
                    {venture.my_interest.ticket_range
                      ? ` · ${venture.my_interest.ticket_range}`
                      : ''}
                  </div>
                  {venture.my_interest.admin_notes && (
                    <div className="workspace-detail-copy">{venture.my_interest.admin_notes}</div>
                  )}
                </div>
              ) : admin ? (
                <span className="users-meta-text">Investor action</span>
              ) : (
                <WorkspaceAction
                  action="Express interest"
                  title={`Funding interest · ${venture.name}`}
                  submit="Send to YERH"
                  save={async (form) => {
                    await laravelWorkspace.expressInvestorInterest({
                      venture_id: venture.id,
                      interest_type: fieldValue(form, 'interest_type') as InvestorInterestType,
                      ticket_range: fieldValue(form, 'ticket_range') || undefined,
                      message: fieldValue(form, 'message'),
                    });
                    reload();
                  }}
                >
                  <p className="source-note">
                    YERH administration reviews investor requests before connecting you with the
                    venture founder and institutional coordinator.
                  </p>
                  <label>
                    Interest type
                    <select name="interest_type" defaultValue="funding">
                      <option value="funding">Equity / Debt funding</option>
                      <option value="grant">Grant / Non-dilutive capital</option>
                      <option value="partnership">Commercial / Distribution partnership</option>
                      <option value="mentorship">Strategic advisory</option>
                    </select>
                  </label>
                  <label>
                    Indicative ticket size / commitment (optional)
                    <input
                      name="ticket_range"
                      maxLength={80}
                      placeholder="e.g. KES 500,000 – 2,000,000"
                    />
                  </label>
                  <label>
                    Message &amp; introduction thesis
                    <textarea
                      name="message"
                      required
                      minLength={15}
                      maxLength={2000}
                      placeholder="Share your investment thesis, support scope, and proposed next steps."
                    />
                  </label>
                </WorkspaceAction>
              ),
            ],
          }))}
        />
      )}
    </>
  );
}

export function AdminInvestorInterests() {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.adminInvestorInterests);

  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <WorkspaceTable
          label="investor funding interests"
          empty="No investor funding interests have been submitted yet."
          exportName="investor-interests.csv"
          columns={['Investor', 'Venture', 'Interest & Ticket', 'Message', 'Status', 'Action']}
          rows={records.map((item) => ({
            id: String(item.id),
            search: [
              item.investor_name,
              item.investor_email,
              item.venture_name,
              item.institution_name,
              item.interest_type,
              item.status,
            ].join(' '),
            csv: [
              item.investor_name,
              item.venture_name,
              `${item.interest_type}${item.ticket_range ? ' · ' + item.ticket_range : ''}`,
              item.message,
              item.status,
            ],
            cells: [
              <div>
                <strong>{item.investor_name}</strong>
                <div className="users-meta-text">{item.investor_email}</div>
              </div>,
              <div>
                <strong>{item.venture_name}</strong>
                <div className="users-meta-text">
                  {item.institution_name} · {item.sector}
                </div>
              </div>,
              <div>
                <strong>{INTEREST_TYPE_LABELS[item.interest_type] ?? item.interest_type}</strong>
                {item.ticket_range && <div className="users-meta-text">{item.ticket_range}</div>}
              </div>,
              <div className="workspace-detail-copy">{item.message}</div>,
              <div>
                <StatusIndicator status={item.status} />
                {item.admin_notes && (
                  <div className="workspace-detail-copy">{item.admin_notes}</div>
                )}
              </div>,
              <WorkspaceAction
                action="Update status"
                title={`${item.investor_name} → ${item.venture_name}`}
                submit="Save status"
                save={async (form) => {
                  await laravelWorkspace.reviewInvestorInterest(
                    item.id,
                    fieldValue(form, 'status') as 'reviewed' | 'connected' | 'declined',
                    fieldValue(form, 'admin_notes'),
                  );
                  reload();
                }}
              >
                <label>
                  Status
                  <select
                    name="status"
                    defaultValue={item.status === 'submitted' ? 'connected' : item.status}
                  >
                    <option value="reviewed">Reviewed (in progress)</option>
                    <option value="connected">Connected with venture</option>
                    <option value="declined">Declined</option>
                  </select>
                </label>
                <label>
                  Note sent to investor
                  <textarea
                    name="admin_notes"
                    defaultValue={item.admin_notes ?? ''}
                    maxLength={1500}
                    placeholder="Share introduction schedule or review update."
                  />
                </label>
              </WorkspaceAction>,
            ],
          }))}
        />
      )}
    </>
  );
}
