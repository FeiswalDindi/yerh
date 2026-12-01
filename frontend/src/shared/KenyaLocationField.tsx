import { useEffect, useState } from 'react';
import {
  findKenyaCounty,
  formatKenyaLocation,
  KENYA_COUNTIES,
  OUTSIDE_KENYA_VALUE,
  parseKenyaLocation,
  type ParsedKenyaLocation,
} from '../domain/kenya-locations';

export interface KenyaLocationFieldProps {
  name?: string;
  label?: string;
  value?: string;
  defaultValue?: string;
  onChange?: (formatted: string, parts: ParsedKenyaLocation) => void;
  required?: boolean;
  className?: string;
  compact?: boolean;
}

export function KenyaLocationField({
  name = 'location',
  label = 'Location (Kenya County & Sub-County)',
  value,
  defaultValue,
  onChange,
  required = false,
  className,
  compact = false,
}: KenyaLocationFieldProps) {
  const isControlled = value !== undefined;
  const [parts, setParts] = useState<ParsedKenyaLocation>(() =>
    parseKenyaLocation(isControlled ? value : defaultValue),
  );

  useEffect(() => {
    if (!isControlled) return;
    const currentFormatted = formatKenyaLocation(parts);
    if ((value ?? '').trim() !== currentFormatted) {
      setParts(parseKenyaLocation(value));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value, isControlled]);

  const countyRecord =
    parts.county && parts.county !== OUTSIDE_KENYA_VALUE
      ? findKenyaCounty(parts.county)
      : undefined;
  const subCounties = countyRecord?.subCounties ?? [];
  const constituencies = countyRecord?.constituencies ?? [];
  const formatted = formatKenyaLocation(parts);

  function update(next: ParsedKenyaLocation) {
    setParts(next);
    onChange?.(formatKenyaLocation(next), next);
  }

  return (
    <fieldset
      className={['kenya-location-field', compact ? 'kenya-location-field--compact' : '', className]
        .filter(Boolean)
        .join(' ')}
      style={{
        border: 'none',
        padding: 0,
        margin: 0,
        display: 'grid',
        gap: compact ? '0.55rem' : '0.7rem',
      }}
    >
      <legend
        style={{
          fontSize: '0.88rem',
          fontWeight: 600,
          marginBottom: '0.35rem',
          padding: 0,
        }}
      >
        {label}
      </legend>
      <input type="hidden" name={name} value={formatted} />

      <div
        style={{
          display: 'grid',
          gridTemplateColumns:
            countyRecord && subCounties.length > 0
              ? 'repeat(auto-fit, minmax(150px, 1fr))'
              : 'minmax(0, 1fr)',
          gap: '0.6rem',
        }}
      >
        <label>
          County
          <select
            aria-label="County"
            required={required}
            value={parts.county}
            onChange={(event) => {
              const nextCounty = event.target.value;
              update({
                county: nextCounty,
                subCounty: '',
                constituency: '',
                outsideText: nextCounty === OUTSIDE_KENYA_VALUE ? parts.outsideText : '',
              });
            }}
          >
            <option value="">{required ? 'Select county' : 'Select county (optional)'}</option>
            {KENYA_COUNTIES.map((county) => (
              <option key={county.code} value={county.name}>
                {county.name}
              </option>
            ))}
            <option value={OUTSIDE_KENYA_VALUE}>Outside Kenya / International</option>
          </select>
        </label>

        {countyRecord && subCounties.length > 0 && (
          <label>
            Sub-County
            <select
              aria-label="Sub-County"
              required={required}
              value={parts.subCounty}
              onChange={(event) => {
                const nextSub = event.target.value;
                const matched = subCounties.find((s) => s.name === nextSub);
                update({
                  ...parts,
                  subCounty: nextSub,
                  constituency: matched?.constituency ?? parts.constituency,
                });
              }}
            >
              <option value="">Select sub-county</option>
              {subCounties.map((sub) => (
                <option key={sub.name} value={sub.name}>
                  {sub.name}
                </option>
              ))}
            </select>
          </label>
        )}

        {countyRecord && constituencies.length > 0 && (
          <label>
            Constituency
            <select
              aria-label="Constituency"
              value={parts.constituency}
              onChange={(event) => {
                update({
                  ...parts,
                  constituency: event.target.value,
                });
              }}
            >
              <option value="">Select constituency (optional)</option>
              {constituencies.map((constituency) => (
                <option key={constituency} value={constituency}>
                  {constituency}
                </option>
              ))}
            </select>
          </label>
        )}
      </div>

      {parts.county === OUTSIDE_KENYA_VALUE && (
        <label>
          City &amp; Country
          <input
            required={required}
            maxLength={120}
            value={parts.outsideText}
            placeholder="e.g. Kampala, Uganda"
            onChange={(event) =>
              update({
                ...parts,
                outsideText: event.target.value,
              })
            }
          />
        </label>
      )}
    </fieldset>
  );
}
