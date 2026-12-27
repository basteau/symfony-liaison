<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;

/** @internal Infer mounted page props without invoking controllers or shared providers. */
final class PageContracts
{
    /** @var array<string, list<string>> Component names by FQCN::method, for endpoint ResponseOf. */
    public array $components = [];
    /** @var array<string, string> The first render() call by page name. */
    public array $locations = [];

    /**
     * @param list<string> $directories Project-relative PHP roots; defaults to src.
     * @param ?list<string> $providers Registered SharedProps classes; null discovers all implementations.
     * @return array<string, string> Page modules and the single Inertia shared-props augmentation.
     */
    public function generate(string $root, array $directories, TypeScript $types, ?array $providers = null): array
    {
        $this->components = $this->locations = [];
        $data = (new PageInference())->collect($root, $directories, $providers);
        $variants = new PageVariants($types, $root);
        $module = new TypeModule('shared.d.ts', 'SharedProps');
        $shared = (new SharedContracts($variants))->fields($data['shared'], $data['providers'], $providers, $module);
        $flash = $variants->merge($data['flash'], $module);
        $files = ['shared.d.ts' => SharedContracts::source($module, $shared, $flash)];
        $names = array_keys($shared);
        foreach ($this->pages($data['renders'], $root) as $name => $rows) {
            $path = "pages/$name.d.ts";
            $module = new TypeModule($path, 'Props');
            $page = $variants->merge($rows, $module);
            foreach (array_intersect_key($page, $shared) as $key => $field) {
                throw new LogicException("{$field['location']}: page '$name' collides with shared prop '$key'.");
            }
            array_push($names, ...array_keys($page));
            $this->locations[$name] = $rows[0]->location($root);
            $mark = DeclarationMap::mark($this->locations[$name]);
            $files[$path] = $module->imports() . "export type {$mark}Props = " . PageVariants::shape($page) . "\n";
        }
        if ($types->problems) {
            throw new LogicException(
                "Cannot generate page contracts:\n- " . implode("\n- ", array_unique($types->problems)),
            );
        }
        sort($names);
        // A partial reload can ask for the props of any page.
        $files['props.ts'] =
            'export type PropName = '
            . (implode(' | ', array_map(json_encode(...), array_unique($names))) ?: 'never')
            . "\n";
        $this->normalizeComponents();
        ksort($files);
        return $files;
    }

    /**
     * @param list<PageContractRow> $renders
     * @return array<string, list<PageContractRow>>
     */
    private function pages(array $renders, string $root): array
    {
        $pages = [];
        $taken = [];
        foreach ($renders as $row) {
            $name = $row->name;
            if (!is_string($name) || !preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $name)) {
                throw new LogicException(
                    $row->location($root) . ': render() needs a static, safe component name such as Projects/Show.',
                );
            }
            $key = strtolower($name);
            if (array_key_exists($key, $taken) && $taken[$key] !== $name) {
                throw new LogicException(
                    $row->location($root) . ": component '$name' differs only by case from '{$taken[$key]}'.",
                );
            }
            $taken[$key] = $name;
            $pages[$name][] = $row;
            if ($row->owner !== null) {
                $this->components[$row->owner][] = $name;
            }
        }
        ksort($pages);
        return $pages;
    }

    private function normalizeComponents(): void
    {
        foreach ($this->components as &$components) {
            $components = array_values(array_unique($components));
            sort($components);
        }
        unset($components);
        ksort($this->components);
    }
}
