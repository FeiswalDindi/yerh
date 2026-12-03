import { ArrowUpRight, Award, CalendarDays, MapPin } from 'lucide-react';
import { Link } from 'react-router-dom';
import {
  engagementRepository,
  type OpportunityRecord,
} from '../../../services/laravel-engagement-repository';
import { SmartImage } from '../../../shared/SmartImage';

export const opportunityDetailPath = (slug: string, dashboard = false) =>
  (dashboard ? '/dashboard/opportunities/' : '/opportunities/') + encodeURIComponent(slug);

export const formatOpportunityDeadline = (item: Pick<OpportunityRecord, 'deadline'>) =>
  item.deadline ? item.deadline.replace('T', ' ') + ' EAT' : 'Rolling';

export const formatOpportunityShortDeadline = (item: Pick<OpportunityRecord, 'deadline'>) => {
  if (!item.deadline) return 'Rolling deadline';
  const parsed = Date.parse(item.deadline + '+03:00');
  if (!Number.isFinite(parsed)) return item.deadline.slice(0, 10);
  return new Date(parsed).toLocaleDateString('en-KE', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Africa/Nairobi',
  });
};

export const formatOpportunityMode = (mode?: string | null) =>
  mode === 'in_person'
    ? 'In person'
    : mode === 'hybrid'
      ? 'Hybrid'
      : mode === 'online'
        ? 'Online'
        : '';

export const opportunityPublicStatus = (
  item: Pick<OpportunityRecord, 'open' | 'opens_at' | 'status'>,
) => {
  if (item.status === 'closed') return 'Closed';
  if (item.open) return 'Open';
  if (item.opens_at && Date.parse(item.opens_at + '+03:00') > Date.now()) {
    return 'Opening soon';
  }
  return 'Closed';
};

export function OpportunityCardView({
  item,
  dashboard = false,
  compact = false,
  previewOnly = false,
}: {
  item: OpportunityRecord;
  dashboard?: boolean;
  compact?: boolean;
  previewOnly?: boolean;
}) {
  const path = opportunityDetailPath(item.slug, dashboard);
  const stateLabel = opportunityPublicStatus(item);
  const closed = stateLabel === 'Closed';
  const modeLabel = formatOpportunityMode(item.mode);
  const excerpt = (item.summary || item.description || '').trim();

  function trackClick() {
    if (!previewOnly && item.slug) {
      void engagementRepository.trackOpportunity(item.slug, 'card_click');
    }
  }

  const cardInner = (
    <>
      {!compact && (
        <div className="opportunity-card-media">
          <SmartImage
            src={item.image || '/media/be-part-of-the-team-3382b8d1.webp'}
            alt={item.title}
            targetWidth={640}
          />
          {item.award_value && (
            <span className="opportunity-award-badge">
              <Award size={12} aria-hidden="true" />
              {item.award_value}
            </span>
          )}
        </div>
      )}
      <div className="opportunity-card-body">
        <div className="tag-list">
          <span
            className={
              stateLabel === 'Open'
                ? 'opportunity-pill-open'
                : stateLabel === 'Opening soon'
                  ? 'opportunity-pill-soon'
                  : 'opportunity-pill-closed'
            }
          >
            {stateLabel}
          </span>
          <span>{item.sector || 'General'}</span>
          <span>{item.category}</span>
          {compact && item.award_value && (
            <span className="opportunity-pill-award">{item.award_value}</span>
          )}
        </div>

        <p className="eyebrow">{item.organiser}</p>
        <h3 className="opportunity-card-title">{item.title}</h3>
        {excerpt && <p className="opportunity-summary">{excerpt}</p>}

        <div className="opportunity-meta">
          <span>
            <CalendarDays size={13} aria-hidden="true" />
            {formatOpportunityShortDeadline(item)}
          </span>
          {(modeLabel || item.location) && (
            <span>
              <MapPin size={13} aria-hidden="true" />
              {[modeLabel, item.location].filter(Boolean).join(' · ')}
            </span>
          )}
        </div>

        <span className="text-link opportunity-card-cta">
          {closed ? 'View details' : 'View & apply'} <ArrowUpRight size={14} aria-hidden="true" />
        </span>
      </div>
    </>
  );

  if (previewOnly) {
    return (
      <article
        className={`benefit-card opportunity-card-item${compact ? ' is-compact' : ''}${item.featured ? ' benefit-featured' : ''}${closed ? ' is-closed' : ''}`}
      >
        {cardInner}
      </article>
    );
  }

  return (
    <Link
      to={path}
      onClick={trackClick}
      className={`benefit-card opportunity-card-item opportunity-card-link${compact ? ' is-compact' : ''}${item.featured ? ' benefit-featured' : ''}${closed ? ' is-closed' : ''}`}
    >
      {cardInner}
    </Link>
  );
}
