<script lang="ts">
  import { trans } from "#liaison/translations";

  const { status }: { status: number } = $props();
</script>

<h1>{status === 404 ? trans("ui.error.not_found") : trans("ui.error.server")}</h1>
