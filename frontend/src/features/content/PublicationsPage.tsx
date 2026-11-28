import { Link } from 'react-router-dom';
import { ArrowUpRight, BookOpen, FileText, Users } from 'lucide-react';
import { useCatalog } from '../../app/useCatalog';
import { PageIntro } from '../../shared/PageIntro';
import { SectionHeading } from '../../shared/SectionHeading';
import { usePageTitle } from '../../shared/usePageTitle';
import { lookupManagedPage } from '../platform/server/cms/cms-page-registry';
import { ContentCard } from './ContentCard';

export function PublicationsPage() {
  const { items, homepage, site } = useCatalog();
  usePageTitle('Publications');

  const cmsPage = lookupManagedPage(site.pages, '/publications');
  const allReports = items.filter((i) => i.kind === 'publication');
  const byId = new Map(allReports.map((i) => [i.id, i]));
  const featuredReports = (homepage.featuredPublications ?? [])
    .map((id) => byId.get(id))
    .filter((item): item is NonNullable<typeof item> => Boolean(item));
  const featuredIds = new Set(featuredReports.map((i) => i.id));
  const orderedReports = [
    ...featuredReports,
    ...allReports.filter((i) => !featuredIds.has(i.id)),
  ].slice(0, 6);

  return (
    <>
      <PageIntro
        eyebrow="Publications"
        title="Stories, ideas, and knowledge to build on."
        description="Your home for success stories, blogs, research, and reports from the YERH community."
      />
      <section className="container section">
        <div className="collection-grid">
          {[
            {
              title: 'Success Stories',
              kind: 'story',
              href: '/publications/stories',
              icon: Users,
              text: 'Meet the people behind the possibilities.',
            },
            {
              title: 'Blogs',
              kind: 'article',
              href: '/publications/blogs',
              icon: BookOpen,
              text: 'All news, insights, and practical perspectives.',
            },
            {
              title: 'Reports & Briefs',
              kind: 'publication',
              href: '/publications/reports',
              icon: FileText,
              text: 'Research, advocacy, and project impact with inline document previews.',
            },
          ].map(({ title, kind, href, icon: Icon, text }) => (
            <Link className="collection-card" key={href} to={href}>
              <Icon size={30} />
              <span className="eyebrow">
                {items.filter((i) => i.kind === kind).length} in the collection
              </span>
              <h2>{title}</h2>
              <p>{text}</p>
              <ArrowUpRight size={22} />
            </Link>
          ))}
        </div>

        {cmsPage && cmsPage.sections.length > 0 && (
          <div className="section">
            <div className="cms-managed-sections" style={{ display: 'grid', gap: '1.25rem' }}>
              {cmsPage.sections.map((section, idx) => (
                <article className="profile-panel" key={idx}>
                  <h2>{section.title}</h2>
                  <p style={{ whiteSpace: 'pre-line' }}>{section.body}</p>
                </article>
              ))}
            </div>
          </div>
        )}

        {orderedReports.length > 0 && (
          <div className="section">
            <SectionHeading
              title={homepage.publicationsTitle?.trim() || 'Publications & Reports'}
              link="/publications/reports"
              label="All reports & briefs"
            />
            <div className="content-grid">
              {orderedReports.map((item) => (
                <ContentCard key={item.id} item={item} />
              ))}
            </div>
          </div>
        )}

        <div className="section">
          <SectionHeading title="Explore the blogs" link="/publications/blogs" label="All blogs" />
          <div className="content-grid">
            {items
              .filter((i) => i.kind === 'article')
              .slice(0, 3)
              .map((item) => (
                <ContentCard key={item.id} item={item} />
              ))}
          </div>
        </div>
      </section>
    </>
  );
}
