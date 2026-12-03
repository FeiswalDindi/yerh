import { useEffect, useRef, useState } from 'react';
import {
  Bold,
  Heading2,
  Heading3,
  Italic,
  Link2,
  List,
  ListOrdered,
  Minus,
  Pilcrow,
  Quote,
  RemoveFormatting,
  Underline,
  Unlink,
} from 'lucide-react';
import './rich-text-editor.css';

const ALLOWED_TAGS = new Set([
  'P',
  'BR',
  'H2',
  'H3',
  'H4',
  'STRONG',
  'B',
  'EM',
  'I',
  'U',
  'UL',
  'OL',
  'LI',
  'BLOCKQUOTE',
  'HR',
  'A',
]);

const DROP_WITH_CONTENT = new Set([
  'SCRIPT',
  'STYLE',
  'IFRAME',
  'OBJECT',
  'EMBED',
  'SVG',
  'MATH',
  'FORM',
  'INPUT',
  'TEXTAREA',
  'BUTTON',
  'SELECT',
  'NOSCRIPT',
]);

function isSafeHref(raw: string): boolean {
  const href = raw.trim();
  if (!href || href.startsWith('//')) return false;
  return href.startsWith('/') || /^(https?:\/\/|mailto:)/i.test(href);
}

/**
 * Client-side allowlist sanitizer mirroring backend App\Support\RichTextSanitizer
 * so live previews and rendered opportunity pages stay XSS-safe.
 */
export function sanitizeRichHtml(input?: string | null): string {
  if (!input || !input.trim()) return '';
  if (typeof window === 'undefined' || typeof DOMParser === 'undefined') {
    return input.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
  }

  const doc = new DOMParser().parseFromString(`<div>${input}</div>`, 'text/html');
  const root = doc.body.firstElementChild;
  if (!root) return '';

  const walk = (parent: Node) => {
    for (const node of Array.from(parent.childNodes)) {
      if (node.nodeType === Node.COMMENT_NODE) {
        parent.removeChild(node);
        continue;
      }
      if (node.nodeType !== Node.ELEMENT_NODE) continue;

      let el = node as HTMLElement;
      let tag = el.tagName.toUpperCase();

      if (DROP_WITH_CONTENT.has(tag)) {
        parent.removeChild(el);
        continue;
      }

      if (tag === 'H1') {
        const replacement = doc.createElement('h2');
        while (el.firstChild) replacement.appendChild(el.firstChild);
        parent.replaceChild(replacement, el);
        el = replacement;
        tag = 'H2';
      } else if (tag === 'DIV') {
        const replacement = doc.createElement('p');
        while (el.firstChild) replacement.appendChild(el.firstChild);
        parent.replaceChild(replacement, el);
        el = replacement;
        tag = 'P';
      }

      walk(el);

      if (!ALLOWED_TAGS.has(tag)) {
        while (el.firstChild) parent.insertBefore(el.firstChild, el);
        parent.removeChild(el);
        continue;
      }

      const rawHref = tag === 'A' ? el.getAttribute('href') || '' : '';
      for (const attr of Array.from(el.attributes)) {
        el.removeAttribute(attr.name);
      }

      if (tag === 'A') {
        if (isSafeHref(rawHref)) {
          const cleanHref = rawHref.trim();
          el.setAttribute('href', cleanHref);
          if (/^https?:\/\//i.test(cleanHref)) {
            el.setAttribute('target', '_blank');
            el.setAttribute('rel', 'noopener noreferrer');
          }
        } else {
          while (el.firstChild) parent.insertBefore(el.firstChild, el);
          parent.removeChild(el);
        }
      }
    }
  };

  walk(root);
  const html = root.innerHTML.trim();
  const textCheck = (root.textContent || '').trim();
  return textCheck || html.includes('<hr') ? html : '';
}

export function richHtmlToPlainText(html?: string | null): string {
  if (!html) return '';
  if (typeof window === 'undefined' || typeof DOMParser === 'undefined') {
    return html
      .replace(/<[^>]+>/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
  return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
}

export function plainTextToRichHtml(text?: string | null): string {
  if (!text || !text.trim()) return '';
  const escaped = text
    .replace(/\r\n?/g, '\n')
    .trim()
    .split(/\n{2,}/)
    .map((para) => {
      const safe = para
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\n/g, '<br>');
      return `<p>${safe}</p>`;
    });
  return escaped.join('\n');
}

export function RichTextEditor({
  id,
  label,
  helperText,
  value,
  onChange,
  placeholder = 'Write formatted content here…',
  minHeight = 160,
  required = false,
}: {
  id: string;
  label: string;
  helperText?: string;
  value: string;
  onChange: (html: string) => void;
  placeholder?: string;
  minHeight?: number;
  required?: boolean;
}) {
  const editorRef = useRef<HTMLDivElement>(null);
  const lastHtmlRef = useRef(value);
  const [linkOpen, setLinkOpen] = useState(false);
  const [linkUrl, setLinkUrl] = useState('https://');
  const [linkError, setLinkError] = useState('');
  const savedRangeRef = useRef<Range | null>(null);

  useEffect(() => {
    const el = editorRef.current;
    if (!el) return;
    if (value !== lastHtmlRef.current && el.innerHTML !== value) {
      el.innerHTML = value || '';
      lastHtmlRef.current = value;
    }
  }, [value]);

  useEffect(() => {
    const el = editorRef.current;
    if (el && value && !el.innerHTML) {
      el.innerHTML = value;
      lastHtmlRef.current = value;
    }
    // Initial hydration only
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  function syncHtml() {
    const el = editorRef.current;
    if (!el) return;
    const raw = el.innerHTML;
    const text = (el.textContent || '').trim();
    const next = text || raw.includes('<hr') ? raw : '';
    lastHtmlRef.current = next;
    onChange(next);
  }

  function exec(command: string, arg?: string) {
    const el = editorRef.current;
    if (!el) return;
    el.focus();
    document.execCommand(command, false, arg);
    syncHtml();
  }

  function openLinkPrompt() {
    const sel = window.getSelection();
    if (sel && sel.rangeCount > 0) {
      savedRangeRef.current = sel.getRangeAt(0).cloneRange();
    } else {
      savedRangeRef.current = null;
    }
    setLinkError('');
    setLinkUrl('https://');
    setLinkOpen(true);
  }

  function applyLink() {
    const clean = linkUrl.trim();
    if (!isSafeHref(clean)) {
      setLinkError('Enter a valid https://, mailto:, or site path (/...) link.');
      return;
    }
    const el = editorRef.current;
    if (el) {
      el.focus();
      const sel = window.getSelection();
      if (sel && savedRangeRef.current) {
        sel.removeAllRanges();
        sel.addRange(savedRangeRef.current);
      }
      if (sel && sel.isCollapsed) {
        document.execCommand(
          'insertHTML',
          false,
          `<a href="${clean.replace(/"/g, '&quot;')}">${clean.replace(/</g, '&lt;')}</a>`,
        );
      } else {
        document.execCommand('createLink', false, clean);
      }
      syncHtml();
    }
    setLinkOpen(false);
    setLinkError('');
  }

  return (
    <div className="rte-field">
      <div className="rte-header">
        <label htmlFor={id} className="rte-label">
          {label}
          {required && <span className="rte-required"> *</span>}
        </label>
        {helperText && <small className="rte-helper">{helperText}</small>}
      </div>

      <div className="rte-shell">
        <div className="rte-toolbar" role="toolbar" aria-label={`${label} formatting toolbar`}>
          <button
            type="button"
            className="rte-btn"
            title="Section heading (H2)"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('formatBlock', '<h2>')}
          >
            <Heading2 size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Subheading (H3)"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('formatBlock', '<h3>')}
          >
            <Heading3 size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Normal paragraph"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('formatBlock', '<p>')}
          >
            <Pilcrow size={15} aria-hidden="true" />
          </button>

          <span className="rte-sep" aria-hidden="true" />

          <button
            type="button"
            className="rte-btn"
            title="Bold"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('bold')}
          >
            <Bold size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Italic"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('italic')}
          >
            <Italic size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Underline"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('underline')}
          >
            <Underline size={15} aria-hidden="true" />
          </button>

          <span className="rte-sep" aria-hidden="true" />

          <button
            type="button"
            className="rte-btn"
            title="Bulleted list"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('insertUnorderedList')}
          >
            <List size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Numbered list"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('insertOrderedList')}
          >
            <ListOrdered size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Highlight callout / quote"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('formatBlock', '<blockquote>')}
          >
            <Quote size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Horizontal divider"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('insertHorizontalRule')}
          >
            <Minus size={15} aria-hidden="true" />
          </button>

          <span className="rte-sep" aria-hidden="true" />

          <button
            type="button"
            className="rte-btn"
            title="Insert link"
            onMouseDown={(e) => e.preventDefault()}
            onClick={openLinkPrompt}
          >
            <Link2 size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Remove link"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('unlink')}
          >
            <Unlink size={15} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="rte-btn"
            title="Clear formatting"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => exec('removeFormat')}
          >
            <RemoveFormatting size={15} aria-hidden="true" />
          </button>
        </div>

        {linkOpen && (
          <div className="rte-link-bar">
            <input
              type="url"
              value={linkUrl}
              onChange={(e) => setLinkUrl(e.target.value)}
              placeholder="https://example.org/guidelines"
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  applyLink();
                } else if (e.key === 'Escape') {
                  setLinkOpen(false);
                }
              }}
            />
            <button type="button" className="button button-small" onClick={applyLink}>
              Apply link
            </button>
            <button
              type="button"
              className="button button-outline button-small"
              onClick={() => setLinkOpen(false)}
            >
              Cancel
            </button>
            {linkError && <small className="form-error">{linkError}</small>}
          </div>
        )}

        <div
          id={id}
          ref={editorRef}
          className="rte-canvas"
          style={{ minHeight }}
          contentEditable
          role="textbox"
          aria-multiline="true"
          aria-label={label}
          data-placeholder={placeholder}
          suppressContentEditableWarning
          onInput={syncHtml}
          onBlur={() => {
            const el = editorRef.current;
            if (!el) return;
            const clean = sanitizeRichHtml(el.innerHTML);
            if (clean !== el.innerHTML) {
              el.innerHTML = clean;
            }
            lastHtmlRef.current = clean;
            onChange(clean);
          }}
          onPaste={(event) => {
            event.preventDefault();
            const html = event.clipboardData.getData('text/html');
            const text = event.clipboardData.getData('text/plain');
            const safe = html ? sanitizeRichHtml(html) : plainTextToRichHtml(text);
            if (safe) {
              document.execCommand('insertHTML', false, safe);
              syncHtml();
            }
          }}
        />
      </div>
    </div>
  );
}

export function RichHtmlContent({
  html,
  fallbackText,
  className = 'rich-prose',
}: {
  html?: string | null;
  fallbackText?: string | null;
  className?: string;
}) {
  const safeHtml = sanitizeRichHtml(html) || plainTextToRichHtml(fallbackText);
  if (!safeHtml) return null;
  return <div className={className} dangerouslySetInnerHTML={{ __html: safeHtml }} />;
}
