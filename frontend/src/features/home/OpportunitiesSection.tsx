import { useEffect, useState } from 'react';
import { ArrowRight } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCatalog } from '../../app/useCatalog';
import { laravelModeEnabled } from '../../config/laravel';
import {
  engagementRepository,
  type OpportunityRecord,
} from '../../services/laravel-engagement-repository';
import { OpportunityCardView } from '../platform/server/OpportunityCardView';

function rankHomepageOpportunities(list: OpportunityRecord[]): OpportunityRecord[] {
  return [...list]
    .filter((item) => item.status === 'published')
    .sort((a, b) => {
      if (a.open !== b.open) return a.open ? -1 : 1;
      if (a.featured !== b.featured) return a.featured ? -1 : 1;
      return b.id - a.id;
    });
}

export function OpportunitiesSection() {
  const { homepage } = useCatalog();
  const [items, setItems] = useState<OpportunityRecord[] | null>(null);

  useEffect(() => {
    if (!laravelModeEnabled) return;
    const controller = new AbortController();
    void engagementRepository
      .opportunitiesByPlacement('homepage', controller.signal)
      .then(async (list) => {
        const ranked = rankHomepageOpportunities(list);
        if (ranked.length > 0) {
          if (!controller.signal.aborted) setItems(ranked);
          return;
        }
        const fallback = await engagementRepository.opportunities(controller.signal);
        if (!controller.signal.aborted) {
          setItems(rankHomepageOpportunities(fallback));
        }
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setItems([]);
        }
      });
    return () => controller.abort();
  }, []);

  if (!laravelModeEnabled || items === null) {
    return null;
  }

  const limit = Math.max(1, Math.min(8, Number(homepage.opportunitiesInitialCount) || 3));
  const displayed = items.slice(0, limit);
  const title = homepage.opportunitiesTitle?.trim() || 'Featured Opportunities';
  const subtitle =
    homepage.opportunitiesSubtitle?.trim() ||
    'Grants, seed funds, fellowships, and market-access calls open to Kenyan youth builders.';

  return (
    <section
      className="home-section home-opportunities-section"
      aria-labelledby="home-opportunities-title"
    >
      <h2 id="home-opportunities-title" className="home-section-title">
        {title}
      </h2>
      {subtitle && (
        <p className="home-section-subtitle" style={{ textAlign: 'center', marginTop: '-8px' }}>
          {subtitle}
        </p>
      )}

      {displayed.length > 0 ? (
        <div
          className={
            displayed.length === 1
              ? 'benefit-grid home-opportunities-grid home-opportunities-grid--single'
              : 'benefit-grid home-opportunities-grid'
          }
        >
          {displayed.map((item) => (
            <OpportunityCardView key={item.id} item={item} />
          ))}
        </div>
      ) : (
        <div className="home-section-empty">
          <p>
            New grants, fellowships, and funding calls will appear here as soon as they are
            published.
          </p>
        </div>
      )}

      <div className="updates-actions-row">
        <Link to="/opportunities" className="button button-navy-outline">
          Explore All Opportunities <ArrowRight size={15} aria-hidden="true" />
        </Link>
      </div>
    </section>
  );
}
