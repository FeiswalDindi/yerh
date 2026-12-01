import { useCallback, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { FileCheck2, FileUp, MailCheck, Sparkles } from 'lucide-react';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { AccountLink } from '../../accounts/AccountLink';
import { WorkspaceDialog, WorkspaceTable } from '../workspace/WorkspaceControls';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import {
  localLaravelIdentity,
  type InstitutionChoice,
} from '../../../services/laravel-identity-repository';
import { localInstitution } from '../../../services/local-institution-repository';
import {
  DecisionAction,
  errorText,
  fieldValue,
  RecordsFeedback,
  useWorkspaceRecords,
  WorkspaceAction,
} from './WorkspaceActions';

export function extractInvitationToken(raw: string): string {
  const trimmed = raw.trim();
  const match = trimmed.match(/([a-f0-9]{64})/i);
  return match?.[1] ? match[1].toLowerCase() : trimmed.toLowerCase();
}

export function AffiliationWorkspace({
  admin = false,
  refresh,
  profileEmail,
  defaultLocation = '',
  onApproved,
}: {
  admin?: boolean;
  refresh?: () => Promise<void>;
  profileEmail?: string;
  defaultLocation?: string;
  onApproved?: () => Promise<void> | void;
}) {
  const { records, error, reload } = useWorkspaceRecords(laravelWorkspace.applications);
  const institutions = useWorkspaceRecords(localLaravelIdentity.choices, !admin);
  const loadInvites = useCallback((signal: AbortSignal) => localInstitution.mine(signal), []);
  const pendingInvites = useWorkspaceRecords(loadInvites, !admin);
  const choices = (institutions.records ?? []).filter((row) => row.kind !== 'high-school');
  const pending = records?.some((entry) => entry.status === 'pending');

  const emailDomain = profileEmail?.includes('@')
    ? profileEmail.trim().toLowerCase().split('@').pop() || ''
    : '';
  const matchedInstitution =
    !admin && !pending && emailDomain
      ? choices.find((row) => (row.allowed_domains ?? []).includes(emailDomain))
      : undefined;

  async function handleApplied(autoApproved?: boolean) {
    if (autoApproved) {
      await refresh?.();
      await onApproved?.();
      return;
    }
    reload();
  }

  return (
    <>
      <RecordsFeedback error={error} loading={records === null} />
      {!admin && (pendingInvites.records?.length ?? 0) > 0 && (
        <div
          className="guest-pending-invites"
          role="region"
          aria-label="Pending institution invitations"
        >
          {pendingInvites.records!.map((invite) => (
            <div className="guest-instant-match" key={invite.id}>
              <div className="guest-instant-match__copy">
                <span className="guest-instant-match__badge">
                  <MailCheck size={14} aria-hidden="true" />
                  Institution invitation
                </span>
                <strong>{invite.institution_name}</strong>
                <p>
                  You have a pending invitation from {invite.institution_name}. Accept below to
                  unlock your Entrepreneur &amp; Incubation dashboard immediately.
                </p>
              </div>
              <WorkspaceAction
                action={`Accept invitation`}
                title={`Join ${invite.institution_name}`}
                submit="Accept & join now"
                save={async (data) => {
                  await localInstitution.acceptById(
                    invite.id,
                    fieldValue(data, 'location'),
                    data.get('consent') === 'on',
                  );
                  await refresh?.();
                  await onApproved?.();
                }}
              >
                <p>
                  Accepting links your account to <strong>{invite.institution_name}</strong> and
                  unlocks your Entrepreneur dashboard.
                </p>
                <LocationConsent defaultLocation={defaultLocation} />
              </WorkspaceAction>
            </div>
          ))}
        </div>
      )}
      {matchedInstitution && (
        <div className="guest-instant-match" role="region" aria-label="Instant domain match">
          <div className="guest-instant-match__copy">
            <span className="guest-instant-match__badge">
              <Sparkles size={14} aria-hidden="true" />
              Instant match
            </span>
            <strong>{matchedInstitution.name}</strong>
            <p>
              Your verified <code>@{emailDomain}</code> email qualifies for automatic Entrepreneur
              access with {matchedInstitution.name}.
            </p>
          </div>
          <WorkspaceAction
            action={`Join ${matchedInstitution.name}`}
            title={`Join ${matchedInstitution.name}`}
            submit="Confirm & join now"
            save={async (data) => {
              const res = await laravelWorkspace.apply({
                institution: matchedInstitution.slug,
                location: fieldValue(data, 'location'),
                details: 'Instant institutional domain affiliation from profile hub.',
                consent: data.get('consent') === 'on',
              });
              await handleApplied(res.data?.auto_approved);
            }}
          >
            <p>
              Joining <strong>{matchedInstitution.name}</strong> immediately unlocks your
              Entrepreneur &amp; Incubation dashboard.
            </p>
            <LocationConsent defaultLocation={defaultLocation} />
          </WorkspaceAction>
        </div>
      )}
      {records && (
        <WorkspaceTable
          label="affiliation applications"
          columns={
            admin
              ? ['Applicant', 'Institution', 'Proof & location', 'Decision', 'Action']
              : ['Institution', 'Proof & location', 'Decision']
          }
          actions={
            !admin && (
              <div className="workspace-row-actions">
                {!pending && (
                  <AffiliationForm
                    choices={choices}
                    choicesLoading={institutions.records === null}
                    choicesError={institutions.error}
                    emailDomain={emailDomain}
                    defaultLocation={defaultLocation}
                    onApplied={handleApplied}
                  />
                )}
                <WorkspaceAction
                  action="Accept invitation"
                  submit="Accept invitation"
                  save={async (data) => {
                    const token = extractInvitationToken(fieldValue(data, 'token'));
                    if (!/^[a-f0-9]{64}$/.test(token)) {
                      throw new Error(
                        'Enter the 64-character invitation code or paste the full invitation link from your email.',
                      );
                    }
                    await localInstitution.accept(
                      token,
                      fieldValue(data, 'location'),
                      data.get('consent') === 'on',
                    );
                    await refresh?.();
                    await onApproved?.();
                  }}
                >
                  <p className="source-note">
                    Paste the 64-character invitation code or full invitation link emailed to you by
                    your university or hub coordinator.
                  </p>
                  <label>
                    Invitation code or link
                    <input
                      name="token"
                      required
                      minLength={64}
                      maxLength={240}
                      autoComplete="off"
                      placeholder="Paste invitation code or https://.../account/invitations/..."
                    />
                  </label>
                  <LocationConsent defaultLocation={defaultLocation} />
                </WorkspaceAction>
              </div>
            )
          }
          rows={records.map((entry) => ({
            id: String(entry.id),
            search: [entry.applicant, entry.institution, entry.status, entry.location].join(' '),
            cells: [
              ...(admin ? [entry.applicant] : []),
              entry.institution,
              <>
                {entry.has_document ? (
                  <ReceiptPreviewModal
                    url={laravelWorkspace.applicationDocumentUrl(entry.id)}
                    label={entry.document_name || 'View institutional proof'}
                    title={`Institutional proof — ${entry.institution}`}
                  />
                ) : (
                  <p>{entry.details}</p>
                )}
                <p>{entry.location}</p>
              </>,
              <>
                <StatusIndicator status={entry.status} />
                {entry.decision_note && <p>{entry.decision_note}</p>}
              </>,
              ...(admin
                ? [
                    entry.status === 'pending' ? (
                      <DecisionAction
                        name={entry.applicant}
                        decide={async (decision, note) => {
                          await laravelWorkspace.review('applications', entry.id, decision, note);
                          reload();
                        }}
                      />
                    ) : (
                      'Reviewed'
                    ),
                  ]
                : []),
            ],
          }))}
        />
      )}
      {!admin && (
        <p className="guest-affiliation-footer">
          Representing a university, innovation hub, or high school?{' '}
          <Link to="/institutions/apply">Register your institution</Link>
        </p>
      )}
    </>
  );
}

function AffiliationForm({
  choices,
  choicesLoading,
  choicesError,
  emailDomain,
  defaultLocation,
  onApplied,
}: {
  choices: InstitutionChoice[];
  choicesLoading: boolean;
  choicesError: string;
  emailDomain: string;
  defaultLocation: string;
  onApplied: (autoApproved?: boolean) => Promise<void>;
}) {
  const [selectedSlug, setSelectedSlug] = useState('');
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const activeChoice = choices.find((row) => row.slug === selectedSlug);
  const qualifiesInstant = Boolean(
    emailDomain && activeChoice?.allowed_domains?.includes(emailDomain),
  );

  const proofGuidance = activeChoice
    ? activeChoice.kind === 'hub'
      ? `Upload official proof from ${activeChoice.name} confirming your membership (e.g., member pass, cohort acceptance letter, or hub confirmation).`
      : `Upload official proof from ${activeChoice.name} confirming you are a student or member (e.g., Student ID, admission letter, or semester transcript).`
    : 'Upload official proof from the selected institution showing you are a student or member of their organisation.';

  return (
    <WorkspaceAction
      action="Apply for institution / hub"
      title="Verify your institution or hub membership"
      submit="Submit application"
      save={async (data) => {
        const form = new FormData();
        form.append('institution', fieldValue(data, 'institution'));
        form.append('location', fieldValue(data, 'location'));
        form.append('consent', data.get('consent') === 'on' ? '1' : '');
        const file = data.get('document');
        if (file instanceof File && file.size > 0) {
          form.append('document', file);
        }
        const res = await laravelWorkspace.apply(form);
        await onApplied(res.data?.auto_approved);
      }}
    >
      <RecordsFeedback error={choicesError} loading={choicesLoading} />
      <label>
        University or hub
        <select
          name="institution"
          required
          value={selectedSlug}
          onChange={(event) => setSelectedSlug(event.target.value)}
        >
          <option value="" disabled>
            {choices.length ? 'Choose an institution' : 'No active universities or hubs'}
          </option>
          {choices.map(({ slug, name }) => (
            <option key={slug} value={slug}>
              {name}
            </option>
          ))}
        </select>
      </label>
      {qualifiesInstant && activeChoice ? (
        <p className="account-status" role="status">
          Your <code>@{emailDomain}</code> email matches {activeChoice.name}&apos;s verified domain
          — your membership will be approved immediately with no document required.
        </p>
      ) : (
        <div className="affiliation-upload-box">
          <div className="affiliation-upload-head">
            <strong>Institutional verification document</strong>
            <span className="affiliation-upload-badge">PDF, JPG, PNG, WebP · max 5 MB</span>
          </div>
          <p className="affiliation-upload-copy">{proofGuidance}</p>
          <label className="affiliation-upload-trigger">
            {selectedFile ? (
              <FileCheck2 size={18} aria-hidden="true" />
            ) : (
              <FileUp size={18} aria-hidden="true" />
            )}
            <span className="affiliation-upload-selected">
              {selectedFile
                ? `${selectedFile.name} (${Math.max(1, Math.round(selectedFile.size / 1024))} KB)`
                : 'Choose student ID, admission letter, or hub proof…'}
            </span>
            <input
              name="document"
              type="file"
              required={!qualifiesInstant}
              accept="application/pdf,image/jpeg,image/png,image/webp"
              onChange={(event) => setSelectedFile(event.currentTarget.files?.[0] ?? null)}
            />
          </label>
        </div>
      )}
      <LocationConsent defaultLocation={defaultLocation} />
    </WorkspaceAction>
  );
}

function LocationConsent({ defaultLocation = '' }: { defaultLocation?: string }) {
  return (
    <>
      <label>
        Location (city or county)
        <input name="location" required maxLength={120} defaultValue={defaultLocation} />
      </label>
      <label className="inline-checkbox">
        <input type="checkbox" name="consent" required /> I agree to share this application with the
        institution and YERH.
      </label>
    </>
  );
}

export function ApplyForIncubationAction({ className = 'button' }: { className?: string }) {
  const session = useLaravelSession();
  const profile = session?.profile;

  if (!profile) {
    return <AccountLink className={className}>Apply for incubation</AccountLink>;
  }

  return (
    <WorkspaceDialog
      action="Apply for incubation"
      title="Apply for incubation pathway"
      renderTrigger={(open) => (
        <button type="button" className={className} onClick={open}>
          Apply for incubation
        </button>
      )}
    >
      {(finish) => (
        <IncubationModalBody onDone={() => finish(true)} refreshProfile={session.refresh} />
      )}
    </WorkspaceDialog>
  );
}

function IncubationModalBody({
  onDone,
  refreshProfile,
}: {
  onDone: () => void;
  refreshProfile: () => Promise<void>;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const [localError, setLocalError] = useState('');
  const [selectedSlug, setSelectedSlug] = useState('');
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const isGuest = Boolean(profile && profile.role === 'guest' && profile.staff.length === 0);
  const applications = useWorkspaceRecords(
    laravelWorkspace.applications,
    Boolean(profile?.email_verified && isGuest),
  );
  const institutions = useWorkspaceRecords(
    localLaravelIdentity.choices,
    Boolean(profile?.email_verified && isGuest),
  );

  if (!profile) return null;

  if (!profile.email_verified) {
    return (
      <div className="workspace-form">
        <p>
          Verify your email address (<strong>{profile.email}</strong>) before applying for an
          institutional incubation pathway.
        </p>
        {localError && (
          <p role="alert" className="form-error">
            {localError}
          </p>
        )}
        {notice && (
          <p role="status" className="form-success">
            {notice}
          </p>
        )}
        <div className="workspace-row-actions">
          {profile.local_verification_available && (
            <button
              type="button"
              className="button button-gold"
              disabled={busy}
              onClick={async () => {
                setBusy(true);
                setLocalError('');
                try {
                  window.location.assign(await localLaravelIdentity.localVerificationLink());
                } catch (cause) {
                  setLocalError(errorText(cause));
                  setBusy(false);
                }
              }}
            >
              Verify email now
            </button>
          )}
          <button
            type="button"
            className="button button-outline"
            disabled={busy}
            onClick={async () => {
              setBusy(true);
              setLocalError('');
              setNotice('');
              try {
                await localLaravelIdentity.resendVerification();
                setNotice('A new verification email has been queued. Check your inbox.');
              } catch (cause) {
                setLocalError(errorText(cause));
              } finally {
                setBusy(false);
              }
            }}
          >
            Resend verification email
          </button>
        </div>
      </div>
    );
  }

  if (!isGuest) {
    return (
      <div className="workspace-form">
        <p>
          Incubation applications are for learner accounts affiliating with a university or
          innovation hub. Your current account already has workspace access.
        </p>
        <div className="workspace-row-actions">
          <Link className="button" to="/dashboard" onClick={onDone}>
            Open dashboard
          </Link>
        </div>
      </div>
    );
  }

  const choices = (institutions.records ?? []).filter((row) => row.kind !== 'high-school');
  const pendingApp = applications.records?.find((entry) => entry.status === 'pending');
  if (pendingApp) {
    return (
      <div className="workspace-form">
        <p>
          Your application to <strong>{pendingApp.institution}</strong> is currently pending review.
          You will unlock your Entrepreneur &amp; Incubation dashboard as soon as it is approved.
        </p>
        <div className="workspace-row-actions">
          <Link className="button button-outline" to="/account" onClick={onDone}>
            View application status
          </Link>
        </div>
      </div>
    );
  }

  const emailDomain = profile.email.includes('@')
    ? profile.email.trim().toLowerCase().split('@').pop() || ''
    : '';
  const activeChoice = choices.find((row) => row.slug === selectedSlug);
  const qualifiesInstant = Boolean(
    emailDomain && activeChoice?.allowed_domains?.includes(emailDomain),
  );

  async function submitApplication(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setLocalError('');
    setNotice('');
    try {
      const form = new FormData();
      form.append('institution', fieldValue(data, 'institution'));
      form.append('location', fieldValue(data, 'location'));
      form.append('consent', data.get('consent') === 'on' ? '1' : '');
      const file = data.get('document');
      if (file instanceof File && file.size > 0) {
        form.append('document', file);
      }
      const res = await laravelWorkspace.apply(form);
      if (res.data?.auto_approved) {
        await refreshProfile();
        onDone();
        return;
      }
      applications.reload();
      setNotice('Your incubation affiliation application was submitted for review.');
    } catch (cause) {
      setLocalError(errorText(cause));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="workspace-form" onSubmit={(e) => void submitApplication(e)}>
      <RecordsFeedback
        error={applications.error || institutions.error}
        loading={applications.records === null || institutions.records === null}
      />
      <p className="source-note">
        Affiliate with your partner university or innovation hub to unlock your Entrepreneur
        dashboard. Once your institution opens a cohort intake, you can submit your venture (one per
        cohort) and complete mentor-guided incubation in Moodle.
      </p>
      <label>
        University or hub
        <select
          name="institution"
          required
          value={selectedSlug}
          onChange={(event) => setSelectedSlug(event.target.value)}
        >
          <option value="" disabled>
            {choices.length ? 'Choose an institution' : 'No active universities or hubs'}
          </option>
          {choices.map(({ slug, name }) => (
            <option key={slug} value={slug}>
              {name}
            </option>
          ))}
        </select>
      </label>
      {qualifiesInstant && activeChoice ? (
        <p className="account-status" role="status">
          Your <code>@{emailDomain}</code> email matches {activeChoice.name}&apos;s verified domain
          — your membership will be approved immediately with no document required.
        </p>
      ) : (
        <div className="affiliation-upload-box">
          <div className="affiliation-upload-head">
            <strong>Institutional verification document</strong>
            <span className="affiliation-upload-badge">PDF, JPG, PNG, WebP · max 5 MB</span>
          </div>
          <label className="affiliation-upload-trigger">
            {selectedFile ? (
              <FileCheck2 size={18} aria-hidden="true" />
            ) : (
              <FileUp size={18} aria-hidden="true" />
            )}
            <span className="affiliation-upload-selected">
              {selectedFile
                ? `${selectedFile.name} (${Math.max(1, Math.round(selectedFile.size / 1024))} KB)`
                : 'Choose student ID, admission letter, or hub proof…'}
            </span>
            <input
              name="document"
              type="file"
              required={!qualifiesInstant}
              accept="application/pdf,image/jpeg,image/png,image/webp"
              onChange={(event) => setSelectedFile(event.currentTarget.files?.[0] ?? null)}
            />
          </label>
        </div>
      )}
      <LocationConsent defaultLocation={profile.location ?? ''} />
      {localError && (
        <p role="alert" className="form-error">
          {localError}
        </p>
      )}
      {notice && (
        <p role="status" className="form-success">
          {notice}
        </p>
      )}
      <div className="workspace-form-footer">
        <button className="button" type="submit" disabled={busy}>
          {busy ? 'Submitting…' : 'Submit application'}
        </button>
      </div>
    </form>
  );
}
