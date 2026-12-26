// Compiled, never imported. The routing contract is the same for every framework.
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { Form, reload, useForm } from "#liaison/inertia";

export const useBindingContract = () => {
  const action = Projects.rename({ id: "42" });
  const form = useForm(action, { name: "Oak", cover: null });

  form.cover = new File([], "oak.png");
  // @ts-expect-error A single upload is not a list.
  form.cover = [new File([], "oak.png")];
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.submit({ preserveScroll: true });
  // @ts-expect-error The draft belongs to the endpoint it was created for.
  form.submit(action);

  Form(null, { action, resetOnSuccess: ["cover"] });
  // @ts-expect-error Reset names come from the mapped DTO.
  Form(null, { action, resetOnSuccess: ["covre"] });
  // @ts-expect-error No page has this prop.
  reload({ only: ["actvity"] });
};
