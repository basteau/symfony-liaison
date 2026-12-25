import type { UrlMethodPair } from "@inertiajs/core";
import { createForm, useForm, useHttp } from "@inertiajs/vue3";

import { useRoutes } from "#liaison";
import type { Endpoint, RequestOf, ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Show";

declare const defaultRoute: Endpoint<
  { page?: number },
  undefined,
  undefined,
  undefined,
  "page",
  "get",
  true
>;

declare const realVariables: Endpoint<
  { query: string; fragment: string },
  undefined,
  undefined,
  undefined,
  "page",
  "get",
  false
>;

type SaveNote<Name extends string> = Endpoint<
  undefined,
  undefined,
  { data: string; processing: boolean },
  null,
  "mutation",
  "post",
  false,
  Name
>;

export const unionContract = (
  endpoint: SaveNote<"draft"> | SaveNote<"publish">
) => {
  const { route, absolute } = useRoutes();
  // @ts-expect-error Even identical wire shapes need a single endpoint identity.
  route(endpoint);
  // @ts-expect-error Absolute URLs have the same narrowing requirement.
  absolute(endpoint);

  if (endpoint.name === "draft") {
    const draft = route(endpoint);
    draft.endpoint.name satisfies "draft";
  } else {
    absolute(endpoint) satisfies string;
    route(endpoint).endpoint.name satisfies "publish";
  }
};

// Compiled but never imported by the application.
export const routingContract = () => {
  const { route, absolute } = useRoutes();
  const target = route(Projects.show, { id: "42" });
  target.endpoint.name satisfies "project_show";
  target.endpoint.kind satisfies "page";
  target.method satisfies "get";
  target.url satisfies string;
  target.locale satisfies string;

  const page: ResponseOf<typeof target> = {
    project: { id: "42", name: "Oak" },
    cover: null,
  } satisfies Props;

  // @ts-expect-error A numeric fixture ID would disagree with the server.
  void ({ ...page, project: { id: 42, name: "Oak" } } satisfies Props);
  // @ts-expect-error Deferred activity can be missing on mount.
  void page.activity.items;
  route(Projects.index);
  // @ts-expect-error The index has no mapped query fields.
  route(Projects.index, { query: { page: 2 }, fragment: "results" });
  absolute(
    Projects.show,
    { id: "42" },
    { fragment: "activity" }
  ) satisfies string;
  // Inertia's <Link> accepts this as its href.
  route(Projects.rename, { id: "42" }) satisfies UrlMethodPair;
  route(defaultRoute);
  absolute(defaultRoute, {}, { locale: "fr" });
  route(
    realVariables,
    { query: "term", fragment: "page" },
    { fragment: "anchor" }
  );
  // @ts-expect-error Default values do not change the parameter type.
  route(defaultRoute, { page: "2" });
  // @ts-expect-error A mapped query remains required for navigation.
  absolute(requiredQuery);
  // @ts-expect-error Required path input cannot be omitted.
  route(Projects.show);
  // @ts-expect-error A controller string parameter stays a string.
  absolute(Projects.show, { id: 42 });
  // @ts-expect-error Locale is unavailable for unlocalized routes.
  route(Projects.index, { locale: "fr" });
  // @ts-expect-error Query wire fields come from the mapped DTO.
  route(Projects.search, { query: { unknown: true } });
};

declare const requiredQuery: Endpoint<
  undefined,
  { q: string },
  undefined,
  { count: number },
  "query",
  "get",
  false
>;

export const useBindingContract = () => {
  const { route } = useRoutes();
  const rename = route(Projects.rename, { id: "42" });
  rename.method satisfies "post";
  createForm<RequestOf<typeof Projects.rename>>();
  const form = useForm<RequestOf<typeof rename>>({ name: "Oak", cover: null });
  form.cover = new File([], "oak.png");
  // @ts-expect-error A single upload is not a list.
  form.cover = [new File([], "oak.png")];
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.submit(rename, { preserveScroll: true });

  const save = route(Projects.updatePreferences);

  const preferences = useHttp<RequestOf<typeof save>, ResponseOf<typeof save>>({
    compact: false,
  });

  preferences.compact = true;
  // @ts-expect-error JSON booleans cannot be strings.
  preferences.compact = "1";
  void preferences.submit(save, {
    onSuccess(data) {
      data.compact satisfies boolean;
    },
  });
  // @ts-expect-error The mapped query is required.
  route(requiredQuery);
  // @ts-expect-error A query string must match the PHP type.
  route(requiredQuery, { query: { q: 42 } });
  const filter: RequestOf<typeof Projects.search> = { q: "oak" };
  route(Projects.search, { query: filter });
};
