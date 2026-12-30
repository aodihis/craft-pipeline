import type { AiProviderOption, Option } from "./types";

/**
 * Reads CSRF headers from the meta tag and Laravel's XSRF-TOKEN cookie.
 */
export function csrfHeaders(): Record<string, string> {
  const headers: Record<string, string> = {};
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;

  if (meta) {
    headers["X-CSRF-TOKEN"] = meta;
  }

  const cookie = document.cookie
    .split("; ")
    .find((entry) => entry.startsWith("XSRF-TOKEN="))
    ?.slice("XSRF-TOKEN=".length);

  if (cookie) {
    try {
      headers["X-XSRF-TOKEN"] = decodeURIComponent(cookie);
    } catch {
      headers["X-XSRF-TOKEN"] = cookie;
    }
  }

  return headers;
}

/**
 * Finds an option by numeric ID or string handle.
 */
export function findOptionByRef<T extends Option>(options: T[], value: unknown): T | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }

  const numeric = typeof value === "number" ? value : Number(value);

  if (Number.isInteger(numeric) && numeric > 0) {
    return options.find((option) => option.id === numeric) ?? null;
  }

  return typeof value === "string"
    ? (options.find((option) => option.handle === value) ?? null)
    : null;
}

/**
 * Resolves an option ID from a stored numeric ID or string handle.
 */
export function resolveOptionId<T extends Option>(options: T[], value: unknown): number | null {
  return findOptionByRef(options, value)?.id ?? null;
}

/**
 * Resolves a list of stored numeric IDs or string handles into unique numeric option IDs.
 */
export function resolveOptionIds<T extends Option>(options: T[], values: unknown[]): number[] {
  const ids: number[] = [];

  for (const item of values) {
    const id = resolveOptionId(options, item);

    if (id !== null && !ids.includes(id)) {
      ids.push(id);
    }
  }

  return ids;
}

/**
 * Formats a variable path as a raw Twig expression or wrapped template token.
 */
export function formatToken(path: string, isExpression: boolean): string {
  return isExpression ? path : `{{ ${path} }}`;
}

/**
 * Formats a variable path as a Twig expression token.
 */
export function tokenLabel(path: string): string {
  return `{{ ${path} }}`;
}

/**
 * Formats a saved schema object as pretty JSON for editing.
 */
export function formatSavedSchema(raw: unknown): string {
  if (!raw || typeof raw !== "object" || Array.isArray(raw) || Object.keys(raw).length === 0) {
    return "";
  }

  return JSON.stringify(raw, null, 2);
}

/**
 * Parses an optional JSON object string and returns either the object or an error message.
 */
export function parseJsonObject(
  raw: string,
  notObjectError: string,
  invalidSyntaxError: string,
): { value: Record<string, unknown> | null; error: string | null } {
  const trimmed = raw.trim();

  if (trimmed === "") {
    return { value: null, error: null };
  }

  try {
    const parsed: unknown = JSON.parse(trimmed);

    if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) {
      return { value: null, error: notObjectError };
    }

    return { value: parsed as Record<string, unknown>, error: null };
  } catch {
    return { value: null, error: invalidSyntaxError };
  }
}

/**
 * Formats a provider option label with driver and missing-key hints.
 */
export function providerLabel(provider: AiProviderOption): string {
  const hints: string[] = [];

  if (provider.driver && provider.driver !== provider.handle) {
    hints.push(provider.driver);
  }

  if (provider.missingKey) {
    hints.push("No API key");
  }

  return hints.length > 0 ? `${provider.handle} (${hints.join(" · ")})` : provider.handle;
}
