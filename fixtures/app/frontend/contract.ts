// Compiled, never imported by the application.
import type { UrlMethodPair } from "@inertiajs/core";

import type {
  Endpoint,
  FieldAttributes,
  ParamsOf,
  RequestOf,
  ResponseOf,
} from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import {
  Deferred,
  Form,
  reload,
  request,
  useForm,
  useHttp,
  usePoll,
} from "#liaison/inertia";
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

declare const invite: Endpoint<{
  method: "post";
  body: { members?: { email: string }[] | null; tags: string[] };
}>;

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

export const fieldsContract = () => {
  const { fields } = Projects.rename;
  fields.name.name satisfies "name";
  fields.name satisfies FieldAttributes;
  // @ts-expect-error Fields come from the mapped DTO.
  void fields.nmae;
  // @ts-expect-error A read has no form fields.
  void Projects.show.fields;
};

export const formContract = () => {
  const action = Projects.rename({ id: "42" });
  void new Form({ action, resetOnSuccess: ["cover"] });
  // @ts-expect-error Reset names come from the mapped DTO.
  void new Form({ action, resetOnSuccess: ["covre"] });
  // @ts-expect-error A URL has no contract.
  void new Form({ action: action.url });

  const nested = new Form({ action: invite(), resetOnError: ["tags[]"] });

  type Slot = Parameters<NonNullable<(typeof nested)["$slots"]["default"]>>[0];

  return ({ errors, clearErrors }: Slot) => {
    errors._form satisfies string | undefined;
    // An optional list still has fields.
    errors["members.0.email"] satisfies string | undefined;
    clearErrors("members.0.email", "tags");
    // @ts-expect-error The item has no such field.
    void errors["members.0.emial"];
    // @ts-expect-error Errors use the key of the list, not the name of its control.
    void errors["tags[]"];
  };
};

export const useBindingContract = () => {
  const target = Projects.rename({ id: "42" });
  const form = useForm(target, { name: "Oak", cover: null });

  form.cover = new File([], "oak.png");
  // @ts-expect-error A single upload is not a list.
  form.cover = [new File([], "oak.png")];
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.errors._form satisfies string | undefined;
  form.submit({ preserveScroll: true });
  // @ts-expect-error The draft belongs to the endpoint it was created for.
  form.submit(Projects.updatePreferences());
  // @ts-expect-error The draft misses a required field.
  useForm(target, { cover: null });
  // The parameters can change while the form is mounted.
  useForm(() => target, { name: "Oak" });

  const preferences = useHttp(Projects.updatePreferences(), { compact: false });

  preferences.compact = true;
  // @ts-expect-error JSON booleans cannot be strings.
  preferences.compact = "1";
  void preferences.submit({
    onSuccess(data) {
      data.compact satisfies boolean;
    },
  });
  // @ts-expect-error Without a draft, Inertia would send the target itself.
  useHttp(Projects.signOut());
  void useHttp(Projects.signOut(), {}).submit();
};

export const requestContract = async () => {
  const { items } = await request(Projects.search({ query: { q: "oak" } }));
  items satisfies { id: string; name: string }[];
  // @ts-expect-error A write needs its form or useHttp.
  await request(Projects.updatePreferences());
};

export const partialReloadContract = () => {
  reload({ only: ["activity", "project.name"] });
  usePoll(1000, { only: ["projects"] });
  void new Deferred({ data: "activity" });
  // @ts-expect-error No page has this prop.
  reload({ only: ["actvity"] });
  // @ts-expect-error No page has this prop.
  usePoll(1000, { only: ["project_list"] });
  // @ts-expect-error No page has this prop.
  void new Deferred({ data: "actvity" });
};
