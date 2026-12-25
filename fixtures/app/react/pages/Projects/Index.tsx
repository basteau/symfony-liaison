import { Head, Link, useHttp, usePoll } from "@inertiajs/react";

import type { RequestOf, ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Index";
import { trans } from "#liaison/translations";

import { useHydrated } from "../../hydrated";

type Save = typeof Projects.updatePreferences;

export default function Index({ projects, compact }: Props) {
  usePoll(30_000, { only: ["projects"] satisfies (keyof Props)[] });
  const ready = useHydrated();
  const preferences = useHttp<RequestOf<Save>, ResponseOf<Save>>({ compact });

  return (
    <>
      <Head title={trans("ui.projects")}>
        <link rel="canonical" href={Projects.index.absolute()} />
      </Head>
      <h1>{trans("ui.projects")}</h1>
      <span className="count">
        {trans("ui.project_count", { count: projects.length })}
      </span>
      <ul>
        {projects.map(({ id, name }) => (
          <li key={id}>
            <Link href={Projects.show({ id })}>{name}</Link>
          </li>
        ))}
      </ul>
      <form
        onSubmit={(event) => {
          event.preventDefault();
          void preferences.submit(Projects.updatePreferences());
        }}
      >
        <label>
          <input
            type="checkbox"
            disabled={!ready}
            checked={preferences.data.compact}
            onChange={(event) =>
              preferences.setData("compact", event.target.checked)
            }
          />
          {trans("ui.compact")}
        </label>
        <p id="compact-error" role="alert">
          {preferences.errors.compact}
        </p>
        <button type="submit">{trans("ui.save")}</button>
        {preferences.wasSuccessful && <output>{trans("ui.updated")}</output>}
      </form>
    </>
  );
}
