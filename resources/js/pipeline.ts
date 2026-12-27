import { registerPage } from "@craftcms/cp";
import Edit from "./pages/Edit.vue";
import { registerRunPoller } from "./run-poller";

registerPage("pipeline/Edit", Edit);

registerRunPoller();
