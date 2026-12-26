// Compiled, never imported by the application.
import type { UrlMethodPair } from "@inertiajs/core";
import { createForm, useForm, useHttp } from "@inertiajs/vue3";

import type { Endpoint, ParamsOf, RequestOf, ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Checks } from "#liaison/pages.check";
import type { Props } from "#liaison/pages/Projects/Show";

declare const localized: Endpoint<{
  method: "get";
  params: { page?: number };
  locale: "en" | "fr";
}>;

declare const reservedNames: Endpoint<{
  method: "get";
  params: { query: string; fragment: string };
}>;

declare const requiredQuery: Endpoint<{
  method: "get";
  query: { q: string };
  result: { count: number };
}>;

declare const either:
  | Endpoint<{ method: "get"; params: { id: string } }>
  | Endpoint<{ method: "get"; params: { slug: string } }>;

export const routingContract = () => {
  // Inertia's <Link>, <Form> and router accept this pair.
  const target = Projects.show({ id: "42" });
  target satisfies UrlMethodPair;
  target.method satisfies "get";
  Projects.rename({ id: "42" }).method satisfies "post";
  Projects.show.absolute(
    { id: "42" },
    { fragment: "activity" }
  ) satisfies string;

  Projects.index();
  Projects.index({ fragment: "results" });
  localized();
  localized.absolute({}, { locale: "fr" });
  reservedNames({ query: "term", fragment: "page" }, { fragment: "anchor" });
  const filter: RequestOf<typeof Projects.search> = { q: "oak" };
  Projects.search({ query: filter });

  // @ts-expect-error Required path input cannot be omitted.
  Projects.show();
  // @ts-expect-error A controller string parameter stays a string.
  Projects.show.absolute({ id: 42 });
  // @ts-expect-error Default values do not change the parameter type.
  localized({ page: "2" });
  // @ts-expect-error Not an enabled locale.
  localized({}, { locale: "nl" });
  // @ts-expect-error Locale is unavailable for unlocalized routes.
  Projects.index({ locale: "fr" });
  // @ts-expect-error The index has no mapped query fields.
  Projects.index({ query: { page: 2 } });
  // @ts-expect-error Query wire fields come from the mapped DTO.
  Projects.search({ query: { unknown: true } });
  // @ts-expect-error The mapped query is required.
  requiredQuery();
  // @ts-expect-error The mapped query is required for absolute URLs too.
  requiredQuery.absolute();
  // @ts-expect-error A query string must match the PHP type.
  requiredQuery({ query: { q: 42 } });
  // @ts-expect-error One endpoint's parameters do not fit both.
  either({ id: "42" });
};

export const responseContract = () => {
  const id: ParamsOf<typeof Projects.show> = { id: "42" };

  const page: ResponseOf<typeof Projects.show> = {
    project: { ...id, name: "Oak" },
    cover: null,
  } satisfies Props;

  // @ts-expect-error A numeric fixture ID would disagree with the server.
  void ({ ...page, project: { id: 42, name: "Oak" } } satisfies Props);
  // @ts-expect-error Deferred activity can be missing on mount.
  void page.activity.items;
};

export const errorsContract = ({ errors }: Checks[number]) => {
  errors satisfies Record<string, string>;
  // With an error bag.
  errors satisfies Record<string, Record<string, string>>;
  // @ts-expect-error Messages are strings.
  errors satisfies Record<string, number>;
};

export const useBindingContract = () => {
  createForm<RequestOf<typeof Projects.rename>>();

  const form = useForm<RequestOf<typeof Projects.rename>>({
    name: "Oak",
    cover: null,
  });

  form.cover = new File([], "oak.png");
  // @ts-expect-error A single upload is not a list.
  form.cover = [new File([], "oak.png")];
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.submit(Projects.rename({ id: "42" }), { preserveScroll: true });

  type Save = typeof Projects.updatePreferences;

  const preferences = useHttp<RequestOf<Save>, ResponseOf<Save>>({
    compact: false,
  });

  preferences.compact = true;
  // @ts-expect-error JSON booleans cannot be strings.
  preferences.compact = "1";
  void preferences.submit(Projects.updatePreferences(), {
    onSuccess(data) {
      data.compact satisfies boolean;
    },
  });
};
