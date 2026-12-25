<script lang="ts">
  import { Link, usePage } from "@inertiajs/svelte";
  import type { Snippet } from "svelte";

  import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
  import { trans } from "#liaison/translations";

  const { children }: { children: Snippet } = $props();
  const page = usePage();
  let clicks = $state(0);
</script>

<div class="shell">
  <aside>
    <Link href={Projects.index()}>{trans("ui.projects")}</Link>
    <Link href={Projects.about()}>{trans("ui.about")}</Link>
    {#if page.props.viewer}
      <p>{trans("ui.greeting", { "%name%": page.props.viewer })}</p>
    {/if}
    <button type="button" id="clicks" onclick={() => clicks++}>{clicks}</button>
  </aside>
  <main>
    {#if page.flash?.saved}<p role="status">{trans("ui.updated")}</p>{/if}
    {@render children()}
  </main>
</div>
