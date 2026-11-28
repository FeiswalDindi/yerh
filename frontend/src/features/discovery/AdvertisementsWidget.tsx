import { ArrowUpRight, Megaphone } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCatalog } from '../../app/useCatalog';
import { SmartImage } from '../../shared/SmartImage';

export function AdvertisementsWidget() {
  const { sidebar } = useCatalog();
  const activeAds = sidebar.advertisements.filter((ad) => !ad.archived && ad.title.trim());
  if (!activeAds.length) return null;

  return (
    <section className="discovery-widget" aria-label="Advertisements">
      <h2>
        <span aria-hidden="true">
          <Megaphone size={18} />
        </span>
        Advertisements
      </h2>
      {activeAds.map((ad) => {
        const href = (ad.href ?? '').trim() || '/learn';
        const isExternal = /^https?:\/\//i.test(href) || Boolean(ad.openInNewTab);
        return (
          <div className="discovery-ad" key={ad.id}>
            {ad.image && (
              <SmartImage src={ad.image} alt={ad.imageAlt} targetWidth={320} sizes="120px" />
            )}
            <div>
              <span className="discovery-category">{ad.badge?.trim() || 'Hub promotion'}</span>
              <h3>{ad.title}</h3>
              <p>{ad.text}</p>
              {isExternal ? (
                <a
                  className="button button-gold"
                  href={href}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {ad.action}
                  <ArrowUpRight size={15} aria-hidden="true" />
                </a>
              ) : (
                <Link className="button button-gold" to={href}>
                  {ad.action}
                  <ArrowUpRight size={15} aria-hidden="true" />
                </Link>
              )}
            </div>
          </div>
        );
      })}
    </section>
  );
}
