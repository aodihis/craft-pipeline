import type { Component } from "vue";

const pages = new Map<string, Component>();

/**
 * Stand-in for the control panel's page registry.
 */
export function registerPage(name: string, component: unknown): void {
  pages.set(name, component as Component);
}

/**
 * Returns a page registered through `registerPage`.
 */
export function getPage(name: string): Component | undefined {
  return pages.get(name);
}
