import { Deferred, Form, Head } from "@inertiajs/react";

import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Show";
import { trans } from "#liaison/translations";

import { useHydrated } from "../../hydrated";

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
        {({ errors, processing }) => (
          <>
            <label htmlFor="name">{trans("ui.project.name")}</label>
            <input id="name" name="name" defaultValue={project.name} />
            <p id="name-error" role="alert">
              {errors.name}
            </p>
            <label htmlFor="cover">{trans("ui.cover")}</label>
            <input id="cover" name="cover" type="file" />
            <p id="cover-error" role="alert">
              {errors.cover}
            </p>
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
