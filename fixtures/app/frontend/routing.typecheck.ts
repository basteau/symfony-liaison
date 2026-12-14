import { useRouter } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

// Compiled but never imported by the application.
export const routingContract = () => {
  const { path, url, action } = useRouter();
  path(Projects.index);
  path(Projects.index, { query: { page: 2 }, fragment: "results" });
  url(Projects.show, { id: "42" });
  action(Projects.rename, { id: "42" });
  // @ts-expect-error Required path input cannot be omitted.
  path(Projects.show);
  // @ts-expect-error A controller string parameter stays a string.
  path(Projects.show, { id: 42 });
  // @ts-expect-error Locale is unavailable for unlocalized routes.
  path(Projects.index, { locale: "fr" });
  // @ts-expect-error Query wire fields come from the mapped DTO.
  path(Projects.search, { query: { unknown: true } });
};
