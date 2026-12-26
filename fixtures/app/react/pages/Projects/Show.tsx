import { Head } from "@inertiajs/react";

import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { Deferred, Form } from "#liaison/inertia";
import type { Props } from "#liaison/pages/Projects/Show";
import { trans } from "#liaison/translations";

import Field from "../../components/Field";
import { useHydrated } from "../../hydrated";

const { fields } = Projects.rename;

export default function Show({ project, cover, activity }: Props) {
  const ready = useHydrated();

  return (
    <>
      <Head title={project.name} />
      <h1>{project.name}</h1>
      {cover && <img src={cover} alt="" className="cover" />}
      <Form
        action={Projects.rename({ id: project.id })}
        resetOnSuccess={["cover"]}
        setDefaultsOnSuccess
      >
        {({ processing }) => (
          <>
            <Field
              of={fields.name}
              label={trans("ui.project.name")}
              defaultValue={project.name}
            />
            <Field of={fields.cover} label={trans("ui.cover")} />
            <button type="submit" disabled={!ready || processing}>
              {trans("ui.save")}
            </button>
          </>
        )}
      </Form>
      <Deferred data="activity" fallback={<p>{trans("ui.loading")}</p>}>
        <ul className="activity">
          {activity?.items.map((item) => (
            <li key={item}>{item}</li>
          ))}
        </ul>
      </Deferred>
    </>
  );
}
