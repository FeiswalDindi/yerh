import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowRight, CheckCircle2 } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCatalog } from '../../app/useCatalog';
import { useLaravelSession } from '../../app/useLaravelSession';
import { laravelModeEnabled } from '../../config/laravel';
import { laravelWorkspace } from '../../services/laravel-workspace-repository';
import { triggerCardErrorFeedback } from '../../shared/error-feedback';
import { errorText } from '../platform/server/WorkspaceActions';
import { getDefaultManagedPage, lookupManagedPage } from '../platform/server/cms/cms-page-registry';

export interface RolePerk {
  title: string;
  description: string;
  icon: ReactNode;
}

export interface ProcessStep {
  title: string;
  description: string;
}

export function RolePerksSection({
  eyebrow,
  heading,
  perks,
}: {
  eyebrow: string;
  heading: string;
  perks: RolePerk[];
}) {
  return (
    <section className="careers-perks" aria-label={heading}>
      <div className="careers-section-head">
        <p className="eyebrow">{eyebrow}</p>
        <h2>{heading}</h2>
      </div>
      <div className="careers-perks-grid">
        {perks.map((perk) => (
          <article className="profile-panel careers-perk-card" key={perk.title}>
            <span className="careers-perk-icon" aria-hidden="true">
              {perk.icon}
            </span>
            <h3>{perk.title}</h3>
            <p>{perk.description}</p>
          </article>
        ))}
      </div>
    </section>
  );
}

export function ApplicationProcessSection({
  eyebrow = 'APPLICATION PROCESS',
  heading = 'How the application works',
  steps,
}: {
  eyebrow?: string;
  heading?: string;
  steps: ProcessStep[];
}) {
  return (
    <section className="careers-process" aria-label={heading}>
      <div className="careers-section-head">
        <p className="eyebrow">{eyebrow}</p>
        <h2>{heading}</h2>
      </div>
      <ol className="careers-process-grid">
        {steps.map((step, index) => (
          <li className="profile-panel careers-process-step" key={step.title}>
            <span className="careers-process-num" aria-hidden="true">
              {String(index + 1).padStart(2, '0')}
            </span>
            <h3>{step.title}</h3>
            <p>{step.description}</p>
          </li>
        ))}
      </ol>
    </section>
  );
}

export function CareerCmsSections({
  pathname,
  fallbackPath,
  heading,
  eyebrow,
}: {
  pathname: string;
  fallbackPath?: string;
  heading: string;
  eyebrow: string;
}) {
  const { site } = useCatalog();
  const cmsPage =
    lookupManagedPage(site.pages, pathname) ??
    (fallbackPath ? lookupManagedPage(site.pages, fallbackPath) : undefined);
  const fallbackPage =
    getDefaultManagedPage(pathname) ??
    (fallbackPath ? getDefaultManagedPage(fallbackPath) : undefined);
  const sections =
    cmsPage && cmsPage.sections.length > 0 ? cmsPage.sections : (fallbackPage?.sections ?? []);

  if (!sections.length) return null;

  return (
    <section className="careers-advantages" aria-label={heading}>
      <div className="careers-section-head">
        <p className="eyebrow">{eyebrow}</p>
        <h2>{heading}</h2>
      </div>
      <div className="careers-advantages-grid">
        {sections.map((sec, idx) => (
          <article className="profile-panel careers-advantage-card" key={`${idx}-${sec.title}`}>
            <span className="careers-advantage-num">{String(idx + 1).padStart(2, '0')}</span>
            <h3>{sec.title}</h3>
            <p style={{ whiteSpace: 'pre-line' }}>{sec.body}</p>
          </article>
        ))}
      </div>
    </section>
  );
}

export function CareerApplicationForm({
  track,
  heading,
  lead,
  orgLabel,
  orgPlaceholder,
  focusLabel,
  focusPlaceholder,
  messagePlaceholder,
  submitLabel = 'Submit application',
}: {
  track: 'partnership' | 'mentorship' | 'investor';
  heading: string;
  lead: string;
  orgLabel: string;
  orgPlaceholder: string;
  focusLabel: string;
  focusPlaceholder: string;
  messagePlaceholder: string;
  submitLabel?: string;
}) {
  const session = useLaravelSession();
  const profile = session?.profile;

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [organization, setOrganization] = useState('');
  const [website, setWebsite] = useState('');
  const [linkedin, setLinkedin] = useState('');
  const [focusArea, setFocusArea] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [submittedId, setSubmittedId] = useState<number | null>(null);
  const formRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    if (!profile) return;
    setName((cur) => cur || profile.name || '');
    setEmail((cur) => cur || profile.email || '');
  }, [profile]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError('');
    setBusy(true);
    try {
      const res = await laravelWorkspace.submitCareerApplication({
        track,
        applicant_name: name.trim(),
        applicant_email: email.trim(),
        applicant_phone: phone.trim(),
        organization: organization.trim() || undefined,
        website: website.trim() || undefined,
        linkedin_url: linkedin.trim() || undefined,
        focus_area: focusArea.trim() || undefined,
        message: message.trim(),
      });
      setSubmittedId(res.data.id);
    } catch (cause) {
      setError(errorText(cause));
      triggerCardErrorFeedback(formRef.current);
    } finally {
      setBusy(false);
    }
  }

  if (!laravelModeEnabled) {
    return (
      <div className="contact-form">
        <h2>{heading}</h2>
        <p className="form-note">
          Applications submitted on the live server go straight to YERH platform administrators. You
          can also reach us via our contact desk.
        </p>
        <Link className="button" to="/contact">
          Open contact page <ArrowRight size={17} />
        </Link>
      </div>
    );
  }

  if (submittedId !== null) {
    return (
      <div className="contact-form" role="status">
        <div className="form-success">
          <strong>
            <CheckCircle2 size={18} aria-hidden="true" /> Application submitted (#{submittedId})
          </strong>
          <p>
            Thank you, <strong>{name}</strong>. Your application has been sent to YERH platform
            administrators for review. We will notify <strong>{email}</strong> as soon as an
            administrator completes review.
          </p>
        </div>
        <div className="workspace-row-actions">
          <button
            type="button"
            className="button button-outline"
            onClick={() => {
              setSubmittedId(null);
              setMessage('');
            }}
          >
            Submit another application
          </button>
          <Link className="button" to="/">
            Return home <ArrowRight size={17} />
          </Link>
        </div>
      </div>
    );
  }

  return (
    <form
      ref={formRef}
      className="contact-form"
      onSubmit={(e) => void handleSubmit(e)}
      onInvalidCapture={() => triggerCardErrorFeedback(formRef.current)}
    >
      <h2>{heading}</h2>
      <p className="careers-form-lead">{lead}</p>
      <div className="form-row">
        <label>
          Full name
          <input
            name="applicant_name"
            required
            minLength={2}
            maxLength={120}
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="e.g. Amina Wanjiku"
          />
        </label>
        <label>
          Email address
          <input
            name="applicant_email"
            type="email"
            required
            maxLength={254}
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="you@organization.org"
          />
        </label>
      </div>

      <div className="form-row">
        <label>
          Phone / WhatsApp number
          <input
            name="applicant_phone"
            required
            minLength={6}
            maxLength={40}
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            placeholder="+254700000000"
          />
        </label>
        <label>
          {orgLabel}
          <input
            name="organization"
            maxLength={160}
            value={organization}
            onChange={(e) => setOrganization(e.target.value)}
            placeholder={orgPlaceholder}
          />
        </label>
      </div>

      <div className="form-row">
        <label>
          {focusLabel}
          <input
            name="focus_area"
            maxLength={140}
            value={focusArea}
            onChange={(e) => setFocusArea(e.target.value)}
            placeholder={focusPlaceholder}
          />
        </label>
        <label>
          Website (optional)
          <input
            name="website"
            type="url"
            maxLength={300}
            value={website}
            onChange={(e) => setWebsite(e.target.value)}
            placeholder="https://..."
          />
        </label>
      </div>

      <label>
        LinkedIn or profile URL (optional)
        <input
          name="linkedin_url"
          type="url"
          maxLength={300}
          value={linkedin}
          onChange={(e) => setLinkedin(e.target.value)}
          placeholder="https://www.linkedin.com/in/..."
        />
      </label>

      <label>
        How would you like to collaborate?
        <textarea
          name="message"
          required
          minLength={15}
          maxLength={3000}
          rows={5}
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          placeholder={messagePlaceholder}
        />
      </label>

      {error && (
        <p role="alert" className="form-error">
          {error}
        </p>
      )}

      <button className="button" type="submit" disabled={busy}>
        {busy ? 'Sending application…' : submitLabel}
        <ArrowRight size={17} />
      </button>
    </form>
  );
}
