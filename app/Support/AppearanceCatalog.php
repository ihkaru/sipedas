<?php

namespace App\Support;

use Filament\Support\Colors\Color;
use Illuminate\Http\Request;

/**
 * Single Source of Truth for Dokter V Admin (Filament v5) personalization:
 * 6 curated WCAG AA+ accent presets + contrast-safe custom hex, 12 UI fonts,
 * 3 theme modes, and 3 data-density scales. Mirrors dokterv-pwa presets.
 */
final class AppearanceCatalog
{
    public const COOKIE_NAME = 'dv_admin_appearance';

    public const DEFAULT_ACCENT = 'bps-blue';
    public const DEFAULT_CUSTOM_HEX = '#006aa3';
    public const DEFAULT_FONT = 'google-sans';
    public const DEFAULT_MODE = 'system';
    public const DEFAULT_DENSITY = 'normal';

    /** @var array<string, array{label: string, primary: string, shade: string, tint: string}> */
    public const ACCENT_PRESETS = [
        'bps-blue' => [
            'label' => 'Biru BPS',
            'primary' => '#006aa3',
            'shade' => '#005585',
            'tint' => '#008ed6',
        ],
        'bps-green' => [
            'label' => 'Hijau BPS',
            'primary' => '#3d7a16',
            'shade' => '#2f6110',
            'tint' => '#5ea828',
        ],
        'bps-amber' => [
            'label' => 'Amber BPS',
            'primary' => '#b45309',
            'shade' => '#92400e',
            'tint' => '#e4851a',
        ],
        'knot-teal' => [
            'label' => 'Teal',
            'primary' => '#0f766e',
            'shade' => '#115e59',
            'tint' => '#0d9488',
        ],
        'slate-ink' => [
            'label' => 'Grafit',
            'primary' => '#334155',
            'shade' => '#1e293b',
            'tint' => '#475569',
        ],
        'crimson' => [
            'label' => 'Merah Tua',
            'primary' => '#b91c1c',
            'shade' => '#991b1b',
            'tint' => '#dc2626',
        ],
    ];

    /** @var array<string, array{label: string, vibe: string, cssFamily: string, href: string|null, optical: bool}> */
    public const FONT_PRESETS = [
        'google-sans' => [
            'label' => 'Google Sans',
            'vibe' => 'Bawaan',
            'cssFamily' => '"Google Sans", system-ui, -apple-system, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700&display=swap',
            'optical' => false,
        ],
        'atkinson-next' => [
            'label' => 'Atkinson Next',
            'vibe' => 'Aksesibel',
            'cssFamily' => '"Atkinson Hyperlegible Next", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible+Next:wght@400..700&display=swap',
            'optical' => false,
        ],
        'public-sans' => [
            'label' => 'Public Sans',
            'vibe' => 'Instansi',
            'cssFamily' => '"Public Sans", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Public+Sans:wght@400..700&display=swap',
            'optical' => false,
        ],
        'satoshi' => [
            'label' => 'Satoshi',
            'vibe' => 'Modern ID',
            'cssFamily' => '"Satoshi", "Google Sans", system-ui, sans-serif',
            'href' => 'https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap',
            'optical' => false,
        ],
        'plus-jakarta' => [
            'label' => 'Plus Jakarta',
            'vibe' => 'Geometris',
            'cssFamily' => '"Plus Jakarta Sans", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400..700;1,400..700&display=swap',
            'optical' => false,
        ],
        'manrope' => [
            'label' => 'Manrope',
            'vibe' => 'Halus',
            'cssFamily' => '"Manrope", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400..700&display=swap',
            'optical' => false,
        ],
        'mona-sans' => [
            'label' => 'Mona Sans',
            'vibe' => 'Grotesque',
            'cssFamily' => '"Mona Sans", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Mona+Sans:wght@400..700&display=swap',
            'optical' => false,
        ],
        'bricolage' => [
            'label' => 'Bricolage',
            'vibe' => 'Ekspresif',
            'cssFamily' => '"Bricolage Grotesque", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..700&display=swap',
            'optical' => true,
        ],
        'ibm-plex-sans' => [
            'label' => 'IBM Plex Sans',
            'vibe' => 'Teknis',
            'cssFamily' => '"IBM Plex Sans", "Google Sans", system-ui, sans-serif',
            'href' => 'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap',
            'optical' => false,
        ],
        'newsreader' => [
            'label' => 'Newsreader',
            'vibe' => 'Editorial',
            'cssFamily' => '"Newsreader", Georgia, "Times New Roman", serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,400..700;1,6..72,400..700&display=swap',
            'optical' => true,
        ],
        'spectral' => [
            'label' => 'Spectral',
            'vibe' => 'Bacaan',
            'cssFamily' => '"Spectral", Georgia, "Times New Roman", serif',
            'href' => 'https://fonts.googleapis.com/css2?family=Spectral:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap',
            'optical' => false,
        ],
        'ibm-plex-mono' => [
            'label' => 'IBM Plex Mono',
            'vibe' => 'Mono',
            'cssFamily' => '"IBM Plex Mono", ui-monospace, "SFMono-Regular", Menlo, monospace',
            'href' => 'https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&display=swap',
            'optical' => false,
        ],
    ];

    public const MODES = ['system', 'light', 'dark'];

    public const DENSITIES = ['compact', 'normal', 'spacious'];

    /**
     * @return array{mode: string, accent_id: string, custom_hex: string, font_id: string, density: string}
     */
    public static function defaults(): array
    {
        return [
            'mode' => self::DEFAULT_MODE,
            'accent_id' => self::DEFAULT_ACCENT,
            'custom_hex' => self::DEFAULT_CUSTOM_HEX,
            'font_id' => self::DEFAULT_FONT,
            'density' => self::DEFAULT_DENSITY,
        ];
    }

    /**
     * @param  mixed  $raw
     * @return array{mode: string, accent_id: string, custom_hex: string, font_id: string, density: string}
     */
    public static function sanitize(mixed $raw): array
    {
        $defaults = self::defaults();
        if (! is_array($raw)) {
            return $defaults;
        }

        $mode = is_string($raw['mode'] ?? null) && in_array($raw['mode'], self::MODES, true)
            ? $raw['mode']
            : $defaults['mode'];

        $accentRaw = $raw['accent_id'] ?? null;
        $accentId = is_string($accentRaw) && ($accentRaw === 'custom' || array_key_exists($accentRaw, self::ACCENT_PRESETS))
            ? $accentRaw
            : $defaults['accent_id'];

        $customHex = self::normalizeHex(is_string($raw['custom_hex'] ?? null) ? $raw['custom_hex'] : $defaults['custom_hex']);

        $fontRaw = $raw['font_id'] ?? null;
        $fontId = is_string($fontRaw) && array_key_exists($fontRaw, self::FONT_PRESETS)
            ? $fontRaw
            : $defaults['font_id'];

        $densityRaw = $raw['density'] ?? null;
        $density = is_string($densityRaw) && in_array($densityRaw, self::DENSITIES, true)
            ? $densityRaw
            : $defaults['density'];

        return [
            'mode' => $mode,
            'accent_id' => $accentId,
            'custom_hex' => $customHex,
            'font_id' => $fontId,
            'density' => $density,
        ];
    }

    /**
     * Resolve effective appearance from authenticated user DB prefs -> cookie -> defaults.
     *
     * @return array{mode: string, accent_id: string, custom_hex: string, font_id: string, density: string}
     */
    public static function resolveForRequest(Request $request): array
    {
        $user = $request->user();
        if ($user) {
            $userPrefs = $user->getAttribute('appearance_prefs');
            if (is_string($userPrefs)) {
                $decoded = json_decode($userPrefs, true);
                if (is_array($decoded)) {
                    return self::sanitize($decoded);
                }
            } elseif (is_array($userPrefs) && ! empty($userPrefs)) {
                return self::sanitize($userPrefs);
            }
        }

        $cookieRaw = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookieRaw) && $cookieRaw !== '') {
            $decoded = json_decode($cookieRaw, true);
            if (is_array($decoded)) {
                return self::sanitize($decoded);
            }
        }

        return self::defaults();
    }

    public static function normalizeHex(string $raw): string
    {
        $trimmed = strtolower(trim($raw));
        if (preg_match('/^#[0-9a-f]{6}$/', $trimmed) === 1) {
            return $trimmed;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $trimmed, $m) === 1) {
            return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
        }

        return self::DEFAULT_CUSTOM_HEX;
    }

    /**
     * @param  array{accent_id: string, custom_hex: string}  $prefs
     */
    public static function primaryHexFor(array $prefs): string
    {
        $accentId = $prefs['accent_id'] ?? self::DEFAULT_ACCENT;
        if ($accentId !== 'custom' && isset(self::ACCENT_PRESETS[$accentId])) {
            return self::ACCENT_PRESETS[$accentId]['primary'];
        }

        return self::normalizeHex($prefs['custom_hex'] ?? self::DEFAULT_CUSTOM_HEX);
    }

    /**
     * Native Filament v5 11-stop OKLCH palette array (keys 50..950).
     *
     * @return array<int, string>
     */
    public static function defaultPalette(): array
    {
        return Color::hex(self::DEFAULT_CUSTOM_HEX);
    }

    /**
     * @param  array{accent_id: string, custom_hex: string}  $prefs
     * @return array<int, string>
     */
    public static function paletteFor(array $prefs): array
    {
        return Color::hex(self::primaryHexFor($prefs));
    }

    /**
     * @return array<string, array{label: string, primary: string, shade: string, tint: string, palette: array<int, string>}>
     */
    public static function presetsWithPalettes(): array
    {
        $result = [];
        foreach (self::ACCENT_PRESETS as $id => $meta) {
            $result[$id] = [
                ...$meta,
                'palette' => Color::hex($meta['primary']),
            ];
        }

        return $result;
    }

    /**
     * @param  array{font_id: string}  $prefs
     * @return array{label: string, vibe: string, cssFamily: string, href: string|null, optical: bool}
     */
    public static function fontFor(array $prefs): array
    {
        $id = $prefs['font_id'] ?? self::DEFAULT_FONT;

        return self::FONT_PRESETS[$id] ?? self::FONT_PRESETS[self::DEFAULT_FONT];
    }
}
