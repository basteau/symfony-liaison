import { Link, usePage } from "@inertiajs/react";
import { useState } from "react";
import type { ReactNode } from "react";

import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { trans } from "#liaison/translations";

export const AppLayout = ({ children }: { children: ReactNode }) => {
  const page = usePage();
  const [clicks, setClicks] = useState(0);

  return (
    <div className="shell">
      <aside>
        <Link href={Projects.index()}>{trans("ui.projects")}</Link>
        <Link href={Projects.about()}>{trans("ui.about")}</Link>
        {page.props.viewer && (
          <p>{trans("ui.greeting", { "%name%": page.props.viewer })}</p>
        )}
        <button type="button" id="clicks" onClick={() => setClicks(clicks + 1)}>
          {clicks}
        </button>
      </aside>
      <main>
        {page.flash.saved && <output>{trans("ui.updated")}</output>}
        {children}
      </main>
    </div>
  );
};
