<?php

declare(strict_types=1);

namespace App\Translation;

use App\Package\PluginManifest;

/**
 * Règles communes aux contributions et paquets de traductions (contrat : marketplace-api.md, « Traductions »).
 * Une traduction doit reprendre exactement les paramètres {nom} de son texte source.
 */
final class TranslationRules
{
    public const string CORE = 'core';
    public const string LOCALE_PATTERN = '/^[a-z]{2,3}(-[A-Z]{2})?$/';
    public const int MAX_ENTRIES = 5000;
    public const int MAX_LENGTH = 2000;

    public static function isDomain(string $domain): bool
    {
        return self::CORE === $domain || 1 === preg_match(PluginManifest::ID_PATTERN, $domain);
    }

    public static function isLocale(string $locale): bool
    {
        return 1 === preg_match(self::LOCALE_PATTERN, $locale) && 'fr' !== $locale;
    }

    /**
     * Entrées valides (les autres sont écartées et comptées).
     *
     * @return array{entries: array<string, string>, rejected: int}
     */
    public static function filter(mixed $entries): array
    {
        $valid = [];
        $rejected = 0;
        foreach (\is_array($entries) ? $entries : [] as $source => $translation) {
            $source = (string) $source;
            if (\is_string($translation)) {
                $translation = trim($translation);
            }
            if (!\is_string($translation) || '' === $source || '' === $translation
                || mb_strlen($source) > self::MAX_LENGTH || mb_strlen($translation) > self::MAX_LENGTH
                || !mb_check_encoding($source.$translation, 'UTF-8') || self::placeholders($source) !== self::placeholders($translation)) {
                ++$rejected;
                continue;
            }
            $valid[$source] = $translation;
        }

        return ['entries' => $valid, 'rejected' => $rejected];
    }

    /** @return list<string> */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);

        return $names;
    }
}
