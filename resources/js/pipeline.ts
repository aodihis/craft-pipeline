import { registerPage } from "@craftcms/cp";
import Edit from "./pages/Edit.vue";
import Runs from "./pages/Runs.vue";

registerPage("pipeline/Edit", Edit);

registerPage("pipeline/Runs", Runs);
