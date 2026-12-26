declare module "*.vue" {
  import type { DefineComponent } from "vue";

  const component: DefineComponent;
  export default component;
}

declare module "@craftcms/cp" {
  export function registerPage(name: string, component: unknown): void;
}

declare module "@inertiajs/vue3" {
  import type { DefineComponent } from "vue";

  export interface VisitOptions {
    onStart?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
  }

  export const Head: DefineComponent<{ title?: string }>;

  export const router: {
    post: (url: string, data?: Record<string, unknown>, options?: VisitOptions) => void;
    put: (url: string, data?: Record<string, unknown>, options?: VisitOptions) => void;
    delete: (url: string, options?: VisitOptions) => void;
  };
}
