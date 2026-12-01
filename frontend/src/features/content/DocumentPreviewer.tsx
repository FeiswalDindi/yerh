import { useEffect, useState } from 'react';
import {
  ChevronLeft,
  ChevronRight,
  Download,
  ExternalLink,
  FileSpreadsheet,
  FileText,
  Maximize2,
  Minimize2,
  Presentation,
} from 'lucide-react';
import {
  detectDocumentBadge,
  documentDownloadHref,
  extractMediaUuid,
  formatDocumentSize,
  type ContentDownload,
} from '../../domain/content';
import {
  cmsRepository,
  type CmsDocumentPreview,
  type CmsDocumentPreviewBlock,
} from '../../services/laravel-cms-repository';

function badgeIcon(badge: string) {
  if (badge === 'XLSX' || badge === 'XLS' || badge === 'ODS' || badge === 'CSV') {
    return FileSpreadsheet;
  }
  if (badge === 'PPTX' || badge === 'PPT' || badge === 'ODP') {
    return Presentation;
  }
  return FileText;
}

function DocumentBlocksView({ blocks }: { blocks: CmsDocumentPreviewBlock[] }) {
  const grouped: { list: boolean; items: CmsDocumentPreviewBlock[] }[] = [];
  for (const block of blocks) {
    const prev = grouped.at(-1);
    if (block.type === 'list-item' && prev?.list) {
      prev.items.push(block);
    } else {
      grouped.push({ list: block.type === 'list-item', items: [block] });
    }
  }

  return (
    <div className="doc-preview-paper">
      {grouped.map((group, gIdx) => {
        if (group.list) {
          return (
            <ul key={gIdx}>
              {group.items.map((item, idx) =>
                item.type === 'list-item' ? <li key={idx}>{item.text}</li> : null,
              )}
            </ul>
          );
        }
        return group.items.map((block, bIdx) => {
          if (block.type === 'heading') {
            return <h3 key={`${gIdx}-${bIdx}`}>{block.text}</h3>;
          }
          if (block.type === 'table') {
            const [head, ...body] = block.rows;
            return (
              <div className="doc-preview-table-wrap" key={`${gIdx}-${bIdx}`}>
                <table className="doc-preview-table">
                  {head && (
                    <thead>
                      <tr>
                        {head.map((cell, cIdx) => (
                          <th key={cIdx}>{cell}</th>
                        ))}
                      </tr>
                    </thead>
                  )}
                  <tbody>
                    {body.map((row, rIdx) => (
                      <tr key={rIdx}>
                        {row.map((cell, cIdx) => (
                          <td key={cIdx}>{cell}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            );
          }
          if (block.type === 'paragraph') {
            return <p key={`${gIdx}-${bIdx}`}>{block.text}</p>;
          }
          return null;
        });
      })}
    </div>
  );
}

export function DocumentPreviewer({
  downloads,
  title,
  compact = false,
}: {
  downloads: ContentDownload[];
  title: string;
  compact?: boolean;
}) {
  const [activeIndex, setActiveIndex] = useState(0);
  const [expanded, setExpanded] = useState(false);
  const [slideIndex, setSlideIndex] = useState(0);
  const [sheetIndex, setSheetIndex] = useState(0);
  const [previewState, setPreviewState] = useState<{
    uuid: string;
    loading: boolean;
    data: CmsDocumentPreview | null;
    error: string;
  }>({ uuid: '', loading: false, data: null, error: '' });

  const safeIndex = downloads.length > 0 ? Math.min(activeIndex, downloads.length - 1) : 0;
  const active = downloads[safeIndex];
  const mediaUuid = active ? extractMediaUuid(active) : null;
  const badge = active ? detectDocumentBadge(active) : 'DOC';
  const isPdfDirect = badge === 'PDF';
  const isImageDirect = badge === 'IMG';
  const needsServerExtraction = Boolean(mediaUuid && !isPdfDirect && !isImageDirect);

  useEffect(() => {
    setSlideIndex(0);
    setSheetIndex(0);
  }, [safeIndex, mediaUuid]);

  useEffect(() => {
    if (!needsServerExtraction || !mediaUuid || typeof window === 'undefined') {
      setPreviewState({ uuid: '', loading: false, data: null, error: '' });
      return;
    }

    let cancelled = false;
    const controller = new AbortController();
    setPreviewState({ uuid: mediaUuid, loading: true, data: null, error: '' });

    void cmsRepository
      .mediaPreview(mediaUuid, controller.signal)
      .then((data) => {
        if (!cancelled) {
          setPreviewState({ uuid: mediaUuid, loading: false, data, error: '' });
        }
      })
      .catch((cause) => {
        if (!cancelled && !controller.signal.aborted) {
          setPreviewState({
            uuid: mediaUuid,
            loading: false,
            data: null,
            error:
              cause instanceof Error
                ? cause.message
                : 'Preview could not be loaded. Use Download to open this file.',
          });
        }
      });

    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [mediaUuid, needsServerExtraction]);

  if (!active) return null;

  const ActiveIcon = badgeIcon(badge);
  const openHref = mediaUuid ? `/api/v1/cms/media/${mediaUuid}?inline=1` : active.href;
  const dlHref = documentDownloadHref(active);
  const sizeText = formatDocumentSize(active.sizeBytes);
  const buildPdfIframeSrc = (baseHref: string) =>
    `${baseHref}${baseHref.includes('#') ? '' : '#toolbar=1&navpanes=0&view=FitH'}`;
  const iframeSrc = isPdfDirect ? buildPdfIframeSrc(openHref) : openHref;

  return (
    <section
      className={`doc-preview-shell${expanded ? ' is-expanded' : ''}${compact ? ' is-compact' : ''}`}
      aria-label={`Publication document preview for ${title}`}
    >
      {downloads.length > 1 && (
        <div className="doc-preview-tabs" role="tablist" aria-label="Attached documents">
          {downloads.map((doc, idx) => {
            const docBadge = detectDocumentBadge(doc);
            const Icon = badgeIcon(docBadge);
            return (
              <button
                key={`${doc.href}-${idx}`}
                type="button"
                role="tab"
                className="doc-preview-tab"
                aria-selected={safeIndex === idx}
                onClick={() => setActiveIndex(idx)}
              >
                <Icon size={15} aria-hidden="true" />
                <span className="doc-preview-tab-label">{doc.label || `Document ${idx + 1}`}</span>
                <span className="doc-preview-badge">{docBadge}</span>
              </button>
            );
          })}
        </div>
      )}

      <div className="doc-preview-toolbar">
        <div className="doc-preview-meta">
          <span className="doc-preview-icon-box" aria-hidden="true">
            <ActiveIcon size={18} />
          </span>
          <div className="doc-preview-meta-text">
            <strong>{active.label || active.fileName || title}</strong>
            <small>
              <span className="doc-preview-badge">{badge}</span>
              {active.fileName && active.fileName !== active.label ? ` · ${active.fileName}` : ''}
              {sizeText ? ` · ${sizeText}` : ''}
              {' · '}
              {active.availableLocally ? 'Hosted on YERH' : 'External document'}
            </small>
          </div>
        </div>
        <div className="doc-preview-actions">
          {!compact && (
            <button
              type="button"
              className="doc-preview-btn"
              onClick={() => setExpanded((v) => !v)}
              aria-pressed={expanded}
            >
              {expanded ? <Minimize2 size={14} /> : <Maximize2 size={14} />}
              {expanded ? 'Compact' : 'Expand'}
            </button>
          )}
          <a className="doc-preview-btn" href={openHref} target="_blank" rel="noopener noreferrer">
            <ExternalLink size={14} />
            Open
          </a>
          <a
            className="doc-preview-btn is-primary"
            href={dlHref}
            download={active.fileName || undefined}
            target={active.availableLocally ? undefined : '_blank'}
            rel={active.availableLocally ? undefined : 'noopener noreferrer'}
          >
            <Download size={14} />
            Download
          </a>
        </div>
      </div>

      <div className="doc-preview-stage">
        {isPdfDirect ? (
          <div className="doc-preview-pdf-wrap">
            <iframe
              key={iframeSrc}
              className="doc-preview-iframe"
              src={iframeSrc}
              title={`Preview of ${active.label || title}`}
            />
            <p className="doc-preview-footnote">
              Viewing document inline. If your browser does not display embedded PDFs,{' '}
              <a href={openHref} target="_blank" rel="noopener noreferrer">
                open it in a new tab
              </a>{' '}
              or{' '}
              <a href={dlHref} download={active.fileName || undefined}>
                download the file
              </a>
              .
            </p>
          </div>
        ) : isImageDirect ? (
          <div className="doc-preview-image-wrap">
            <img src={openHref} alt={active.label || title} loading="lazy" />
          </div>
        ) : needsServerExtraction ? (
          previewState.loading ? (
            <div className="doc-preview-status">Loading document preview…</div>
          ) : previewState.error ? (
            <div className="doc-preview-fallback">
              <p>{previewState.error}</p>
              <a
                className="button button-small"
                href={dlHref}
                download={active.fileName || undefined}
              >
                <Download size={15} /> Download {active.fileName || 'document'}
              </a>
            </div>
          ) : previewState.data?.kind === 'pdf' ? (
            <div className="doc-preview-pdf-wrap">
              <iframe
                key={`${previewState.data.embedUrl}?inline=1`}
                className="doc-preview-iframe"
                src={buildPdfIframeSrc(`${previewState.data.embedUrl}?inline=1`)}
                title={`Preview of ${active.label || title}`}
              />
              <p className="doc-preview-footnote">
                Viewing document inline. If your browser does not display embedded PDFs,{' '}
                <a
                  href={`${previewState.data.embedUrl}?inline=1`}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  open it in a new tab
                </a>{' '}
                or{' '}
                <a href={dlHref} download={active.fileName || undefined}>
                  download the file
                </a>
                .
              </p>
            </div>
          ) : previewState.data?.kind === 'image' ? (
            <div className="doc-preview-image-wrap">
              <img src={previewState.data.embedUrl} alt={active.label || title} />
            </div>
          ) : previewState.data?.kind === 'document' ? (
            <div className="doc-preview-scroll">
              <DocumentBlocksView blocks={previewState.data.blocks} />
              {previewState.data.truncated && (
                <p className="doc-preview-footnote">
                  Showing preview excerpt. Download the full document to read all pages.
                </p>
              )}
            </div>
          ) : previewState.data?.kind === 'slides' ? (
            (() => {
              const slides = previewState.data.slides;
              const idx = Math.min(slideIndex, Math.max(0, slides.length - 1));
              const current = slides[idx];
              return (
                <div className="doc-preview-slides">
                  <div className="doc-preview-slide-stage">
                    <span className="doc-preview-slide-num">
                      Slide {current?.number ?? idx + 1} of {slides.length}
                    </span>
                    <h3>{current?.title}</h3>
                    {current && current.lines.length > 0 && (
                      <ul>
                        {current.lines.map((line, lIdx) => (
                          <li key={lIdx}>{line}</li>
                        ))}
                      </ul>
                    )}
                  </div>
                  <div className="doc-preview-slide-controls">
                    <button
                      type="button"
                      className="doc-preview-btn"
                      disabled={idx <= 0}
                      onClick={() => setSlideIndex((v) => Math.max(0, v - 1))}
                    >
                      <ChevronLeft size={14} /> Previous slide
                    </button>
                    <span>
                      {idx + 1} / {slides.length}
                    </span>
                    <button
                      type="button"
                      className="doc-preview-btn"
                      disabled={idx >= slides.length - 1}
                      onClick={() => setSlideIndex((v) => Math.min(slides.length - 1, v + 1))}
                    >
                      Next slide <ChevronRight size={14} />
                    </button>
                  </div>
                </div>
              );
            })()
          ) : previewState.data?.kind === 'spreadsheet' ? (
            (() => {
              const sheets = previewState.data.sheets;
              const sIdx = Math.min(sheetIndex, Math.max(0, sheets.length - 1));
              const sheet = sheets[sIdx];
              const [header, ...rows] = sheet?.rows ?? [];
              return (
                <div className="doc-preview-scroll">
                  {sheets.length > 1 && (
                    <div className="doc-preview-sheet-tabs" role="tablist">
                      {sheets.map((s, idx) => (
                        <button
                          key={s.name + idx}
                          type="button"
                          role="tab"
                          className="doc-preview-btn"
                          aria-selected={sIdx === idx}
                          onClick={() => setSheetIndex(idx)}
                        >
                          {s.name}
                        </button>
                      ))}
                    </div>
                  )}
                  <div className="doc-preview-table-wrap">
                    <table className="doc-preview-table">
                      {header && (
                        <thead>
                          <tr>
                            {header.map((cell, cIdx) => (
                              <th key={cIdx}>{cell}</th>
                            ))}
                          </tr>
                        </thead>
                      )}
                      <tbody>
                        {rows.map((row, rIdx) => (
                          <tr key={rIdx}>
                            {row.map((cell, cIdx) => (
                              <td key={cIdx}>{cell}</td>
                            ))}
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  {previewState.data.truncated && (
                    <p className="doc-preview-footnote">
                      Showing preview rows. Download the full spreadsheet for all data.
                    </p>
                  )}
                </div>
              );
            })()
          ) : previewState.data?.kind === 'text' ? (
            <div className="doc-preview-scroll">
              <pre className="doc-preview-pre">{previewState.data.text}</pre>
            </div>
          ) : (
            <div className="doc-preview-fallback">
              <p>
                {previewState.data?.kind === 'download'
                  ? previewState.data.message
                  : 'Download this document to view its full contents.'}
              </p>
              <a
                className="button button-small"
                href={dlHref}
                download={active.fileName || undefined}
              >
                <Download size={15} /> Download {active.fileName || 'document'}
              </a>
            </div>
          )
        ) : (
          <div className="doc-preview-fallback">
            <p>
              External publication document linked from another site. Open it in a new tab to read
              or download the full file.
            </p>
            <a
              className="button button-small"
              href={openHref}
              target="_blank"
              rel="noopener noreferrer"
            >
              <ExternalLink size={15} /> Open {active.label || 'document'}
            </a>
          </div>
        )}
      </div>
    </section>
  );
}
