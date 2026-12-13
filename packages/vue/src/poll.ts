import type { PageProps, PollOptions, ReloadOptions } from "@inertiajs/core";
import { usePoll as useInertiaPoll } from "@inertiajs/vue3";
import { ref } from "vue";

type Reload<Props> = Omit<ReloadOptions, "only" | "except"> & {
  only?: Extract<keyof Props, string>[];
  except?: Extract<keyof Props, string>[];
};

export const usePoll = <Props = PageProps>(
  interval: number,
  reload: Reload<Props> | (() => Reload<Props>) = {},
  options: PollOptions = {}
) => {
  // Inertia registers a poll during setup. SSR never unmounts the component.
  if (typeof window === "undefined") {
    const polling = ref(options.autoStart ?? true);

    return {
      polling,
      start() {
        polling.value = true;
      },
      stop() {
        polling.value = false;
      },
    };
  }

  return useInertiaPoll(interval, reload, {
    background: "pause",
    mode: "rest",
    ...options,
  });
};
