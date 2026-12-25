import { getErrors, handleSubmit, setErrors, useForm } from "@formisch/vue";
import * as v from "valibot";

import { createRouter, useSubmission } from "#liaison-runtime";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";

/** Application-owned draft: the schema transforms its editable name into the wire name. */
export const useRenameDraft = () => {
  const { route } = createRouter(() => ({ routing: {}, defaultLocale: "en" }));

  const schema = v.pipe(
    v.object({ displayName: v.pipe(v.string(), v.trim(), v.nonEmpty()) }),
    v.transform(({ displayName }) => ({ name: displayName }))
  );

  const draft = useForm({ schema, initialInput: { displayName: "  Oak  " } });
  const submission = useSubmission(route(Projects.rename, { id: "42" }));

  const save = handleSubmit(draft, async (payload) => {
    const result = await submission.send(payload);

    if (result.kind !== "invalid") {
      return;
    }

    const root: string[] = [];

    for (const [path, message] of Object.entries(result.errors)) {
      if (message && path === "name") {
        setErrors(draft, { path: ["displayName"], errors: [message] });
      } else if (message) {
        root.push(message);
      }
    }

    const [first, ...rest] = root;

    if (first) {
      setErrors(draft, { errors: [first, ...rest] });
    }
  });

  return {
    save,
    draft,
    field: () => getErrors(draft, { path: ["displayName"] }),
    root: () => getErrors(draft),
  };
};
