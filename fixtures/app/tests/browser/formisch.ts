import { getErrors, handleSubmit, setErrors, useForm } from "@formisch/vue";
import { router } from "@inertiajs/vue3";
import * as v from "valibot";
import { ref } from "vue";

import { useRoutes } from "#liaison";
import type { RequestOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";

/** Application-owned draft: the schema transforms its editable name into the wire name. */
export const useRenameDraft = (id: string) => {
  const { route } = useRoutes();

  const schema = v.pipe(
    v.object({ displayName: v.pipe(v.string(), v.trim(), v.nonEmpty()) }),
    v.transform(({ displayName }) => ({ name: displayName }))
  );

  const draft = useForm({ schema, initialInput: { displayName: "  Oak  " } });
  const target = route(Projects.rename, { id });
  const processing = ref(false);

  const save = handleSubmit(draft, (payload) => {
    router.visit(target, {
      data: payload satisfies RequestOf<typeof target>,
      preserveState: true,
      onStart() {
        processing.value = true;
      },
      onFinish() {
        processing.value = false;
      },
      onError({ name, ...other }) {
        if (name) {
          setErrors(draft, { path: ["displayName"], errors: [name] });
        }

        const [first, ...rest] = Object.values(other);

        if (first) {
          setErrors(draft, { errors: [first, ...rest] });
        }
      },
    });
  });

  return {
    save,
    processing,
    draft,
    field: () => getErrors(draft, { path: ["displayName"] }),
    root: () => getErrors(draft),
  };
};
