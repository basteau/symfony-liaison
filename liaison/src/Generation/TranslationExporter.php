<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use InvalidArgumentException;
use LogicException;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\UX\Translator\MessageParameters\Extractor\IntlMessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Extractor\MessageParametersExtractor;
use Symfony\UX\Translator\TranslationsDumper;
use Throwable;

/** @internal Validate public schemas before invoking UX Translator 3.9.1+ in a caller-owned staging directory. */
final class TranslationExporter
{
    public function __construct(
        private readonly TranslationsDumper $dumper,
        private readonly MessageParametersExtractor $classic = new MessageParametersExtractor(),
        private readonly IntlMessageParametersExtractor $intl = new IntlMessageParametersExtractor(),
    ) {}

    /**
     * Domains are public names (without +intl-icu). Both allowlists must be explicit.
     * The caller owns staging/promotion; UX rewrites its destination on each dump.
     *
     * @param list<MessageCatalogueInterface> $catalogues Include every exported locale, with its Symfony fallbacks.
     * @param list<string> $includedDomains
     * @param list<string> $keysPatterns UX glob patterns: '*' wildcard, leading '!' exclusion.
     * @return array<string, non-empty-list<string>> The keys by locale for which visitors see another language.
     */
    public function dump(
        array $catalogues,
        string $directory,
        array $includedDomains,
        array $keysPatterns,
        string $defaultLocale,
    ): array {
        if (!$includedDomains || !$keysPatterns) {
            throw new InvalidArgumentException('Public translations require explicit domain and key allowlists.');
        }
        if (array_filter(
            $includedDomains,
            static fn(string $domain): bool => (
                '' === trim($domain)
                || str_ends_with($domain, MessageCatalogueInterface::INTL_DOMAIN_SUFFIX)
            ),
        )) {
            throw new InvalidArgumentException('Translation domains must be non-empty public names without +intl-icu.');
        }
        [$include, $exclude] = self::patterns($keysPatterns);

        // UX only dumps supplied catalogues, not the messages in their fallback objects.
        $locales = [];
        foreach ($catalogues as $catalogue) {
            for ($current = $catalogue; null !== $current; $current = $current->getFallbackCatalogue()) {
                $locales[$current->getLocale()] ??= $current;
            }
        }
        if (!array_key_exists($defaultLocale, $locales)) {
            throw new InvalidArgumentException("The default translation locale \"{$defaultLocale}\" has no catalogue.");
        }
        $this->validate($locales, $includedDomains, $include, $exclude);
        $this->dumper->dump(
            array_values($locales),
            $directory,
            dumpTypeScript: true,
            includedDomains: $includedDomains,
            keysPatterns: $keysPatterns,
            defaultLocale: $defaultLocale,
        );

        return MissingTranslations::find($catalogues, $locales, $includedDomains, $include, $exclude);
    }

    /**
     * @param list<string> $patterns
     * @return array{string, string}
     */
    private static function patterns(array $patterns): array
    {
        $groups = [[], []];
        foreach ($patterns as $pattern) {
            $negative = str_starts_with($pattern, '!');
            $pattern = trim($negative ? substr($pattern, offset: 1) : $pattern);
            if ('' === $pattern) {
                continue;
            }
            $groups[$negative ? 1 : 0][] = str_replace(
                '\\*',
                replace: '.*',
                subject: preg_quote($pattern, delimiter: '/'),
            );
        }
        if (!$groups[0]) {
            throw new InvalidArgumentException('Public translations require at least one positive key pattern.');
        }
        return [
            '/^(?:' . implode('|', $groups[0]) . ')$/',
            $groups[1] ? '/^(?:' . implode('|', $groups[1]) . ')$/' : '/(?!)/',
        ];
    }

    /**
     * @param array<string, MessageCatalogueInterface> $locales
     * @param list<string> $domains
     */
    private function validate(array $locales, array $domains, string $include, string $exclude): void
    {
        $schemas = [];
        foreach ($locales as $locale => $catalogue) {
            foreach ($domains as $domain) {
                $icu = $catalogue->all($domain . MessageCatalogueInterface::INTL_DOMAIN_SUFFIX);
                /** @var array<array-key, string> $messages Symfony translation strings, as consumed by the UX dumper. */
                $messages = $catalogue->all($domain);
                foreach ($messages as $id => $message) {
                    $id = (string) $id;
                    if (1 !== preg_match($include, $id) || 1 === preg_match($exclude, $id)) {
                        continue;
                    }
                    $isIcu = array_key_exists($id, $icu);
                    try {
                        $parameters = ($isIcu ? $this->intl : $this->classic)->extract($message);
                    } catch (Throwable $error) {
                        throw new LogicException(
                            "Invalid translation \"{$domain}/{$id}\" in locale \"{$locale}\".",
                            previous: $error,
                        );
                    }
                    // ICU select branches include `other`: their public type is string,
                    // not a closed enum. Parameter order and branch labels may differ.
                    $types = array_map(static fn(array $parameter): string => $parameter['type'], $parameters);
                    ksort($types);
                    $schema = ['icu' => $isIcu, 'types' => $types];
                    $previous = $schemas[$domain][$id] ?? null;
                    if (null !== $previous && $schema !== $previous['schema']) {
                        $reason = $isIcu !== $previous['schema']['icu']
                            ? 'mixed classic/ICU definitions'
                            : 'mismatched placeholder names/types';
                        throw new LogicException(
                            "Translation \"{$domain}/{$id}\" has {$reason} in locales \"{$previous['locale']}\" and \"{$locale}\".",
                        );
                    }
                    $schemas[$domain][$id] = ['schema' => $schema, 'locale' => $locale];
                }
            }
        }
    }
}
