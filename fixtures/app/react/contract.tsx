// Compiled, never imported. The routing contract is the same for every framework.
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { Deferred, Form, useForm } from "#liaison/inertia";

export const useBindingContract = () => {
  const action = Projects.rename({ id: "42" });
  const form = useForm(action, { name: "Oak", cover: null });

  form.setData("cover", new File([], "oak.png"));
  // @ts-expect-error A single upload is not a list.
  form.setData("cover", [new File([], "oak.png")]);
  // @ts-expect-error Fields come from the mapped DTO.
  form.clearErrors("nmae");
  form.submit({ preserveScroll: true });
  // @ts-expect-error The draft belongs to the endpoint it was created for.
  form.submit(action);

  return (
    <>
      <Form action={action} resetOnSuccess={["cover"]}>
        {({ errors }) => errors.name}
      </Form>
      {/* @ts-expect-error Reset names come from the mapped DTO. */}
      <Form action={action} resetOnSuccess={["covre"]} />
      <Form action={action}>
        {/* @ts-expect-error Errors come from the mapped DTO. */}
        {({ errors }) => errors.nmae}
      </Form>
      {/* @ts-expect-error No page has this prop. */}
      <Deferred data="actvity" fallback={null}>
        {null}
      </Deferred>
    </>
  );
};
