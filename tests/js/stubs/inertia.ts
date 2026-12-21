import type { VisitOptions } from "@inertiajs/vue3";

export const router = {
  post(_url: string, _data?: Record<string, unknown>, _options?: VisitOptions): void {},
  put(_url: string, _data?: Record<string, unknown>, _options?: VisitOptions): void {},
  delete(_url: string, _options?: VisitOptions): void {},
};
