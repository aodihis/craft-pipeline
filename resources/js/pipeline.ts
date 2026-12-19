import { registerPage } from "@craftcms/cp";
import Edit from "./pages/Edit.vue";
import Index from "./pages/Index.vue";
import Runs from "./pages/Runs.vue";
import Settings from "./pages/Settings.vue";

registerPage("pipeline/Index", Index);

registerPage("pipeline/Edit", Edit);

registerPage("pipeline/Runs", Runs);

registerPage("pipeline/Settings", Settings);
