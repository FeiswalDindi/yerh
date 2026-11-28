import { useContext, useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { BreadcrumbRegistrationContext } from './BreadcrumbProvider';

export interface PageSeoOptions {
  description?: string;
  keywords?: string;
  canonicalPath?: string;
  robots?: string;
}

function upsertMeta(attr: 'name' | 'property', key: string, content: string) {
  let tag = document.head.querySelector<HTMLMetaElement>(`meta[${attr}="${key}"]`);
  if (!tag) {
    tag = document.createElement('meta');
    tag.setAttribute(attr, key);
    document.head.appendChild(tag);
  }
  tag.setAttribute('content', content);
}

export function usePageTitle(title: string, seo?: PageSeoOptions) {
  const register = useContext(BreadcrumbRegistrationContext);
  const location = useLocation();
  const description = seo?.description;
  const keywords = seo?.keywords;
  const canonicalPath = seo?.canonicalPath;
  const robots = seo?.robots;

  useEffect(() => {
    const fullTitle = title.includes('YERH') ? title : `${title} | YERH`;
    document.title = fullTitle;
    register?.({ label: title }, true);

    if (typeof document === 'undefined' || typeof window === 'undefined') return;

    upsertMeta('property', 'og:title', fullTitle);
    upsertMeta('name', 'twitter:title', fullTitle);

    if (description) {
      upsertMeta('name', 'description', description);
      upsertMeta('property', 'og:description', description);
      upsertMeta('name', 'twitter:description', description);
    }
    if (keywords) {
      upsertMeta('name', 'keywords', keywords);
    }
    if (robots) {
      upsertMeta('name', 'robots', robots);
    }

    const cleanPath = (canonicalPath ?? location.pathname).replace(/\/+$/, '') || '/';
    const canonicalUrl = `${window.location.origin}${cleanPath}`;
    let canonical = document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]');
    if (!canonical) {
      canonical = document.createElement('link');
      canonical.rel = 'canonical';
      document.head.appendChild(canonical);
    }
    canonical.href = canonicalUrl;
    upsertMeta('property', 'og:url', canonicalUrl);
  }, [title, register, description, keywords, canonicalPath, robots, location.pathname]);
}
