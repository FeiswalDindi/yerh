<?php

namespace App\Domain\Geo;

use Illuminate\Support\Str;

final class KenyaLocations
{
    /**
     * Common Kenyan towns/cities that differ from their county name so legacy free-text
     * entries automatically map to the accurate Kenyan county for Geo Demographics.
     *
     * @var array<string, string>
     */
    private const TOWN_TO_COUNTY = [
        'eldoret' => 'Uasin Gishu',
        'thika' => 'Kiambu',
        'ruiru' => 'Kiambu',
        'kikuyu' => 'Kiambu',
        'limuru' => 'Kiambu',
        'juja' => 'Kiambu',
        'naivasha' => 'Nakuru',
        'gilgil' => 'Nakuru',
        'molo' => 'Nakuru',
        'malindi' => 'Kilifi',
        'watamu' => 'Kilifi',
        'mtwapa' => 'Kilifi',
        'diani' => 'Kwale',
        'ukunda' => 'Kwale',
        'nanyuki' => 'Laikipia',
        'nyahururu' => 'Laikipia',
        'kitale' => 'Trans Nzoia',
        'athi river' => 'Machakos',
        'mlolongo' => 'Machakos',
        'syokimau' => 'Machakos',
        'kangundo' => 'Machakos',
        'kitengela' => 'Kajiado',
        'ongata rongai' => 'Kajiado',
        'rongai' => 'Kajiado',
        'ngong' => 'Kajiado',
        'voi' => 'Taita Taveta',
        'taveta' => 'Taita Taveta',
        'lodwar' => 'Turkana',
        'kapenguria' => 'West Pokot',
        'maralal' => 'Samburu',
        'kapsabet' => 'Nandi',
        'iten' => 'Elgeyo Marakwet',
        'kabarnet' => 'Baringo',
        'kerugoya' => 'Kirinyaga',
        'karatina' => 'Nyeri',
        'othaya' => 'Nyeri',
        'ol kalou' => 'Nyandarua',
        'chuka' => 'Tharaka Nithi',
        'maua' => 'Meru',
        'mwingi' => 'Kitui',
        'wote' => 'Makueni',
        'webuye' => 'Bungoma',
        'kimilili' => 'Bungoma',
        'mumias' => 'Kakamega',
        'mbale' => 'Vihiga',
        'bondo' => 'Siaya',
        'oyugis' => 'Homa Bay',
        'mbita' => 'Homa Bay',
        'awendo' => 'Migori',
        'kehancha' => 'Migori',
        'nyamira' => 'Nyamira',
        'moyale' => 'Marsabit',
        'hola' => 'Tana River',
        'karen' => 'Nairobi',
        'westlands' => 'Nairobi',
        'kilimani' => 'Nairobi',
        'kasarani' => 'Nairobi',
        'embakasi' => 'Nairobi',
        'langata' => 'Nairobi',
        'kibera' => 'Nairobi',
        'roysambu' => 'Nairobi',
        'ruaka' => 'Kiambu',
        'nyali' => 'Mombasa',
        'likoni' => 'Mombasa',
        'kisauni' => 'Mombasa',
    ];

    /** @var list<array<string, mixed>>|null */
    private static ?array $counties = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $byKey = null;

    /** @var array<string, array{county: array<string, mixed>, subCounty: string}>|null */
    private static ?array $bySubCounty = null;

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        if (self::$counties !== null) {
            return self::$counties;
        }

        $path = resource_path('data/kenya-locations.json');
        $raw = is_file($path) ? file_get_contents($path) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        self::$counties = is_array($decoded) ? $decoded : [];

        self::$byKey = [];
        self::$bySubCounty = [];
        foreach (self::$counties as $county) {
            $normName = self::normalize((string) ($county['name'] ?? ''));
            $normSlug = self::normalize((string) ($county['slug'] ?? ''));
            $normCapital = self::normalize((string) ($county['capital'] ?? ''));
            if ($normName !== '') {
                self::$byKey[$normName] = $county;
                self::$byKey[$normName.' county'] = $county;
            }
            if ($normSlug !== '') {
                self::$byKey[$normSlug] = $county;
            }
            if ($normCapital !== '' && ! isset(self::$byKey[$normCapital])) {
                self::$byKey[$normCapital] = $county;
            }

            foreach ($county['subCounties'] ?? [] as $sub) {
                $subName = (string) ($sub['name'] ?? '');
                $normSub = self::normalize($subName);
                if ($normSub !== '' && ! isset(self::$bySubCounty[$normSub])) {
                    self::$bySubCounty[$normSub] = ['county' => $county, 'subCounty' => $subName];
                }
            }
            foreach ($county['constituencies'] ?? [] as $constName) {
                $normConst = self::normalize((string) $constName);
                if ($normConst !== '' && ! isset(self::$bySubCounty[$normConst])) {
                    self::$bySubCounty[$normConst] = ['county' => $county, 'subCounty' => (string) $constName];
                }
            }
        }

        return self::$counties;
    }

    /**
     * Resolve a raw location string (structured "County · Sub-County · Constituency" or legacy free text)
     * into a canonical Kenyan county + optional sub-county + optional constituency.
     *
     * @return array{code: int, county: string, slug: string, region: string, sub_county: string|null, constituency: string|null}|null
     */
    public static function resolve(?string $location): ?array
    {
        if (! is_string($location) || trim($location) === '') {
            return null;
        }

        self::all();
        $cleaned = trim($location);
        $segments = array_values(array_filter(
            array_map('trim', preg_split('/\s*(?:·|,|\/|-|—|\|)\s*/u', $cleaned) ?: []),
            static fn (string $part): bool => $part !== '' && self::normalize($part) !== 'kenya',
        ));

        // 1. Direct segment match on county name / slug / capital.
        foreach ($segments as $idx => $segment) {
            $norm = self::normalize($segment);
            if (isset(self::$byKey[$norm])) {
                $county = self::$byKey[$norm];
                $subCounty = self::extractSubCounty($county, $segments, $idx);
                $constituency = self::extractConstituency($county, $segments, $idx, $subCounty);

                return self::formatMatch($county, $subCounty, $constituency);
            }
        }

        // 2. Town-to-county lookup across segments.
        foreach ($segments as $segment) {
            $norm = self::normalize($segment);
            if (isset(self::TOWN_TO_COUNTY[$norm])) {
                $target = self::normalize(self::TOWN_TO_COUNTY[$norm]);
                if (isset(self::$byKey[$target])) {
                    $county = self::$byKey[$target];
                    $subCounty = self::extractSubCounty($county, $segments, -1) ?? $segment;
                    $constituency = self::extractConstituency($county, $segments, -1, $subCounty);

                    return self::formatMatch($county, $subCounty, $constituency);
                }
            }
        }

        // 3. Direct sub-county / constituency segment lookup.
        foreach ($segments as $segment) {
            $norm = self::normalize($segment);
            if (isset(self::$bySubCounty[$norm])) {
                $hit = self::$bySubCounty[$norm];
                $constituency = self::extractConstituency($hit['county'], $segments, -1, $hit['subCounty']);

                return self::formatMatch($hit['county'], $hit['subCounty'], $constituency);
            }
        }

        // 4. Whole-string substring scan for county names or known towns.
        $wholeNorm = ' '.self::normalize($cleaned).' ';
        foreach (self::TOWN_TO_COUNTY as $town => $countyName) {
            if (str_contains($wholeNorm, ' '.$town.' ')) {
                $target = self::normalize($countyName);
                if (isset(self::$byKey[$target])) {
                    $county = self::$byKey[$target];
                    $subCounty = ucwords($town);
                    $constituency = self::extractConstituency($county, $segments, -1, $subCounty);

                    return self::formatMatch($county, $subCounty, $constituency);
                }
            }
        }
        foreach (self::$counties ?? [] as $county) {
            $normName = self::normalize((string) $county['name']);
            if ($normName !== '' && str_contains($wholeNorm, ' '.$normName.' ')) {
                $subCounty = self::extractSubCounty($county, $segments, -1);
                $constituency = self::extractConstituency($county, $segments, -1, $subCounty);

                return self::formatMatch($county, $subCounty, $constituency);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $county
     * @param  list<string>  $segments
     */
    private static function extractSubCounty(array $county, array $segments, int $countyIdx): ?string
    {
        $validSubs = [];
        foreach ($county['subCounties'] ?? [] as $sub) {
            $name = (string) ($sub['name'] ?? '');
            if ($name !== '') {
                $validSubs[self::normalize($name)] = $name;
            }
        }
        foreach ($county['constituencies'] ?? [] as $constName) {
            $norm = self::normalize((string) $constName);
            if ($norm !== '' && ! isset($validSubs[$norm])) {
                $validSubs[$norm] = (string) $constName;
            }
        }

        foreach ($segments as $idx => $segment) {
            if ($idx === $countyIdx) {
                continue;
            }
            $norm = self::normalize($segment);
            if (isset($validSubs[$norm])) {
                return $validSubs[$norm];
            }
        }

        if ($countyIdx === 0 && isset($segments[1])) {
            return $segments[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $county
     * @param  list<string>  $segments
     */
    private static function extractConstituency(array $county, array $segments, int $countyIdx, ?string $subCounty): ?string
    {
        $validConstituencies = [];
        foreach ($county['constituencies'] ?? [] as $constName) {
            $label = (string) $constName;
            if ($label !== '') {
                $validConstituencies[self::normalize($label)] = $label;
            }
        }

        // Prefer an explicit segment matching a constituency (checking later segments first when sub-county & constituency differ).
        foreach (array_reverse($segments, true) as $idx => $segment) {
            if ($idx === $countyIdx) {
                continue;
            }
            $norm = self::normalize($segment);
            if (isset($validConstituencies[$norm])) {
                return $validConstituencies[$norm];
            }
        }

        // Fallback to the sub-county's mapped constituency in the Kenya dataset.
        if ($subCounty !== null) {
            $normSub = self::normalize($subCounty);
            foreach ($county['subCounties'] ?? [] as $sub) {
                if (self::normalize((string) ($sub['name'] ?? '')) === $normSub && ! empty($sub['constituency'])) {
                    return (string) $sub['constituency'];
                }
            }
            if (isset($validConstituencies[$normSub])) {
                return $validConstituencies[$normSub];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $county
     * @return array{code: int, county: string, slug: string, region: string, sub_county: string|null, constituency: string|null}
     */
    private static function formatMatch(array $county, ?string $subCounty, ?string $constituency = null): array
    {
        return [
            'code' => (int) $county['code'],
            'county' => (string) $county['name'],
            'slug' => (string) $county['slug'],
            'region' => (string) ($county['region'] ?? ''),
            'sub_county' => $subCounty,
            'constituency' => $constituency,
        ];
    }

    private static function normalize(string $value): string
    {
        $value = Str::lower(trim($value));
        $value = str_replace(["'", '’', '-', '/', '.'], ' ', $value);

        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
