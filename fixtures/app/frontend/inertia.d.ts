import "@inertiajs/core";

declare module "@inertiajs/core" {
  interface InertiaConfig {
    sharedPageProps: { viewer: string | null };
    flashDataType: { saved?: boolean };
  }
}
