import { render } from "svelte/server";

import { serve } from "#liaison/server";

import app from "./app";

serve(app, render);
