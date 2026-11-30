import { ChevronRight, Home, RefreshCw } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import { useContext, useEffect } from 'react';
import {
  BreadcrumbPageContext,
  BreadcrumbRegistrationContext,
  type BreadcrumbLink,
} from './BreadcrumbProvider';

export function Breadcrumb({ current, parents }: { current: string; parents?: BreadcrumbLink[] }) {
  const register = useContext(BreadcrumbRegistrationContext);
  useEffect(() => register?.({ label: current, parents }), [register, current, parents]);
  return register ? null : <BreadcrumbTrail current={current} parents={parents} />;
}

export function BreadcrumbBar({
  home,
  onRefresh,
  refreshing = false,
}: {
  home?: string;
  onRefresh?: () => void;
  refreshing?: boolean;
} = {}) {
  const page = useContext(BreadcrumbPageContext);
  const current = page?.details?.label ?? page?.title;
  if (!page || !current || page.pathname === '/') return null;
  return (
    <BreadcrumbTrail
      current={current}
      home={home}
      parents={page.previous ? [page.previous] : page.details?.parents}
      onRefresh={onRefresh}
      refreshing={refreshing}
    />
  );
}

export function BreadcrumbTrail({
  current,
  home,
  parents = [],
  onRefresh,
  refreshing = false,
}: {
  current: string;
  home?: string;
  parents?: BreadcrumbLink[];
  onRefresh?: () => void;
  refreshing?: boolean;
}) {
  const { pathname } = useLocation();
  const homeHref =
    home ?? (pathname === '/dashboard' || pathname.startsWith('/dashboard/') ? '/dashboard' : '/');
  return (
    <nav className="breadcrumb" aria-label="Breadcrumb">
      <div className="container breadcrumb-bar-inner">
        <ol>
          <li>
            <Link className="breadcrumb-home" to={homeHref} aria-label="Home" title="Home">
              <Home size={40} strokeWidth={1.85} aria-hidden="true" />
              <span className="sr-only">Home</span>
            </Link>
          </li>
          {parents
            .filter(({ to }) => to !== homeHref)
            .map(({ label, to }) => (
              <li key={to}>
                <ChevronRight size={14} aria-hidden="true" />
                <Link to={to} title={label}>
                  <span className="breadcrumb-label">{label}</span>
                </Link>
              </li>
            ))}
          <li>
            <ChevronRight size={14} aria-hidden="true" />
            <span className="breadcrumb-label" aria-current="page" title={current}>
              {current}
            </span>
          </li>
        </ol>
        {onRefresh && (
          <button
            type="button"
            className={`breadcrumb-refresh-btn${refreshing ? ' is-refreshing' : ''}`}
            disabled={refreshing}
            aria-busy={refreshing || undefined}
            aria-label="Refresh page data"
            title="Refresh page data"
            onClick={onRefresh}
          >
            <RefreshCw size={15} strokeWidth={2.1} aria-hidden="true" />
            <span>{refreshing ? 'Refreshing' : 'Refresh'}</span>
          </button>
        )}
      </div>
    </nav>
  );
}
