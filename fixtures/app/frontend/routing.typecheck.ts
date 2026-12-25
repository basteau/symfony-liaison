import type { UrlMethodPair } from "@inertiajs/core";
import * as pinia from "@pinia/colada";
import * as vueQuery from "@tanstack/vue-query";

import type {
  Endpoint,
  RequestOf,
  ResponseOf,
  Target,
  Validation,
} from "#liaison";
import {
  useRouter,
  useForm,
  request,
  isValidationError,
  useSubmission,
} from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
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
  endpoint: SaveNote<"draft"> | SaveNote<"publish">,
  target: Target<typeof endpoint>
) => {
  const { route, absolute } = useRouter();
  // @ts-expect-error Even identical wire shapes need a single endpoint identity.
  route(endpoint);
  // @ts-expect-error Absolute URLs have the same narrowing requirement.
  absolute(endpoint);
  // @ts-expect-error A mutation must be bound to one action.
  tanstack.mutation(target);
  // @ts-expect-error Both cache adapters enforce the same contract.
  colada.mutation(target);

  if (endpoint.name === "draft") {
    const draft = route(endpoint);
    draft.endpoint.name satisfies "draft";
    const form = useForm(draft, { data: "note", processing: false });
    form.fields.processing = true;
    form.fields.data = "edited";
    request(draft, form.fields);
  } else {
    absolute(endpoint) satisfies string;
    route(endpoint).endpoint.name satisfies "publish";
  }
};

// Compiled but never imported by the application.
export const routingContract = () => {
  const { route, absolute } = useRouter();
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

declare const upload: Endpoint<
  undefined,
  undefined,
  { name: string; note?: string; photo: File | null; attachments: File[] },
  undefined,
  "redirect",
  "post",
  false
> & { uploads: { photo: false; attachments: true } };

export const uploadContract = () => {
  const { route } = useRouter();
  const form = useForm(route(upload), { name: "" });
  form.fields.note = "editable";
  form.fields.photo = null;
  form.fields.attachments = [new File([], "photo.png")];
  form.file("photo").type satisfies "file";
  form.file("attachments");
  // @ts-expect-error Ordinary optional fields are not uploads.
  form.file("note");
  // @ts-expect-error Multiple uploads require a list.
  form.fields.attachments = new File([], "photo.png");
  form.clearErrors("photo", "_form");
  form.clearErrors();
  form.defaults();
  form.reset();
  form.cancel();
};

export const bindingContract = async (error: Error) => {
  const errors: Validation<{ members?: { email: string }[] }> = {
    "members.0.email": "Invalid email",
    // @ts-expect-error Only known nested names are allowed.
    "members.0.emial": "Typo",
  };

  void errors;
  const { route } = useRouter();
  const rename = route(Projects.rename, { id: "42" });
  rename.endpoint.name satisfies "project_rename";
  rename.endpoint.kind satisfies "redirect";
  rename.method satisfies "post";
  const submission = useSubmission(() => rename);
  submission.send({ name: "Oak" }, { preserveScroll: true, replace: true });
  // @ts-expect-error A redirect with a mapped body requires a payload.
  submission.send();
  // @ts-expect-error The target defines the payload, never the other way round.
  submission.send({ name: 42 });
  const save = route(Projects.updatePreferences);
  save.method satisfies "patch";
  const preferences = useForm(save, { compact: false });
  // @ts-expect-error Visit options belong to redirects only.
  preferences.submit({ preserveScroll: true });
  // @ts-expect-error JSON submissions have no visit options either.
  useSubmission(save).send({ compact: true }, { replace: true });
  const result = await useSubmission(save).send({ compact: true });

  if (result.kind === "success") {
    result.data.compact satisfies boolean;
  }

  const form = useForm(rename, { name: "" });
  const command = route(Projects.signOut);
  useSubmission(command).send();
  // @ts-expect-error A bodyless submission takes no payload.
  useSubmission(command).send({});
  // @ts-expect-error A command without an object body cannot seed a form.
  useForm(command, {});
  request(command);
  vueQuery.useMutation(tanstack.mutation(command)).mutateAsync();
  pinia.useMutation(colada.mutation(command)).mutateAsync();
  // @ts-expect-error A bodyless command takes no fields.
  request(command, {});
  form.fields.name = "Saved";
  form.file("cover");
  // @ts-expect-error Only upload keys can bind a file input.
  form.file("name");
  form.submit({ preserveState: true, invalidateCacheTags: ["projects"] });
  // @ts-expect-error A form owns a snapshot, not a changing getter.
  useForm(() => rename, { name: "" });
  // @ts-expect-error Lifecycle hooks are not redirect options.
  form.submit({ onSuccess: form.reset });
  // @ts-expect-error Required body keys must be initialized.
  useForm(rename, {});
  // @ts-expect-error A typo must not register a second draft field.
  useForm(rename, { name: "", nmae: "" });
  // @ts-expect-error An endpoint determines its operation.
  request(rename);
  // @ts-expect-error JSON reads are not forms.
  useForm(route(Projects.search), {});
  // @ts-expect-error GET cannot be mutated.
  tanstack.mutation(route(Projects.search));
  // @ts-expect-error Required query cannot be omitted.
  request(route(requiredQuery));
  // @ts-expect-error Wrong query type.
  request(route(requiredQuery, { query: { q: 42 } }));
  const target = route(Projects.search, { query: { q: "a" } });
  const filter: RequestOf<typeof target> = { q: "oak" };
  route(Projects.search, { query: filter });
  tanstack.queryPrefix(Projects.search);
  colada.queryPrefix(Projects.search);
  // @ts-expect-error A prefix is for the endpoint, not a particular URL.
  tanstack.queryPrefix(target);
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
