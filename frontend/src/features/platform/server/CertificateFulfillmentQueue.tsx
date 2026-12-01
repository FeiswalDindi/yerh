import { useState } from 'react';
import { Printer } from 'lucide-react';
import {
  learningRepository,
  type AdminCertificateDelivery,
} from '../../../services/laravel-learning-repository';
import { WorkspaceTable } from '../workspace/WorkspaceControls';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import {
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

type DeliveryFilter = 'all' | 'requested' | 'printing' | 'dispatched' | 'delivered';

export function CertificateFulfillmentQueue() {
  const { records, error, reload } = useWorkspaceRecords(learningRepository.certificateDeliveries);
  const [filter, setFilter] = useState<DeliveryFilter>('all');

  const rows = (records ?? []).filter((row) => filter === 'all' || row.status === filter);
  const counts = {
    all: records?.length ?? 0,
    requested: (records ?? []).filter((r) => r.status === 'requested').length,
    printing: (records ?? []).filter((r) => r.status === 'printing').length,
    dispatched: (records ?? []).filter((r) => r.status === 'dispatched').length,
    delivered: (records ?? []).filter((r) => r.status === 'delivered').length,
  };

  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {records && (
        <>
          <div
            className="users-category-tabs"
            role="group"
            aria-label="Filter certificate dispatch"
          >
            {(['all', 'requested', 'printing', 'dispatched', 'delivered'] as DeliveryFilter[]).map(
              (key) => (
                <button
                  key={key}
                  type="button"
                  className="users-category-pill"
                  aria-pressed={filter === key}
                  onClick={() => setFilter(key)}
                >
                  <span style={{ textTransform: 'capitalize' }}>{key}</span>
                  <strong>{counts[key]}</strong>
                </button>
              ),
            )}
          </div>

          <WorkspaceTable
            label="physical certificate print and dispatch queue"
            columns={[
              'Recipient & Course',
              'Delivery Location',
              'Digital Cert',
              'Fulfilment',
              'Actions',
            ]}
            exportName="yerh-certificate-deliveries.csv"
            empty="No physical certificate delivery requests in this queue yet."
            rows={rows.map((item: AdminCertificateDelivery) => ({
              id: String(item.id),
              search: [
                item.recipient_name,
                item.learner_email,
                item.course_title ?? '',
                item.county,
                item.town_city,
                item.delivery_address,
                item.courier_name ?? '',
                item.tracking_number ?? '',
                item.status,
              ].join(' '),
              cells: [
                <>
                  <strong>{item.recipient_name}</strong>
                  <div className="workspace-detail-copy">{item.course_title ?? 'Course'}</div>
                  <div className="workspace-detail-copy">
                    {item.phone} · {item.learner_email}
                  </div>
                </>,
                <>
                  <div>
                    <strong>
                      {item.town_city}, {item.county}
                    </strong>
                    {item.postal_code ? ` (${item.postal_code})` : ''}
                  </div>
                  <div className="workspace-detail-copy">{item.delivery_address}</div>
                  {item.delivery_notes && (
                    <div className="workspace-detail-copy">Note: {item.delivery_notes}</div>
                  )}
                </>,
                item.certificate_id ? (
                  <a
                    href={learningRepository.certificate(item.certificate_id)}
                    target="_blank"
                    rel="noreferrer"
                  >
                    Issued PDF
                  </a>
                ) : item.completed_at ? (
                  'Ready to issue'
                ) : (
                  'In progress'
                ),
                <>
                  <StatusIndicator status={item.status} />
                  {(item.courier_name || item.tracking_number) && (
                    <div className="workspace-detail-copy">
                      {[item.courier_name, item.tracking_number].filter(Boolean).join(' · ')}
                    </div>
                  )}
                  {item.admin_notes && (
                    <div className="workspace-detail-copy">{item.admin_notes}</div>
                  )}
                </>,
                <div className="workspace-row-actions">
                  <a
                    className="button button-outline workspace-action"
                    href={learningRepository.certificatePrintSheetUrl(item.id)}
                    target="_blank"
                    rel="noreferrer"
                  >
                    <Printer size={14} aria-hidden="true" /> Print pack
                  </a>
                  <WorkspaceAction
                    action="Update status"
                    title={`${item.recipient_name} · ${item.course_title ?? 'Certificate'}`}
                    submit="Save & notify learner"
                    save={async (form) => {
                      await learningRepository.updateCertificateDelivery(item.id, {
                        status: fieldValue(form, 'status'),
                        courier_name: fieldValue(form, 'courier_name') || undefined,
                        tracking_number: fieldValue(form, 'tracking_number') || undefined,
                        admin_notes: fieldValue(form, 'admin_notes'),
                      });
                      reload();
                    }}
                  >
                    <label>
                      Fulfilment status
                      <select name="status" defaultValue={item.status}>
                        <option value="requested">Requested</option>
                        <option value="printing">Printing</option>
                        <option value="dispatched">Dispatched (5–7 business days)</option>
                        <option value="delivered">Delivered</option>
                      </select>
                    </label>
                    <label>
                      Courier / delivery service (optional)
                      <input
                        name="courier_name"
                        maxLength={100}
                        defaultValue={item.courier_name ?? ''}
                        placeholder="e.g. G4S, Wells Fargo, Posta Kenya"
                      />
                    </label>
                    <label>
                      Tracking / waybill reference (optional)
                      <input
                        name="tracking_number"
                        maxLength={100}
                        defaultValue={item.tracking_number ?? ''}
                        placeholder="e.g. G4S-2026-88412"
                      />
                    </label>
                    <label>
                      Admin / dispatch note (optional)
                      <textarea
                        name="admin_notes"
                        rows={2}
                        maxLength={400}
                        defaultValue={item.admin_notes ?? ''}
                        placeholder="Optional note shared in learner status view"
                      />
                    </label>
                  </WorkspaceAction>
                </div>,
              ],
            }))}
          />
        </>
      )}
    </>
  );
}
