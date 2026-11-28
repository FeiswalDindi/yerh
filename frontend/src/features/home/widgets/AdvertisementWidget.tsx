import { ArrowUpRight } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCatalog } from '../../../app/useCatalog';
import { SmartImage } from '../../../shared/SmartImage';

export function AdvertisementWidget() {
  const { sidebar } = useCatalog();
  const activeAds = sidebar.advertisements.filter((ad) => !ad.archived && ad.title.trim());

  if (!activeAds.length) return null;

  return (
    <section className="sidebar-widget widget-advertisement" aria-label="Featured promotions">
      <div className="home-ad-stack">
        {activeAds.map((ad) => {
          const href = (ad.href ?? '').trim() || '/learn';
          const isExternal = /^https?:\/\//i.test(href) || Boolean(ad.openInNewTab);
          const badge = ad.badge?.trim() || 'Hub promotion';
          return (
            <article className="home-ad-card" key={ad.id}>
              {ad.image && (
                <div className="home-ad-media">
                  <SmartImage src={ad.image} alt={ad.imageAlt || ad.title} targetWidth={420} />
                </div>
              )}
              <div className="home-ad-body">
                <span className="home-ad-badge">{badge}</span>
                <h3 className="home-ad-title">{ad.title}</h3>
                {ad.text?.trim() && <p className="home-ad-text">{ad.text}</p>}
                {ad.action?.trim() &&
                  (isExternal ? (
                    <a
                      className="button button-gold home-ad-cta"
                      href={href}
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      <span>{ad.action}</span>
                      <ArrowUpRight size={15} aria-hidden="true" />
                    </a>
                  ) : (
                    <Link className="button button-gold home-ad-cta" to={href}>
                      <span>{ad.action}</span>
                      <ArrowUpRight size={15} aria-hidden="true" />
                    </Link>
                  ))}
              </div>
            </article>
          );
        })}
      </div>
    </section>
  );
}
