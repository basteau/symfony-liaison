import "@inertiajs/core";

declare module "@inertiajs/core" {
  interface InertiaConfig {
    flashDataType: { saved?: boolean };
  }
}
