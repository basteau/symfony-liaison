import { router } from "@inertiajs/core";
import type { FormDataConvertible, RequestPayload } from "@inertiajs/core";

const holds = (
  data: RequestPayload | FormDataConvertible | undefined,
  [key, ...rest]: string[]
): boolean =>
  key === undefined ||
  (data instanceof Object &&
    Object.entries(data).some(
      ([name, value]) => name === key && holds(value, rest)
    ));

/** Without a control, nobody sees why the form fails. That happens when a PHP property is added later. */
export const reportHiddenErrors = () => {
  const drafts = new Map<string, RequestPayload>();

  router.on("start", ({ detail: { visit } }) => {
    if (visit.method !== "get" && !(visit.data instanceof FormData)) {
      drafts.set(visit.id, visit.data);
    }
  });
  router.on("finish", ({ detail: { visit } }) => drafts.delete(visit.id));
  router.on("error", ({ detail: { errors, visitId = "" } }) => {
    if (!drafts.has(visitId)) {
      return;
    }

    for (const [field, message] of Object.entries(errors)) {
      // An unchecked checkbox sends nothing, but it does have a control.
      const name = CSS.escape(field);

      const control = document.querySelector(
        `[name="${name}"], [name="${name}[]"]`
      );

      if (
        field !== "_form" &&
        !control &&
        !holds(drafts.get(visitId), field.split("."))
      ) {
        console.warn(
          `[Liaison] Symfony refused "${field}", but the form has no control for it: ${String(message)} Add one, or give the PHP property a default.`
        );
      }
    }
  });
};
