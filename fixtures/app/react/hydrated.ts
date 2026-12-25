import { useSyncExternalStore } from "react";

const subscribe = () => () => null;

/** False on the server and during hydration, so tests never use a form too early. */
export const useHydrated = () =>
  useSyncExternalStore(
    subscribe,
    () => true,
    () => false
  );
