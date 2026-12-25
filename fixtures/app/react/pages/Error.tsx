import { trans } from "#liaison/translations";

export default function ErrorPage({ status }: { status: number }) {
  return (
    <h1>
      {status === 404 ? trans("ui.error.not_found") : trans("ui.error.server")}
    </h1>
  );
}
