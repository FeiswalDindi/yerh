import { useEffect, useState } from 'react';
import { Check, Copy, ExternalLink, QrCode, Smartphone } from 'lucide-react';
import QRCode from 'qrcode';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { learningRepository } from '../../../services/laravel-learning-repository';
import { WorkspaceDialog } from '../workspace/WorkspaceControls';

const DEFAULT_MOODLE_URL = (import.meta.env?.VITE_MOODLE_URL || 'https://learn.feiso.me').replace(
  /\/+$/,
  '',
);

const ANDROID_APP_URL = 'https://play.google.com/store/apps/details?id=com.moodle.moodlemobile';
const IOS_APP_URL = 'https://apps.apple.com/app/moodle/id633359593';

export function moodleAppDeepLink(siteUrl: string): string {
  return 'moodlemobile://' + siteUrl.replace(/\/+$/, '');
}

function MoodleAppQrDialog({
  siteUrl,
  appHref,
  compact = false,
}: {
  siteUrl: string;
  appHref: string;
  compact?: boolean;
}) {
  const [qrSrc, setQrSrc] = useState('');
  const [copied, setCopied] = useState(false);
  const deepLink = moodleAppDeepLink(siteUrl);

  useEffect(() => {
    let active = true;
    QRCode.toDataURL(deepLink, {
      width: 240,
      margin: 2,
      errorCorrectionLevel: 'M',
      color: { dark: '#192C57', light: '#FFFFFF' },
    })
      .then((url) => {
        if (active) setQrSrc(url);
      })
      .catch(() => {
        if (active) setQrSrc('');
      });
    return () => {
      active = false;
    };
  }, [deepLink]);

  async function copySiteUrl() {
    try {
      await navigator.clipboard.writeText(siteUrl);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2500);
    } catch {
      setCopied(false);
    }
  }

  return (
    <WorkspaceDialog
      action={compact ? 'QR code' : 'Show QR code'}
      title="Connect YERH Learning in the Moodle App"
      renderTrigger={(open) => (
        <button type="button" className="button button-outline" onClick={open}>
          <QrCode size={15} aria-hidden="true" />
          <span>{compact ? 'QR code' : 'Show QR code'}</span>
        </button>
      )}
    >
      {() => (
        <div className="moodle-app-qr-layout">
          <div className="moodle-app-qr-col">
            <div className="moodle-app-qr-frame">
              {qrSrc ? (
                <img
                  src={qrSrc}
                  width={210}
                  height={210}
                  alt={`QR code to connect Moodle App to ${siteUrl}`}
                />
              ) : (
                <span className="source-note">Preparing QR code…</span>
              )}
            </div>
            <p className="source-note moodle-app-qr-caption">
              Scan with your phone camera or inside the Moodle App
            </p>
          </div>

          <div className="moodle-app-qr-details">
            <div className="moodle-app-url-row">
              <code>{siteUrl}</code>
              <button type="button" className="button button-outline" onClick={copySiteUrl}>
                {copied ? (
                  <>
                    <Check size={14} aria-hidden="true" />
                    <span>Copied</span>
                  </>
                ) : (
                  <>
                    <Copy size={14} aria-hidden="true" />
                    <span>Copy site URL</span>
                  </>
                )}
              </button>
            </div>

            <a className="button button-gold" href={appHref}>
              <Smartphone size={16} aria-hidden="true" />
              <span>Open in Moodle App</span>
            </a>

            <ol className="moodle-app-steps">
              <li>Install the official Moodle App on Android or iPhone.</li>
              <li>
                Tap <strong>Open in Moodle App</strong>, scan this QR code, or paste{' '}
                <code>{siteUrl}</code> when asked for <em>Your site</em>.
              </li>
              <li>
                Choose <strong>Continue from YERH Hub</strong>,{' '}
                <strong>Continue with Google</strong>, or sign in with your YERH email and password.
              </li>
            </ol>

            <div className="moodle-app-stores">
              <a className="text-link" href={ANDROID_APP_URL} target="_blank" rel="noreferrer">
                Google Play <ExternalLink size={13} aria-hidden="true" />
              </a>
              <a className="text-link" href={IOS_APP_URL} target="_blank" rel="noreferrer">
                App Store <ExternalLink size={13} aria-hidden="true" />
              </a>
            </div>
          </div>
        </div>
      )}
    </WorkspaceDialog>
  );
}

export function MoodleAppConnect({
  variant = 'banner',
  siteUrl = DEFAULT_MOODLE_URL,
}: {
  variant?: 'banner' | 'compact';
  siteUrl?: string;
}) {
  const session = useLaravelSession();
  const [copiedInline, setCopiedInline] = useState(false);
  const normalizedUrl = siteUrl.replace(/\/+$/, '') || DEFAULT_MOODLE_URL;
  const deepLink = moodleAppDeepLink(normalizedUrl);
  const appHref = session?.profile?.email_verified
    ? learningRepository.moodleLaunchUrl({ dest: 'app' })
    : deepLink;

  async function copyInlineUrl() {
    try {
      await navigator.clipboard.writeText(normalizedUrl);
      setCopiedInline(true);
      window.setTimeout(() => setCopiedInline(false), 2500);
    } catch {
      setCopiedInline(false);
    }
  }

  if (variant === 'compact') {
    return (
      <div className="moodle-app-compact">
        <span className="source-note">
          Prefer learning on your phone? Site URL: <code>{normalizedUrl}</code>
        </span>
        <div className="moodle-app-compact-actions">
          <a className="button button-gold" href={appHref}>
            <Smartphone size={15} aria-hidden="true" />
            <span>Open in Moodle App</span>
          </a>
          <button type="button" className="button button-outline" onClick={copyInlineUrl}>
            {copiedInline ? (
              <>
                <Check size={14} aria-hidden="true" />
                <span>Copied</span>
              </>
            ) : (
              <>
                <Copy size={14} aria-hidden="true" />
                <span>Copy URL</span>
              </>
            )}
          </button>
          <MoodleAppQrDialog siteUrl={normalizedUrl} appHref={appHref} compact />
        </div>
      </div>
    );
  }

  return (
    <section className="learning-mobile-banner" aria-labelledby="moodle-app-connect-title">
      <div className="learning-pathway-info">
        <div className="learning-pathway-head">
          <span className="learning-mobile-icon" aria-hidden="true">
            <Smartphone size={18} />
          </span>
          <div>
            <p className="eyebrow">Mobile learning</p>
            <h2 id="moodle-app-connect-title">Learn on the Moodle App</h2>
          </div>
        </div>
        <p className="learning-pathway-copy">
          Open directly in the official Moodle App, or paste <code>{normalizedUrl}</code> when the
          app asks for <em>Your site</em>.
        </p>
      </div>
      <div className="learning-mobile-actions">
        <a className="button button-gold" href={appHref}>
          <Smartphone size={15} aria-hidden="true" />
          <span>Open in Moodle App</span>
        </a>
        <button type="button" className="button button-outline" onClick={copyInlineUrl}>
          {copiedInline ? (
            <>
              <Check size={14} aria-hidden="true" />
              <span>Copied URL</span>
            </>
          ) : (
            <>
              <Copy size={14} aria-hidden="true" />
              <span>Copy site URL</span>
            </>
          )}
        </button>
        <MoodleAppQrDialog siteUrl={normalizedUrl} appHref={appHref} />
      </div>
    </section>
  );
}
