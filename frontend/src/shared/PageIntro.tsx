import { useLocation } from 'react-router-dom';
import type { ReactNode } from 'react';
import { useCatalog } from '../app/useCatalog';
import type { HeroOverlayStyle } from '../domain/site';
import { lookupManagedPage } from '../features/platform/server/cms/cms-page-registry';
import { Breadcrumb } from './Breadcrumb';
import { SmartImage } from './SmartImage';
export function PageIntro({
  eyebrow,
  title,
  description,
  className,
  media,
  heroImage: heroImageProp,
  heroImageAlt: heroImageAltProp,
  heroOverlay: heroOverlayProp,
}: {
  eyebrow: string;
  title: string;
  description: string;
  className?: string;
  media?: ReactNode;
  heroImage?: string | null;
  heroImageAlt?: string;
  heroOverlay?: HeroOverlayStyle;
}) {
  const { site } = useCatalog();
  const { pathname } = useLocation();
  const override = lookupManagedPage(site.pages, pathname);
  title = override?.title ?? title;
  description = override?.description ?? description;
  if (override?.showHero === false) {
    return (
      <>
        <Breadcrumb current={override.eyebrow || eyebrow} />
        <h1 className="sr-only">{title}</h1>
      </>
    );
  }
  const heroImage = override?.heroImage?.trim() || heroImageProp?.trim() || '';
  const heroImageAlt = override?.heroImageAlt?.trim() || heroImageAltProp?.trim() || '';
  const heroOverlay = override?.heroOverlay ?? heroOverlayProp ?? 'navy';
  const classes = [
    'page-intro',
    className,
    heroImage ? `has-hero-image hero-overlay-${heroOverlay}` : '',
  ]
    .filter(Boolean)
    .join(' ');
  return (
    <header className={classes}>
      {heroImage ? (
        <div className="page-intro-media" aria-hidden="true">
          <SmartImage
            src={heroImage}
            alt={heroImageAlt}
            priority
            targetWidth={1200}
            responsiveWidths={[480, 800, 1200]}
            sizes="100vw"
          />
          <div className="page-intro-scrim" />
        </div>
      ) : (
        media
      )}
      <div className="container">
        <Breadcrumb current={override?.eyebrow ?? eyebrow} />
        <h1>{title}</h1>
        <p className="intro-description">{description}</p>
      </div>
    </header>
  );
}
