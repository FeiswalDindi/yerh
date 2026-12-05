import { useEffect, useState } from 'react';
import { Link, Navigate, useLocation, useSearchParams } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { laravelWorkspace } from '../../../services/laravel-workspace-repository';
import { SiteLoader } from '../../../shared/SiteLoader';

/**
 * Full-screen heartbeat handoff screen shown continuously while Laravel signs
 * the Platform Administrator's single-use IOMAD SSO launch URL.
 */
export function IomadLaunchPage() {
  const [params] = useSearchParams();
  const { search } = useLocation();
  const session = useLaravelSession();
  const [showFallback, setShowFallback] = useState(false);
  const [resolvedUrl, setResolvedUrl] = useState<string | null>(null);
  const [launchError, setLaunchError] = useState<string | null>(null);
  const [attempt, setAttempt] = useState(0);

  const slug = params.get('slug');
  const companyId = params.get('company_id');
  const dest = params.get('dest');

  const directTarget = laravelWorkspace.iomadApiLaunchUrl({
    slug,
    company_id: companyId,
    dest,
  });
  const jsonTarget = laravelWorkspace.iomadApiLaunchUrl({
    slug,
    company_id: companyId,
    dest,
    format: 'json',
  });

  const isAdmin = Boolean(session && !session.loading && session.profile?.role === 'admin');

  useEffect(() => {
    if (!isAdmin) return;

    const controller = new AbortController();
    let active = true;
    setLaunchError(null);
    setShowFallback(false);

    const fallbackTimer = window.setTimeout(() => {
      if (active) setShowFallback(true);
    }, 6000);

    async function launch() {
      try {
        const response = await fetch(jsonTarget, {
          method: 'GET',
          credentials: 'include',
          signal: controller.signal,
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });
        const payload = (await response.json().catch(() => null)) as {
          data?: { url?: string };
          message?: string;
        } | null;

        if (!active) return;

        if (!response.ok || !payload?.data?.url) {
          setLaunchError(
            payload?.message || 'Could not open YERH Schools (IOMAD) right now. Please try again.',
          );
          return;
        }

        const iomadUrl = payload.data.url;
        setResolvedUrl(iomadUrl);
        window.location.replace(iomadUrl);
      } catch (cause) {
        if (!active || controller.signal.aborted) return;
        setLaunchError(
          cause instanceof Error
            ? cause.message
            : 'Could not reach YERH Schools (IOMAD) right now. Please try again.',
        );
      }
    }

    void launch();

    return () => {
      active = false;
      controller.abort();
      window.clearTimeout(fallbackTimer);
    };
  }, [isAdmin, jsonTarget, attempt]);

  if (!session || session.loading) {
    return <SiteLoader screen heartbeat message="Connecting to YERH Schools (IOMAD)…" />;
  }

  if (!session.profile) {
    return (
      <Navigate to={`/login?redirect=${encodeURIComponent(`/iomad/launch${search}`)}`} replace />
    );
  }

  if (session.profile.role !== 'admin') {
    return <Navigate to="/dashboard/workspace" replace />;
  }

  if (launchError) {
    return (
      <section
        className="yerh-loader yerh-loader--screen"
        role="alert"
        aria-label="IOMAD launch failed"
      >
        <div className="yerh-loader__stack" style={{ maxWidth: 440 }}>
          <p className="yerh-loader__wait">Unable to open YERH Schools (IOMAD)</p>
          <p className="yerh-loader__hint" style={{ marginBottom: 8 }}>
            {launchError}
          </p>
          <div style={{ display: 'flex', gap: 10, justifyContent: 'center', flexWrap: 'wrap' }}>
            <button
              type="button"
              className="button button-primary"
              onClick={() => setAttempt((n) => n + 1)}
            >
              Try again
            </button>
            <Link className="button button-outline" to="/dashboard/workspace?tab=institutions">
              Back to Institution Directory
            </Link>
          </div>
        </div>
      </section>
    );
  }

  return (
    <div style={{ position: 'relative' }}>
      <SiteLoader
        screen
        heartbeat
        message={
          dest === 'clone_blueprint'
            ? 'Opening YERH School Blueprint Duplicator…'
            : 'Signing you in to YERH Schools (IOMAD)…'
        }
      />
      {showFallback && (
        <div
          style={{
            position: 'fixed',
            insetInline: 0,
            bottom: '18vh',
            display: 'flex',
            justifyContent: 'center',
            paddingInline: 16,
          }}
        >
          <a className="button button-gold" href={resolvedUrl || directTarget}>
            Continue to IOMAD
          </a>
        </div>
      )}
    </div>
  );
}
