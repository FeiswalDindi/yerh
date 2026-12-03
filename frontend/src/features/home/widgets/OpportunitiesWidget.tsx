import { useEffect, useState } from 'react';
import { ArrowRight, Briefcase } from 'lucide-react';
import { Link } from 'react-router-dom';
import { laravelModeEnabled } from '../../../config/laravel';
import {
  engagementRepository,
  type OpportunityRecord,
} from '../../../services/laravel-engagement-repository';
import { OpportunityCardView } from '../../platform/server/OpportunityCardView';

export function OpportunitiesWidget() {
  const [items, setItems] = useState<OpportunityRecord[] | null>(null);

  useEffect(() => {
    if (!laravelModeEnabled) return;
    const controller = new AbortController();
    void engagementRepository
      .opportunitiesByPlacement('homepage_sidebar', controller.signal)
      .then((list) => {
        if (!controller.signal.aborted) {
          const published = [...list]
            .filter((item) => item.status === 'published')
            .sort((a, b) => (a.open === b.open ? b.id - a.id : a.open ? -1 : 1));
          setItems(published.slice(0, 3));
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

  return (
    <section
      className="sidebar-widget widget-opportunities"
      aria-labelledby="sidebar-opportunities-heading"
    >
      <div className="sidebar-opportunities-head">
        <h3 id="sidebar-opportunities-heading">
          <Briefcase size={15} aria-hidden="true" /> Open Opportunities
        </h3>
        <Link to="/opportunities" className="text-link">
          See all <ArrowRight size={13} aria-hidden="true" />
        </Link>
      </div>
      <div className="sidebar-opportunities-list">
        {items.map((item) => (
          <OpportunityCardView key={item.id} item={item} compact />
        ))}
      </div>
    </section>
  );
}
