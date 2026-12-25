// Compiled, never imported. The routing contract is the same for every framework.
import { useForm } from "@inertiajs/react";

import type { RequestOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";

export const useBindingContract = () => {
  const form = useForm<RequestOf<typeof Projects.rename>>({
    name: "Oak",
    cover: null,
  });

  form.setData("cover", new File([], "oak.png"));
  // @ts-expect-error A single upload is not a list.
  form.setData("cover", [new File([], "oak.png")]);
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.submit(Projects.rename({ id: "42" }), { preserveScroll: true });
};
