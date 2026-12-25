<script lang="ts">
  import { Deferred, Form } from "@inertiajs/svelte";
  import { onMount } from "svelte";

  import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
  import type { Props } from "#liaison/pages/Projects/Show";
  import { trans } from "#liaison/translations";

  const { project, cover, activity }: Props = $props();
  let ready = $state(false);

  onMount(() => {
    ready = true;
  });
</script>

<svelte:head><title>{project.name}</title></svelte:head>
<h1>{project.name}</h1>
{#if cover}<img src={cover} alt="" class="cover" />{/if}
<Form action={Projects.rename({ id: project.id })} resetOnSuccess={["cover"]} setDefaultsOnSuccess>
  {#snippet children({ errors, processing })}
    <label for="name">{trans("ui.project.name")}</label>
    <input id="name" name="name" defaultValue={project.name} />
    <p id="name-error" role="alert">{errors.name}</p>
    <label for="cover">{trans("ui.cover")}</label>
    <input id="cover" name="cover" type="file" />
    <p id="cover-error" role="alert">{errors.cover}</p>
    <button type="submit" disabled={!ready || processing}>{trans("ui.save")}</button>
  {/snippet}
</Form>
<Deferred data="activity">
  {#snippet fallback()}<p>{trans("ui.loading")}</p>{/snippet}
  <ul class="activity">
    {#each activity?.items ?? [] as item (item)}<li>{item}</li>{/each}
  </ul>
</Deferred>
