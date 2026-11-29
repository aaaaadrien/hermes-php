<?php
/**
 * Minimal i18n runtime (zero dependency, zero build)
 * =====================================================
 * Flat English key names, namespaced by area (api.*, auth.*, chat.*...).
 * Dictionaries live in lib/locales/{fr,en,ru}.php and return plain PHP
 * arrays; they are loaded with require (not by the autoloader, which
 * maps one class per file).
 *
 * Locale resolution order: explicit `lang` request parameter
 * (2-letter code) > Accept-Language header (q-weights, 2-letter prefix)
 * > fallback to French. The chosen locale is process-local and must be
 * set once per request (Lang::detect) before any Lang::t() call.
 */

declare(strict_types=1);

namespace Hermes;

final class Lang
{
    /** Locales supported by the application. */
    public const SUPPORTED = ['fr', 'en', 'ru'];

    /** Fallback locale (also the language of the stable DB strings). */
    private const REFLEXE = 'fr';

    /** @var array<string, array<string, string>>|null locale => [cle => texte] */
    private static ?array $dictionnaires = null;

    private static string $locale = self::REFLEXE;

    /** Current locale (always one of SUPPORTED). */
    public static function locale(): string
    {
        return self::$locale;
    }

    /** Sets the locale (unknown values fall back to the default). */
    public static function setLocale(string $locale): void
    {
        $locale = strtolower(trim($locale));
        self::$locale = in_array($locale, self::SUPPORTED, true) ? $locale : self::REFLEXE;
    }

    /**
     * Detects the locale for the current request and sets it.
     * Priority: explicit `lang` parameter > Accept-Language header > default.
     */
    public static function detect(?string $param, ?string $acceptLanguage): string
    {
        $locale = self::deParam($param);
        if ($locale === null) {
            $locale = self::deAcceptLanguage($acceptLanguage);
        }
        self::setLocale($locale ?? self::REFLEXE);
        return self::$locale;
    }

    /**
     * Translates a key with {var} interpolation.
     * Falls back to the default locale, then to the key itself.
     */
    public static function t(string $cle, array $vars = []): string
    {
        $dicts = self::charger();
        $texte = $dicts[self::$locale][$cle] ?? null;
        if ($texte === null && self::$locale !== self::REFLEXE) {
            $texte = $dicts[self::REFLEXE][$cle] ?? null;
        }
        if ($texte === null) {
            return $cle;
        }
        foreach ($vars as $nom => $valeur) {
            $texte = str_replace('{' . $nom . '}', (string) $valeur, $texte);
        }
        return $texte;
    }

    /** Whether the key exists in the current or default locale. */
    public static function existe(string $cle): bool
    {
        $dicts = self::charger();
        return isset($dicts[self::$locale][$cle]) || isset($dicts[self::REFLEXE][$cle]);
    }

    /**
     * Lazily loads the three dictionaries.
     * @return array<string, array<string, string>>
     */
    private static function charger(): array
    {
        if (self::$dictionnaires === null) {
            self::$dictionnaires = [];
            foreach (self::SUPPORTED as $locale) {
                $fichier = __DIR__ . '/locales/' . $locale . '.php';
                self::$dictionnaires[$locale] = is_file($fichier) ? (array) require $fichier : [];
            }
        }
        return self::$dictionnaires;
    }

    /** Extracts a 2-letter locale from an explicit request parameter. */
    private static function deParam(?string $param): ?string
    {
        if ($param === null) {
            return null;
        }
        $p = strtolower(trim($param));
        if ($p === '') {
            return null;
        }
        // Accepts both "fr" and "fr-FR" style values.
        $p = substr($p, 0, 2);
        return in_array($p, self::SUPPORTED, true) ? $p : null;
    }

    /**
     * Picks the best supported locale from an Accept-Language header
     * (e.g. "fr-FR,fr;q=0.9,en-US;q=0.8,ru;q=0.7"), honoring q-weights.
     */
    private static function deAcceptLanguage(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }
        $scores = [];
        foreach (explode(',', $header) as $partie) {
            $morceaux = array_map('trim', explode(';', $partie));
            $tag = strtolower($morceaux[0] ?? '');
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            foreach (array_slice($morceaux, 1) as $morceau) {
                if (preg_match('/^q\s*=\s*([0-9]*\.?[0-9]+)$/', $morceau, $m)) {
                    $q = (float) $m[1];
                }
            }
            $prefixe = substr($tag, 0, 2);
            if (in_array($prefixe, self::SUPPORTED, true) && ($scores[$prefixe] ?? 0.0) < $q) {
                $scores[$prefixe] = $q;
            }
        }
        if ($scores === []) {
            return null;
        }
        arsort($scores);
        return (string) array_key_first($scores);
    }
}
