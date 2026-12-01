import rawCounties from '../data/kenya-locations.json';

export interface KenyaSubCounty {
  name: string;
  constituency: string | null;
}

export interface KenyaCounty {
  code: number;
  name: string;
  slug: string;
  capital: string;
  region: string;
  centroid: { lat: number; lng: number };
  subCounties: KenyaSubCounty[];
  constituencies: string[];
}

export const KENYA_COUNTIES: readonly KenyaCounty[] = rawCounties as KenyaCounty[];

export const OUTSIDE_KENYA_VALUE = '__outside_kenya__';

const TOWN_TO_COUNTY: Record<string, string> = {
  eldoret: 'Uasin Gishu',
  thika: 'Kiambu',
  ruiru: 'Kiambu',
  kikuyu: 'Kiambu',
  limuru: 'Kiambu',
  juja: 'Kiambu',
  naivasha: 'Nakuru',
  malindi: 'Kilifi',
  diani: 'Kwale',
  nanyuki: 'Laikipia',
  kitale: 'Trans Nzoia',
  'athi river': 'Machakos',
  kitengela: 'Kajiado',
  rongai: 'Kajiado',
  'ongata rongai': 'Kajiado',
  ngong: 'Kajiado',
  voi: 'Taita Taveta',
  lodwar: 'Turkana',
  kapsabet: 'Nandi',
  iten: 'Elgeyo Marakwet',
  kabarnet: 'Baringo',
  kerugoya: 'Kirinyaga',
  chuka: 'Tharaka Nithi',
  wote: 'Makueni',
  webuye: 'Bungoma',
  mumias: 'Kakamega',
};

function norm(value: string): string {
  return value
    .toLowerCase()
    .replace(/['’\-/.]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

export function findKenyaCounty(nameOrSlug: string): KenyaCounty | undefined {
  const n = norm(nameOrSlug).replace(/\s+county$/, '');
  if (!n) return undefined;
  return KENYA_COUNTIES.find(
    (c) => norm(c.name) === n || norm(c.slug) === n || norm(c.capital) === n,
  );
}

export interface ParsedKenyaLocation {
  county: string;
  subCounty: string;
  constituency: string;
  outsideText: string;
}

export function parseKenyaLocation(raw?: string | null): ParsedKenyaLocation {
  const cleaned = (raw ?? '').trim();
  if (!cleaned) {
    return { county: '', subCounty: '', constituency: '', outsideText: '' };
  }

  const parts = cleaned
    .split(/\s*(?:·|,|\/|—|\|)\s*/u)
    .map((p) => p.trim())
    .filter((p) => p !== '' && norm(p) !== 'kenya');

  let matchedCounty: KenyaCounty | undefined;
  let countyIdx = -1;

  for (let i = 0; i < parts.length; i++) {
    const found = findKenyaCounty(parts[i]!);
    if (found) {
      matchedCounty = found;
      countyIdx = i;
      break;
    }
  }

  if (!matchedCounty) {
    for (const part of parts) {
      const mapped = TOWN_TO_COUNTY[norm(part)];
      if (mapped) {
        matchedCounty = findKenyaCounty(mapped);
        break;
      }
    }
  }

  if (!matchedCounty) {
    for (const part of parts) {
      const target = norm(part);
      const hit = KENYA_COUNTIES.find(
        (c) =>
          c.subCounties.some((s) => norm(s.name) === target) ||
          c.constituencies.some((con) => norm(con) === target),
      );
      if (hit) {
        matchedCounty = hit;
        break;
      }
    }
  }

  if (!matchedCounty) {
    return {
      county: OUTSIDE_KENYA_VALUE,
      subCounty: '',
      constituency: '',
      outsideText: cleaned,
    };
  }

  let subCounty = '';
  let constituency = '';

  for (let i = 0; i < parts.length; i++) {
    if (i === countyIdx) continue;
    const target = norm(parts[i]!);
    if (!subCounty) {
      const subHit = matchedCounty.subCounties.find((s) => norm(s.name) === target);
      if (subHit) {
        subCounty = subHit.name;
        if (subHit.constituency && !constituency) {
          constituency = subHit.constituency;
        }
        continue;
      }
    }
    if (!constituency) {
      const constHit = matchedCounty.constituencies.find((c) => norm(c) === target);
      if (constHit) {
        constituency = constHit;
      }
    }
  }

  return {
    county: matchedCounty.name,
    subCounty,
    constituency,
    outsideText: '',
  };
}

export function formatKenyaLocation(parts: ParsedKenyaLocation): string {
  if (!parts.county) return '';
  if (parts.county === OUTSIDE_KENYA_VALUE) {
    return parts.outsideText.trim().slice(0, 120);
  }
  const segments = [parts.county];
  if (parts.subCounty) {
    segments.push(parts.subCounty);
  }
  if (parts.constituency && norm(parts.constituency) !== norm(parts.subCounty)) {
    segments.push(parts.constituency);
  }
  return segments.join(' · ').slice(0, 120);
}
