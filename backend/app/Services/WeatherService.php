<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\Config\Config;

/**
 * The weather now, for the dashboards' sky (clear, clouds, rain, a storm...). Google's Weather API
 * when GOOGLE_WEATHER_API_KEY is set in backend/.env (Google Cloud: enable "Weather API"), and
 * Open-Meteo (free, no key) otherwise or whenever Google fails - so the sky works without a key.
 *
 * The place comes from the user's browser, rounded to 0.1 degree (about 11 km) before it gets
 * here; without one, WEATHER_LAT / WEATHER_LON (default Kampala). Nothing about who asked is kept.
 * Each rounded place is cached for 15 minutes in storage/cache/weather, so the whole school makes
 * a handful of calls an hour.
 *
 * Every answer has the same shape:
 *   condition   clear | partly_cloudy | cloudy | fog | drizzle | rain | heavy_rain | thunderstorm
 *   rain_soon   true when it isn't raining yet but rain is likely in the next few hours
 *   is_day, temp_c, rain_chance (0-100, next few hours), description, source, updated_at
 */
final class WeatherService
{
    private const CACHE_SECONDS = 900;
    /** a failed lookup is remembered briefly too, so a down service isn't asked on every page */
    private const FAIL_SECONDS = 300;
    private const RAIN_SOON_PERCENT = 60;
    /** rain the forecast must have in the next 2 hours (mm) for "Rain likely soon" by a station */
    private const RAIN_SOON_MM = 0.5;

    public const CONDITIONS = ['clear', 'partly_cloudy', 'cloudy', 'fog', 'drizzle', 'rain', 'heavy_rain', 'thunderstorm'];

    /** The fallback place (backend/.env), Kampala unless set */
    public static function defaultPlace(): array
    {
        $lat = (float) Config::get('WEATHER_LAT', '0.3476');
        $lon = (float) Config::get('WEATHER_LON', '32.5825');
        return [self::round($lat), self::round($lon)];
    }

    public static function round(float $deg): float
    {
        return round($deg, 1);
    }

    /** The weather at this (rounded) place, or null when no service answered */
    public static function at(float $lat, float $lon): ?array
    {
        $lat = self::round($lat);
        $lon = self::round($lon);
        $file = self::cacheDir() . '/' . sprintf('%.1f_%.1f', $lat, $lon) . '.json';
        $cached = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        if (is_array($cached) && isset($cached['at']) && time() - (int) $cached['at'] < (empty($cached['data']) ? self::FAIL_SECONDS : self::CACHE_SECONDS)) {
            return $cached['data'] ?: null;
        }

        $data = null;
        if (trim((string) Config::get('GOOGLE_WEATHER_API_KEY', '')) !== '') {
            $data = self::fromGoogle($lat, $lon);
        }
        if (!$data) {
            $model = self::fromOpenMeteo($lat, $lon);
            $mm = (float) ($model['_rain_mm'] ?? 0);
            $cloud = $model['_cloud'] ?? null;
            unset($model['_rain_mm'], $model['_cloud']);
            // what a nearby weather station actually saw beats the model's guess (the model often
            // has "drizzle", a storm or thick cloud over Kampala while the sun is out)
            $seen = self::observedNear($lat, $lon);
            if ($seen) {
                $isDay = $model['is_day'] ?? self::isDaytime($lon);
                $text = $seen['condition'] === 'clear' ? ($isDay ? $seen['day'] : $seen['night']) : $seen['text'];
                // "Rain likely soon" only when the model has real rain coming (not just a high
                // chance - it gives 60-90% on dry days here) and the station sees rain clouds or rain about
                $soon = $mm >= self::RAIN_SOON_MM && $seen['rain_about'];
                $data = self::shape($seen['condition'], $isDay, $seen['temp'] ?? ($model['temp_c'] ?? null), (int) ($model['rain_chance'] ?? 0), $text, 'metar:' . $seen['station'], $soon);
            } elseif ($model) {
                // no station near: the model's sky by its cloud cover, never its rain or storms
                if (in_array($model['condition'], ['drizzle', 'rain', 'heavy_rain', 'thunderstorm'], true)) {
                    $c = (int) ($cloud ?? 100);
                    [$model['condition'], $model['description']] = $c < 25 ? ['clear', 'Clear'] : ($c < 70 ? ['partly_cloudy', 'Partly cloudy'] : ['cloudy', 'Cloudy']);
                }
                $model['rain_soon'] = false;
                $data = $model;
            }
        }
        // a service that failed now keeps the last good reading a little longer, if there is one
        if (!$data && is_array($cached) && !empty($cached['data'])) {
            $data = $cached['data'];
        }
        @file_put_contents($file, json_encode(['at' => time(), 'data' => $data]), LOCK_EX);
        return $data;
    }

    // --- Google Weather API ------------------------------------------------------------------

    private static function fromGoogle(float $lat, float $lon): ?array
    {
        $key = trim((string) Config::get('GOOGLE_WEATHER_API_KEY', ''));
        $now = self::getJson('https://weather.googleapis.com/v1/currentConditions:lookup?' . http_build_query([
            'key' => $key, 'location.latitude' => $lat, 'location.longitude' => $lon, 'unitsSystem' => 'METRIC',
        ]));
        if (!$now || empty($now['weatherCondition']['type'])) {
            return null;
        }
        // the chance of rain over the next few hours (the current reading's own chance otherwise)
        $chance = (int) ($now['precipitation']['probability']['percent'] ?? 0);
        $hours = self::getJson('https://weather.googleapis.com/v1/forecast/hours:lookup?' . http_build_query([
            'key' => $key, 'location.latitude' => $lat, 'location.longitude' => $lon, 'hours' => 3, 'unitsSystem' => 'METRIC',
        ]));
        foreach ($hours['forecastHours'] ?? [] as $h) {
            $chance = max($chance, (int) ($h['precipitation']['probability']['percent'] ?? 0));
        }
        $type = strtoupper((string) $now['weatherCondition']['type']);
        return self::shape(
            self::googleCondition($type),
            (bool) ($now['isDaytime'] ?? true),
            isset($now['temperature']['degrees']) ? (float) $now['temperature']['degrees'] : null,
            $chance,
            (string) ($now['weatherCondition']['description']['text'] ?? ucfirst(strtolower(str_replace('_', ' ', $type)))),
            'google'
        );
    }

    /** Google's condition types (CLEAR, MOSTLY_CLOUDY, LIGHT_RAIN_SHOWERS, SCATTERED_THUNDERSTORMS...) */
    private static function googleCondition(string $type): string
    {
        return match (true) {
            str_contains($type, 'THUNDER') => 'thunderstorm',
            str_contains($type, 'HEAVY') && (str_contains($type, 'RAIN') || str_contains($type, 'SHOWER')) => 'heavy_rain',
            str_contains($type, 'LIGHT_RAIN') || str_contains($type, 'DRIZZLE') || $type === 'CHANCE_OF_SHOWERS' => 'drizzle',
            str_contains($type, 'RAIN') || str_contains($type, 'SHOWER') || str_contains($type, 'HAIL') || str_contains($type, 'SNOW') => 'rain',
            str_contains($type, 'FOG') || str_contains($type, 'HAZE') || str_contains($type, 'MIST') => 'fog',
            $type === 'CLOUDY' || $type === 'MOSTLY_CLOUDY' => 'cloudy',
            $type === 'PARTLY_CLOUDY' || $type === 'MOSTLY_CLEAR' || $type === 'WINDY' => 'partly_cloudy',
            default => 'clear',
        };
    }

    // --- Open-Meteo (free, no key) -----------------------------------------------------------

    private static function fromOpenMeteo(float $lat, float $lon): ?array
    {
        $r = self::getJson('https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude' => $lat, 'longitude' => $lon,
            'current' => 'temperature_2m,weather_code,is_day,precipitation,cloud_cover',
            'hourly' => 'precipitation_probability,precipitation',
            'forecast_hours' => 4, 'timezone' => 'auto',
        ]));
        if (!$r || !isset($r['current']['weather_code'])) {
            return null;
        }
        $code = (int) $r['current']['weather_code'];
        $chance = 0;
        foreach ($r['hourly']['precipitation_probability'] ?? [] as $p) {
            $chance = max($chance, (int) $p);
        }
        [$condition, $text] = self::wmo($code);
        // The model's drizzle / light rain with next to no water falling (a trace like 0.03 mm) is
        // its noise, not rain anyone sees: show the sky by its cloud cover instead
        if ($condition === 'drizzle' && (float) ($r['current']['precipitation'] ?? 0) < 0.1) {
            $cloud = (int) ($r['current']['cloud_cover'] ?? 100);
            [$condition, $text] = $cloud < 25 ? ['clear', 'Clear'] : ($cloud < 70 ? ['partly_cloudy', 'Partly cloudy'] : ['cloudy', 'Cloudy']);
        }
        $data = self::shape($condition, (int) ($r['current']['is_day'] ?? 1) === 1, isset($r['current']['temperature_2m']) ? (float) $r['current']['temperature_2m'] : null, $chance, $text, 'open-meteo');
        // for the caller only (not kept): rain the model has in the next 2 hours, and its cloud cover
        $data['_rain_mm'] = array_sum(array_map('floatval', array_slice($r['hourly']['precipitation'] ?? [], 0, 2)));
        $data['_cloud'] = isset($r['current']['cloud_cover']) ? (int) $r['current']['cloud_cover'] : null;
        return $data;
    }

    /** WMO weather codes, as Open-Meteo gives them */
    private static function wmo(int $c): array
    {
        return match (true) {
            $c === 0 => ['clear', 'Clear'],
            $c === 1 => ['partly_cloudy', 'Mainly clear'],
            $c === 2 => ['partly_cloudy', 'Partly cloudy'],
            $c === 3 => ['cloudy', 'Cloudy'],
            $c === 45 || $c === 48 => ['fog', 'Fog'],
            $c >= 51 && $c <= 57 => ['drizzle', 'Drizzle'],
            $c === 61 || $c === 80 => ['drizzle', 'Light rain'],
            $c === 63 || $c === 81 || $c === 66 => ['rain', 'Rain'],
            $c === 65 || $c === 82 || $c === 67 => ['heavy_rain', 'Heavy rain'],
            $c >= 71 && $c <= 77, $c === 85, $c === 86 => ['rain', 'Snow'],
            $c >= 95 => ['thunderstorm', 'Thunderstorm'],
            default => ['partly_cloudy', 'Cloudy spells'],
        };
    }

    // --- Airport weather reports (METAR, aviationweather.gov: free, no key) ------------------------

    /** how far a station may be, and how old its report, to count as the weather here */
    private const STATION_KM = 60;
    private const REPORT_MINUTES = 90;

    /**
     * What the nearest weather station within STATION_KM reported in the last REPORT_MINUTES
     * (Entebbe for Kampala): ['condition', 'text', 'day', 'night', 'temp', 'station'], or null.
     */
    private static function observedNear(float $lat, float $lon): ?array
    {
        $bbox = implode(',', [$lat - 0.5, $lon - 0.5, $lat + 0.5, $lon + 0.5]);
        $reports = self::getJson('https://aviationweather.gov/api/data/metar?' . http_build_query(['bbox' => $bbox, 'format' => 'json', 'hours' => 2]));
        $best = null;
        $bestKm = INF;
        foreach ($reports ?? [] as $m) {
            if (!isset($m['lat'], $m['lon'], $m['obsTime']) || time() - (int) $m['obsTime'] > self::REPORT_MINUTES * 60) {
                continue;
            }
            $km = self::km($lat, $lon, (float) $m['lat'], (float) $m['lon']);
            // the nearest station, and its newest report
            if ($km <= self::STATION_KM && ($km < $bestKm - 0.01 || ($best && abs($km - $bestKm) < 0.01 && $m['obsTime'] > $best['obsTime']))) {
                $best = $m;
                $bestKm = $km;
            }
        }
        if (!$best) {
            return null;
        }
        $wx = ' ' . strtoupper((string) ($best['wxString'] ?? '')) . ' ';
        $cover = strtoupper((string) ($best['cover'] ?? ''));
        // weather happening at the station ("VC" = in the vicinity, not here)
        $here = preg_replace('/\sVC\S*/', ' ', $wx);
        // a bare "TS" is thunder heard within ~10 km of the station with nothing falling there (Entebbe
        // can report it under a few clouds while Kampala is sunny): a storm only with rain/hail falling
        $falling = (bool) preg_match('/RA|SH|DZ|GR|GS|SN|PL/', $here);
        $sky = match (true) {
            str_contains($here, 'TS') && $falling => ['thunderstorm', 'Thunderstorm'],
            (bool) preg_match('/\+\S*(RA|SH)/', $here) => ['heavy_rain', 'Heavy rain'],
            (bool) preg_match('/(-\S*(RA|SH))|DZ/', $here) => ['drizzle', 'Light rain'],
            (bool) preg_match('/RA|SH|GR|SN/', $here) => ['rain', 'Rain'],
            (bool) preg_match('/FG/', $here) => ['fog', 'Fog'],
            $cover === 'OVC' || $cover === 'OVX' => ['cloudy', 'Cloudy'],
            $cover === 'BKN' => ['cloudy', 'Mostly cloudy'],
            $cover === 'SCT' => ['partly_cloudy', 'Partly cloudy'],
            default => ['clear', ''], // SKC, CLR, NSC, CAVOK, FEW
        };
        $few = $cover === 'FEW';
        // rain about: rain or a storm here or in sight, or towering rain clouds (CB/TCU) overhead
        $rainAbout = $falling || (bool) preg_match('/TS|SH|RA/', $wx) || (bool) preg_match('/\d{3}(CB|TCU)/', (string) ($best['rawOb'] ?? ''));
        return [
            'condition' => $sky[0],
            'text' => $sky[1],
            'day' => $few ? 'Mostly sunny' : 'Sunny',
            'night' => $few ? 'Mostly clear' : 'Clear',
            'temp' => isset($best['temp']) ? (float) $best['temp'] : null,
            'station' => (string) ($best['icaoId'] ?? ''),
            'rain_about' => $rainAbout,
        ];
    }

    private static function km(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $p = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $p / 2) ** 2 + cos($lat1 * $p) * cos($lat2 * $p) * sin(($lon2 - $lon1) * $p / 2) ** 2;
        return 12742 * asin(min(1, sqrt($a)));
    }

    /** a rough day/night when no service said: 06:30-18:30 local sun time */
    private static function isDaytime(float $lon): bool
    {
        $hour = fmod(gmdate('G') + gmdate('i') / 60 + $lon / 15 + 24, 24);
        return $hour >= 6.5 && $hour < 18.5;
    }

    // --- helpers -------------------------------------------------------------------------------

    private static function shape(string $condition, bool $isDay, ?float $temp, int $chance, string $text, string $source, ?bool $soon = null): array
    {
        $chance = max(0, min(100, $chance));
        $wet = in_array($condition, ['drizzle', 'rain', 'heavy_rain', 'thunderstorm'], true);
        return [
            'condition' => $condition,
            'rain_soon' => !$wet && ($soon ?? $chance >= self::RAIN_SOON_PERCENT),
            'is_day' => $isDay,
            'temp_c' => $temp !== null ? (int) round($temp) : null,
            'rain_chance' => $chance,
            'description' => mb_substr(trim($text), 0, 60),
            'source' => $source,
            'updated_at' => date('c'),
        ];
    }

    private static function getJson(string $url): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code !== 200) {
            // never log the URL: Google's has the key in it
            error_log('[weather] ' . parse_url($url, PHP_URL_HOST) . ' answered ' . $code);
            return null;
        }
        $data = json_decode((string) $body, true);
        return is_array($data) ? $data : null;
    }

    private static function cacheDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/cache/weather';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }
}
