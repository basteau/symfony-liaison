<script lang="ts">
  import { Link, useHttp, usePoll } from "@inertiajs/svelte";
  import { onMount } from "svelte";

  import type { RequestOf, ResponseOf } from "#liaison";
  import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
  import type { Props } from "#liaison/pages/Projects/Index";
  import { trans } from "#liaison/translations";

  type Save = typeof Projects.updatePreferences;

  const { projects, compact }: Props = $props();

  usePoll(30_000, { only: ["projects"] satisfies (keyof Props)[] });

  let ready = $state(false);

  onMount(() => {
    ready = true;
  });

  // svelte-ignore state_referenced_locally
  const preferences = useHttp<RequestOf<Save>, ResponseOf<Save>>({ compact });
</script>

<svelte:head>
  <title>{trans("ui.projects")}</title>
  <link rel="canonical" href={Projects.index.absolute()} />
</svelte:head>
<h1>{trans("ui.projects")}</h1>
<span class="count">{trans("ui.project_count", { count: projects.length })}</span>
<ul>
  {#each projects as { id, name } (id)}
    <li><Link href={Projects.show({ id })}>{name}</Link></li>
  {/each}
</ul>
<form
  onsubmit={(event) => {
    event.preventDefault();
    void preferences.submit(Projects.updatePreferences());
  }}
>
  <label>
    <input type="checkbox" disabled={!ready} bind:checked={preferences.compact} />
    {trans("ui.compact")}
  </label>
  <p id="compact-error" role="alert">{preferences.errors.compact}</p>
  <button type="submit">{trans("ui.save")}</button>
  {#if preferences.wasSuccessful}<p role="status">{trans("ui.updated")}</p>{/if}
</form>
