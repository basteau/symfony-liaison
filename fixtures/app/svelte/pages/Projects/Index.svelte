<script lang="ts">
  import { Link } from "@inertiajs/svelte";
  import { onMount } from "svelte";

  import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
  import { useHttp, usePoll } from "#liaison/inertia";
  import type { Props } from "#liaison/pages/Projects/Index";
  import { trans } from "#liaison/translations";

  const { projects, compact }: Props = $props();

  usePoll(30_000, { only: ["projects"] });

  let ready = $state(false);

  onMount(() => {
    ready = true;
  });

  // svelte-ignore state_referenced_locally
  const preferences = useHttp(Projects.updatePreferences(), { compact });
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
    void preferences.submit();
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
