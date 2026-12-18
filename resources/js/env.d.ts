declare module '*.vue' {
  import type { DefineComponent } from 'vue';

  const component: DefineComponent;
  export default component;
}

declare module '@craftcms/cp' {
  export function registerPage(name: string, component: unknown): void;
}
