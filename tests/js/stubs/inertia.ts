import type { VisitOptions } from "@inertiajs/vue3";
import { defineComponent } from "vue";

export const Head = defineComponent({
  name: "Head",
  props: {
    title: { type: String, default: undefined },
  },
  setup() {
    return () => null;
  },
});

export const router = {
  post(_url: string, _data?: Record<string, unknown>, _options?: VisitOptions): void {},
  put(_url: string, _data?: Record<string, unknown>, _options?: VisitOptions): void {},
  delete(_url: string, _options?: VisitOptions): void {},
};
