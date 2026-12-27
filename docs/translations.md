# Translations

Use your symfony messages in the frontend, with typed keys and parameters. You need this page only if your app uses symfony's translator.

## Export messages

Install the package that reads them:

```sh
composer require symfony/ux-translator
```

Choose the messages. If the file already has a `liaison:` key, add `translations` under it:

```yaml
# config/packages/liaison.yaml
framework:
    default_locale: en
    enabled_locales: [en, fr]

liaison:
    translations:
        domains: [messages]
        keys_patterns: ['ui.*']
```

- `enabled_locales` lists the languages to export. Without it, liaison exports only the default locale.
- `domains` and `keys_patterns` select the messages. `*` matches any text, and a pattern that starts with `!` excludes keys, such as `'!ui.admin.*'`.

> [!WARNING]
> Exported messages are public. The browser downloads all of them in one file per language, including messages for pages that the visitor can't open. Select only messages that anyone may read.

Add a message to each language:

```yaml
# translations/messages.en.yaml
ui.greeting: 'Welcome, %name%!'
```

```yaml
# translations/messages.fr.yaml
ui.greeting: 'Bienvenue, %name% !'
```

Generate the types:

```sh
php bin/console liaison:generate
```

While `pnpm --dir frontend run dev` runs, this happens each time you save a message.

## Translate in a component

Import `trans` and pass the key and its parameters. For example:

```vue
<!-- frontend/components/Greeting.vue -->
<script setup lang="ts">
import { trans } from '#liaison/translations'

defineProps<{ name: string }>()
</script>

<template>
  <p>{{ trans('ui.greeting', { '%name%': name }) }}</p>
</template>
```

A misspelled key or a missing parameter is a type error.

The language is the locale of the symfony request, which [your app chooses](https://symfony.com/doc/current/translation.html). When the locale changes, the next inertia visit loads a new document in that language.

Call `trans` inside a component or a function. A call while a module loads throws an error, because the locale isn't known yet.

### Use plurals and other ICU messages

For a plural, use symfony's [ICU message format](https://symfony.com/doc/current/reference/formats/message_format.html). Put the message in a file with the `+intl-icu` suffix:

```yaml
# translations/messages+intl-icu.en.yaml
ui.project_count: '{count, plural, =0 {No projects} one {# project} other {# projects}}'
```

ICU parameters have no `%` signs:

```ts
trans('ui.project_count', { count: 2 }) // "2 projects"
```

### Use another domain

`trans` reads the `messages` domain. For another domain, add it to `domains` and bind it once. Leave out the `+intl-icu` suffix:

```ts
const validators = trans.inDomain('validators')
```

## Compose a key

You can build a key from a value if typescript knows every possible value. A PHP enum gives you that:

```php
<?php
// src/Dto/ProjectStatus.php

namespace App\Dto;

enum ProjectStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
```

Liaison generates this enum when a DTO that you send to the frontend uses it:

```php
<?php
// src/Dto/ProjectView.php

namespace App\Dto;

final readonly class ProjectView
{
    public function __construct(
        public string $id,
        public string $name,
        public ProjectStatus $status = ProjectStatus::Active,
    ) {}
}
```

Add a message for each case to every language file:

```yaml
# translations/messages.en.yaml
ui.status.active: Active
ui.status.archived: Archived
```

Then compose the key:

```vue
<!-- frontend/components/ProjectStatusLabel.vue -->
<script setup lang="ts">
import type { ProjectStatus } from '#liaison/App/Dto/ProjectStatus'
import { trans } from '#liaison/translations'

defineProps<{ status: ProjectStatus }>()
</script>

<template>
  <span>{{ trans(`ui.status.${status}`) }}</span>
</template>
```

If you add a case in PHP without a message, the type check fails. If one of the messages has parameters, call `trans` with its full key instead.

## When a message is missing

If one language misses a message, its visitors see the fallback language. Generation still succeeds and prints a warning:

```text
Warning: fr shows another language for messages/ui.greeting.
```

There is no warning for a region such as `fr_CA` that misses a message of `fr`.

## Next steps

- [Set the locale in a component test](testing.md#test-a-component), when a tested component calls `trans`.
- [Find a missing key](troubleshooting.md#generation), when a message exists in symfony but not in the frontend.
