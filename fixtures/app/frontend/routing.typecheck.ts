import type { UrlMethodPair } from "@inertiajs/core";

import type { ResponseOf, Validation } from "#liaison";
import {
  useAction,
  useForm,
  useQuery,
  useMutation,
  useSubmission,
} from "#liaison";
import { useRouter } from "#liaison-runtime";
import type { Endpoint } from "#liaison-runtime";
import { useProjects } from "#liaison/App/Controller/Projects/ProjectsController";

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
  const { path, action } = useRouter();
  const Projects = useProjects();
  const target = Projects.show({ id: "42" });

  const page: ResponseOf<typeof target> = {
    project: { id: "42", name: "Oak" },
    cover: null,
  };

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
  // @ts-expect-error No single verb was declared.
  action(defaultRoute);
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

export const bindingContract = () => {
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
  // @ts-expect-error JSON writes are not redirect forms.
  useSubmission(Projects.updatePreferences());
  const form = useForm(rename, { name: "" });
  useMutation(useAction(empty)()).mutate();
  useMutation(useAction(jsonFields)({ query: { audit: true } })).mutate({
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
  useQuery(rename);
  // @ts-expect-error JSON reads are not forms.
  useForm(Projects.search(), {});
  // @ts-expect-error GET cannot be mutated.
  useMutation(Projects.search());
  const search = useAction(requiredQuery);
  // @ts-expect-error Required query cannot be omitted.
  useQuery(search());
  // @ts-expect-error Wrong query type.
  useQuery(search({ query: { q: 42 } }));
  const query = useQuery(search({ query: { q: "a" } }));
  // @ts-expect-error Results come only from the endpoint.
  void query.data.value?.unknown;
  // @ts-expect-error Error paths come only from the mapped input.
  void query.errors.value.unknown;
  const mutation = useMutation(Projects.updatePreferences());
  mutation.mutate({ compact: true });
  // @ts-expect-error Wrong body cannot widen the endpoint.
  mutation.mutate({ compact: "yes" });
  // @ts-expect-error Required body cannot be omitted.
  mutation.mutate();
  // @ts-expect-error No destination override on a bound form.
  form.submit({ method: "delete" });
};
