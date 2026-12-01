import { useEffect, useRef, useState, type FormEvent } from 'react';
import { ArrowRight, CircleAlert, ShieldCheck } from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useLaravelSession } from '../../app/useLaravelSession';
import { displayRoleLabel } from '../../domain/roles';
import {
  localLaravelIdentity,
  type RoleInvitationPreview,
} from '../../services/laravel-identity-repository';
import { triggerCardErrorFeedback } from '../../shared/error-feedback';
import { PageIntro } from '../../shared/PageIntro';
import { LoadingDots } from '../../shared/SiteLoader';
import { usePageTitle } from '../../shared/usePageTitle';
import { AccountLink } from './AccountLink';

export function RoleInvitationPage() {
  usePageTitle('Role invitation');
  const { token = '' } = useParams();
  const session = useLaravelSession();
  const navigate = useNavigate();
  const [preview, setPreview] = useState<RoleInvitationPreview | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const panelRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!/^[a-f0-9]{64}$/i.test(token)) {
      setLoadError('This invitation link is invalid.');
      setLoading(false);
      return;
    }
    const controller = new AbortController();
    setLoading(true);
    setLoadError('');
    void localLaravelIdentity
      .previewRoleInvite(token, controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) {
          setPreview(data);
          const parts = data.invitee_name.trim().split(/\s+/);
          setFirstName(parts[0] ?? '');
          setLastName(parts.slice(1).join(' '));
          setLoading(false);
        }
      })
      .catch((cause: unknown) => {
        if (!controller.signal.aborted) {
          setLoadError(
            cause instanceof Error ? cause.message : 'This invitation could not be found.',
          );
          setLoading(false);
        }
      });
    return () => controller.abort();
  }, [token]);

  const profile = session?.profile;
  const roleLabel = preview ? displayRoleLabel(preview.role) : 'Role';

  async function acceptSignedIn(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      await localLaravelIdentity.acceptRoleInvite(token);
      await session?.refresh();
      navigate('/dashboard', { replace: true });
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not accept this invitation.');
      triggerCardErrorFeedback(panelRef.current);
    } finally {
      setBusy(false);
    }
  }

  async function acceptWithNewAccount(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (password !== confirmPassword) {
      setError('Passwords do not match.');
      triggerCardErrorFeedback(panelRef.current);
      return;
    }
    setBusy(true);
    setError('');
    try {
      await localLaravelIdentity.acceptRoleInvite(token, {
        first_name: firstName.trim(),
        last_name: lastName.trim(),
        name: `${firstName.trim()} ${lastName.trim()}`.trim(),
        password,
      });
      await session?.refresh();
      navigate('/dashboard', { replace: true });
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not activate this invitation.');
      triggerCardErrorFeedback(panelRef.current);
    } finally {
      setBusy(false);
    }
  }

  const returnToInvite = `?redirect=${encodeURIComponent(`/account/role-invite/${token}`)}`;

  return (
    <>
      <PageIntro
        eyebrow="YERH Role Invitation"
        title={preview ? `Activate your ${roleLabel} workspace` : 'Role invitation'}
        description="Complete this verified single-use invitation to unlock your YERH workspace."
      />
      <section className="container section">
        <div
          ref={panelRef}
          className="profile-panel"
          style={{ maxWidth: '38rem', margin: '0 auto' }}
        >
          {loading ? (
            <p role="status" className="yerh-status-loading">
              <LoadingDots label="Checking your invitation" />
            </p>
          ) : loadError || !preview ? (
            <>
              <p role="alert" className="account-error">
                <CircleAlert size={17} aria-hidden="true" />
                {loadError || 'This invitation is no longer available.'}
              </p>
              <Link className="button button-outline" to="/account">
                Go to your account
              </Link>
            </>
          ) : !preview.valid ? (
            <>
              <p role="alert" className="account-error">
                <CircleAlert size={17} aria-hidden="true" />
                {preview.accepted
                  ? 'This invitation has already been accepted.'
                  : preview.revoked
                    ? 'This invitation has been revoked by YERH administration.'
                    : preview.expired
                      ? 'This invitation has expired. Contact YERH administration for a fresh link.'
                      : 'This invitation is no longer active.'}
              </p>
              <Link className="button button-outline" to="/account">
                Go to your account
              </Link>
            </>
          ) : !profile ? (
            <form
              className="account-form"
              onSubmit={(e) => void acceptWithNewAccount(e)}
              onInvalidCapture={() => triggerCardErrorFeedback(panelRef.current)}
            >
              <p>
                <ShieldCheck
                  size={17}
                  aria-hidden="true"
                  style={{ verticalAlign: 'text-bottom' }}
                />{' '}
                Welcome <strong>{preview.invitee_name}</strong>! YERH has approved your{' '}
                <strong>{roleLabel}</strong> invitation.
              </p>
              <p className="source-note">
                Already have a YERH account with the invited email?{' '}
                <AccountLink search={returnToInvite}>Sign in first to link it</AccountLink>.
                Otherwise, set a password below to create your verified account right away.
              </p>
              <label className="account-field">
                First name
                <input
                  required
                  minLength={1}
                  maxLength={60}
                  value={firstName}
                  onChange={(e) => setFirstName(e.target.value)}
                />
              </label>
              <label className="account-field">
                Last name
                <input
                  maxLength={60}
                  value={lastName}
                  onChange={(e) => setLastName(e.target.value)}
                />
              </label>
              <label className="account-field">
                Choose a password (minimum 8 characters)
                <input
                  type="password"
                  required
                  minLength={8}
                  maxLength={128}
                  autoComplete="new-password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                />
              </label>
              <label className="account-field">
                Confirm password
                <input
                  type="password"
                  required
                  minLength={8}
                  maxLength={128}
                  autoComplete="new-password"
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                />
              </label>
              {error && (
                <p role="alert" className="account-error">
                  <CircleAlert size={17} aria-hidden="true" />
                  {error}
                </p>
              )}
              <div className="workspace-row-actions">
                <button className="button account-submit" type="submit" disabled={busy}>
                  {busy ? 'Activating…' : `Create account & activate ${roleLabel}`}
                  <ArrowRight size={18} aria-hidden="true" />
                </button>
                <AccountLink search={returnToInvite} className="button button-outline">
                  Sign in instead
                </AccountLink>
              </div>
            </form>
          ) : profile.role !== 'guest' || profile.staff.length > 0 ? (
            <div className="account-form">
              <p>
                Signed in as <strong>{profile.email}</strong> ({displayRoleLabel(profile.role)}).
                Your account already holds an active workspace role.
              </p>
              <Link className="button" to="/dashboard">
                Open dashboard
              </Link>
            </div>
          ) : !profile.email_verified ? (
            <div className="account-form">
              <p>Verify your email address ({profile.email}) before accepting this invitation.</p>
              <Link className="button" to="/account">
                Verify email address
              </Link>
            </div>
          ) : (
            <form
              className="account-form"
              onSubmit={(e) => void acceptSignedIn(e)}
              onInvalidCapture={() => triggerCardErrorFeedback(panelRef.current)}
            >
              <p>
                Signed in as <strong>{profile.name}</strong> ({profile.email}). Confirm below to
                activate your <strong>{roleLabel}</strong> workspace on YERH.
              </p>
              {error && (
                <p role="alert" className="account-error">
                  <CircleAlert size={17} aria-hidden="true" />
                  {error}
                </p>
              )}
              <button className="button account-submit" type="submit" disabled={busy}>
                {busy ? 'Activating…' : `Activate ${roleLabel} workspace`}
                <ArrowRight size={18} aria-hidden="true" />
              </button>
            </form>
          )}
        </div>
      </section>
    </>
  );
}
