import type { Endpoint } from "@kuleuven/liaison-vue";

import { useRouter, useForm, useQuery, useMutation } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

// Compiled but never imported by the application.
export const routingContract = () => {
  const { path, url, action } = useRouter();
  path(Projects.index);
  path(Projects.index, { query: { page: 2 }, fragment: "results" });
  url(Projects.show, { id: "42" });
  action(Projects.rename, { id: "42" });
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

export const bindingContract = () => {
  const form = useForm(Projects.rename, { name: "" });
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
