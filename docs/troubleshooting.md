# Troubleshooting

| Symptom | First check |
| --- | --- |
| Composer fails to clone the repository or asks for GitHub credentials | Store a token with read access, as in the [install steps](getting-started.md#install-the-bundle). |
| Unknown command | Check `config/bundles.php`, then `php bin/console list liaison`. |
| Missing controller import | Run `php bin/console debug:router <name>`. Check `_liaison`, exposure, full namespace and duplicate imports. |
| Missing `Props` or stale types | Run `php bin/console liaison:generate -v`. Check `vendor/bin/phpstan`, `analysis_dirs`, static render names and the reported source line. |
| Type error in `pages.check.ts` | The named page expects props that Symfony doesn't send. Compare its declared props with the keys in `render()`; mark deferred props optional. |
| "No request context yet" | An endpoint or `trans` ran while a module loaded. Move the call into the component or function that uses it. |
| Wrong or blank page | Check `php bin/console router:match /your-path`, page filename case, browser asset requests and `public/liaison/entrypoints.json`. Rebuild after stopping Vite. |
| Page source has no `data-server-rendered` | Search the app log for `Liaison SSR failed`, which gives the reason. Then run `php bin/console liaison:doctor --ssr` where the app runs. |
| 500 in `prod` after a code change | Run `APP_ENV=prod php bin/console cache:clear`. Any `prod` command, including `liaison:doctor`, caches the container, and `prod` doesn't rebuild it when controllers change. |
| 403 on save | Remove a leftover `isCsrfTokenValid()` check from the controller. Then check permissions, the CSRF meta tag, origin, headers and proxy settings before you change access rules. With [session tokens](security.md#choose-a-csrf-strategy), reload a tab that was open during a sign-in. |
| 403 from curl or a script | Send the headers a browser sends: an `Origin` that matches the URL, and an `X-CSRF-Token` with the content of the page's `liaison-csrf` meta tag. |
| Validation gives an exception instead of field errors | Check the mapped DTO, `X-Inertia`, session cookie and `X-Liaison-Page`. The return URL must match a local, participating, non-JSON GET route. |
| Inertia devtools stay empty | Check that `APP_DEBUG` is on and that the response has an `X-Inertia-Devtools-Id` header. If requests aren't grouped, run the Vite server instead of a static build. |
| No translator or missing key | Check `domains` and `keys_patterns` under [`translations`](guide.md#translations), locale catalogs and placeholders, then regenerate and reload. |
