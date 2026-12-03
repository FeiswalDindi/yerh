import { useEffect, useRef, useState, type ReactNode } from 'react';
import type { Catalog } from '../domain/content';
import { localContentRepository, type ContentRepository } from '../services/content-repository';
import { laravelContentRepository } from '../services/laravel-content-repository';
import { resolveMediaUrl } from '../shared/mediaUrl';

import { ContentContext } from './useCatalog';
import { SiteLoader } from '../shared/SiteLoader';

const CATALOG_CACHE_KEY = 'yerh.catalog.cache.v1';
const VISIBILITY_REFRESH_COOLDOWN_MS = 180_000;

function clearStaleCatalogCache(): void {
  try {
    if (typeof sessionStorage !== 'undefined') {
      sessionStorage.removeItem(CATALOG_CACHE_KEY);
    }
  } catch {
    // Ignore storage errors.
  }
}

function readCachedCatalog(): Catalog | null {
  try {
    if (typeof sessionStorage === 'undefined') return null;
    const raw = sessionStorage.getItem(CATALOG_CACHE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw) as { savedAt?: number; data?: Catalog };
    if (!parsed?.data || !parsed.savedAt || Date.now() - parsed.savedAt > 15 * 60_000) {
      return null;
    }
    return parsed.data;
  } catch {
    return null;
  }
}

function writeCachedCatalog(data: Catalog): void {
  try {
    if (typeof sessionStorage === 'undefined') return;
    sessionStorage.setItem(CATALOG_CACHE_KEY, JSON.stringify({ savedAt: Date.now(), data }));
  } catch {
    // Ignore storage quota errors.
  }
}

function warmHeroImages(catalog: Catalog): void {
  if (typeof window === 'undefined' || typeof Image === 'undefined') return;
  const urls = new Set<string>();
  for (const slide of catalog.homepage.slides ?? []) {
    if (slide && !slide.archived && slide.image) {
      const resolved = resolveMediaUrl(slide.image, { width: 1200 });
      if (resolved) urls.add(resolved);
    }
  }
  const pages = catalog.site.pages;
  if (pages && typeof pages === 'object') {
    for (const entry of Object.values(pages)) {
      if (entry && typeof entry === 'object' && 'heroImage' in entry && entry.heroImage) {
        const resolved = resolveMediaUrl(String(entry.heroImage), { width: 1200 });
        if (resolved) urls.add(resolved);
      }
    }
  }
  const list = [...urls].slice(0, 12);
  if (list.length === 0) return;

  const prefetch = () => {
    for (const url of list) {
      const img = new Image();
      img.decoding = 'async';
      img.src = url;
    }
  };
  if ('requestIdleCallback' in window) {
    window.requestIdleCallback(prefetch, { timeout: 1500 });
  } else {
    setTimeout(prefetch, 250);
  }
}

export function ContentProvider({
  children,
  repository = localContentRepository,
}: {
  children: ReactNode;
  repository?: ContentRepository;
}) {
  // Only pre-hydrate from sessionStorage for static demo fixtures.
  // In live Laravel mode, always wait for the live CMS payload on full reload so
  // sections hidden in Visual CMS Studio never flash briefly before disappearing.
  const isLiveCmsRepo = repository === laravelContentRepository;
  const usesCacheableRepo = repository === localContentRepository;
  const [catalog, setCatalog] = useState<Catalog | null>(() => {
    if (isLiveCmsRepo) {
      clearStaleCatalogCache();
      return null;
    }
    return usesCacheableRepo ? readCachedCatalog() : null;
  });
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);
  const lastFetchedRef = useRef<number>(0);

  useEffect(() => {
    const refresh = () => setAttempt((value) => value + 1);
    const onStorage = (event: StorageEvent) => {
      if (event.key === 'yerh.cms.updated_at') refresh();
    };
    const onVisible = () => {
      if (
        document.visibilityState === 'visible' &&
        Date.now() - lastFetchedRef.current > VISIBILITY_REFRESH_COOLDOWN_MS
      ) {
        refresh();
      }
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
        if (!controller.signal.aborted) {
          lastFetchedRef.current = Date.now();
          setCatalog(data);
          if (usesCacheableRepo) writeCachedCatalog(data);
          warmHeroImages(data);
        }
      })
      .catch(() => {
        if (!controller.signal.aborted && !catalog) setFailed(true);
      });
    return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [repository, attempt, usesCacheableRepo]);

  if (failed && !catalog)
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
