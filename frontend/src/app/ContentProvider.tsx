import { useEffect, useState, type ReactNode } from 'react';
import type { Catalog } from '../domain/content';
import { localContentRepository, type ContentRepository } from '../services/content-repository';

import { ContentContext } from './useCatalog';
import { SiteLoader } from '../shared/SiteLoader';
export function ContentProvider({
  children,
  repository = localContentRepository,
}: {
  children: ReactNode;
  repository?: ContentRepository;
}) {
  const [catalog, setCatalog] = useState<Catalog | null>(null);
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);
  useEffect(() => {
    const refresh = () => setAttempt((value) => value + 1);
    const onStorage = (event: StorageEvent) => {
      if (event.key === 'yerh.cms.updated_at') refresh();
    };
    const onVisible = () => {
      if (document.visibilityState === 'visible') refresh();
    };
    window.addEventListener('yerh:editorial-updated', refresh);
    window.addEventListener('storage', onStorage);
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      window.removeEventListener('yerh:editorial-updated', refresh);
      window.removeEventListener('storage', onStorage);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, []);
  useEffect(() => {
    const controller = new AbortController();
    setFailed(false);
    repository
      .loadCatalog(controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setCatalog(data);
      })
      .catch(() => {
        if (!controller.signal.aborted) setFailed(true);
      });
    return () => controller.abort();
  }, [repository, attempt]);
  if (failed)
    return (
      <main className="status-page">
        <h1>We couldn’t load the hub.</h1>
        <p>Please try again.</p>
        <button className="button" onClick={() => setAttempt((n) => n + 1)}>
          Try again
        </button>
      </main>
    );
  if (!catalog) return <SiteLoader screen />;
  return <ContentContext.Provider value={catalog}>{children}</ContentContext.Provider>;
}
