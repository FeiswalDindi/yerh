import { useCallback, useMemo, useRef, useState } from 'react';
import { Download, FileSpreadsheet, MapPin, RotateCcw } from 'lucide-react';
import {
  AGE_RANGE_OPTIONS,
  GENDER_OPTIONS,
  ageRangeLabel,
  genderLabel,
} from '../../../domain/demographics';
import { KENYA_COUNTIES } from '../../../domain/kenya-locations';
import { roleLabels, type Role } from '../../../domain/roles';
import countyOutlines from '../../../data/kenya-county-outlines.json';
import {
  laravelWorkspace,
  type DemographicsGeoCounty,
  type DemographicsGeoMetric,
} from '../../../services/laravel-workspace-repository';
import { RecordsFeedback, useWorkspaceRecords } from './WorkspaceActions';
import './demographics-geo.css';

type GeoFeature = {
  properties: { code: number; name: string; slug: string };
  geometry: {
    type: 'Polygon' | 'MultiPolygon';
    coordinates: number[][][] | number[][][][];
  };
};

const FEATURES = (countyOutlines as { features: GeoFeature[] }).features;

const SVG_W = 680;
const SVG_H = 780;
const PAD = 26;
const MIN_LNG = 33.85;
const MAX_LNG = 41.95;
const MIN_LAT = -4.75;
const MAX_LAT = 5.55;

function projectPoint(lng: number, lat: number): [number, number] {
  const x = PAD + ((lng - MIN_LNG) / (MAX_LNG - MIN_LNG)) * (SVG_W - PAD * 2);
  const y = PAD + ((MAX_LAT - lat) / (MAX_LAT - MIN_LAT)) * (SVG_H - PAD * 2);
  return [Math.round(x * 10) / 10, Math.round(y * 10) / 10];
}

function ringToPath(ring: number[][]): string {
  if (!ring.length) return '';
  return (
    ring
      .map((pt, idx) => {
        const [x, y] = projectPoint(pt[0]!, pt[1]!);
        return `${idx === 0 ? 'M' : 'L'}${x},${y}`;
      })
      .join(' ') + ' Z'
  );
}

function geometryToPath(geometry: GeoFeature['geometry']): string {
  if (geometry.type === 'Polygon') {
    return (geometry.coordinates as number[][][]).map(ringToPath).join(' ');
  }
  return (geometry.coordinates as number[][][][]).flatMap((poly) => poly.map(ringToPath)).join(' ');
}

const PRECOMPUTED_PATHS = FEATURES.map((feature) => {
  const meta = KENYA_COUNTIES.find((c) => c.code === feature.properties.code);
  const [cx, cy] = meta
    ? projectPoint(meta.centroid.lng, meta.centroid.lat)
    : [SVG_W / 2, SVG_H / 2];
  return {
    code: feature.properties.code,
    name: feature.properties.name,
    d: geometryToPath(feature.geometry),
    cx,
    cy,
  };
});

const CHOROPLETH_SCALE = ['#edf2f8', '#c6dbf6', '#7ba7e6', '#2b58a3', '#152e5c', '#cbae2d'];

function colorForCount(count: number, max: number): string {
  if (count <= 0 || max <= 0) return CHOROPLETH_SCALE[0]!;
  const ratio = count / max;
  if (ratio >= 0.85) return CHOROPLETH_SCALE[5]!;
  if (ratio >= 0.6) return CHOROPLETH_SCALE[4]!;
  if (ratio >= 0.35) return CHOROPLETH_SCALE[3]!;
  if (ratio >= 0.15) return CHOROPLETH_SCALE[2]!;
  return CHOROPLETH_SCALE[1]!;
}

const METRIC_OPTIONS: { id: DemographicsGeoMetric; label: string }[] = [
  { id: 'members', label: 'All Members' },
  { id: 'entrepreneurs', label: 'Entrepreneurs' },
  { id: 'ventures', label: 'Ventures' },
  { id: 'graduated', label: 'Graduated Ventures' },
];

function labelForGenderKey(key: string): string {
  return key === 'unspecified' ? 'Not specified' : genderLabel(key) || key;
}

function labelForAgeKey(key: string): string {
  return key === 'unspecified' ? 'Not specified' : ageRangeLabel(key) || key;
}

export function DemographicsGeoWorkspace() {
  const [metric, setMetric] = useState<DemographicsGeoMetric>('members');
  const [sector, setSector] = useState('');
  const [gender, setGender] = useState('');
  const [ageRange, setAgeRange] = useState('');
  const [role, setRole] = useState('');
  const [institutionId, setInstitutionId] = useState('');
  const [cohortId, setCohortId] = useState('');
  const [selectedCode, setSelectedCode] = useState<number | null>(null);
  const [hoveredCode, setHoveredCode] = useState<number | null>(null);
  const [downloading, setDownloading] = useState(false);
  const svgRef = useRef<SVGSVGElement>(null);

  const loadGeo = useCallback(
    (signal: AbortSignal) =>
      laravelWorkspace.demographicsGeo(
        {
          metric,
          sector,
          gender,
          age_range: ageRange,
          role,
          institution_id: institutionId,
          cohort_id: cohortId,
        },
        signal,
      ),
    [metric, sector, gender, ageRange, role, institutionId, cohortId],
  );

  const { records, error } = useWorkspaceRecords(loadGeo);

  const countyByCode = useMemo(() => {
    const map = new Map<number, DemographicsGeoCounty>();
    for (const c of records?.counties ?? []) {
      map.set(c.code, c);
    }
    return map;
  }, [records]);

  const selectedCounty = selectedCode ? (countyByCode.get(selectedCode) ?? null) : null;
  const hoveredCounty = hoveredCode ? (countyByCode.get(hoveredCode) ?? null) : null;

  const topCounties = useMemo(
    () =>
      [...(records?.counties ?? [])]
        .filter((c) => c.count > 0)
        .sort((a, b) => b.count - a.count || a.name.localeCompare(b.name))
        .slice(0, 10),
    [records],
  );

  const activeFilterSummary = useMemo(() => {
    const chips: string[] = [];
    const metricLabel = METRIC_OPTIONS.find((m) => m.id === metric)?.label ?? metric;
    chips.push(`Layer: ${metricLabel}`);
    if (sector) chips.push(`Sector: ${sector}`);
    if (gender) chips.push(`Gender: ${labelForGenderKey(gender)}`);
    if (ageRange) chips.push(`Age: ${labelForAgeKey(ageRange)}`);
    if (role) chips.push(`Role: ${roleLabels[role as Role] ?? role}`);
    if (institutionId) {
      const inst = records?.filter_options.institutions.find((i) => String(i.id) === institutionId);
      if (inst) chips.push(`Institution: ${inst.name}`);
    }
    if (cohortId) {
      const coh = records?.filter_options.cohorts.find((c) => String(c.id) === cohortId);
      if (coh) chips.push(`Cohort: ${coh.name}`);
    }
    if (selectedCounty) chips.push(`Focused County: ${selectedCounty.name}`);
    return chips;
  }, [metric, sector, gender, ageRange, role, institutionId, cohortId, records, selectedCounty]);

  const hasFilters = Boolean(sector || gender || ageRange || role || institutionId || cohortId);

  function resetFilters() {
    setSector('');
    setGender('');
    setAgeRange('');
    setRole('');
    setInstitutionId('');
    setCohortId('');
    setSelectedCode(null);
  }

  function exportCsv() {
    if (!records) return;
    const headers = [
      'County Code',
      'County',
      'Region',
      'Filtered Count',
      'Members',
      'Entrepreneurs',
      'Ventures',
      'Graduated Ventures',
      'Top Sub-County',
      'Top Sector',
    ];
    const lines = [headers.join(',')];
    for (const c of records.counties) {
      const row = [
        String(c.code),
        c.name,
        c.region,
        String(c.count),
        String(c.members),
        String(c.entrepreneurs),
        String(c.ventures),
        String(c.graduated),
        c.sub_counties[0]?.name ?? '',
        c.sectors[0]?.name ?? '',
      ].map((cell) => `"${cell.replace(/"/g, '""')}"`);
      lines.push(row.join(','));
    }
    const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `yerh-kenya-geo-${metric}.csv`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  async function downloadPng() {
    if (!svgRef.current || !records) return;
    setDownloading(true);
    try {
      const svgNode = svgRef.current.cloneNode(true) as SVGSVGElement;
      svgNode.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
      svgNode.setAttribute('width', String(SVG_W));
      svgNode.setAttribute('height', String(SVG_H));
      const serializer = new XMLSerializer();
      const svgString = serializer.serializeToString(svgNode);
      const svgBlob = new Blob([svgString], { type: 'image/svg+xml;charset=utf-8' });
      const svgUrl = URL.createObjectURL(svgBlob);

      const mapImg = await new Promise<HTMLImageElement>((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = svgUrl;
      });
      URL.revokeObjectURL(svgUrl);

      const W = 1600;
      const H = 1060;
      const canvas = document.createElement('canvas');
      canvas.width = W;
      canvas.height = H;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      // Clean report canvas background
      ctx.fillStyle = '#f8fafd';
      ctx.fillRect(0, 0, W, H);

      // Header band
      ctx.fillStyle = '#192c57';
      ctx.fillRect(0, 0, W, 118);
      ctx.fillStyle = '#cbae2d';
      ctx.fillRect(0, 114, W, 4);

      ctx.fillStyle = '#f5db75';
      ctx.font = '700 15px system-ui, -apple-system, sans-serif';
      ctx.fillText('YOUTH ENTREPRENEURSHIP RESOURCE HUB · KENYA GEO-DEMOGRAPHICS', 44, 38);

      const metricLabel = METRIC_OPTIONS.find((m) => m.id === metric)?.label ?? metric;
      ctx.fillStyle = '#ffffff';
      ctx.font = '700 32px system-ui, -apple-system, sans-serif';
      ctx.fillText(
        selectedCounty
          ? `${selectedCounty.name} County — ${metricLabel}`
          : `Kenya National View — ${metricLabel}`,
        44,
        82,
      );

      ctx.fillStyle = 'rgba(255,255,255,0.82)';
      ctx.font = '500 14px system-ui, -apple-system, sans-serif';
      ctx.fillText(`Generated ${new Date().toLocaleString('en-KE')}`, W - 310, 42);

      // Filter strip
      ctx.fillStyle = '#eef3fb';
      ctx.fillRect(44, 136, W - 88, 42);
      ctx.strokeStyle = '#cbd8ec';
      ctx.strokeRect(44, 136, W - 88, 42);
      ctx.fillStyle = '#192c57';
      ctx.font = '600 14px system-ui, -apple-system, sans-serif';
      ctx.fillText(`Active filters: ${activeFilterSummary.join('   •   ')}`.slice(0, 160), 60, 162);

      // Left panel: Map frame
      const mapBoxX = 44;
      const mapBoxY = 198;
      const mapBoxW = 790;
      const mapBoxH = 816;
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(mapBoxX, mapBoxY, mapBoxW, mapBoxH);
      ctx.strokeStyle = '#d4deed';
      ctx.strokeRect(mapBoxX, mapBoxY, mapBoxW, mapBoxH);

      const drawW = 660;
      const drawH = (SVG_H / SVG_W) * drawW;
      ctx.drawImage(mapImg, mapBoxX + (mapBoxW - drawW) / 2, mapBoxY + 14, drawW, drawH);

      // Color scale legend at bottom of map card
      ctx.fillStyle = '#475569';
      ctx.font = '600 13px system-ui, -apple-system, sans-serif';
      ctx.fillText('Density scale (0 → Peak):', mapBoxX + 24, mapBoxY + mapBoxH - 22);
      CHOROPLETH_SCALE.forEach((hex, idx) => {
        ctx.fillStyle = hex;
        ctx.fillRect(mapBoxX + 195 + idx * 34, mapBoxY + mapBoxH - 34, 32, 16);
        ctx.strokeStyle = '#94a3b8';
        ctx.strokeRect(mapBoxX + 195 + idx * 34, mapBoxY + mapBoxH - 34, 32, 16);
      });

      // Right panel: KPIs + Breakdowns
      const rightX = 860;
      const rightW = W - rightX - 44;
      const kpis = [
        { label: 'Total Matched', value: String(records.summary.total_matched) },
        { label: 'Mapped in Kenya', value: String(records.summary.mapped_kenya) },
        { label: 'Counties Covered', value: `${records.summary.counties_covered} / 47` },
        {
          label: 'Leading County',
          value: records.summary.top_county
            ? `${records.summary.top_county.name} (${records.summary.top_county.count})`
            : 'None',
        },
      ];
      kpis.forEach((kpi, idx) => {
        const col = idx % 2;
        const row = Math.floor(idx / 2);
        const cardW = (rightW - 18) / 2;
        const cardX = rightX + col * (cardW + 18);
        const cardY = 198 + row * 94;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(cardX, cardY, cardW, 80);
        ctx.strokeStyle = '#d4deed';
        ctx.strokeRect(cardX, cardY, cardW, 80);
        ctx.fillStyle = idx === 3 ? '#cbae2d' : '#192c57';
        ctx.fillRect(cardX, cardY, cardW, 4);
        ctx.fillStyle = '#192c57';
        ctx.font = '700 24px system-ui, -apple-system, sans-serif';
        ctx.fillText(kpi.value.slice(0, 24), cardX + 16, cardY + 42);
        ctx.fillStyle = '#64748b';
        ctx.font = '600 13px system-ui, -apple-system, sans-serif';
        ctx.fillText(kpi.label, cardX + 16, cardY + 65);
      });

      // Breakdown section box
      const listY = 398;
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(rightX, listY, rightW, 616);
      ctx.strokeStyle = '#d4deed';
      ctx.strokeRect(rightX, listY, rightW, 616);

      const drawBars = (
        title: string,
        items: { label: string; count: number }[],
        startY: number,
        color: string,
        maxItems = 6,
      ): number => {
        ctx.fillStyle = '#192c57';
        ctx.font = '700 15px system-ui, -apple-system, sans-serif';
        ctx.fillText(title, rightX + 20, startY);
        const slice = items.slice(0, maxItems);
        const peak = Math.max(1, ...slice.map((i) => i.count));
        let y = startY + 22;
        if (slice.length === 0) {
          ctx.fillStyle = '#64748b';
          ctx.font = '500 13px system-ui, -apple-system, sans-serif';
          ctx.fillText('No data in current filter.', rightX + 20, y);
          return y + 26;
        }
        for (const item of slice) {
          ctx.fillStyle = '#1e293b';
          ctx.font = '600 13px system-ui, -apple-system, sans-serif';
          ctx.fillText(item.label.slice(0, 34), rightX + 20, y);
          ctx.fillText(String(item.count), rightX + rightW - 44, y);
          ctx.fillStyle = '#e2e8f0';
          ctx.fillRect(rightX + 20, y + 6, rightW - 40, 8);
          ctx.fillStyle = color;
          ctx.fillRect(rightX + 20, y + 6, Math.max(6, ((rightW - 40) * item.count) / peak), 8);
          y += 28;
        }
        return y + 14;
      };

      let cursorY = listY + 30;
      if (selectedCounty) {
        cursorY = drawBars(
          `TOP SUB-COUNTIES IN ${selectedCounty.name.toUpperCase()}`,
          selectedCounty.sub_counties.map((s) => ({ label: s.name, count: s.count })),
          cursorY,
          '#1d3c78',
          6,
        );
      } else {
        cursorY = drawBars(
          'TOP COUNTIES',
          topCounties.map((c) => ({ label: c.name, count: c.count })),
          cursorY,
          '#1d3c78',
          6,
        );
      }

      const activeGenders = selectedCounty ? selectedCounty.genders : records.summary.genders;
      cursorY = drawBars(
        'GENDER BREAKDOWN',
        Object.entries(activeGenders)
          .map(([k, count]) => ({ label: labelForGenderKey(k), count }))
          .sort((a, b) => b.count - a.count),
        cursorY,
        '#cbae2d',
        4,
      );

      const activeAges = selectedCounty ? selectedCounty.age_ranges : records.summary.age_ranges;
      drawBars(
        'AGE RANGE BREAKDOWN',
        Object.entries(activeAges)
          .map(([k, count]) => ({ label: labelForAgeKey(k), count }))
          .sort((a, b) => b.count - a.count),
        cursorY,
        '#2b58a3',
        5,
      );

      const pngUrl = canvas.toDataURL('image/png');
      const link = document.createElement('a');
      link.href = pngUrl;
      const slug = selectedCounty ? `${metric}-${selectedCounty.slug}` : metric;
      link.download = `yerh-kenya-demographics-${slug}.png`;
      link.click();
    } finally {
      setDownloading(false);
    }
  }

  const maxCount = records?.summary.max_county_count ?? 0;
  const activeGenders = selectedCounty ? selectedCounty.genders : (records?.summary.genders ?? {});
  const activeAges = selectedCounty
    ? selectedCounty.age_ranges
    : (records?.summary.age_ranges ?? {});
  const activeSectors = selectedCounty ? selectedCounty.sectors : (records?.summary.sectors ?? []);

  return (
    <div className="geo-workspace">
      <div className="geo-toolbar">
        <div className="geo-toolbar-top">
          <div className="geo-metric-pills" role="group" aria-label="Choose geographic layer">
            {METRIC_OPTIONS.map((opt) => (
              <button
                key={opt.id}
                type="button"
                className="geo-metric-pill"
                aria-pressed={metric === opt.id}
                onClick={() => setMetric(opt.id)}
              >
                {opt.label}
              </button>
            ))}
          </div>

          <div className="geo-export-actions">
            {hasFilters && (
              <button
                type="button"
                className="button button-outline button-small"
                onClick={resetFilters}
              >
                <RotateCcw size={14} aria-hidden="true" /> Reset filters
              </button>
            )}
            <button
              type="button"
              className="button button-outline button-small"
              disabled={!records}
              onClick={exportCsv}
            >
              <FileSpreadsheet size={14} aria-hidden="true" /> Export CSV
            </button>
            <button
              type="button"
              className="button button-gold button-small"
              disabled={!records || downloading}
              onClick={() => void downloadPng()}
            >
              <Download size={14} aria-hidden="true" />
              {downloading ? 'Rendering PNG…' : 'Download Map PNG'}
            </button>
          </div>
        </div>

        <div className="geo-filters-grid">
          <label>
            Venture Sector
            <select value={sector} onChange={(e) => setSector(e.target.value)}>
              <option value="">All sectors</option>
              {(records?.filter_options.sectors ?? []).map((item) => (
                <option key={item} value={item}>
                  {item}
                </option>
              ))}
            </select>
          </label>

          <label>
            Gender
            <select value={gender} onChange={(e) => setGender(e.target.value)}>
              <option value="">All genders</option>
              {GENDER_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
              <option value="unspecified">Not specified</option>
            </select>
          </label>

          <label>
            Age Range
            <select value={ageRange} onChange={(e) => setAgeRange(e.target.value)}>
              <option value="">All age ranges</option>
              {AGE_RANGE_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
              <option value="unspecified">Not specified</option>
            </select>
          </label>

          <label>
            User Role
            <select value={role} onChange={(e) => setRole(e.target.value)}>
              <option value="">All roles</option>
              {Object.entries(roleLabels).map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </select>
          </label>

          <label>
            Institution
            <select
              value={institutionId}
              onChange={(e) => {
                setInstitutionId(e.target.value);
                setCohortId('');
              }}
            >
              <option value="">All institutions</option>
              {(records?.filter_options.institutions ?? []).map((inst) => (
                <option key={inst.id} value={String(inst.id)}>
                  {inst.name}
                </option>
              ))}
            </select>
          </label>

          <label>
            Cohort
            <select value={cohortId} onChange={(e) => setCohortId(e.target.value)}>
              <option value="">All cohorts</option>
              {(records?.filter_options.cohorts ?? [])
                .filter((c) => !institutionId || String(c.institution_id) === institutionId)
                .map((c) => (
                  <option key={c.id} value={String(c.id)}>
                    {institutionId ? c.name : `${c.institution_name} · ${c.name}`}
                  </option>
                ))}
            </select>
          </label>

          <label>
            Focus County
            <select
              value={selectedCode ?? ''}
              onChange={(e) => setSelectedCode(e.target.value ? Number(e.target.value) : null)}
            >
              <option value="">All 47 Counties (National)</option>
              {KENYA_COUNTIES.map((c) => (
                <option key={c.code} value={c.code}>
                  {c.name}
                </option>
              ))}
            </select>
          </label>
        </div>
      </div>

      <RecordsFeedback error={error} loading={records === null} />

      {records && (
        <>
          <div className="geo-kpi-strip" aria-label="Geographic summary metrics">
            <div className="geo-kpi-card">
              <strong>{records.summary.total_matched.toLocaleString('en-KE')}</strong>
              <span>
                Total matched ({METRIC_OPTIONS.find((m) => m.id === metric)?.label ?? metric})
              </span>
            </div>
            <div className="geo-kpi-card">
              <strong>{records.summary.mapped_kenya.toLocaleString('en-KE')}</strong>
              <span>
                Mapped across Kenya
                {records.summary.unmapped > 0 ? ` · ${records.summary.unmapped} unmapped` : ''}
              </span>
            </div>
            <div className="geo-kpi-card">
              <strong>{records.summary.counties_covered} / 47</strong>
              <span>Kenyan counties represented</span>
            </div>
            <div className="geo-kpi-card geo-kpi-card--gold">
              <strong>{records.summary.top_county?.name ?? '—'}</strong>
              <span>
                {records.summary.top_county
                  ? `Leading county (${records.summary.top_county.count} records)`
                  : 'No mapped county records yet'}
              </span>
            </div>
          </div>

          <div className="geo-main-grid">
            <section className="geo-map-card" aria-label="Interactive Kenya 47-county map">
              <div className="geo-map-head">
                <div>
                  <h2>Kenya 47-County Distribution Map</h2>
                  <span className="users-meta-text">
                    Click any county to drill down into sub-counties, gender, age ranges, and
                    venture sectors.
                  </span>
                </div>
                {selectedCounty && (
                  <button
                    type="button"
                    className="button button-outline button-small"
                    onClick={() => setSelectedCode(null)}
                  >
                    Back to National View
                  </button>
                )}
              </div>

              <div className="geo-map-stage">
                {hoveredCounty && (
                  <div className="geo-tooltip" role="status">
                    <strong>
                      {hoveredCounty.name} ({hoveredCounty.region})
                    </strong>
                    <span>
                      {METRIC_OPTIONS.find((m) => m.id === metric)?.label}:{' '}
                      <b>{hoveredCounty.count}</b>
                    </span>
                    <span>
                      Members: {hoveredCounty.members} · Ventures: {hoveredCounty.ventures}
                    </span>
                    {hoveredCounty.sub_counties[0] && (
                      <span>Top sub-county: {hoveredCounty.sub_counties[0].name}</span>
                    )}
                  </div>
                )}

                <svg
                  ref={svgRef}
                  viewBox={`0 0 ${SVG_W} ${SVG_H}`}
                  className="geo-map-svg"
                  role="img"
                  aria-label="Interactive choropleth map of Kenya's 47 counties"
                >
                  <g>
                    {PRECOMPUTED_PATHS.map((shape) => {
                      const data = countyByCode.get(shape.code);
                      const count = data?.count ?? 0;
                      const fill = colorForCount(count, maxCount);
                      const isSelected = selectedCode === shape.code;
                      return (
                        <path
                          key={shape.code}
                          d={shape.d}
                          fill={fill}
                          stroke={isSelected ? '#cbae2d' : '#94a8c7'}
                          strokeWidth={isSelected ? 2.6 : 0.85}
                          className={`geo-county-path${isSelected ? ' is-selected' : ''}`}
                          onMouseEnter={() => setHoveredCode(shape.code)}
                          onMouseLeave={() =>
                            setHoveredCode((curr) => (curr === shape.code ? null : curr))
                          }
                          onClick={() =>
                            setSelectedCode((curr) => (curr === shape.code ? null : shape.code))
                          }
                        >
                          <title>
                            {shape.name}: {count}
                          </title>
                        </path>
                      );
                    })}
                  </g>

                  {/* Proportional marker pins + county labels for active counties */}
                  <g pointerEvents="none">
                    {PRECOMPUTED_PATHS.map((shape) => {
                      const data = countyByCode.get(shape.code);
                      const count = data?.count ?? 0;
                      if (count <= 0) return null;
                      const radius = Math.min(
                        18,
                        Math.max(5.5, 5 + (count / Math.max(1, maxCount)) * 13),
                      );
                      return (
                        <g key={`pin-${shape.code}`}>
                          <circle
                            cx={shape.cx}
                            cy={shape.cy}
                            r={radius}
                            fill="rgba(203, 174, 45, 0.88)"
                            stroke="#152e5c"
                            strokeWidth={1.6}
                          />
                          <text
                            x={shape.cx}
                            y={shape.cy + 3.5}
                            textAnchor="middle"
                            fontSize={radius > 10 ? 10 : 8.5}
                            fontWeight={700}
                            fill="#11203e"
                          >
                            {count}
                          </text>
                          <text
                            x={shape.cx}
                            y={shape.cy - radius - 3}
                            textAnchor="middle"
                            fontSize={9.5}
                            fontWeight={700}
                            fill="#0f1f3d"
                            stroke="#ffffff"
                            strokeWidth={2.4}
                            paintOrder="stroke"
                          >
                            {shape.name}
                          </text>
                        </g>
                      );
                    })}
                  </g>
                </svg>
              </div>

              <div className="geo-legend">
                <div className="geo-legend-scale">
                  <span>Lower</span>
                  <span className="geo-legend-swatches" aria-hidden="true">
                    {CHOROPLETH_SCALE.map((hex) => (
                      <span key={hex} style={{ background: hex }} />
                    ))}
                  </span>
                  <span>Higher ({maxCount})</span>
                </div>
                <span>Click any county polygon or choose Focus County to drill down</span>
              </div>
            </section>

            <aside className="geo-side-panel" aria-label="Demographic breakdown panel">
              <div className="geo-panel-head">
                <div>
                  <p className="eyebrow">
                    <MapPin size={13} aria-hidden="true" style={{ verticalAlign: 'text-bottom' }} />{' '}
                    {selectedCounty ? `${selectedCounty.region} Region` : 'Kenya National Summary'}
                  </p>
                  <h3>{selectedCounty ? `${selectedCounty.name} County` : 'All 47 Counties'}</h3>
                </div>
                {selectedCounty && (
                  <button
                    type="button"
                    className="button button-outline button-small"
                    onClick={() => setSelectedCode(null)}
                  >
                    Clear
                  </button>
                )}
              </div>

              {selectedCounty ? (
                <div className="geo-mini-grid">
                  <div className="geo-mini-stat">
                    <strong>{selectedCounty.members}</strong>
                    <span>Members</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{selectedCounty.entrepreneurs}</strong>
                    <span>Entrepreneurs</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{selectedCounty.ventures}</strong>
                    <span>Ventures</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{selectedCounty.graduated}</strong>
                    <span>Graduated</span>
                  </div>
                </div>
              ) : (
                <div className="geo-bar-section">
                  <h4>Top Counties</h4>
                  {topCounties.length === 0 ? (
                    <p className="source-note">No records mapped to Kenyan counties yet.</p>
                  ) : (
                    <div className="geo-bar-list">
                      {topCounties.map((county) => (
                        <div
                          key={county.code}
                          className="geo-bar-row geo-bar-row--clickable"
                          role="button"
                          tabIndex={0}
                          onClick={() => setSelectedCode(county.code)}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                              e.preventDefault();
                              setSelectedCode(county.code);
                            }
                          }}
                        >
                          <div className="geo-bar-label">
                            <span>{county.name}</span>
                            <strong>{county.count}</strong>
                          </div>
                          <div className="geo-bar-track">
                            <div
                              className="geo-bar-fill"
                              style={{
                                width: `${Math.max(4, (county.count / Math.max(1, maxCount)) * 100)}%`,
                              }}
                            />
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}

              {selectedCounty && (
                <div className="geo-bar-section">
                  <h4>Sub-County Breakdown</h4>
                  {selectedCounty.sub_counties.length === 0 ? (
                    <p className="source-note">
                      No sub-county detail recorded yet in {selectedCounty.name}.
                    </p>
                  ) : (
                    <div className="geo-bar-list">
                      {selectedCounty.sub_counties.slice(0, 8).map((sub) => {
                        const peak = selectedCounty.sub_counties[0]?.count ?? 1;
                        return (
                          <div key={sub.name} className="geo-bar-row">
                            <div className="geo-bar-label">
                              <span>{sub.name}</span>
                              <strong>{sub.count}</strong>
                            </div>
                            <div className="geo-bar-track">
                              <div
                                className="geo-bar-fill"
                                style={{ width: `${Math.max(5, (sub.count / peak) * 100)}%` }}
                              />
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              )}

              <BreakdownBars
                title="Gender Distribution"
                entries={Object.entries(activeGenders)
                  .map(([key, count]) => ({ label: labelForGenderKey(key), count }))
                  .sort((a, b) => b.count - a.count)}
                gold
              />

              <BreakdownBars
                title="Age Range Distribution"
                entries={Object.entries(activeAges)
                  .map(([key, count]) => ({ label: labelForAgeKey(key), count }))
                  .sort((a, b) => b.count - a.count)}
              />

              <BreakdownBars
                title="Venture Sectors"
                entries={activeSectors.slice(0, 6).map((s) => ({ label: s.name, count: s.count }))}
                gold
              />
            </aside>
          </div>
        </>
      )}
    </div>
  );
}

function BreakdownBars({
  title,
  entries,
  gold = false,
}: {
  title: string;
  entries: { label: string; count: number }[];
  gold?: boolean;
}) {
  const peak = Math.max(1, ...entries.map((e) => e.count));
  const total = entries.reduce((sum, e) => sum + e.count, 0);
  return (
    <div className="geo-bar-section">
      <h4>{title}</h4>
      {entries.length === 0 ? (
        <p className="source-note">No records in this filter.</p>
      ) : (
        <div className="geo-bar-list">
          {entries.map((entry) => {
            const pct = total > 0 ? Math.round((entry.count / total) * 100) : 0;
            return (
              <div key={entry.label} className="geo-bar-row">
                <div className="geo-bar-label">
                  <span>{entry.label}</span>
                  <strong>
                    {entry.count} ({pct}%)
                  </strong>
                </div>
                <div className="geo-bar-track">
                  <div
                    className={`geo-bar-fill${gold ? ' geo-bar-fill--gold' : ''}`}
                    style={{ width: `${Math.max(4, (entry.count / peak) * 100)}%` }}
                  />
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
