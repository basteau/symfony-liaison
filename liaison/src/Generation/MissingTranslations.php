<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Symfony\Component\Translation\MessageCatalogueInterface;

/** @internal Find public messages that fall back to another language. */
final class MissingTranslations
{
    /**
     * @param list<MessageCatalogueInterface> $catalogues
     * @param array<string, MessageCatalogueInterface> $locales
     * @param list<string> $domains
     * @return array<string, non-empty-list<string>>
     */
    public static function find(
        array $catalogues,
        array $locales,
        array $domains,
        string $include,
        string $exclude,
    ): array {
        $missing = [];
        foreach ($domains as $domain) {
            $ids = array_map(static fn($catalogue): array => array_keys($catalogue->all($domain)), $locales);
            $public = array_filter(
                array_unique(array_merge(...array_values($ids))),
                static fn($id): bool => preg_match($include, (string) $id) && !preg_match($exclude, (string) $id),
            );
            foreach ($catalogues as $catalogue) {
                $known = [];
                // fr_CA may leave everything that isn't regional to fr.
                for ($locale = $catalogue->getLocale(); $locale; $locale = strstr($locale, '_', before_needle: true)) {
                    array_push($known, ...$ids[$locale] ?? []);
                }
                foreach (array_diff($public, $known) as $id) {
                    $missing[$catalogue->getLocale()][] = "$domain/$id";
                }
            }
        }

        return $missing;
    }
}
