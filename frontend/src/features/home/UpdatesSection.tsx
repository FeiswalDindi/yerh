import { useState } from 'react';
import { FileText } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCatalog } from '../../app/useCatalog';
import { contentPath, detectDocumentBadge } from '../../domain/content';

function formatPublishedDate(raw: string): string {
  const parsed = new Date(raw.includes('T') ? raw : `${raw}T12:00:00`);
  if (Number.isNaN(parsed.getTime())) return '';
  return parsed.toLocaleDateString('en-KE', { dateStyle: 'long' });
}

export function UpdatesSection() {
  const { items, homepage } = useCatalog();
  const [showAllUpdates, setShowAllUpdates] = useState(false);

  const allReports = items.filter((item) => item.kind === 'publication');
  const byId = new Map(allReports.map((item) => [item.id, item]));
  const configuredFeatured = (homepage.featuredPublications ?? [])
    .map((id) => byId.get(id))
    .filter((item): item is NonNullable<typeof item> => Boolean(item));
  const featuredIdSet = new Set(configuredFeatured.map((item) => item.id));
  const orderedReports =
    configuredFeatured.length > 0
      ? [...configuredFeatured, ...allReports.filter((item) => !featuredIdSet.has(item.id))]
      : allReports;

  const initialCount = Math.max(
    1,
    Math.min(
      12,
      Number(homepage.publicationsInitialCount) ||
        (configuredFeatured.length > 0 ? Math.min(configuredFeatured.length, 4) : 2),
    ),
  );
  const displayedReports = showAllUpdates ? orderedReports : orderedReports.slice(0, initialCount);

  const sectionTitle = homepage.publicationsTitle?.trim() || 'Updates';
  const sectionSubtitle = homepage.publicationsSubtitle?.trim() || '';
  const defaultBadge = homepage.publicationsBadge?.trim() || 'Publications';

  return (
    <section className="home-section updates-section" aria-labelledby="updates-title">
      <h2 id="updates-title" className="home-section-title">
        {sectionTitle}
      </h2>
      {sectionSubtitle && (
        <p className="home-section-subtitle" style={{ textAlign: 'center', marginTop: '-8px' }}>
          {sectionSubtitle}
        </p>
      )}

      {displayedReports.length > 0 ? (
        <div className="updates-card-grid">
          {displayedReports.map((report) => {
            const firstDoc = report.downloads?.[0];
            const docBadge = firstDoc ? detectDocumentBadge(firstDoc) : '';
            const formattedDate = report.publishedAt ? formatPublishedDate(report.publishedAt) : '';
            return (
              <article key={report.id} className="update-item-card">
                <div className="update-card-top">
                  <div className="update-badge-pill">{report.category || defaultBadge}</div>
                  {firstDoc && (
                    <span className="update-doc-pill">
                      <FileText size={12} aria-hidden="true" />
                      {report.downloads.length > 1
                        ? `${report.downloads.length} docs`
                        : `${docBadge} preview`}
                    </span>
                  )}
                </div>
                {formattedDate && (
                  <time className="update-date" dateTime={report.publishedAt ?? undefined}>
                    {formattedDate}
                  </time>
                )}
                <h3 className="update-title">
                  <Link to={contentPath(report)}>{report.title}</Link>
                </h3>
                {report.excerpt && <p className="update-excerpt">{report.excerpt}</p>}
                {report.commentCount !== undefined && (
                  <div className="update-comments-count">{report.commentCount} comments</div>
                )}
                <Link to={contentPath(report)} className="update-read-more-btn">
                  {firstDoc ? 'Read & Preview' : 'Read More'}
                </Link>
              </article>
            );
          })}
        </div>
      ) : (
        <p className="source-note" style={{ textAlign: 'center' }}>
          No publications have been published yet.
        </p>
      )}

      <div className="updates-actions-row">
        {!showAllUpdates && orderedReports.length > initialCount && (
          <button
            type="button"
            className="button button-gold"
            onClick={() => setShowAllUpdates(true)}
          >
            Load More
          </button>
        )}
        <Link to="/publications" className="button button-navy-outline">
          See All
        </Link>
      </div>
    </section>
  );
}
