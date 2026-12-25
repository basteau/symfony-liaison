import type { UrlMethodPair } from "@inertiajs/core";
import * as pinia from "@pinia/colada";
import * as vueQuery from "@tanstack/vue-query";

import type { RequestOf, ResponseOf, Validation } from "#liaison";
import {
  useAction,
  useForm,
  request,
  isValidationError,
  useSubmission,
} from "#liaison";
import { useRouter } from "#liaison-runtime";
import type { Endpoint } from "#liaison-runtime";
import { useProjects } from "#liaison/App/Controller/Projects/ProjectsController";
import * as colada from "#liaison/colada";
import type { Props } from "#liaison/pages/Projects/Show";
import * as tanstack from "#liaison/tanstack";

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

declare const empty: Endpoint<
  undefined,
  undefined,
  undefined,
  { saved: boolean },
  "mutation",
  "post",
  false
>;

declare const optionalJson: Endpoint<
  undefined,
  undefined,
  { name: string } | undefined,
  null,
  "mutation",
  "post",
  false
>;

declare const jsonFields: Endpoint<
  undefined,
  undefined,
  { data: string; processing: boolean },
  null,
  "mutation",
  "post",
  false
>;

declare const reserved: Endpoint<
  undefined,
  undefined,
  { data: string },
  undefined,
  "form",
  "post",
  false
>;

// Compiled but never imported by the application.
export const routingContract = () => {
  const { path, action } = useRouter();
  const Projects = useProjects();
  const target = Projects.show({ id: "42" });

  const page: ResponseOf<typeof target> = {
    project: { id: "42", name: "Oak" },
    cover: null,
  } satisfies Props;

  // @ts-expect-error A numeric fixture ID would disagree with the server.
  void ({ ...page, project: { id: 42, name: "Oak" } } satisfies Props);
  // @ts-expect-error Deferred activity can be missing on mount.
  void page.activity.items;
  Projects.index();
  Projects.index({ query: { page: 2 }, fragment: "results" });
  Projects.show.url({ id: "42" });
  // Inertia's <Link> accepts this as its href.
  Projects.rename({ id: "42" }) satisfies UrlMethodPair;
  path(defaultRoute);
  path(defaultRoute, {}, { locale: "fr" });
  path(
    realVariables,
    { query: "term", fragment: "page" },
    { fragment: "anchor" }
  );
  action(defaultRoute) satisfies UrlMethodPair;
  // @ts-expect-error Default values do not change the parameter type.
  path(defaultRoute, { page: "2" });
  // @ts-expect-error A mapped query remains required for navigation.
  path(requiredQuery);
  // @ts-expect-error Required path input cannot be omitted.
  Projects.show();
  // @ts-expect-error A controller string parameter stays a string.
  Projects.show({ id: 42 });
  // @ts-expect-error Locale is unavailable for unlocalized routes.
  Projects.index({ locale: "fr" });
  // @ts-expect-error Query wire fields come from the mapped DTO.
  Projects.search({ query: { unknown: true } });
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

declare const optionalForm: Endpoint<
  undefined,
  undefined,
  { name: string; note?: string },
  undefined,
  "form",
  "post",
  false
>;

declare const upload: Endpoint<
  undefined,
  undefined,
  { name: string } & { photo?: File | null },
  undefined,
  "form",
  "post",
  false
>;

export const uploadContract = () => {
  const form = useForm(useAction(upload)(), { name: "", photo: null });
  form.photo = new File([], "photo.png");
  form.transform((data) => ({ ...data, name: data.name.trim() }));
  form.setError({ photo: "Too large", _form: "Try again" });
  form.defaults("name", "Oak");
  form.defaults();
  // @ts-expect-error A transformed body still needs every required field.
  form.transform(({ photo }) => ({ photo }));
  // @ts-expect-error Chaining would expose Inertia's unbound submit methods.
  form.transform((data) => data).post("/other");
};

export const bindingContract = async (error: Error) => {
  const errors: Validation<{ members?: { email: string }[] }> = {
    "members.0.email": "Invalid email",
    // @ts-expect-error Only known nested names are allowed.
    "members.0.emial": "Typo",
  };

  void errors;
  const Projects = useProjects();
  const rename = Projects.rename({ id: "42" });
  const submission = useSubmission(rename);
  submission.send({ name: "Oak" });
  // @ts-expect-error The target defines the payload, never the other way round.
  submission.send({ name: 42 });
  const save = Projects.updatePreferences();
  const preferences = useForm(save, { compact: false });
  // @ts-expect-error Visit options belong to redirects only.
  preferences.submit({ preserveScroll: true });
  const result = await useSubmission(save).send({ compact: true });

  if (result.kind === "success") {
    result.data.compact satisfies boolean;
  }

  const form = useForm(rename, { name: "" });
  const command = useAction(empty)();
  request(command);
  vueQuery.useMutation(tanstack.mutation(command)).mutateAsync();
  pinia.useMutation(colada.mutation(command)).mutateAsync();
  // @ts-expect-error A bodyless command takes no fields.
  request(command, {});
  const optionalTarget = useAction(optionalJson)();
  useSubmission(optionalTarget).send();
  useForm(optionalTarget, { name: "" }).name = "Oak";
  request(optionalTarget);
  // @ts-expect-error An optional body still needs all fields when present.
  request(optionalTarget, {});
  request(useAction(jsonFields)({ query: { audit: true } }), {
    data: "note",
    processing: false,
  });
  // @ts-expect-error Only the bound Inertia form reserves data().
  useForm(useAction(reserved)(), { data: "conflict" });
  // @ts-expect-error Reset does not expose unbound Inertia verbs.
  form.reset().post("/other");
  form.name = "Saved";
  form.submit({ preserveScroll: true });
  const optional = useAction(optionalForm)();
  const seeded = useForm(optional, { name: "", note: undefined });
  seeded.note = "editable";
  seeded.submit();
  const omitted = useForm(optional, { name: "" });
  // @ts-expect-error Unseeded optional keys are not editable Inertia fields.
  omitted.note = "not tracked";
  // @ts-expect-error Required body keys must be initialized.
  useForm(rename, {});
  // @ts-expect-error A typo must not register a second draft field.
  useForm(rename, { name: "", nmae: "" });
  // @ts-expect-error An endpoint determines its operation.
  request(rename);
  // @ts-expect-error JSON reads are not forms.
  useForm(Projects.search(), {});
  // @ts-expect-error GET cannot be mutated.
  tanstack.mutation(Projects.search());
  const search = useAction(requiredQuery);
  // @ts-expect-error Required query cannot be omitted.
  request(search());
  // @ts-expect-error Wrong query type.
  request(search({ query: { q: 42 } }));
  const target = Projects.search({ query: { q: "a" } });
  const filter: RequestOf<typeof target> = { q: "oak" };
  Projects.search({ query: filter });
  tanstack.queryPrefix(Projects.search);
  // @ts-expect-error Only JSON reads have a query family.
  colada.queryPrefix(Projects.updatePreferences);
  const data = await request(target);
  // @ts-expect-error Results come only from the endpoint.
  void data.unknown;

  if (isValidationError(error, target)) {
    void error.errors.q;
    // @ts-expect-error Error paths come only from the mapped input.
    void error.errors.unknown;
  }

  request(save, { compact: true });
  // @ts-expect-error Wrong body cannot widen the endpoint.
  request(save, { compact: "yes" });
  // @ts-expect-error Required body cannot be omitted.
  request(save);
  const a = vueQuery.queryOptions(tanstack.query(target));
  const b = pinia.defineQueryOptions(colada.query(target));
  void vueQuery.useQueryClient().getQueryData(a.queryKey)?.items;
  void pinia.useQueryCache().getQueryData(b.key)?.items;
  const first = vueQuery.useMutation(tanstack.mutation(save));
  const second = pinia.useMutation(colada.mutation(save));
  const saved = await first.mutateAsync({ compact: true });
  const updated = await second.mutateAsync({ compact: true });
  saved.compact satisfies boolean;
  updated.compact satisfies boolean;
  // @ts-expect-error Native mutation variables come from the mapped DTO.
  first.mutate({ compact: 1 });
  // @ts-expect-error Both integrations require the same DTO.
  second.mutate({ compact: 1 });
  // @ts-expect-error No destination override on a bound form.
  form.submit({ method: "delete" });
};
