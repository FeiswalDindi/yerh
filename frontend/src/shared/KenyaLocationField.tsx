import { useEffect, useId, useMemo, useRef, useState } from 'react';
import {
  ArrowLeft,
  Check,
  ChevronDown,
  ChevronRight,
  Globe,
  MapPin,
  Search,
  X,
} from 'lucide-react';
import {
  findKenyaCounty,
  formatKenyaLocation,
  KENYA_COUNTIES,
  OUTSIDE_KENYA_VALUE,
  parseKenyaLocation,
  type ParsedKenyaLocation,
} from '../domain/kenya-locations';
import './kenya-location-field.css';

export interface KenyaLocationFieldProps {
  name?: string;
  label?: string;
  value?: string;
  defaultValue?: string;
  onChange?: (formatted: string, parts: ParsedKenyaLocation) => void;
  required?: boolean;
  className?: string;
  compact?: boolean;
  placeholder?: string;
}

type PickerStep = 'county' | 'subCounty' | 'constituency' | 'outside';

export function KenyaLocationField({
  name = 'location',
  label = 'Location',
  value,
  defaultValue,
  onChange,
  required = false,
  className,
  compact = false,
  placeholder = 'Select County → Sub-County → Constituency',
}: KenyaLocationFieldProps) {
  const isControlled = value !== undefined;
  const [parts, setParts] = useState<ParsedKenyaLocation>(() =>
    parseKenyaLocation(isControlled ? value : defaultValue),
  );
  const [open, setOpen] = useState(false);
  const [step, setStep] = useState<PickerStep>('county');
  const [query, setQuery] = useState('');
  const [outsideDraft, setOutsideDraft] = useState('');

  const labelId = useId();
  const rootRef = useRef<HTMLDivElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const menuRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!isControlled) return;
    const currentFormatted = formatKenyaLocation(parts);
    if ((value ?? '').trim() !== currentFormatted) {
      setParts(parseKenyaLocation(value));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value, isControlled]);

  // Close when clicking outside or pressing Escape.
  useEffect(() => {
    if (!open) return;

    function handlePointerDown(event: MouseEvent) {
      if (rootRef.current && !rootRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    }

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [open]);

  // Focus search input and ensure dropdown stays visible inside scrolling dialogs.
  useEffect(() => {
    if (!open) return;
    if (step !== 'outside') {
      requestAnimationFrame(() => searchRef.current?.focus());
    }
    requestAnimationFrame(() => {
      menuRef.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
  }, [open, step]);

  const countyRecord =
    parts.county && parts.county !== OUTSIDE_KENYA_VALUE
      ? findKenyaCounty(parts.county)
      : undefined;
  const subCounties = useMemo(() => countyRecord?.subCounties ?? [], [countyRecord]);
  const constituencies = useMemo(() => countyRecord?.constituencies ?? [], [countyRecord]);
  const selectedSubRecord = useMemo(
    () => subCounties.find((s) => s.name === parts.subCounty),
    [subCounties, parts.subCounty],
  );

  const formatted = formatKenyaLocation(parts);
  const needle = query.trim().toLowerCase();

  const filteredCounties = useMemo(() => {
    if (!needle) return KENYA_COUNTIES;
    return KENYA_COUNTIES.filter(
      (c) =>
        c.name.toLowerCase().includes(needle) ||
        c.capital.toLowerCase().includes(needle) ||
        c.region.toLowerCase().includes(needle),
    );
  }, [needle]);

  const filteredSubCounties = useMemo(() => {
    if (!needle) return subCounties;
    return subCounties.filter(
      (s) =>
        s.name.toLowerCase().includes(needle) ||
        (s.constituency && s.constituency.toLowerCase().includes(needle)),
    );
  }, [subCounties, needle]);

  const orderedConstituencies = useMemo(() => {
    const matched = selectedSubRecord?.constituency ?? null;
    const base = matched
      ? [matched, ...constituencies.filter((c) => c !== matched)]
      : constituencies;
    if (!needle) return base;
    return base.filter((c) => c.toLowerCase().includes(needle));
  }, [constituencies, selectedSubRecord, needle]);

  function update(next: ParsedKenyaLocation) {
    setParts(next);
    onChange?.(formatKenyaLocation(next), next);
  }

  function openDropdown() {
    setQuery('');
    if (parts.county === OUTSIDE_KENYA_VALUE) {
      setOutsideDraft(parts.outsideText);
      setStep('outside');
    } else if (parts.county && !parts.subCounty && subCounties.length > 0) {
      setStep('subCounty');
    } else {
      setStep('county');
    }
    setOpen(true);
  }

  function toggleDropdown() {
    if (open) {
      setOpen(false);
    } else {
      openDropdown();
    }
  }

  function pickCounty(countyName: string) {
    const nextCounty = findKenyaCounty(countyName);
    const next: ParsedKenyaLocation = {
      county: countyName,
      subCounty: '',
      constituency: '',
      outsideText: '',
    };
    update(next);
    setQuery('');
    if (nextCounty && nextCounty.subCounties.length > 0) {
      setStep('subCounty');
    } else if (nextCounty && nextCounty.constituencies.length > 0) {
      setStep('constituency');
    } else {
      setOpen(false);
    }
  }

  function pickSubCounty(subName: string) {
    const matched = subCounties.find((s) => s.name === subName);
    const next: ParsedKenyaLocation = {
      ...parts,
      subCounty: subName,
      constituency: matched?.constituency ?? '',
    };
    update(next);
    setQuery('');
    if (constituencies.length > 0) {
      setStep('constituency');
    } else {
      setOpen(false);
    }
  }

  function pickConstituency(constituencyName: string) {
    update({
      ...parts,
      constituency: constituencyName,
    });
    setQuery('');
    setOpen(false);
  }

  function saveOutsideLocation() {
    const trimmed = outsideDraft.trim().slice(0, 120);
    if (!trimmed) return;
    update({
      county: OUTSIDE_KENYA_VALUE,
      subCounty: '',
      constituency: '',
      outsideText: trimmed,
    });
    setOpen(false);
  }

  function clearSelection() {
    update({ county: '', subCounty: '', constituency: '', outsideText: '' });
    setOutsideDraft('');
    setQuery('');
    setStep('county');
  }

  const searchPlaceholder =
    step === 'county'
      ? 'Search 47 Kenya counties…'
      : step === 'subCounty'
        ? `Search sub-counties in ${parts.county}…`
        : `Search constituencies in ${parts.county}…`;

  return (
    <div
      ref={rootRef}
      className={['kenya-loc', compact ? 'kenya-loc--compact' : '', className]
        .filter(Boolean)
        .join(' ')}
      data-open={open ? 'true' : 'false'}
    >
      <span id={labelId} className="kenya-loc-label">
        {label}
      </span>

      <input type="hidden" name={name} value={formatted} />

      <div className="kenya-loc-control">
        {required && (
          <input
            className="kenya-loc-proxy"
            type="text"
            tabIndex={-1}
            aria-hidden="true"
            required
            value={formatted}
            onChange={() => {}}
            onFocus={() => {
              if (!open) openDropdown();
            }}
          />
        )}

        <button
          type="button"
          className="kenya-loc-trigger"
          aria-labelledby={labelId}
          aria-haspopup="listbox"
          aria-expanded={open}
          onClick={toggleDropdown}
        >
          <MapPin size={15} className="kenya-loc-pin" aria-hidden="true" />
          <span
            className={
              formatted ? 'kenya-loc-value' : 'kenya-loc-value kenya-loc-value--placeholder'
            }
          >
            {formatted || placeholder}
          </span>
          {formatted && (
            <span
              role="button"
              tabIndex={-1}
              className="kenya-loc-clear"
              aria-label="Clear location"
              onClick={(event) => {
                event.stopPropagation();
                clearSelection();
              }}
            >
              <X size={13} aria-hidden="true" />
            </span>
          )}
          <ChevronDown size={15} className="kenya-loc-chevron" aria-hidden="true" />
        </button>
      </div>

      {open && (
        <div
          ref={menuRef}
          className="kenya-loc-menu"
          role="dialog"
          aria-label="Kenya location selector"
        >
          {step !== 'outside' && (
            <div className="kenya-loc-steps" role="tablist" aria-label="Location hierarchy steps">
              <button
                type="button"
                role="tab"
                className="kenya-loc-step-tab"
                data-active={step === 'county'}
                data-done={Boolean(countyRecord)}
                onClick={() => {
                  setQuery('');
                  setStep('county');
                }}
              >
                {countyRecord ? countyRecord.name : '1. County'}
              </button>
              <ChevronRight size={13} className="kenya-loc-step-sep" aria-hidden="true" />
              <button
                type="button"
                role="tab"
                className="kenya-loc-step-tab"
                disabled={!countyRecord || subCounties.length === 0}
                data-active={step === 'subCounty'}
                data-done={Boolean(parts.subCounty)}
                onClick={() => {
                  setQuery('');
                  setStep('subCounty');
                }}
              >
                {parts.subCounty || '2. Sub-County'}
              </button>
              <ChevronRight size={13} className="kenya-loc-step-sep" aria-hidden="true" />
              <button
                type="button"
                role="tab"
                className="kenya-loc-step-tab"
                disabled={!countyRecord || constituencies.length === 0}
                data-active={step === 'constituency'}
                data-done={Boolean(parts.constituency)}
                onClick={() => {
                  setQuery('');
                  setStep('constituency');
                }}
              >
                {parts.constituency || '3. Constituency'}
              </button>
            </div>
          )}

          {step !== 'outside' ? (
            <>
              <div className="kenya-loc-search-wrap">
                <Search size={14} aria-hidden="true" />
                <input
                  ref={searchRef}
                  type="text"
                  className="kenya-loc-search"
                  placeholder={searchPlaceholder}
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                      e.preventDefault();
                      if (step === 'county' && filteredCounties.length === 1) {
                        pickCounty(filteredCounties[0]!.name);
                      } else if (step === 'subCounty' && filteredSubCounties.length === 1) {
                        pickSubCounty(filteredSubCounties[0]!.name);
                      } else if (step === 'constituency' && orderedConstituencies.length === 1) {
                        pickConstituency(orderedConstituencies[0]!);
                      }
                    }
                  }}
                />
              </div>

              {step === 'subCounty' && countyRecord && (
                <div className="kenya-loc-subhead">
                  <button
                    type="button"
                    className="kenya-loc-back"
                    onClick={() => {
                      setQuery('');
                      setStep('county');
                    }}
                  >
                    <ArrowLeft size={13} aria-hidden="true" /> All counties
                  </button>
                  <span>Select Sub-County in {countyRecord.name}</span>
                </div>
              )}

              {step === 'constituency' && countyRecord && (
                <div className="kenya-loc-subhead">
                  <button
                    type="button"
                    className="kenya-loc-back"
                    onClick={() => {
                      setQuery('');
                      setStep(subCounties.length > 0 ? 'subCounty' : 'county');
                    }}
                  >
                    <ArrowLeft size={13} aria-hidden="true" /> Sub-Counties
                  </button>
                  <span>Select Constituency in {countyRecord.name}</span>
                </div>
              )}

              <div className="kenya-loc-list" role="listbox" aria-label={searchPlaceholder}>
                {step === 'county' && (
                  <>
                    {filteredCounties.length === 0 ? (
                      <p className="kenya-loc-empty">No matching county found.</p>
                    ) : (
                      filteredCounties.map((county) => {
                        const selected = parts.county === county.name;
                        return (
                          <button
                            key={county.code}
                            type="button"
                            role="option"
                            aria-selected={selected}
                            className="kenya-loc-option"
                            data-selected={selected}
                            onClick={() => pickCounty(county.name)}
                          >
                            <span className="kenya-loc-option-main">
                              {selected && <Check size={14} aria-hidden="true" />}
                              <span>{county.name}</span>
                            </span>
                            <span className="kenya-loc-option-meta">
                              <span>{county.region}</span>
                              <ChevronRight size={14} aria-hidden="true" />
                            </span>
                          </button>
                        );
                      })
                    )}
                    <button
                      type="button"
                      className="kenya-loc-option kenya-loc-option--international"
                      data-selected={parts.county === OUTSIDE_KENYA_VALUE}
                      onClick={() => {
                        setOutsideDraft(parts.outsideText);
                        setStep('outside');
                      }}
                    >
                      <span className="kenya-loc-option-main">
                        <Globe size={14} aria-hidden="true" />
                        <span>Outside Kenya / International</span>
                      </span>
                      <ChevronRight size={14} aria-hidden="true" />
                    </button>
                  </>
                )}

                {step === 'subCounty' &&
                  (filteredSubCounties.length === 0 ? (
                    <p className="kenya-loc-empty">No matching sub-county found.</p>
                  ) : (
                    filteredSubCounties.map((sub) => {
                      const selected = parts.subCounty === sub.name;
                      return (
                        <button
                          key={sub.name}
                          type="button"
                          role="option"
                          aria-selected={selected}
                          className="kenya-loc-option"
                          data-selected={selected}
                          onClick={() => pickSubCounty(sub.name)}
                        >
                          <span className="kenya-loc-option-main">
                            {selected && <Check size={14} aria-hidden="true" />}
                            <span>{sub.name}</span>
                          </span>
                          <span className="kenya-loc-option-meta">
                            <ChevronRight size={14} aria-hidden="true" />
                          </span>
                        </button>
                      );
                    })
                  ))}

                {step === 'constituency' &&
                  (orderedConstituencies.length === 0 ? (
                    <p className="kenya-loc-empty">No matching constituency found.</p>
                  ) : (
                    orderedConstituencies.map((constituency) => {
                      const selected = parts.constituency === constituency;
                      const isRecommended = selectedSubRecord?.constituency === constituency;
                      return (
                        <button
                          key={constituency}
                          type="button"
                          role="option"
                          aria-selected={selected}
                          className="kenya-loc-option"
                          data-selected={selected}
                          onClick={() => pickConstituency(constituency)}
                        >
                          <span className="kenya-loc-option-main">
                            {selected && <Check size={14} aria-hidden="true" />}
                            <span>{constituency}</span>
                          </span>
                          <span className="kenya-loc-option-meta">
                            {isRecommended && (
                              <span className="kenya-loc-match-badge">Suggested</span>
                            )}
                          </span>
                        </button>
                      );
                    })
                  ))}
              </div>

              {step === 'subCounty' && countyRecord && (
                <div className="kenya-loc-footer">
                  <span style={{ fontSize: '11.5px', color: 'var(--yerh-muted)' }}>
                    Step 2 of 3
                  </span>
                  <button
                    type="button"
                    className="kenya-loc-footer-btn"
                    onClick={() => setOpen(false)}
                  >
                    Use {countyRecord.name} only
                  </button>
                </div>
              )}

              {step === 'constituency' && countyRecord && (
                <div className="kenya-loc-footer">
                  <span style={{ fontSize: '11.5px', color: 'var(--yerh-muted)' }}>
                    Step 3 of 3
                  </span>
                  <button
                    type="button"
                    className="kenya-loc-footer-btn"
                    onClick={() => setOpen(false)}
                  >
                    Done ({parts.subCounty || countyRecord.name})
                  </button>
                </div>
              )}
            </>
          ) : (
            <div className="kenya-loc-outside">
              <div className="kenya-loc-subhead" style={{ margin: '-12px -12px 0' }}>
                <button
                  type="button"
                  className="kenya-loc-back"
                  onClick={() => {
                    setQuery('');
                    setStep('county');
                  }}
                >
                  <ArrowLeft size={13} aria-hidden="true" /> Kenya counties
                </button>
                <span>Outside Kenya</span>
              </div>
              <p>Enter your city and country (e.g. Kampala, Uganda).</p>
              <input
                type="text"
                maxLength={120}
                value={outsideDraft}
                placeholder="e.g. Kampala, Uganda"
                autoFocus
                onChange={(e) => setOutsideDraft(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    saveOutsideLocation();
                  }
                }}
              />
              <div className="kenya-loc-outside-actions">
                <button
                  type="button"
                  className="button button-outline"
                  onClick={() => setOpen(false)}
                >
                  Cancel
                </button>
                <button
                  type="button"
                  className="button button-gold"
                  disabled={!outsideDraft.trim()}
                  onClick={saveOutsideLocation}
                >
                  Set location
                </button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
