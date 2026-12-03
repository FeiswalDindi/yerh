import type { ReactNode } from 'react';
import { NewsWidget } from './widgets/NewsWidget';
import { OpportunitiesWidget } from './widgets/OpportunitiesWidget';
import { LinksWidget } from './widgets/LinksWidget';
import { AdvertisementWidget } from './widgets/AdvertisementWidget';
import { PartnersWidget } from './widgets/PartnersWidget';
import { StatisticsWidget } from './widgets/StatisticsWidget';
import { SocialsWidget } from './widgets/SocialsWidget';
import { useCatalog } from '../../app/useCatalog';
import { normalizeHomeSidebarOrder, type HomeSidebarWidgetKey } from '../../domain/site';

export function HomeSidebar() {
  const { site } = useCatalog();
  const order = normalizeHomeSidebarOrder(site.homeSidebarOrder);

  const widgets: Record<HomeSidebarWidgetKey, ReactNode> = {
    news: site.homeSections.blogs !== false ? <NewsWidget key="news" /> : null,
    opportunities:
      site.homeSections.opportunitiesSidebar !== false ? (
        <OpportunitiesWidget key="opportunities" />
      ) : null,
    links: site.homeSections.links !== false ? <LinksWidget key="links" /> : null,
    advertisement:
      site.homeSections.advertisement !== false ? (
        <AdvertisementWidget key="advertisement" />
      ) : null,
    partners: site.homeSections.partners !== false ? <PartnersWidget key="partners" /> : null,
    statistics:
      site.homeSections.statistics !== false ? <StatisticsWidget key="statistics" /> : null,
    socials: site.homeSections.socials !== false ? <SocialsWidget key="socials" /> : null,
  };

  return (
    <aside className="home-sidebar" aria-label="Sidebar widgets">
      {order.map((key) => widgets[key])}
    </aside>
  );
}
