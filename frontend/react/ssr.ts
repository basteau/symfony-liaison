import { renderToString } from "react-dom/server";

import { serve } from "#liaison/server";

import app from "./app";

serve(app, renderToString);
