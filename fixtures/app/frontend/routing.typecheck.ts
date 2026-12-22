import type { UrlMethodPair } from "@inertiajs/core";

import { useRouter, useForm, useQuery, useMutation } from "#liaison";
import type { Endpoint } from "#liaison-runtime";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

declare const defaultRoute: Endpoint<
  { page?: number },
  undefined,
  undefined,
  undefined,
  "url",
  null,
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
  const { path, url, action } = useRouter();
  path(Projects.index);
  path(Projects.index, { query: { page: 2 }, fragment: "results" });
  url(Projects.show, { id: "42" });
  // Inertia's <Link> accepts this as its href.
  action(Projects.rename, { id: "42" }) satisfies UrlMethodPair;
  path(defaultRoute);
  path(defaultRoute, {}, { locale: "fr" });
  path(
    realVariables,
    { query: "term", fragment: "page" },
    { fragment: "anchor" }
  );
  // @ts-expect-error No single verb was declared.
  action(defaultRoute);
  // @ts-expect-error Default values do not change the parameter type.
  path(defaultRoute, { page: "2" });
  // @ts-expect-error A mapped query remains required for navigation.
  path(requiredQuery);
  // @ts-expect-error Required path input cannot be omitted.
  path(Projects.show);
  // @ts-expect-error A controller string parameter stays a string.
  path(Projects.show, { id: 42 });
  // @ts-expect-error Locale is unavailable for unlocalized routes.
  path(Projects.index, { locale: "fr" });
  // @ts-expect-error Query wire fields come from the mapped DTO.
  path(Projects.search, { query: { unknown: true } });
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
  const form = useForm(upload, { name: "", photo: null });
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

export const bindingContract = () => {
  const form = useForm(Projects.rename, { name: "" });
  useMutation(empty).mutate();
  useMutation(jsonFields, { query: { audit: true } }).mutate({
    data: "note",
    processing: false,
  });
  // @ts-expect-error Only the bound Inertia form reserves data().
  useForm(reserved, { data: "conflict" });
  // @ts-expect-error Reset does not expose unbound Inertia verbs.
  form.reset().post("/other");
  form.name = "Saved";
  form.submit({ id: "42" }, { preserveScroll: true });
  const seeded = useForm(optionalForm, { name: "", note: undefined });
  seeded.note = "editable";
  seeded.submit();
  const omitted = useForm(optionalForm, { name: "" });
  // @ts-expect-error Unseeded optional keys are not editable Inertia fields.
  omitted.note = "not tracked";
  // @ts-expect-error Required body keys must be initialized.
  useForm(Projects.rename, {});
  // @ts-expect-error An endpoint determines its operation.
  useQuery(Projects.rename);
  // @ts-expect-error JSON reads are not forms.
  useForm(Projects.search, {});
  // @ts-expect-error GET cannot be mutated.
  useMutation(Projects.search);
  // @ts-expect-error Required query cannot be omitted.
  useQuery(requiredQuery);
  // @ts-expect-error Wrong query type.
  useQuery(requiredQuery, { query: { q: 42 } });
  const query = useQuery(requiredQuery, { query: { q: "a" } });
  // @ts-expect-error Results come only from the endpoint.
  void query.data.value?.unknown;
  // @ts-expect-error Error paths come only from the mapped input.
  void query.errors.value.unknown;
  const mutation = useMutation(Projects.updatePreferences);
  mutation.mutate({ compact: true });
  // @ts-expect-error Wrong body cannot widen the endpoint.
  mutation.mutate({ compact: "yes" });
  // @ts-expect-error Required body cannot be omitted.
  mutation.mutate();
  // @ts-expect-error No destination override on a bound form.
  form.submit({ id: "42" }, { method: "delete" });
};
