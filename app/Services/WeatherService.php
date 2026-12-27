<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class WeatherService
{
    /**
     * Open-Meteo does not find some Libyan cities by their Arabic names.
     */
    private const LIBYAN_ALIASES = [
        'طرابلس' => 'Tripoli',
        'طرابلس الغرب' => 'Tripoli',
        'البيضاء' => 'Al Bayda',
        'الخمس' => 'Al Khums',
        'سرت' => 'Sirte',
        'المرج' => 'Al Marj',
        'بني وليد' => 'Bani Walid',
        'ترهونة' => 'Tarhuna',
        'زوارة' => 'Zuwara',
        'درنه' => 'Derna',
        'مصراتة' => 'Misrata',
        'إجدابيا' => 'Ajdabiya',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forCity(string $city): array
    {
        $city = trim($city);
        $key = 'weather:v1:'.sha1(mb_strtolower($city));

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $location = $this->locate($city);

            if ($location === null) {
                $result = ['status' => 'not_found'];
                Cache::put($key, $result, now()->addMinutes(30));

                return $result;
            }

            $weatherKey = 'weather:v1:current:'.$location['latitude'].':'.$location['longitude'];
            $current = Cache::get($weatherKey);

            if (! is_array($current)) {
                $data = $this->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $location['latitude'],
                    'longitude' => $location['longitude'],
                    'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m',
                    'timezone' => 'auto',
                ]);

                $current = $data['current'] ?? null;
                if (! is_array($current) || ! isset($current['temperature_2m'], $current['weather_code'])) {
                    throw new RuntimeException('Invalid weather response.');
                }

                Cache::put($weatherKey, $current, now()->addMinutes(30));
            }

            return [
                'status' => 'ok',
                'location' => $location,
                'current' => $current,
                'description' => $this->describe((int) $current['weather_code']),
            ];
        } catch (Throwable $e) {
            Log::warning('Unable to load dashboard weather.', ['exception' => $e::class, 'message' => $e->getMessage()]);

            $result = ['status' => 'error'];
            Cache::put($key, $result, now()->addMinutes(2));

            return $result;
        }
    }

    /**
     * @return array{name: string, country: string, latitude: float, longitude: float}|null
     */
    private function locate(string $city): ?array
    {
        $key = 'weather:v1:location:'.sha1(mb_strtolower($city));
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached['location'];
        }

        $parts = preg_split('/[,،]/u', $city, 2) ?: [$city];
        $name = trim($parts[0]);
        $country = isset($parts[1]) ? trim($parts[1]) : '';
        $location = null;

        if ($name !== '') {
            if ($country !== '') {
                $code = $this->countryCode($country);
                $location = $this->find($name, $code, $country, exactOnly: false);
            } else {
                $location = $this->find($name, 'LY', 'ليبيا', exactOnly: true)
                    ?? $this->find($name, null, null, exactOnly: false);
            }
        }

        Cache::put(
            $key,
            ['location' => $location],
            $location === null ? now()->addMinutes(30) : now()->addDays(30),
        );

        return $location;
    }

    /**
     * @return array{name: string, country: string, latitude: float, longitude: float}|null
     */
    private function find(string $name, ?string $code, ?string $country, bool $exactOnly): ?array
    {
        $alias = null;
        if ($code === 'LY') {
            foreach (self::LIBYAN_ALIASES as $arabic => $english) {
                if ($this->normalize($arabic) === $this->normalize($name)) {
                    $alias = $english;
                    break;
                }
            }
        }

        $params = [
            'name' => $alias ?? $name,
            'count' => 10,
            'language' => 'ar',
            'format' => 'json',
        ];
        if ($code !== null) {
            $params['countryCode'] = $code;
        }

        $results = $this->get('https://geocoding-api.open-meteo.com/v1/search', $params)['results'] ?? [];
        $candidates = [];

        foreach (is_array($results) ? $results : [] as $item) {
            if (! is_array($item) || ! isset($item['latitude'], $item['longitude'], $item['name'])) {
                continue;
            }

            $feature = (string) ($item['feature_code'] ?? '');
            if ($feature !== '' && ! str_starts_with($feature, 'P')) {
                continue;
            }

            if ($code !== null && strtoupper((string) ($item['country_code'] ?? '')) !== $code) {
                continue;
            }

            if ($code === null && $country !== null) {
                $matchesCountry = $this->normalize((string) ($item['country'] ?? '')) === $this->normalize($country)
                    || $this->normalize((string) ($item['admin1'] ?? '')) === $this->normalize($country);
                if (! $matchesCountry) {
                    continue;
                }
            }

            $candidates[] = $item;
        }

        $selected = null;
        foreach ($candidates as $candidate) {
            if ($this->normalize((string) $candidate['name']) === $this->normalize($name)) {
                $selected = $candidate;
                break;
            }
        }

        if (! $exactOnly || $alias !== null) {
            $first = $candidates[0] ?? null;
            if (
                $selected === null
                || $alias !== null
                || ($first !== null && (int) ($first['population'] ?? 0) > (int) ($selected['population'] ?? 0))
            ) {
                $selected = $first;
            }
        }

        if ($selected === null) {
            return null;
        }

        return [
            'name' => $alias !== null ? $name : (string) $selected['name'],
            'country' => (string) ($selected['country'] ?? $selected['country_code'] ?? ''),
            'latitude' => (float) $selected['latitude'],
            'longitude' => (float) $selected['longitude'],
        ];
    }

    private function countryCode(string $country): ?string
    {
        $target = $this->normalize($country);

        $aliases = [
            'السعودية' => 'SA',
            'المملكة العربية السعودية' => 'SA',
            'الإمارات' => 'AE',
            'أمريكا' => 'US',
            'الولايات المتحدة' => 'US',
            'بريطانيا' => 'GB',
            'ليبيا' => 'LY',
            'libya' => 'LY',
        ];
        foreach ($aliases as $alias => $code) {
            if ($this->normalize($alias) === $target) {
                return $code;
            }
        }

        if (! extension_loaded('intl')) {
            return preg_match('/^[A-Za-z]{2}$/', $country) ? strtoupper($country) : null;
        }

        for ($a = 65; $a <= 90; $a++) {
            for ($b = 65; $b <= 90; $b++) {
                $code = chr($a).chr($b);
                $arabic = \Locale::getDisplayRegion('-'.$code, 'ar');
                if ($arabic === $code || $arabic === '') {
                    continue;
                }

                if (
                    strtoupper($country) === $code
                    || $this->normalize($arabic) === $target
                    || $this->normalize(\Locale::getDisplayRegion('-'.$code, 'en')) === $target
                ) {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function get(string $url, array $params): array
    {
        $response = Http::acceptJson()->connectTimeout(3)->timeout(6)->get($url, $params);
        $response->throw();

        $data = $response->json();
        if (! is_array($data) || ($data['error'] ?? false)) {
            throw new RuntimeException('Invalid response from weather service.');
        }

        return $data;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;

        return str_replace(
            ['أ', 'إ', 'آ', 'ة', 'ى'],
            ['ا', 'ا', 'ا', 'ه', 'ي'],
            $value,
        );
    }

    private function describe(int $code): string
    {
        return match (true) {
            $code === 0 => 'سماء صافية',
            $code === 1 => 'صافية غالباً',
            $code === 2 => 'غائمة جزئياً',
            $code === 3 => 'غائمة',
            in_array($code, [45, 48], true) => 'ضباب',
            in_array($code, [51, 53, 55, 56, 57], true) => 'رذاذ',
            in_array($code, [61, 63, 65, 66, 67], true) => 'أمطار',
            in_array($code, [71, 73, 75, 77, 85, 86], true) => 'ثلوج',
            in_array($code, [80, 81, 82], true) => 'زخات مطر',
            in_array($code, [95, 96, 99], true) => 'عواصف رعدية',
            default => 'حالة الطقس غير معروفة',
        };
    }
}
