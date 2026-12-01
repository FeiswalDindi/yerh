import {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
  type PointerEvent as ReactPointerEvent,
  type WheelEvent as ReactWheelEvent,
} from 'react';
import {
  ArrowLeft,
  ChevronDown,
  ChevronRight,
  ChevronUp,
  Download,
  FileSpreadsheet,
  MapPin,
  Maximize2,
  Move,
  RotateCcw,
  SlidersHorizontal,
  X,
  ZoomIn,
  ZoomOut,
} from 'lucide-react';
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
  type DemographicsGeoArea,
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

type ViewBox = { x: number; y: number; w: number; h: number };

const FEATURES = (countyOutlines as { features: GeoFeature[] }).features;

const SVG_W = 680;
const SVG_H = 780;
const PAD = 26;
const MIN_LNG = 33.85;
const MAX_LNG = 41.95;
const MIN_LAT = -4.75;
const MAX_LAT = 5.55;
const NATIONAL_VIEW: ViewBox = { x: 0, y: 0, w: SVG_W, h: SVG_H };
const MIN_ZOOM_BOX_W = 52; // ~13x zoom max

function projectPoint(lng: number, lat: number): [number, number] {
  const x = PAD + ((lng - MIN_LNG) / (MAX_LNG - MIN_LNG)) * (SVG_W - PAD * 2);
  const y = PAD + ((MAX_LAT - lat) / (MAX_LAT - MIN_LAT)) * (SVG_H - PAD * 2);
  return [Math.round(x * 10) / 10, Math.round(y * 10) / 10];
}

function collectRings(geometry: GeoFeature['geometry']): number[][][] {
  if (geometry.type === 'Polygon') {
    return geometry.coordinates as number[][][];
  }
  return (geometry.coordinates as number[][][][]).flat();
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

function computeBBox(geometry: GeoFeature['geometry']): {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
  w: number;
  h: number;
} {
  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  for (const ring of collectRings(geometry)) {
    for (const pt of ring) {
      const [x, y] = projectPoint(pt[0]!, pt[1]!);
      if (x < minX) minX = x;
      if (y < minY) minY = y;
      if (x > maxX) maxX = x;
      if (y > maxY) maxY = y;
    }
  }
  if (!Number.isFinite(minX)) {
    return { minX: 0, minY: 0, maxX: SVG_W, maxY: SVG_H, w: SVG_W, h: SVG_H };
  }
  return {
    minX,
    minY,
    maxX,
    maxY,
    w: Math.max(8, maxX - minX),
    h: Math.max(8, maxY - minY),
  };
}

const PRECOMPUTED_PATHS = FEATURES.map((feature) => {
  const meta = KENYA_COUNTIES.find((c) => c.code === feature.properties.code);
  const bbox = computeBBox(feature.geometry);
  const [cx, cy] = meta
    ? projectPoint(meta.centroid.lng, meta.centroid.lat)
    : [(bbox.minX + bbox.maxX) / 2, (bbox.minY + bbox.maxY) / 2];
  return {
    code: feature.properties.code,
    name: feature.properties.name,
    d: collectRings(feature.geometry).map(ringToPath).join(' '),
    cx,
    cy,
    bbox,
  };
});

function clampViewBox(vb: ViewBox): ViewBox {
  const aspect = SVG_H / SVG_W;
  const w = Math.min(SVG_W, Math.max(MIN_ZOOM_BOX_W, vb.w));
  const h = w * aspect;
  const maxX = Math.max(0, SVG_W - w);
  const maxY = Math.max(0, SVG_H - h);
  return {
    x: Math.min(maxX, Math.max(0, vb.x)),
    y: Math.min(maxY, Math.max(0, vb.y)),
    w,
    h,
  };
}

function fitBBoxToViewBox(
  bbox: { minX: number; minY: number; maxX: number; maxY: number; w: number; h: number },
  paddingFactor = 1.48,
): ViewBox {
  const aspect = SVG_H / SVG_W;
  const paddedW = Math.max(bbox.w * paddingFactor, 68);
  const paddedH = Math.max(bbox.h * paddingFactor, 68 * aspect);
  let targetW = paddedW;
  let targetH = targetW * aspect;
  if (targetH < paddedH) {
    targetH = paddedH;
    targetW = targetH / aspect;
  }
  const centerX = (bbox.minX + bbox.maxX) / 2;
  const centerY = (bbox.minY + bbox.maxY) / 2;
  return clampViewBox({
    x: centerX - targetW / 2,
    y: centerY - targetH / 2,
    w: targetW,
    h: targetH,
  });
}

function focusSpotViewBox(spotX: number, spotY: number, baseBox: ViewBox, factor = 0.56): ViewBox {
  const w = Math.max(MIN_ZOOM_BOX_W, baseBox.w * factor);
  const h = w * (SVG_H / SVG_W);
  return clampViewBox({
    x: spotX - w / 2,
    y: spotY - h / 2,
    w,
    h,
  });
}

/**
 * Deterministic spatial coordinates inside a county's bounding box for its sub-counties
 * so tapping a county reveals clean, clickable sub-county hotspots directly on the zoomed county.
 */
function layoutSubCountySpots(
  bbox: { minX: number; minY: number; maxX: number; maxY: number; w: number; h: number },
  names: string[],
): Map<string, { x: number; y: number }> {
  const map = new Map<string, { x: number; y: number }>();
  const total = names.length;
  if (total === 0) return map;
  const cx = (bbox.minX + bbox.maxX) / 2;
  const cy = (bbox.minY + bbox.maxY) / 2;
  if (total === 1) {
    map.set(names[0]!, { x: cx, y: cy });
    return map;
  }
  const cols = Math.ceil(Math.sqrt(total));
  const rows = Math.ceil(total / cols);
  const spanX = bbox.w * 0.62;
  const spanY = bbox.h * 0.62;
  names.forEach((name, idx) => {
    const col = idx % cols;
    const row = Math.floor(idx / cols);
    const itemsInRow = row === rows - 1 ? total - row * cols : cols;
    const fx = itemsInRow === 1 ? 0.5 : col / (itemsInRow - 1);
    const fy = rows === 1 ? 0.5 : row / (rows - 1);
    map.set(name, {
      x: cx + (fx - 0.5) * spanX,
      y: cy + (fy - 0.5) * spanY,
    });
  });
  return map;
}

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

function normKey(value: string): string {
  return value.trim().toLowerCase().replace(/\s+/g, ' ');
}

export function DemographicsGeoWorkspace() {
  const [metric, setMetric] = useState<DemographicsGeoMetric>('members');
  const [sector, setSector] = useState('');
  const [gender, setGender] = useState('');
  const [ageRange, setAgeRange] = useState('');
  const [role, setRole] = useState('');
  const [institutionId, setInstitutionId] = useState('');
  const [cohortId, setCohortId] = useState('');
  const [filtersOpen, setFiltersOpen] = useState(false);

  // 3-level drill-down state: National -> County (Sub-Counties view) -> Sub-County (Constituencies view) -> Focused Constituency
  const [selectedCode, setSelectedCode] = useState<number | null>(null);
  const [selectedSubCounty, setSelectedSubCounty] = useState<string | null>(null);
  const [selectedConstituency, setSelectedConstituency] = useState<string | null>(null);
  const [hoveredCode, setHoveredCode] = useState<number | null>(null);
  const [hoveredZoneLabel, setHoveredZoneLabel] = useState<string | null>(null);
  const [downloading, setDownloading] = useState(false);

  // Smooth interactive camera state (viewBox) + drag-to-pan refs
  const [viewBox, setViewBox] = useState<ViewBox>(NATIONAL_VIEW);
  const viewBoxRef = useRef<ViewBox>(NATIONAL_VIEW);
  const animFrameRef = useRef<number | null>(null);
  const [isPanning, setIsPanning] = useState(false);
  const panStateRef = useRef<{
    active: boolean;
    moved: boolean;
    startX: number;
    startY: number;
    originBox: ViewBox;
  }>({ active: false, moved: false, startX: 0, startY: 0, originBox: NATIONAL_VIEW });
  const suppressNextClickRef = useRef(false);

  const svgRef = useRef<SVGSVGElement>(null);

  const animateToViewBox = useCallback((target: ViewBox) => {
    const clamped = clampViewBox(target);
    if (animFrameRef.current !== null) {
      cancelAnimationFrame(animFrameRef.current);
      animFrameRef.current = null;
    }
    const start = viewBoxRef.current;
    const duration = 260;
    const t0 = performance.now();

    const step = (now: number) => {
      const progress = Math.min(1, (now - t0) / duration);
      const eased = 1 - Math.pow(1 - progress, 3);
      const next: ViewBox = {
        x: start.x + (clamped.x - start.x) * eased,
        y: start.y + (clamped.y - start.y) * eased,
        w: start.w + (clamped.w - start.w) * eased,
        h: start.h + (clamped.h - start.h) * eased,
      };
      viewBoxRef.current = next;
      setViewBox(next);
      if (progress < 1) {
        animFrameRef.current = requestAnimationFrame(step);
      } else {
        animFrameRef.current = null;
      }
    };
    animFrameRef.current = requestAnimationFrame(step);
  }, []);

  useEffect(() => {
    return () => {
      if (animFrameRef.current !== null) cancelAnimationFrame(animFrameRef.current);
    };
  }, []);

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

  const shapeByCode = useMemo(() => {
    const map = new Map<number, (typeof PRECOMPUTED_PATHS)[number]>();
    for (const shape of PRECOMPUTED_PATHS) {
      map.set(shape.code, shape);
    }
    return map;
  }, []);

  const selectedCounty = selectedCode ? (countyByCode.get(selectedCode) ?? null) : null;
  const selectedCountyMeta = useMemo(
    () => (selectedCode ? (KENYA_COUNTIES.find((c) => c.code === selectedCode) ?? null) : null),
    [selectedCode],
  );
  const selectedShape = selectedCode ? (shapeByCode.get(selectedCode) ?? null) : null;
  const hoveredCounty = hoveredCode ? (countyByCode.get(hoveredCode) ?? null) : null;

  // Complete merged Sub-County list for the selected County (all official sub-counties + any recorded stats)
  const mergedSubCounties = useMemo(() => {
    if (!selectedCounty) return [];
    const byNorm = new Map<string, DemographicsGeoArea>();
    for (const item of selectedCounty.sub_counties ?? []) {
      byNorm.set(normKey(item.name), item);
    }
    const list: (DemographicsGeoArea & { mappedConstituency?: string | null })[] = [];
    const seen = new Set<string>();
    for (const official of selectedCountyMeta?.subCounties ?? []) {
      const key = normKey(official.name);
      seen.add(key);
      const stats = byNorm.get(key);
      list.push(
        stats
          ? { ...stats, mappedConstituency: official.constituency }
          : {
              name: official.name,
              count: 0,
              members: 0,
              entrepreneurs: 0,
              ventures: 0,
              graduated: 0,
              genders: {},
              age_ranges: {},
              sectors: [],
              constituencies: [],
              mappedConstituency: official.constituency,
            },
      );
    }
    // Include any legacy/free-text sub-county recorded in backend not in official list
    for (const extra of selectedCounty.sub_counties ?? []) {
      if (!seen.has(normKey(extra.name))) {
        list.push({ ...extra, mappedConstituency: null });
      }
    }
    return list.sort((a, b) => b.count - a.count || a.name.localeCompare(b.name));
  }, [selectedCounty, selectedCountyMeta]);

  const subCountySpots = useMemo(() => {
    if (!selectedShape || mergedSubCounties.length === 0) {
      return new Map<string, { x: number; y: number }>();
    }
    return layoutSubCountySpots(
      selectedShape.bbox,
      mergedSubCounties.map((s) => s.name),
    );
  }, [selectedShape, mergedSubCounties]);

  // Complete merged Constituency list for the selected County & Sub-County view
  const mergedConstituencies = useMemo(() => {
    if (!selectedCounty) return [];
    const byNorm = new Map<string, DemographicsGeoArea>();
    for (const item of selectedCounty.constituencies ?? []) {
      byNorm.set(normKey(item.name), item);
    }
    const officialSub = selectedCountyMeta?.subCounties.find(
      (s) => selectedSubCounty && normKey(s.name) === normKey(selectedSubCounty),
    );
    const activeSubStats = selectedSubCounty
      ? mergedSubCounties.find((s) => normKey(s.name) === normKey(selectedSubCounty))
      : null;
    const subConstNames = new Set(
      (activeSubStats?.constituencies ?? []).map((c) => normKey(c.name)),
    );
    if (officialSub?.constituency) {
      subConstNames.add(normKey(officialSub.constituency));
    }
    if (selectedSubCounty) {
      subConstNames.add(normKey(selectedSubCounty));
    }

    const list: (DemographicsGeoArea & { matchesSubCounty: boolean })[] = [];
    const seen = new Set<string>();
    for (const name of selectedCountyMeta?.constituencies ?? []) {
      const key = normKey(name);
      seen.add(key);
      const stats = byNorm.get(key);
      const matchesSub =
        subConstNames.has(key) ||
        Boolean(
          selectedSubCounty &&
          stats?.sub_county &&
          normKey(stats.sub_county) === normKey(selectedSubCounty),
        );
      list.push(
        stats
          ? { ...stats, matchesSubCounty: matchesSub }
          : {
              name,
              sub_county: matchesSub ? selectedSubCounty : null,
              count: 0,
              members: 0,
              entrepreneurs: 0,
              ventures: 0,
              graduated: 0,
              genders: {},
              age_ranges: {},
              sectors: [],
              matchesSubCounty: matchesSub,
            },
      );
    }
    for (const extra of selectedCounty.constituencies ?? []) {
      const key = normKey(extra.name);
      if (!seen.has(key)) {
        const matchesSub =
          subConstNames.has(key) ||
          Boolean(
            selectedSubCounty &&
            extra.sub_county &&
            normKey(extra.sub_county) === normKey(selectedSubCounty),
          );
        list.push({ ...extra, matchesSubCounty: matchesSub });
      }
    }
    return list.sort(
      (a, b) =>
        Number(b.matchesSubCounty) - Number(a.matchesSubCounty) ||
        b.count - a.count ||
        a.name.localeCompare(b.name),
    );
  }, [selectedCounty, selectedCountyMeta, selectedSubCounty, mergedSubCounties]);

  const activeSubCountyRecord = useMemo(
    () =>
      selectedSubCounty
        ? (mergedSubCounties.find((s) => normKey(s.name) === normKey(selectedSubCounty)) ?? null)
        : null,
    [mergedSubCounties, selectedSubCounty],
  );

  const activeConstituencyRecord = useMemo(
    () =>
      selectedConstituency
        ? (mergedConstituencies.find((c) => normKey(c.name) === normKey(selectedConstituency)) ??
          null)
        : null,
    [mergedConstituencies, selectedConstituency],
  );

  // Drill-down navigation helpers with automatic smooth camera zoom
  const zoomToNational = useCallback(() => {
    setSelectedCode(null);
    setSelectedSubCounty(null);
    setSelectedConstituency(null);
    setHoveredZoneLabel(null);
    animateToViewBox(NATIONAL_VIEW);
  }, [animateToViewBox]);

  const zoomToCounty = useCallback(
    (code: number) => {
      setSelectedCode(code);
      setSelectedSubCounty(null);
      setSelectedConstituency(null);
      setHoveredZoneLabel(null);
      const shape = shapeByCode.get(code);
      if (shape) {
        animateToViewBox(fitBBoxToViewBox(shape.bbox, 1.48));
      }
    },
    [shapeByCode, animateToViewBox],
  );

  const zoomToSubCounty = useCallback(
    (subName: string) => {
      if (!selectedShape) return;
      setSelectedSubCounty(subName);
      setSelectedConstituency(null);
      const countyBox = fitBBoxToViewBox(selectedShape.bbox, 1.48);
      const spot = subCountySpots.get(subName);
      if (spot) {
        animateToViewBox(focusSpotViewBox(spot.x, spot.y, countyBox, 0.56));
      } else {
        animateToViewBox(focusSpotViewBox(selectedShape.cx, selectedShape.cy, countyBox, 0.62));
      }
    },
    [selectedShape, subCountySpots, animateToViewBox],
  );

  const stepOutOneLevel = useCallback(() => {
    if (selectedConstituency) {
      setSelectedConstituency(null);
      return;
    }
    if (selectedSubCounty && selectedCode !== null) {
      zoomToCounty(selectedCode);
      return;
    }
    if (selectedCode !== null) {
      zoomToNational();
      return;
    }
    animateToViewBox(NATIONAL_VIEW);
  }, [
    selectedConstituency,
    selectedSubCounty,
    selectedCode,
    zoomToCounty,
    zoomToNational,
    animateToViewBox,
  ]);

  // Manual zoom in / zoom out around current view center
  const zoomByFactor = useCallback(
    (scaleFactor: number, focalPoint?: { x: number; y: number }) => {
      const current = viewBoxRef.current;
      const nextW = current.w * scaleFactor;
      const nextH = nextW * (SVG_H / SVG_W);
      const fx = focalPoint ? (focalPoint.x - current.x) / current.w : 0.5;
      const fy = focalPoint ? (focalPoint.y - current.y) / current.h : 0.5;
      const next = clampViewBox({
        x: current.x + (current.w - nextW) * fx,
        y: current.y + (current.h - nextH) * fy,
        w: nextW,
        h: nextH,
      });
      animateToViewBox(next);
    },
    [animateToViewBox],
  );

  // Escape steps out one zoom level
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && (selectedCode !== null || viewBoxRef.current.w < SVG_W - 2)) {
        stepOutOneLevel();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [selectedCode, stepOutOneLevel]);

  // Mouse wheel zoom directly on the map SVG
  function handleMapWheel(event: ReactWheelEvent<SVGSVGElement>) {
    event.preventDefault();
    const svg = svgRef.current;
    if (!svg) return;
    const rect = svg.getBoundingClientRect();
    const current = viewBoxRef.current;
    const relX = (event.clientX - rect.left) / Math.max(1, rect.width);
    const relY = (event.clientY - rect.top) / Math.max(1, rect.height);
    const focalX = current.x + relX * current.w;
    const focalY = current.y + relY * current.h;
    const factor = event.deltaY < 0 ? 0.8 : 1.25;
    const nextW = current.w * factor;
    const nextH = nextW * (SVG_H / SVG_W);
    const next = clampViewBox({
      x: focalX - relX * nextW,
      y: focalY - relY * nextH,
      w: nextW,
      h: nextH,
    });
    if (animFrameRef.current !== null) {
      cancelAnimationFrame(animFrameRef.current);
      animFrameRef.current = null;
    }
    viewBoxRef.current = next;
    setViewBox(next);
  }

  // Click-and-drag pan when zoomed in
  function handlePointerDown(event: ReactPointerEvent<SVGSVGElement>) {
    if (event.button !== 0 || viewBoxRef.current.w >= SVG_W - 2) return;
    panStateRef.current = {
      active: true,
      moved: false,
      startX: event.clientX,
      startY: event.clientY,
      originBox: { ...viewBoxRef.current },
    };
    setIsPanning(true);
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function handlePointerMove(event: ReactPointerEvent<SVGSVGElement>) {
    const pan = panStateRef.current;
    if (!pan.active || !svgRef.current) return;
    const dxPx = event.clientX - pan.startX;
    const dyPx = event.clientY - pan.startY;
    if (Math.hypot(dxPx, dyPx) > 4) {
      pan.moved = true;
    }
    if (!pan.moved) return;
    const rect = svgRef.current.getBoundingClientRect();
    const scaleX = pan.originBox.w / Math.max(1, rect.width);
    const scaleY = pan.originBox.h / Math.max(1, rect.height);
    const next = clampViewBox({
      x: pan.originBox.x - dxPx * scaleX,
      y: pan.originBox.y - dyPx * scaleY,
      w: pan.originBox.w,
      h: pan.originBox.h,
    });
    viewBoxRef.current = next;
    setViewBox(next);
  }

  function handlePointerUp(event: ReactPointerEvent<SVGSVGElement>) {
    const pan = panStateRef.current;
    if (!pan.active) return;
    if (pan.moved) {
      suppressNextClickRef.current = true;
      setTimeout(() => {
        suppressNextClickRef.current = false;
      }, 60);
    }
    pan.active = false;
    setIsPanning(false);
    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId);
    }
  }

  const topCounties = useMemo(
    () =>
      [...(records?.counties ?? [])]
        .filter((c) => c.count > 0)
        .sort((a, b) => b.count - a.count || a.name.localeCompare(b.name))
        .slice(0, 10),
    [records],
  );

  const zoomPercent = Math.round((SVG_W / viewBox.w) * 100);
  const scaleRatio = viewBox.w / SVG_W; // Used to keep strokes & labels crisp at every zoom level

  const activeScopeTitle = activeConstituencyRecord
    ? `${activeConstituencyRecord.name} Constituency`
    : activeSubCountyRecord
      ? `${activeSubCountyRecord.name} Sub-County`
      : selectedCounty
        ? `${selectedCounty.name} County`
        : 'All 47 Counties';

  const activeScopeSubtitle = activeConstituencyRecord
    ? `${selectedCounty?.name ?? ''} County · ${selectedSubCounty ?? activeConstituencyRecord.sub_county ?? 'Constituency View'}`
    : activeSubCountyRecord
      ? `${selectedCounty?.name ?? ''} County · Constituencies View`
      : selectedCounty
        ? `${selectedCounty.region} Region · Sub-Counties View`
        : 'Kenya National Summary';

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
    if (selectedCounty) {
      const scopeParts = [selectedCounty.name];
      if (selectedSubCounty) scopeParts.push(selectedSubCounty);
      if (selectedConstituency) scopeParts.push(selectedConstituency);
      chips.push(`Zoom: ${scopeParts.join(' › ')}`);
    }
    return chips;
  }, [
    metric,
    sector,
    gender,
    ageRange,
    role,
    institutionId,
    cohortId,
    records,
    selectedCounty,
    selectedSubCounty,
    selectedConstituency,
  ]);

  const hasFilters = Boolean(
    sector || gender || ageRange || role || institutionId || cohortId || selectedCode !== null,
  );

  const activeFilterChips = useMemo(() => {
    const items: { key: string; label: string; onClear: () => void }[] = [];
    if (sector) {
      items.push({ key: 'sector', label: `Sector: ${sector}`, onClear: () => setSector('') });
    }
    if (gender) {
      items.push({
        key: 'gender',
        label: `Gender: ${labelForGenderKey(gender)}`,
        onClear: () => setGender(''),
      });
    }
    if (ageRange) {
      items.push({
        key: 'age',
        label: `Age: ${labelForAgeKey(ageRange)}`,
        onClear: () => setAgeRange(''),
      });
    }
    if (role) {
      items.push({
        key: 'role',
        label: `Role: ${roleLabels[role as Role] ?? role}`,
        onClear: () => setRole(''),
      });
    }
    if (institutionId) {
      const inst = records?.filter_options.institutions.find((i) => String(i.id) === institutionId);
      items.push({
        key: 'institution',
        label: `Institution: ${inst?.name ?? institutionId}`,
        onClear: () => {
          setInstitutionId('');
          setCohortId('');
        },
      });
    }
    if (cohortId) {
      const coh = records?.filter_options.cohorts.find((c) => String(c.id) === cohortId);
      items.push({
        key: 'cohort',
        label: `Cohort: ${coh?.name ?? cohortId}`,
        onClear: () => setCohortId(''),
      });
    }
    if (selectedCounty) {
      const scopeParts = [selectedCounty.name];
      if (selectedSubCounty) scopeParts.push(selectedSubCounty);
      if (selectedConstituency) scopeParts.push(selectedConstituency);
      items.push({
        key: 'county',
        label: `Area: ${scopeParts.join(' › ')}`,
        onClear: zoomToNational,
      });
    }
    return items;
  }, [
    sector,
    gender,
    ageRange,
    role,
    institutionId,
    cohortId,
    records,
    selectedCounty,
    selectedSubCounty,
    selectedConstituency,
    zoomToNational,
  ]);

  function resetFilters() {
    setSector('');
    setGender('');
    setAgeRange('');
    setRole('');
    setInstitutionId('');
    setCohortId('');
    zoomToNational();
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
      'Top Constituency',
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
        c.constituencies?.[0]?.name ?? '',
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

      ctx.fillStyle = '#f8fafd';
      ctx.fillRect(0, 0, W, H);

      ctx.fillStyle = '#192c57';
      ctx.fillRect(0, 0, W, 118);
      ctx.fillStyle = '#cbae2d';
      ctx.fillRect(0, 114, W, 4);

      ctx.fillStyle = '#f5db75';
      ctx.font = '700 15px system-ui, -apple-system, sans-serif';
      ctx.fillText('YOUTH ENTREPRENEURSHIP RESOURCE HUB · KENYA GEO-DEMOGRAPHICS', 44, 38);

      const metricLabel = METRIC_OPTIONS.find((m) => m.id === metric)?.label ?? metric;
      const reportTitle = selectedCounty
        ? `${[selectedCounty.name, selectedSubCounty, selectedConstituency].filter(Boolean).join(' › ')} — ${metricLabel}`
        : `Kenya National View — ${metricLabel}`;
      ctx.fillStyle = '#ffffff';
      ctx.font = '700 30px system-ui, -apple-system, sans-serif';
      ctx.fillText(reportTitle.slice(0, 62), 44, 82);

      ctx.fillStyle = 'rgba(255,255,255,0.82)';
      ctx.font = '500 14px system-ui, -apple-system, sans-serif';
      ctx.fillText(`Generated ${new Date().toLocaleString('en-KE')}`, W - 310, 42);

      ctx.fillStyle = '#eef3fb';
      ctx.fillRect(44, 136, W - 88, 42);
      ctx.strokeStyle = '#cbd8ec';
      ctx.strokeRect(44, 136, W - 88, 42);
      ctx.fillStyle = '#192c57';
      ctx.font = '600 14px system-ui, -apple-system, sans-serif';
      ctx.fillText(`Active filters: ${activeFilterSummary.join('   •   ')}`.slice(0, 160), 60, 162);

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

      ctx.fillStyle = '#475569';
      ctx.font = '600 13px system-ui, -apple-system, sans-serif';
      ctx.fillText(
        `Zoom: ${zoomPercent}%  ·  Density (0 → Peak):`,
        mapBoxX + 24,
        mapBoxY + mapBoxH - 22,
      );
      CHOROPLETH_SCALE.forEach((hex, idx) => {
        ctx.fillStyle = hex;
        ctx.fillRect(mapBoxX + 250 + idx * 34, mapBoxY + mapBoxH - 34, 32, 16);
        ctx.strokeStyle = '#94a3b8';
        ctx.strokeRect(mapBoxX + 250 + idx * 34, mapBoxY + mapBoxH - 34, 32, 16);
      });

      const rightX = 860;
      const rightW = W - rightX - 44;
      const activeStats = activeConstituencyRecord ?? activeSubCountyRecord ?? selectedCounty;
      const kpis = activeStats
        ? [
            { label: 'Members', value: String(activeStats.members) },
            { label: 'Entrepreneurs', value: String(activeStats.entrepreneurs) },
            { label: 'Ventures', value: String(activeStats.ventures) },
            { label: 'Graduated', value: String(activeStats.graduated) },
          ]
        : [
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
      if (selectedSubCounty && selectedCounty) {
        cursorY = drawBars(
          `CONSTITUENCIES (${selectedSubCounty.toUpperCase()})`,
          mergedConstituencies
            .filter((c) => c.matchesSubCounty || c.count > 0)
            .map((c) => ({ label: c.name, count: c.count })),
          cursorY,
          '#1d3c78',
          6,
        );
      } else if (selectedCounty) {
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

      const activeGendersObj =
        activeConstituencyRecord?.genders ??
        activeSubCountyRecord?.genders ??
        selectedCounty?.genders ??
        records.summary.genders;
      cursorY = drawBars(
        'GENDER BREAKDOWN',
        Object.entries(activeGendersObj)
          .map(([k, count]) => ({ label: labelForGenderKey(k), count }))
          .sort((a, b) => b.count - a.count),
        cursorY,
        '#cbae2d',
        4,
      );

      const activeAgesObj =
        activeConstituencyRecord?.age_ranges ??
        activeSubCountyRecord?.age_ranges ??
        selectedCounty?.age_ranges ??
        records.summary.age_ranges;
      drawBars(
        'AGE RANGE BREAKDOWN',
        Object.entries(activeAgesObj)
          .map(([k, count]) => ({ label: labelForAgeKey(k), count }))
          .sort((a, b) => b.count - a.count),
        cursorY,
        '#2b58a3',
        5,
      );

      const pngUrl = canvas.toDataURL('image/png');
      const link = document.createElement('a');
      link.href = pngUrl;
      const slugParts = [metric, selectedCounty?.slug, selectedSubCounty, selectedConstituency]
        .filter(Boolean)
        .map((s) =>
          String(s)
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-'),
        );
      link.download = `yerh-kenya-demographics-${slugParts.join('-')}.png`;
      link.click();
    } finally {
      setDownloading(false);
    }
  }

  const maxCount = records?.summary.max_county_count ?? 0;
  const maxSubCount = useMemo(
    () => Math.max(1, ...mergedSubCounties.map((s) => s.count)),
    [mergedSubCounties],
  );
  const maxConstCount = useMemo(
    () => Math.max(1, ...mergedConstituencies.map((c) => c.count)),
    [mergedConstituencies],
  );

  const activeScopeStats = activeConstituencyRecord ?? activeSubCountyRecord ?? selectedCounty;
  const activeGenders =
    activeConstituencyRecord?.genders ??
    activeSubCountyRecord?.genders ??
    selectedCounty?.genders ??
    records?.summary.genders ??
    {};
  const activeAges =
    activeConstituencyRecord?.age_ranges ??
    activeSubCountyRecord?.age_ranges ??
    selectedCounty?.age_ranges ??
    records?.summary.age_ranges ??
    {};
  const activeSectors =
    activeConstituencyRecord?.sectors ??
    activeSubCountyRecord?.sectors ??
    selectedCounty?.sectors ??
    records?.summary.sectors ??
    [];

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
            <button
              type="button"
              className={`button button-outline button-small geo-filter-toggle${filtersOpen ? ' is-open' : ''}${activeFilterChips.length > 0 ? ' has-active' : ''}`}
              aria-expanded={filtersOpen}
              aria-controls="geo-filters-panel"
              onClick={() => setFiltersOpen((open) => !open)}
            >
              <SlidersHorizontal size={14} aria-hidden="true" />
              <span>Filters</span>
              {activeFilterChips.length > 0 && (
                <span className="geo-filter-count">{activeFilterChips.length}</span>
              )}
              {filtersOpen ? (
                <ChevronUp size={14} aria-hidden="true" />
              ) : (
                <ChevronDown size={14} aria-hidden="true" />
              )}
            </button>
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

        {!filtersOpen && activeFilterChips.length > 0 && (
          <div className="geo-active-chips" aria-label="Active geographic filters">
            {activeFilterChips.map((chip) => (
              <button
                key={chip.key}
                type="button"
                className="geo-active-chip"
                onClick={chip.onClear}
                title={`Remove ${chip.label}`}
              >
                <span>{chip.label}</span>
                <X size={12} aria-hidden="true" />
              </button>
            ))}
          </div>
        )}

        {filtersOpen && (
          <div id="geo-filters-panel" className="geo-filters-grid">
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
                onChange={(e) => {
                  if (e.target.value) {
                    zoomToCounty(Number(e.target.value));
                  } else {
                    zoomToNational();
                  }
                }}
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
        )}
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
            <section className="geo-map-card" aria-label="Interactive Kenya 47-county zoom map">
              <div className="geo-map-head">
                <div>
                  <h2>
                    {selectedSubCounty && selectedCounty
                      ? `${selectedSubCounty} Sub-County — Constituency View`
                      : selectedCounty
                        ? `${selectedCounty.name} County — Sub-County View`
                        : 'Kenya 47-County Interactive Map'}
                  </h2>
                  <span className="users-meta-text">
                    {selectedSubCounty
                      ? 'Inspect constituencies inside this sub-county. Use −, Back, or Esc to zoom back out.'
                      : selectedCounty
                        ? 'Tap any sub-county hotspot or zone card below to zoom into its full constituency view.'
                        : 'Tap any county to zoom into its sub-counties, or use scroll wheel / + / − to zoom freely.'}
                  </span>
                </div>
                {(selectedCode !== null || zoomPercent > 102) && (
                  <div className="geo-head-actions">
                    {selectedCode !== null && (
                      <button
                        type="button"
                        className="button button-outline button-small"
                        onClick={stepOutOneLevel}
                      >
                        <ArrowLeft size={14} aria-hidden="true" /> Zoom out 1 level
                      </button>
                    )}
                    <button
                      type="button"
                      className="button button-outline button-small"
                      onClick={zoomToNational}
                    >
                      <Maximize2 size={14} aria-hidden="true" /> Full Kenya
                    </button>
                  </div>
                )}
              </div>

              {/* Interactive drill-down breadcrumb bar */}
              <nav className="geo-breadcrumbs" aria-label="Map zoom level breadcrumbs">
                <button
                  type="button"
                  className={`geo-crumb${selectedCode === null ? ' is-current' : ''}`}
                  onClick={zoomToNational}
                >
                  Kenya (47 Counties)
                </button>
                {selectedCounty && (
                  <>
                    <ChevronRight size={14} aria-hidden="true" />
                    <button
                      type="button"
                      className={`geo-crumb${selectedSubCounty === null ? ' is-current' : ''}`}
                      onClick={() => zoomToCounty(selectedCounty.code)}
                    >
                      {selectedCounty.name} County
                    </button>
                  </>
                )}
                {selectedSubCounty && (
                  <>
                    <ChevronRight size={14} aria-hidden="true" />
                    <button
                      type="button"
                      className={`geo-crumb${selectedConstituency === null ? ' is-current' : ''}`}
                      onClick={() => setSelectedConstituency(null)}
                    >
                      {selectedSubCounty} Sub-County
                    </button>
                  </>
                )}
                {selectedConstituency && (
                  <>
                    <ChevronRight size={14} aria-hidden="true" />
                    <span className="geo-crumb is-current">
                      {selectedConstituency} Constituency
                    </span>
                  </>
                )}
              </nav>

              <div
                className={`geo-map-stage${zoomPercent > 105 ? ' is-zoomed' : ''}${isPanning ? ' is-panning' : ''}`}
              >
                {/* Floating Zoom In / Zoom Out / Step Out / Reset controls */}
                <div className="geo-zoom-controls" role="group" aria-label="Map zoom controls">
                  <button
                    type="button"
                    className="geo-zoom-btn"
                    title="Zoom in (+)"
                    aria-label="Zoom in"
                    onClick={() => zoomByFactor(0.72)}
                  >
                    <ZoomIn size={16} aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    className="geo-zoom-btn"
                    title="Zoom out (−)"
                    aria-label="Zoom out"
                    onClick={() => {
                      if (viewBox.w * 1.38 >= SVG_W - 4 && selectedCode !== null) {
                        zoomToNational();
                      } else {
                        zoomByFactor(1.38);
                      }
                    }}
                  >
                    <ZoomOut size={16} aria-hidden="true" />
                  </button>
                  {selectedCode !== null && (
                    <button
                      type="button"
                      className="geo-zoom-btn"
                      title="Step out one zone level (Esc)"
                      aria-label="Step out one zone level"
                      onClick={stepOutOneLevel}
                    >
                      <ArrowLeft size={16} aria-hidden="true" />
                    </button>
                  )}
                  <button
                    type="button"
                    className="geo-zoom-btn"
                    title="Reset to National Kenya view"
                    aria-label="Reset map view"
                    onClick={zoomToNational}
                  >
                    <Maximize2 size={15} aria-hidden="true" />
                  </button>
                  <span className="geo-zoom-readout" title="Current map zoom">
                    {zoomPercent}%
                  </span>
                </div>

                {(hoveredCounty || hoveredZoneLabel) && (
                  <div className="geo-tooltip" role="status">
                    {hoveredZoneLabel ? (
                      <>
                        <strong>{hoveredZoneLabel}</strong>
                        <span>Click to zoom into full view</span>
                      </>
                    ) : (
                      hoveredCounty && (
                        <>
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
                        </>
                      )
                    )}
                  </div>
                )}

                {zoomPercent > 105 && (
                  <div className="geo-pan-hint" aria-hidden="true">
                    <Move size={12} /> Drag to pan · Scroll to zoom
                  </div>
                )}

                <svg
                  ref={svgRef}
                  viewBox={`${viewBox.x} ${viewBox.y} ${viewBox.w} ${viewBox.h}`}
                  className="geo-map-svg"
                  role="img"
                  aria-label="Interactive zoomable map of Kenya counties, sub-counties, and constituencies"
                  onWheel={handleMapWheel}
                  onPointerDown={handlePointerDown}
                  onPointerMove={handlePointerMove}
                  onPointerUp={handlePointerUp}
                  onPointerCancel={handlePointerUp}
                >
                  <g>
                    {PRECOMPUTED_PATHS.map((shape) => {
                      const data = countyByCode.get(shape.code);
                      const count = data?.count ?? 0;
                      const fill = colorForCount(count, maxCount);
                      const isSelected = selectedCode === shape.code;
                      const dimmed = selectedCode !== null && !isSelected;
                      return (
                        <path
                          key={shape.code}
                          d={shape.d}
                          fill={isSelected ? '#dde8fb' : fill}
                          fillOpacity={dimmed ? 0.28 : 1}
                          stroke={isSelected ? '#192c57' : '#94a8c7'}
                          strokeWidth={(isSelected ? 2.4 : 0.9) * scaleRatio}
                          className={`geo-county-path${isSelected ? ' is-selected' : ''}`}
                          onMouseEnter={() => {
                            setHoveredZoneLabel(null);
                            setHoveredCode(shape.code);
                          }}
                          onMouseLeave={() =>
                            setHoveredCode((curr) => (curr === shape.code ? null : curr))
                          }
                          onClick={() => {
                            if (suppressNextClickRef.current) return;
                            if (selectedCode === shape.code && !selectedSubCounty) {
                              zoomToNational();
                            } else {
                              zoomToCounty(shape.code);
                            }
                          }}
                          onDoubleClick={(e) => {
                            e.stopPropagation();
                            zoomToCounty(shape.code);
                          }}
                        >
                          <title>
                            {shape.name}: {count}
                          </title>
                        </path>
                      );
                    })}
                  </g>

                  {/* Level 0: National proportional pins */}
                  {selectedCode === null && (
                    <g pointerEvents="none">
                      {PRECOMPUTED_PATHS.map((shape) => {
                        const data = countyByCode.get(shape.code);
                        const count = data?.count ?? 0;
                        if (count <= 0) return null;
                        const radius =
                          Math.min(18, Math.max(5.5, 5 + (count / Math.max(1, maxCount)) * 13)) *
                          Math.sqrt(scaleRatio);
                        return (
                          <g key={`pin-${shape.code}`}>
                            <circle
                              cx={shape.cx}
                              cy={shape.cy}
                              r={radius}
                              fill="rgba(203, 174, 45, 0.9)"
                              stroke="#152e5c"
                              strokeWidth={1.6 * scaleRatio}
                            />
                            <text
                              x={shape.cx}
                              y={shape.cy + 3.2 * Math.sqrt(scaleRatio)}
                              textAnchor="middle"
                              fontSize={
                                (radius > 10 * Math.sqrt(scaleRatio) ? 10 : 8.5) *
                                Math.sqrt(scaleRatio)
                              }
                              fontWeight={700}
                              fill="#11203e"
                            >
                              {count}
                            </text>
                            <text
                              x={shape.cx}
                              y={shape.cy - radius - 3 * scaleRatio}
                              textAnchor="middle"
                              fontSize={9.5 * Math.sqrt(scaleRatio)}
                              fontWeight={700}
                              fill="#0f1f3d"
                              stroke="#ffffff"
                              strokeWidth={2.4 * scaleRatio}
                              paintOrder="stroke"
                            >
                              {shape.name}
                            </text>
                          </g>
                        );
                      })}
                    </g>
                  )}

                  {/* Level 1 & Level 2: Interactive Sub-County hotspots directly inside the zoomed County */}
                  {selectedCounty && selectedShape && mergedSubCounties.length > 0 && (
                    <g>
                      {mergedSubCounties.map((sub) => {
                        const spot = subCountySpots.get(sub.name);
                        if (!spot) return null;
                        const isFocusedSub =
                          selectedSubCounty && normKey(selectedSubCounty) === normKey(sub.name);
                        const baseR =
                          sub.count > 0 ? 7 + (sub.count / Math.max(1, maxSubCount)) * 9 : 5.2;
                        const r = (isFocusedSub ? baseR * 1.25 : baseR) * scaleRatio;
                        const fontSize = (isFocusedSub ? 11.5 : 9.5) * scaleRatio;
                        return (
                          <g
                            key={`sub-${sub.name}`}
                            className="geo-sub-hotspot"
                            style={{ cursor: 'pointer' }}
                            onMouseEnter={() => {
                              setHoveredCode(null);
                              setHoveredZoneLabel(
                                `${sub.name} Sub-County (${sub.count} ${METRIC_OPTIONS.find((m) => m.id === metric)?.label.toLowerCase() ?? 'records'})`,
                              );
                            }}
                            onMouseLeave={() => setHoveredZoneLabel(null)}
                            onClick={(e) => {
                              e.stopPropagation();
                              if (suppressNextClickRef.current) return;
                              zoomToSubCounty(sub.name);
                            }}
                          >
                            {isFocusedSub && (
                              <circle
                                cx={spot.x}
                                cy={spot.y}
                                r={r * 1.65}
                                fill="rgba(203, 174, 45, 0.25)"
                                stroke="#cbae2d"
                                strokeWidth={1.6 * scaleRatio}
                              />
                            )}
                            <circle
                              cx={spot.x}
                              cy={spot.y}
                              r={r}
                              fill={
                                isFocusedSub ? '#cbae2d' : sub.count > 0 ? '#192c57' : '#ffffff'
                              }
                              stroke={isFocusedSub ? '#11203e' : '#192c57'}
                              strokeWidth={1.6 * scaleRatio}
                            />
                            <text
                              x={spot.x}
                              y={spot.y + 3 * scaleRatio}
                              textAnchor="middle"
                              fontSize={8.5 * scaleRatio}
                              fontWeight={700}
                              fill={
                                isFocusedSub ? '#11203e' : sub.count > 0 ? '#ffffff' : '#192c57'
                              }
                              pointerEvents="none"
                            >
                              {sub.count}
                            </text>
                            <text
                              x={spot.x}
                              y={spot.y - r - 3 * scaleRatio}
                              textAnchor="middle"
                              fontSize={fontSize}
                              fontWeight={isFocusedSub ? 800 : 700}
                              fill={isFocusedSub ? '#11203e' : '#192c57'}
                              stroke="#ffffff"
                              strokeWidth={2.6 * scaleRatio}
                              paintOrder="stroke"
                              pointerEvents="none"
                            >
                              {sub.name}
                            </text>
                          </g>
                        );
                      })}
                    </g>
                  )}
                </svg>
              </div>

              {/* Full Interactive Sub-County View (Level 1) & Full Constituency View (Level 2) */}
              {selectedCounty && !selectedSubCounty && (
                <div className="geo-zone-explorer" aria-label="Full sub-county view">
                  <div className="geo-zone-explorer-head">
                    <div>
                      <p className="eyebrow">Zoom Level 2 · Full Sub-County View</p>
                      <h3>
                        Sub-Counties in {selectedCounty.name} ({mergedSubCounties.length})
                      </h3>
                    </div>
                    <span className="users-meta-text">
                      Tap any sub-county to zoom into its Constituency View
                    </span>
                  </div>
                  <div className="geo-zone-grid">
                    {mergedSubCounties.map((sub) => (
                      <button
                        key={sub.name}
                        type="button"
                        className={`geo-zone-tile${sub.count > 0 ? ' has-data' : ''}`}
                        onClick={() => zoomToSubCounty(sub.name)}
                      >
                        <div className="geo-zone-tile-top">
                          <strong>{sub.name}</strong>
                          <span className="geo-zone-count">{sub.count}</span>
                        </div>
                        <div className="geo-zone-tile-meta">
                          <span>Members: {sub.members}</span>
                          <span>Ventures: {sub.ventures}</span>
                        </div>
                        <div className="geo-bar-track">
                          <div
                            className="geo-bar-fill"
                            style={{
                              width:
                                sub.count > 0
                                  ? `${Math.max(8, (sub.count / maxSubCount) * 100)}%`
                                  : '0%',
                            }}
                          />
                        </div>
                        <span className="geo-zone-cta">
                          Zoom into constituencies <ChevronRight size={13} aria-hidden="true" />
                        </span>
                      </button>
                    ))}
                  </div>
                </div>
              )}

              {selectedCounty && selectedSubCounty && (
                <div
                  className="geo-zone-explorer geo-zone-explorer--constituency"
                  aria-label="Full constituency view"
                >
                  <div className="geo-zone-explorer-head">
                    <div>
                      <p className="eyebrow">Zoom Level 3 · Full Constituency View</p>
                      <h3>
                        {selectedSubCounty} Sub-County · Constituencies ({selectedCounty.name})
                      </h3>
                    </div>
                    <button
                      type="button"
                      className="button button-outline button-small"
                      onClick={() => zoomToCounty(selectedCounty.code)}
                    >
                      <ArrowLeft size={14} aria-hidden="true" /> All Sub-Counties
                    </button>
                  </div>
                  <div className="geo-zone-grid">
                    {mergedConstituencies.map((constituency) => {
                      const isPicked =
                        selectedConstituency &&
                        normKey(selectedConstituency) === normKey(constituency.name);
                      return (
                        <button
                          key={constituency.name}
                          type="button"
                          className={`geo-zone-tile${constituency.matchesSubCounty ? ' is-match' : ''}${isPicked ? ' is-selected' : ''}${constituency.count > 0 ? ' has-data' : ''}`}
                          onClick={() =>
                            setSelectedConstituency((curr) =>
                              curr && normKey(curr) === normKey(constituency.name)
                                ? null
                                : constituency.name,
                            )
                          }
                        >
                          <div className="geo-zone-tile-top">
                            <strong>{constituency.name}</strong>
                            <span className="geo-zone-count">{constituency.count}</span>
                          </div>
                          {constituency.matchesSubCounty && (
                            <span className="geo-zone-pill">In {selectedSubCounty}</span>
                          )}
                          <div className="geo-zone-tile-meta">
                            <span>Members: {constituency.members}</span>
                            <span>Entrepreneurs: {constituency.entrepreneurs}</span>
                            <span>Ventures: {constituency.ventures}</span>
                          </div>
                          <div className="geo-bar-track">
                            <div
                              className="geo-bar-fill geo-bar-fill--gold"
                              style={{
                                width:
                                  constituency.count > 0
                                    ? `${Math.max(8, (constituency.count / maxConstCount) * 100)}%`
                                    : '0%',
                              }}
                            />
                          </div>
                        </button>
                      );
                    })}
                  </div>
                </div>
              )}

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
                <span>
                  County → Sub-County → Constituency · Wheel, + / −, Drag, or Esc to navigate
                </span>
              </div>
            </section>

            <aside className="geo-side-panel" aria-label="Demographic breakdown panel">
              <div className="geo-panel-head">
                <div>
                  <p className="eyebrow">
                    <MapPin size={13} aria-hidden="true" style={{ verticalAlign: 'text-bottom' }} />{' '}
                    {activeScopeSubtitle}
                  </p>
                  <h3>{activeScopeTitle}</h3>
                </div>
                {selectedCode !== null && (
                  <button
                    type="button"
                    className="button button-outline button-small"
                    onClick={stepOutOneLevel}
                  >
                    Back
                  </button>
                )}
              </div>

              {activeScopeStats ? (
                <div className="geo-mini-grid">
                  <div className="geo-mini-stat">
                    <strong>{activeScopeStats.members}</strong>
                    <span>Members</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{activeScopeStats.entrepreneurs}</strong>
                    <span>Entrepreneurs</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{activeScopeStats.ventures}</strong>
                    <span>Ventures</span>
                  </div>
                  <div className="geo-mini-stat">
                    <strong>{activeScopeStats.graduated}</strong>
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
                          onClick={() => zoomToCounty(county.code)}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                              e.preventDefault();
                              zoomToCounty(county.code);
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

              {selectedCounty && !selectedSubCounty && (
                <div className="geo-bar-section">
                  <h4>Active Sub-Counties (click to zoom)</h4>
                  {selectedCounty.sub_counties.length === 0 ? (
                    <p className="source-note">
                      No sub-county detail recorded yet in {selectedCounty.name}. Tap any sub-county
                      tile on the left to inspect constituencies.
                    </p>
                  ) : (
                    <div className="geo-bar-list">
                      {selectedCounty.sub_counties.slice(0, 8).map((sub) => {
                        const peak = selectedCounty.sub_counties[0]?.count ?? 1;
                        return (
                          <div
                            key={sub.name}
                            className="geo-bar-row geo-bar-row--clickable"
                            role="button"
                            tabIndex={0}
                            onClick={() => zoomToSubCounty(sub.name)}
                            onKeyDown={(e) => {
                              if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                zoomToSubCounty(sub.name);
                              }
                            }}
                          >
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
