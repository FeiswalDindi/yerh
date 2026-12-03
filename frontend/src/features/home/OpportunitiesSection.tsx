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

export function OpportunitiesSection() {
  const { homepage } = useCatalog();
  const [items, setItems] = useState<OpportunityRecord[] | null>(null);

  useEffect(() => {
    if (!laravelModeEnabled) return;
    const controller = new AbortController();
    void engagementRepository
      .opportunitiesByPlacement('homepage', controller.signal)
      .then((list) => {
        if (!controller.signal.aborted) {
          setItems(list.filter((item) => item.open));
        }
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setItems([]);
        }
      });
    return () => controller.abort();
  }, []);

  if (!laravelModeEnabled || !items || items.length === 0) {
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

      <div className="benefit-grid home-opportunities-grid">
        {displayed.map((item) => (
          <OpportunityCardView key={item.id} item={item} />
        ))}
      </div>

      <div className="updates-actions-row">
        <Link to="/opportunities" className="button button-navy-outline">
          Explore All Opportunities <ArrowRight size={15} aria-hidden="true" />
        </Link>
      </div>
    </section>
  );
}
