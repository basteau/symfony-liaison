import { Head } from "@inertiajs/react";

import { trans } from "#liaison/translations";

export default function About() {
  return (
    <>
      <Head title={trans("ui.about")} />
      <h1>{trans("ui.about")}</h1>
    </>
  );
}
