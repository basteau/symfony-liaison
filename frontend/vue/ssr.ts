import { renderToString } from "vue/server-renderer";

import { serve } from "#liaison/server";

import app from "./app";

serve(app, renderToString);
