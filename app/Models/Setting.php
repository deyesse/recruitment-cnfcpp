<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Sanitize footer HTML to allow only safe formatting tags and safe Tailwind class attributes.
     */
    public static function sanitizeFooterHtml(?string $html): string
    {
        $raw = (string) ($html ?? '');
        if (trim($raw) === '') {
            return '';
        }

        // Remove script/style/iframe contents completely before tag stripping
        $clean = preg_replace('/<\s*(script|style|iframe|object|embed|svg)\b[^>]*>.*?<\/\s*\1\s*>/is', '', $raw) ?? $raw;
        $clean = strip_tags($clean, '<span><strong><b><em><i><small><br>');

        // Strip all attributes except safe `class="..."`
        $clean = preg_replace_callback('/<([a-z0-9]+)\b([^>]*)>/i', function (array $matches) {
            $tag = strtolower($matches[1]);
            $attrs = $matches[2] ?? '';

            if ($tag === 'br') {
                return '<br>';
            }

            if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', $attrs, $classMatch) || preg_match("/\bclass\s*=\s*'([^']*)'/i", $attrs, $classMatch)) {
                $safeClass = preg_replace('/[^a-zA-Z0-9_\-\s:\/\[\]\.#%]/', '', $classMatch[1]) ?? '';
                $safeClass = trim($safeClass);
                if ($safeClass !== '') {
                    return "<{$tag} class=\"{$safeClass}\">";
                }
            }

            return "<{$tag}>";
        }, $clean) ?? $clean;

        return trim($clean);
    }

    public static function get(string $key, $default = null): ?string
    {
        try {
            return Cache::remember("setting_{$key}", 3600, function () use ($key, $default) {
                try {
                    $setting = static::where('key', $key)->first();
                    return $setting?->value ?? $default;
                } catch (\Throwable $e) {
                    return $default;
                }
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function set(string $key, ?string $value): ?static
    {
        try {
            if ($key === 'footer_text') {
                $value = static::sanitizeFooterHtml($value);
            }

            $setting = static::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );

            Cache::forget("setting_{$key}");

            return $setting;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function getFooterText(?string $contestFooter = null): string
    {
        $default = '© Powered by <span class="font-semibold text-sky-700">E..E.E. Bouzekri</span> - <span class="font-semibold text-sky-700">DSI-CNFCPP</span> August 2026';

        try {
            if (! empty(trim($contestFooter ?? ''))) {
                return static::sanitizeFooterHtml(trim($contestFooter)) ?: $default;
            }

            $activeContest = \App\Models\Contest::activeQuery()->first()
                ?? \App\Models\Contest::latest()->first();

            if (! empty(trim($activeContest?->footer_text ?? ''))) {
                return static::sanitizeFooterHtml(trim($activeContest->footer_text)) ?: $default;
            }

            $stored = static::get('footer_text', $default) ?? $default;

            return static::sanitizeFooterHtml($stored) ?: $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
