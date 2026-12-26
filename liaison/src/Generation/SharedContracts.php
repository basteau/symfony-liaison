<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;

/** @internal Select container-registered providers before projecting their inferred returns. */
final readonly class SharedContracts
{
    public function __construct(
        private PageVariants $variants,
    ) {}

    /**
     * @param list<PageContractRow> $returns
     * @param list<PageContractRow> $providers
     * @param ?list<string> $selected
     * @return array<string, array{type: string, optional: bool, location: string}>
     */
    public function fields(array $returns, array $providers, ?array $selected, TypeModule $module): array
    {
        $bodies = [];
        foreach ($returns as $row) {
            $bodies[$row->provider][] = $row;
        }
        $declarations = [];
        foreach ($providers as $provider) {
            $declarations[$provider->provider] = $provider;
        }
        $names = $selected ?? array_keys($declarations);
        $names = array_values(array_unique($names));
        sort($names);
        $fields = [];
        foreach ($names as $name) {
            $provider = $declarations[$name] ?? throw new LogicException(
                "Registered SharedProps implementation '$name' was not found in the page inference roots. Include its PHP source directory.",
            );
            $rows = $bodies[$provider->declaration] ?? [$provider];
            foreach ($this->variants->merge($rows, $module) as $key => $field) {
                if (array_key_exists($key, $fields)) {
                    throw new LogicException(
                        "{$field['location']}: shared prop '$key' is defined by multiple SharedProps implementations.",
                    );
                }
                $fields[$key] = $field;
            }
        }
        ksort($fields);
        return $fields;
    }

    /**
     * @param array<string, array{type: string, optional: bool, location: string}> $fields
     * @param array<string, array{type: string, optional: bool, location: string}> $flash
     */
    public static function source(TypeModule $module, array $fields, array $flash): string
    {
        // Only the visit after the action has its message.
        $optional = array_map(static fn(array $field): array => ['optional' => true] + $field, $flash);

        return (
            $module->imports()
            . "import '@inertiajs/core'\n"
            . 'export type SharedProps = '
            . PageVariants::shape($fields)
            . "\n"
            . "declare module '@inertiajs/core' {\n  interface InertiaConfig {\n    sharedPageProps: SharedProps\n"
            . ($flash ? '    flashDataType: ' . PageVariants::shape($optional) . "\n" : '')
            . "  }\n}\n"
        );
    }
}
