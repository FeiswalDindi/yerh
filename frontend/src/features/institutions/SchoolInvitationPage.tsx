import { useEffect, useRef, useState, type FormEvent } from 'react';
import { ArrowRight, CheckCircle2, School, ShieldCheck } from 'lucide-react';
import { Link, useParams } from 'react-router-dom';
import { PageIntro } from '../../shared/PageIntro';
import { usePageTitle } from '../../shared/usePageTitle';
import { triggerCardErrorFeedback } from '../../shared/error-feedback';
import {
  laravelWorkspace,
  type SchoolInvitationPreview,
} from '../../services/laravel-workspace-repository';
import { errorText } from '../platform/server/WorkspaceActions';

export function SchoolInvitationPage() {
  const { token = '' } = useParams();
  usePageTitle('School Onboarding Invitation');

  const [invite, setInvite] = useState<SchoolInvitationPreview | null>(null);
  const [loadError, setLoadError] = useState('');
  const [loading, setLoading] = useState(true);

  const [schoolName, setSchoolName] = useState('');
  const [kind, setKind] = useState<'primary-school' | 'high-school'>('high-school');
  const [contactName, setContactName] = useState('');
  const [contactEmail, setContactEmail] = useState('');
  const [contactPhone, setContactPhone] = useState('');
  const [preferredSubdomain, setPreferredSubdomain] = useState('');
  const [website, setWebsite] = useState('');
  const [agreementReference, setAgreementReference] = useState('');
  const [agreementFile, setAgreementFile] = useState<File | null>(null);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [submitError, setSubmitError] = useState('');
  const [accepted, setAccepted] = useState<{
    application_id: number;
    preferred_subdomain: string;
  } | null>(null);
  const formRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    if (!token) {
      setLoadError('Invalid school invitation link.');
      setLoading(false);
      return;
    }
    const controller = new AbortController();
    setLoading(true);
    setLoadError('');
    void laravelWorkspace
      .previewSchoolInvitation(token, controller.signal)
      .then((preview) => {
        if (controller.signal.aborted) return;
        setInvite(preview);
        setSchoolName(preview.school_name);
        setKind(preview.kind);
        setContactName(preview.contact_name ?? '');
        setContactEmail(preview.email);
        setContactPhone(preview.contact_phone ?? '');
        setPreferredSubdomain(preview.preferred_subdomain ?? '');
      })
      .catch((failure) => {
        if (!controller.signal.aborted) {
          setLoadError(errorText(failure));
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [token]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitError('');
    setBusy(true);
    try {
      const form = new FormData();
      form.append('school_name', schoolName.trim());
      form.append('kind', kind);
      form.append('contact_name', contactName.trim());
      form.append('contact_email', contactEmail.trim());
      form.append('contact_phone', contactPhone.trim());
      if (preferredSubdomain.trim()) form.append('preferred_subdomain', preferredSubdomain.trim());
      if (website.trim()) form.append('website', website.trim());
      if (agreementReference.trim()) form.append('agreement_reference', agreementReference.trim());
      if (agreementFile && agreementFile.size > 0) form.append('agreement', agreementFile);
      if (notes.trim()) form.append('notes', notes.trim());

      const response = await laravelWorkspace.acceptSchoolInvitation(token, form);
      setAccepted(response.data);
    } catch (failure) {
      setSubmitError(errorText(failure));
      triggerCardErrorFeedback(formRef.current);
    } finally {
      setBusy(false);
    }
  }

  const baseDomain = invite?.iomad_base_domain || 'schools.feiso.me';
  const cleanSubdomainPreview = (preferredSubdomain || schoolName)
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 50);

  return (
    <>
      <PageIntro
        eyebrow="YERH Schools Invitation"
        title={
          invite
            ? `Onboard ${invite.school_name} onto YERH Schools.`
            : 'School onboarding invitation'
        }
        description="Complete your Principal or Headteacher details and optional signed MOU to activate your school's dedicated IOMAD homework and learning subdomain."
      />
      <section className="container section contact-grid">
        <div>
          <p className="eyebrow">HOW YOUR SCHOOL PORTAL WORKS</p>
          <h2>One dedicated subdomain for your whole school.</h2>
          <p>
            Once our team approves your submission and uploads or verifies your signed MOU, your
            Principal/Headteacher receives direct login credentials for your school’s IOMAD portal.
            From there, your school adds departments/grades, teachers, and students — and students
            sign in using their admission number and parent phone number to complete holiday
            homework online.
          </p>
          <div className="contact-methods">
            <div>
              <School size={22} />
              <span>
                <small>DEDICATED SUBDOMAIN</small>
                {cleanSubdomainPreview
                  ? `${cleanSubdomainPreview}.${baseDomain}`
                  : `*.${baseDomain}`}
              </span>
            </div>
            <div>
              <ShieldCheck size={22} />
              <span>
                <small>SINGLE SCHOOL LOGIN</small>
                Principal, HODs, teachers, and students all sign in on your school’s own page
              </span>
            </div>
          </div>
        </div>

        <div className="contact-form">
          {loading ? (
            <p role="status">Checking your school onboarding invitation…</p>
          ) : loadError ? (
            <div role="alert">
              <h2>Invitation unavailable</h2>
              <p className="form-error">{loadError}</p>
              <Link className="button" to="/institutions/apply">
                Submit a new school application <ArrowRight size={17} />
              </Link>
            </div>
          ) : invite && !invite.valid ? (
            <div role="status">
              <h2>
                {invite.accepted
                  ? 'Invitation already accepted'
                  : invite.revoked
                    ? 'Invitation revoked'
                    : 'Invitation expired'}
              </h2>
              <p>
                {invite.accepted
                  ? `Onboarding details for ${invite.school_name} have already been submitted. Our team will contact you once your school portal is provisioned.`
                  : 'Please ask the YERH administrator for a fresh invitation link or submit a standard onboarding request.'}
              </p>
              <Link className="button" to="/">
                Return home <ArrowRight size={17} />
              </Link>
            </div>
          ) : accepted ? (
            <div role="status">
              <div className="form-success">
                <strong>
                  <CheckCircle2 size={18} aria-hidden="true" /> School onboarding submitted
                </strong>
                <p>
                  Thank you. Details for <strong>{schoolName}</strong> (reference #
                  {accepted.application_id}) have been sent to YERH administrators. Your reserved
                  school subdomain is{' '}
                  <code>
                    {accepted.preferred_subdomain}.{baseDomain}
                  </code>
                  . Once finalized, Principal login credentials will be emailed to{' '}
                  <strong>{contactEmail}</strong>.
                </p>
              </div>
              <Link className="button" to="/">
                Return home <ArrowRight size={17} />
              </Link>
            </div>
          ) : (
            <form
              ref={formRef}
              onSubmit={(e) => void handleSubmit(e)}
              onInvalidCapture={() => triggerCardErrorFeedback(formRef.current)}
            >
              <h2>Confirm school &amp; Principal details</h2>
              {invite?.note && (
                <p className="form-note">
                  <strong>Note from YERH:</strong> {invite.note}
                </p>
              )}
              <div className="form-row">
                <label>
                  School name
                  <input
                    name="school_name"
                    required
                    minLength={2}
                    maxLength={160}
                    value={schoolName}
                    onChange={(e) => setSchoolName(e.target.value)}
                  />
                </label>
                <label>
                  School level
                  <select
                    name="kind"
                    value={kind}
                    onChange={(e) => setKind(e.target.value as 'primary-school' | 'high-school')}
                  >
                    <option value="primary-school">Primary School</option>
                    <option value="high-school">High School</option>
                  </select>
                </label>
              </div>

              <div className="form-row">
                <label>
                  Principal / Headteacher full name
                  <input
                    name="contact_name"
                    required
                    minLength={2}
                    maxLength={120}
                    value={contactName}
                    onChange={(e) => setContactName(e.target.value)}
                  />
                </label>
                <label>
                  Official Principal / school email
                  <input
                    name="contact_email"
                    type="email"
                    required
                    maxLength={254}
                    value={contactEmail}
                    onChange={(e) => setContactEmail(e.target.value)}
                  />
                </label>
              </div>

              <div className="form-row">
                <label>
                  Principal / school phone number
                  <input
                    name="contact_phone"
                    required
                    minLength={6}
                    maxLength={40}
                    value={contactPhone}
                    onChange={(e) => setContactPhone(e.target.value)}
                    placeholder="0712345678"
                  />
                </label>
                <label>
                  Preferred school subdomain
                  <input
                    name="preferred_subdomain"
                    maxLength={50}
                    value={preferredSubdomain}
                    onChange={(e) => setPreferredSubdomain(e.target.value)}
                    placeholder="e.g. alliance"
                  />
                  <small>
                    Portal address:{' '}
                    <code>
                      {cleanSubdomainPreview || 'yourschool'}.{baseDomain}
                    </code>
                  </small>
                </label>
              </div>

              <div className="form-row">
                <label>
                  MOU reference (optional)
                  <input
                    name="agreement_reference"
                    maxLength={180}
                    value={agreementReference}
                    onChange={(e) => setAgreementReference(e.target.value)}
                  />
                </label>
                <label>
                  Signed MOU PDF (optional, max 10 MB)
                  <input
                    name="agreement"
                    type="file"
                    accept="application/pdf,.pdf"
                    onChange={(e) => setAgreementFile(e.target.files?.[0] ?? null)}
                  />
                </label>
              </div>

              <label>
                School website (optional)
                <input
                  name="website"
                  type="url"
                  maxLength={300}
                  value={website}
                  onChange={(e) => setWebsite(e.target.value)}
                  placeholder="https://..."
                />
              </label>

              <label>
                Additional notes (optional)
                <textarea
                  name="notes"
                  rows={3}
                  maxLength={2000}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Approximate student count, grades/forms, or preferred start holiday..."
                />
              </label>

              {submitError && (
                <p role="alert" className="form-error">
                  {submitError}
                </p>
              )}

              <button className="button" type="submit" disabled={busy}>
                {busy ? 'Submitting school details…' : 'Accept invitation & submit'}
                <ArrowRight size={17} />
              </button>
            </form>
          )}
        </div>
      </section>
    </>
  );
}
