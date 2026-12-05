import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowUpRight, ChevronDown, Loader2, LogOut } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import { useLaravelSession } from '../../../app/useLaravelSession';
import { Header } from '../../../layout/Header';
import { BreadcrumbTrail } from '../../../shared/Breadcrumb';
import { CloseButton } from '../../../shared/CloseButton';
import { CookieConsentModal } from '../../privacy/CookieConsentModal';
import { LaravelNotificationsLink } from '../../accounts/LaravelNotifications';
import '../../dashboard/dashboard.css';

export type NavigationGroup = { label: string; links: { label: string; to: string }[] };

function activeRoute(pathname: string, search: string, href: string) {
  const [path, query = ''] = href.split('?');
  if (pathname.replace(/\/$/, '') !== path) return false;
  const params = new URLSearchParams(search);
  return [...new URLSearchParams(query)].every(([key, value]) => params.get(key) === value);
}

function readCollapsedGroups(storageKey: string): Record<string, boolean> {
  try {
    const raw = window.localStorage.getItem(storageKey);
    if (!raw) return {};
    const parsed: unknown = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {};
    const result: Record<string, boolean> = {};
    for (const [key, value] of Object.entries(parsed)) {
      if (value === true) result[key] = true;
    }
    return result;
  } catch {
    return {};
  }
}

function writeCollapsedGroups(storageKey: string, state: Record<string, boolean>) {
  try {
    window.localStorage.setItem(storageKey, JSON.stringify(state));
  } catch {
    // Ignore storage quota or private-mode restrictions.
  }
}

export function LaravelDashboardFrame({
  groups,
  badges,
  title,
  role,
  accountId,
  signOut,
  children,
  record,
}: {
  groups: NavigationGroup[];
  badges: Record<string, number>;
  title: string;
  role: string;
  accountId: number;
  signOut: () => Promise<void>;
  children: ReactNode;
  record?: string;
}) {
  const { pathname, search } = useLocation();
  const session = useLaravelSession();
  const signingOut = Boolean(session?.signingOut);
  const shell = useRef<HTMLDivElement>(null);
  const drawer = useRef<HTMLDialogElement>(null);
  const main = useRef<HTMLElement>(null);
  const [open, setOpen] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const collapseStorageKey = `yerh.dashboard.sidebar.collapsed.${accountId}`;
  const [collapsedGroups, setCollapsedGroups] = useState<Record<string, boolean>>(() =>
    readCollapsedGroups(collapseStorageKey),
  );
  const lastRouteRef = useRef(`${pathname}${search}`);

  useEffect(() => {
    setCollapsedGroups(readCollapsedGroups(collapseStorageKey));
  }, [collapseStorageKey]);

  useEffect(() => {
    const routeKey = `${pathname}${search}`;
    if (lastRouteRef.current === routeKey) return;
    lastRouteRef.current = routeKey;
    const activeGroup = groups.find((group) =>
      group.links.some((link) => activeRoute(pathname, search, link.to)),
    );
    if (!activeGroup) return;
    setCollapsedGroups((current) => {
      if (!current[activeGroup.label]) return current;
      const next = { ...current };
      delete next[activeGroup.label];
      writeCollapsedGroups(collapseStorageKey, next);
      return next;
    });
  }, [pathname, search, groups, collapseStorageKey]);

  function toggleGroup(label: string) {
    setCollapsedGroups((current) => {
      const next = { ...current };
      if (next[label]) delete next[label];
      else next[label] = true;
      writeCollapsedGroups(collapseStorageKey, next);
      return next;
    });
  }

  async function handleRefresh() {
    if (refreshing) return;
    setRefreshing(true);
    window.dispatchEvent(new Event('yerh:dashboard-refresh'));
    window.dispatchEvent(new Event('yerh:workspace-updated'));
    window.dispatchEvent(new Event('yerh:editorial-updated'));
    await Promise.allSettled([
      session?.refresh(),
      new Promise<void>((resolve) => window.setTimeout(resolve, 600)),
    ]);
    setRefreshing(false);
  }

  useEffect(() => {
    drawer.current?.close();
    main.current?.scrollTo({ top: 0 });
    main.current?.focus({ preventScroll: true });
  }, [pathname, title, record]);

  useEffect(() => {
    const desktop = window.matchMedia('(min-width: 1001px)');
    const close = (event: MediaQueryListEvent) => {
      if (event.matches) drawer.current?.close();
    };
    desktop.addEventListener('change', close);
    return () => desktop.removeEventListener('change', close);
  }, []);

  useLayoutEffect(() => {
    const root = shell.current;
    const header = root?.querySelector('.dashboard-navigation-frame');
    if (!root || !header) return;
    const resize = () =>
      root.style.setProperty(
        '--dashboard-navbar-height',
        header.getBoundingClientRect().height + 'px',
      );
    resize();
    const observer = new ResizeObserver(resize);
    observer.observe(header);
    return () => observer.disconnect();
  }, []);

  function navigation(idPrefix: 'sidebar' | 'drawer') {
    return (
      <nav className="role-nav" aria-label="Dashboard navigation">
        {groups.map((group, index) => {
          const collapsed = Boolean(collapsedGroups[group.label]);
          const panelId = `${idPrefix}-nav-group-${index}`;
          const groupPending = group.links.reduce((sum, link) => sum + (badges[link.to] ?? 0), 0);
          return (
            <div className={`role-nav-group${collapsed ? ' is-collapsed' : ''}`} key={group.label}>
              <button
                type="button"
                className="role-nav-group-toggle"
                aria-expanded={!collapsed}
                aria-controls={panelId}
                onClick={() => toggleGroup(group.label)}
              >
                <span className="role-nav-group-title">{group.label}</span>
                {collapsed && groupPending > 0 && (
                  <span className="dashboard-nav-badge" aria-label={groupPending + ' pending'}>
                    {groupPending > 99 ? '99+' : groupPending}
                  </span>
                )}
                <ChevronDown size={15} className="role-nav-group-chevron" aria-hidden="true" />
              </button>
              <ul id={panelId} hidden={collapsed}>
                {group.links.map((link) => (
                  <li key={link.to}>
                    <Link
                      to={link.to}
                      aria-current={
                        activeRoute(pathname, search, link.to) &&
                        !group.links.some(
                          (other) =>
                            other.to.length > link.to.length &&
                            activeRoute(pathname, search, other.to),
                        )
                          ? 'page'
                          : undefined
                      }
                      onClick={() => drawer.current?.close()}
                    >
                      {link.label}
                      {!!badges[link.to] && (
                        <span
                          className="dashboard-nav-badge"
                          aria-label={badges[link.to] + ' pending'}
                        >
                          {badges[link.to]}
                        </span>
                      )}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          );
        })}
      </nav>
    );
  }

  return (
    <div className="dashboard-shell" ref={shell}>
      <Header
        dashboardMenu={{
          expanded: open,
          onOpen: () => {
            drawer.current?.showModal();
            setOpen(true);
          },
          notifications: <LaravelNotificationsLink key={accountId} />,
        }}
      />
      <div className="dashboard-body">
        <aside className="dashboard-sidebar">
          {navigation('sidebar')}
          <Link className="dashboard-visit" to="/">
            Visit website <ArrowUpRight size={15} aria-hidden="true" />
          </Link>
        </aside>
        <main id="main-content" className="dashboard-content" ref={main} tabIndex={-1}>
          <BreadcrumbTrail
            current={record ? 'Manage institution' : title}
            parents={
              record
                ? [{ label: 'Institution directory', to: '/dashboard/workspace?tab=institutions' }]
                : undefined
            }
            onRefresh={() => void handleRefresh()}
            refreshing={refreshing}
          />
          <div className="server-workspace-content">{children}</div>
        </main>
      </div>
      <dialog
        ref={drawer}
        id="dashboard-menu"
        className="dashboard-drawer"
        aria-labelledby="dashboard-menu-title"
        onClose={() => setOpen(false)}
        onClick={(event) => {
          if (event.target === event.currentTarget) event.currentTarget.close();
        }}
      >
        <div className="dashboard-drawer-inner">
          <header className="dashboard-drawer-header">
            <h2 id="dashboard-menu-title">{role || 'YERH Team'}</h2>
            <CloseButton
              className="icon-button"
              aria-label="Close dashboard menu"
              onClick={() => drawer.current?.close()}
            />
          </header>
          {navigation('drawer')}
          <Link className="dashboard-visit" to="/" onClick={() => drawer.current?.close()}>
            Visit website <ArrowUpRight size={15} aria-hidden="true" />
          </Link>
          <button
            className="dashboard-visit"
            type="button"
            disabled={signingOut}
            aria-busy={signingOut || undefined}
            onClick={() => {
              if (signingOut) return;
              drawer.current?.close();
              void signOut();
            }}
          >
            {signingOut ? (
              <>
                <Loader2 size={17} className="header-action-spinner" aria-hidden="true" /> Signing
                out…
              </>
            ) : (
              <>
                <LogOut size={17} aria-hidden="true" /> Sign out
              </>
            )}
          </button>
        </div>
      </dialog>
      <CookieConsentModal />
    </div>
  );
}
