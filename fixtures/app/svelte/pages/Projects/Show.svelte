<script lang="ts">
  import { onMount } from "svelte";

  import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
  import { Deferred, Form } from "#liaison/inertia";
  import type { Props } from "#liaison/pages/Projects/Show";
  import { trans } from "#liaison/translations";

  import Field from "../../components/Field.svelte";

  const { project, cover, activity }: Props = $props();
  const { fields } = Projects.rename;
  let ready = $state(false);

  onMount(() => {
    ready = true;
  });
</script>

<svelte:head><title>{project.name}</title></svelte:head>
<h1>{project.name}</h1>
{#if cover}<img src={cover} alt="" class="cover" />{/if}
<Form action={Projects.rename({ id: project.id })} resetOnSuccess={["cover"]} setDefaultsOnSuccess>
  {#snippet children({ processing })}
    <Field of={fields.name} label={trans("ui.project.name")} defaultValue={project.name} />
    <Field of={fields.cover} label={trans("ui.cover")} />
    <button type="submit" disabled={!ready || processing}>{trans("ui.save")}</button>
  {/snippet}
</Form>
<Deferred data="activity">
  {#snippet fallback()}<p>{trans("ui.loading")}</p>{/snippet}
  <ul class="activity">
    {#each activity?.items ?? [] as item (item)}<li>{item}</li>{/each}
  </ul>
</Deferred>
