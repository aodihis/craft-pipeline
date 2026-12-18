import { createApp } from "vue";
import { getPage } from "../../js/stubs/cp";
import "../../../resources/js/pipeline";

/**
 * Mounts a registered page with props taken from the `props` query parameter.
 */
function mountPage(): void {
  const params = new URLSearchParams(window.location.search);
  const page = getPage(params.get("page") ?? "pipeline/Index");
  const props = JSON.parse(params.get("props") ?? "{}") as Record<string, unknown>;

  if (!page) {
    throw new Error("Page is not registered.");
  }

  createApp(page, props).mount("#app");
}

mountPage();
