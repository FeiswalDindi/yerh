import { useCallback, useState } from 'react';
import { institutionOperations } from '../../../services/laravel-institution-operations';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { WorkspaceTable, WorkspaceTabs } from '../workspace/WorkspaceControls';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import { RegistryReview } from './RegistryReview';
import { RecordsFeedback, useWorkspaceRecords } from './WorkspaceActions';

export function InstitutionReviews({ slug, manage }: { slug: string; manage: boolean }) {
  const load = useCallback(
    (signal: AbortSignal) => institutionOperations.reviews(slug, signal),
    [slug],
  );
  const { records, error, reload } = useWorkspaceRecords(load);
  const [cohortFilter, setCohortFilter] = useState('');

  const ventureCohorts = Array.from(
    new Map(
      (records?.ventures ?? [])
        .filter((item) => item.cohort_id && item.cohort_name)
        .map((item) => [String(item.cohort_id), item.cohort_name!]),
    ),
  );
  const hasLegacyVentures = (records?.ventures ?? []).some((item) => !item.cohort_id);

  return (
    <>
      <RecordsFeedback error={error} loading={!records} />
      {records && (
        <WorkspaceTabs
          label="Institution reviews"
          param="review"
          views={(['ventures', 'products'] as const).map((kind) => {
            const items =
              kind === 'ventures'
                ? records.ventures.filter((item) => {
                    if (!cohortFilter) return true;
                    if (cohortFilter === 'none') return !item.cohort_id;
                    return String(item.cohort_id ?? '') === cohortFilter;
                  })
                : records.products;
            return {
              id: kind,
              label: kind === 'ventures' ? 'Ventures' : 'Marketplace listings',
              count: records[kind].filter(
                (item) => ('moderation' in item ? item.moderation : item.status) === 'pending',
              ).length,
              content: (
                <WorkspaceTable
                  label={
                    kind === 'ventures'
                      ? 'institution ventures'
                      : 'institution marketplace listings'
                  }
                  columns={
                    kind === 'ventures'
                      ? ['Submission', 'Cohort', 'Entrepreneur', 'Status', 'Review']
                      : ['Submission', 'Entrepreneur', 'Status', 'Review']
                  }
                  actions={
                    kind === 'ventures' && (ventureCohorts.length > 0 || hasLegacyVentures) ? (
                      <label className="workspace-toolbar-filter">
                        Cohort
                        <select
                          value={cohortFilter}
                          onChange={(e) => setCohortFilter(e.target.value)}
                        >
                          <option value="">All cohorts</option>
                          {ventureCohorts.map(([id, name]) => (
                            <option key={id} value={id}>
                              {name}
                            </option>
                          ))}
                          {hasLegacyVentures && <option value="none">General / Legacy</option>}
                        </select>
                      </label>
                    ) : undefined
                  }
                  rows={items.map((item) => {
                    const status = 'moderation' in item ? item.moderation : item.status;
                    const note =
                      'moderation_note' in item
                        ? item.moderation_note
                        : 'decision_note' in item
                          ? item.decision_note
                          : null;
                    const description =
                      'price' in item
                        ? item.description + ' · KSh ' + item.price
                        : item.description;
                    const cohortName =
                      'cohort_name' in item ? (item.cohort_name ?? 'General / Legacy') : '';
                    const reviewCell = item.platform_hold ? (
                      'On hold by YERH'
                    ) : manage ? (
                      <RegistryReview
                        key={item.review_version}
                        current={status}
                        name={item.name}
                        description={description}
                        note={note}
                        decide={async (decision, reason) => {
                          await institutionOperations.review(slug, kind, item.id, {
                            decision,
                            note: reason,
                            expected_status: status,
                            review_version: item.review_version,
                          });
                          reload();
                        }}
                      />
                    ) : (
                      (note ?? '—')
                    );
                    const submissionCell = (
                      <div>
                        <strong>{item.name}</strong>
                        <div>{description}</div>
                        {'has_proposal_document' in item && item.has_proposal_document && (
                          <ReceiptPreviewModal
                            url={laravelWorkspace.ventureProposalUrl(item.id)}
                            label={
                              ('proposal_document_name' in item && item.proposal_document_name) ||
                              'View innovation proposal'
                            }
                            title={`Innovation proposal — ${item.name}`}
                          />
                        )}
                        {'image_url' in item && item.image_url && (
                          <a href={item.image_url} target="_blank" rel="noreferrer">
                            View product photo
                          </a>
                        )}
                      </div>
                    );
                    return {
                      id: String(item.id),
                      search: [item.name, item.owner, cohortName, status].join(' '),
                      cells:
                        kind === 'ventures'
                          ? [
                              submissionCell,
                              cohortName,
                              item.owner,
                              <StatusIndicator status={status} />,
                              reviewCell,
                            ]
                          : [
                              submissionCell,
                              item.owner,
                              <StatusIndicator status={status} />,
                              reviewCell,
                            ],
                    };
                  })}
                />
              ),
            };
          })}
        />
      )}
    </>
  );
}
