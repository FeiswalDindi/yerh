import { useCallback, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { FileCheck2, FileUp, MailCheck, Rocket, Sparkles } from 'lucide-react';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { formatCohortRange } from '../../../domain/cohorts';
import { AccountLink } from '../../accounts/AccountLink';
import { WorkspaceDialog, WorkspaceTable } from '../workspace/WorkspaceControls';
import { SectorSelect } from './MarketplaceSectors';
import { ReceiptPreviewModal } from './ReceiptPreviewModal';
import { KenyaLocationField } from '../../../shared/KenyaLocationField';
import { StatusIndicator } from '../../../shared/StatusIndicator';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import {
  isK12School,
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
  const choices = (institutions.records ?? []).filter((row) => !isK12School(row.kind));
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
                  verify your institutional membership and apply for open incubation cohorts.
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
                  Accepting links your account to <strong>{invite.institution_name}</strong> so you
                  can take courses and apply for open incubation cohorts to unlock your Entrepreneur
                  portal.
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
              Your verified <code>@{emailDomain}</code> email qualifies for automatic institutional
              membership with {matchedInstitution.name}.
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
              Joining <strong>{matchedInstitution.name}</strong> verifies your membership so you can
              take courses and apply to open incubation cohorts to unlock your Entrepreneur portal.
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
      <KenyaLocationField
        name="location"
        label="Location (County, Sub-County & Constituency)"
        defaultValue={defaultLocation}
        required
        compact
      />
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
  const [justAffiliated, setJustAffiliated] = useState(false);
  const isGuest = Boolean(profile && profile.role === 'guest' && profile.staff.length === 0);
  const isAffiliatedGuest = Boolean(isGuest && profile?.affiliation);
  const applications = useWorkspaceRecords(
    laravelWorkspace.applications,
    Boolean(profile?.email_verified && isGuest && !isAffiliatedGuest),
  );
  const institutions = useWorkspaceRecords(
    localLaravelIdentity.choices,
    Boolean(profile?.email_verified && isGuest && !isAffiliatedGuest),
  );
  const myCohorts = useWorkspaceRecords(
    laravelWorkspace.myCohorts,
    Boolean(profile?.email_verified && isAffiliatedGuest),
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
          Incubation applications are for learner accounts affiliated with a university or
          innovation hub. Your current account already has portal access.
        </p>
        <div className="workspace-row-actions">
          <Link className="button" to="/dashboard" onClick={onDone}>
            Open portal
          </Link>
        </div>
      </div>
    );
  }

  // Already affiliated with a university or hub -> select an open cohort and submit innovation proposal!
  if (isAffiliatedGuest && profile.affiliation) {
    const cohortList = myCohorts.records?.cohorts ?? [];
    const eligibleCohorts = cohortList.filter(
      (c) => c.accepting_submissions && !c.already_submitted,
    );
    const defaultCohortId = eligibleCohorts[0]?.id ? String(eligibleCohorts[0].id) : '';

    async function submitCohortApplication(event: FormEvent<HTMLFormElement>) {
      event.preventDefault();
      const data = new FormData(event.currentTarget);
      const cohortId = Number(fieldValue(data, 'cohort_id'));
      if (!Number.isSafeInteger(cohortId) || cohortId < 1) {
        setLocalError('Select an open cohort for your innovation application.');
        return;
      }
      setBusy(true);
      setLocalError('');
      setNotice('');
      try {
        await laravelWorkspace.saveVenture({
          cohort_id: cohortId,
          name: fieldValue(data, 'name'),
          sector: fieldValue(data, 'sector'),
          location: fieldValue(data, 'location'),
          description: fieldValue(data, 'description'),
          proposal_document: selectedFile,
        });
        myCohorts.reload();
        setNotice(
          `Your incubation application has been sent to ${profile!.affiliation!.name} administrators for review. Once accepted, your Entrepreneur portal will unlock automatically.`,
        );
      } catch (cause) {
        setLocalError(errorText(cause));
      } finally {
        setBusy(false);
      }
    }

    if (notice) {
      return (
        <div className="workspace-form">
          <p role="status" className="form-success">
            {notice}
          </p>
          <div className="workspace-row-actions">
            <Link className="button" to="/account" onClick={onDone}>
              Track my application
            </Link>
          </div>
        </div>
      );
    }

    return (
      <form className="workspace-form" onSubmit={(e) => void submitCohortApplication(e)}>
        <RecordsFeedback error={myCohorts.error} loading={myCohorts.records === null} />
        <p className={justAffiliated ? 'form-success' : 'account-status'} role="status">
          <Rocket size={15} aria-hidden="true" style={{ verticalAlign: 'text-bottom' }} />{' '}
          {justAffiliated ? (
            `Membership verified with ${profile.affiliation.name}! Step 2 of 2: select an open cohort below and upload your innovation proposal.`
          ) : (
            <>
              Affiliated with <strong>{profile.affiliation.name}</strong>. Select an open cohort and
              submit your innovation proposal for administrator review.
            </>
          )}
        </p>

        {myCohorts.records && eligibleCohorts.length === 0 ? (
          <>
            <p className="source-note">
              {myCohorts.records.open_cohorts_count === 0
                ? `No cohort intake is open for ${profile.affiliation.name} right now. Join the cohort notification list to be emailed the moment an intake opens.`
                : `You have already submitted an incubation application for every currently open cohort at ${profile.affiliation.name}.`}
            </p>
            <div className="workspace-row-actions">
              <Link
                className="button button-gold"
                to="/incubation-pathway#cohorts"
                onClick={onDone}
              >
                View cohorts &amp; notifications
              </Link>
              <Link className="button button-outline" to="/account" onClick={onDone}>
                Go to my account
              </Link>
            </div>
          </>
        ) : (
          myCohorts.records && (
            <>
              <label>
                Select an open cohort
                <select name="cohort_id" required defaultValue={defaultCohortId}>
                  <option value="" disabled>
                    Choose an open cohort
                  </option>
                  {cohortList.map((cohort) => {
                    const disabled = !cohort.accepting_submissions || cohort.already_submitted;
                    const suffix = cohort.already_submitted
                      ? ' (Already submitted — 1 per cohort)'
                      : !cohort.accepting_submissions
                        ? ` (${cohort.intake_reason ?? 'Closed'})`
                        : cohort.spots_remaining !== null
                          ? ` (${cohort.spots_remaining} spots left)`
                          : '';
                    return (
                      <option key={cohort.id} value={cohort.id} disabled={disabled}>
                        {cohort.name} · {formatCohortRange(cohort.starts_on, cohort.ends_on)}
                        {suffix}
                      </option>
                    );
                  })}
                </select>
              </label>
              <label>
                Innovation / Venture Name
                <input
                  name="name"
                  required
                  minLength={2}
                  maxLength={120}
                  placeholder="e.g. AgriPulse Smart Irrigation"
                />
              </label>
              <label>
                Sector
                <SectorSelect />
              </label>
              <KenyaLocationField
                name="location"
                label="Venture Location (County, Sub-County & Constituency)"
                defaultValue={profile.location ?? ''}
                required
                compact
              />
              <label>
                Describe your innovation or venture idea
                <textarea
                  name="description"
                  required
                  minLength={10}
                  maxLength={2000}
                  rows={3}
                  placeholder="Summarize the problem, your proposed innovation, and target customers."
                />
              </label>
              <div className="affiliation-upload-box">
                <div className="affiliation-upload-head">
                  <strong>Innovation / Venture Proposal Document</strong>
                  <span className="affiliation-upload-badge">PDF, DOCX, JPG, PNG · max 5 MB</span>
                </div>
                <p className="affiliation-upload-copy">
                  Submit a brief document describing the innovation or venture idea you will build
                  when accepted into the incubation pathway. Your {profile.affiliation.name}{' '}
                  administrator will review and accept or provide feedback.
                </p>
                <label className="affiliation-upload-trigger">
                  {selectedFile ? (
                    <FileCheck2 size={18} aria-hidden="true" />
                  ) : (
                    <FileUp size={18} aria-hidden="true" />
                  )}
                  <span className="affiliation-upload-selected">
                    {selectedFile
                      ? `${selectedFile.name} (${Math.max(1, Math.round(selectedFile.size / 1024))} KB)`
                      : 'Upload your innovation / venture idea document…'}
                  </span>
                  <input
                    name="proposal_document"
                    type="file"
                    required
                    accept="application/pdf,.doc,.docx,image/jpeg,image/png,image/webp"
                    onChange={(event) => setSelectedFile(event.currentTarget.files?.[0] ?? null)}
                  />
                </label>
              </div>
              {localError && (
                <p role="alert" className="form-error">
                  {localError}
                </p>
              )}
              <div className="workspace-form-footer">
                <button className="button button-gold" type="submit" disabled={busy}>
                  {busy ? 'Submitting…' : 'Submit incubation application'}
                </button>
              </div>
            </>
          )
        )}
      </form>
    );
  }

  const choices = (institutions.records ?? []).filter((row) => !isK12School(row.kind));
  const pendingApp = applications.records?.find((entry) => entry.status === 'pending');
  if (pendingApp) {
    return (
      <div className="workspace-form">
        <p>
          Your affiliation request to <strong>{pendingApp.institution}</strong> is currently pending
          review. Once approved, you can apply to an open cohort to unlock your Entrepreneur portal.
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
        setSelectedFile(null);
        setJustAffiliated(true);
        await refreshProfile();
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
        Affiliate with your partner university or innovation hub first. Once affiliated, select an
        open cohort and submit your innovation proposal—when accepted by your institution
        administrator, your Entrepreneur portal unlocks automatically.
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
