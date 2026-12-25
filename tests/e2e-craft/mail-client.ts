import type { APIRequestContext } from "@playwright/test";
import type { CraftE2eConfig } from "./config.ts";

/**
 * Normalized email message returned by Mailpit or Mailtrap.
 */
export interface DeliveredEmail {
  id: string;
  subject: string;
  to: string[];
  snippet: string;
}

/**
 * Returns whether email verification is configured and enabled.
 */
export function isEmailVerificationEnabled(config: CraftE2eConfig): boolean {
  if (!config.email) {
    return false;
  }

  if (config.mailDriver === "mailtrap") {
    return (
      config.mailtrapToken !== "" &&
      config.mailtrapAccountId !== "" &&
      config.mailtrapInboxId !== ""
    );
  }

  return config.mailpitUrl !== "";
}

/**
 * Lists messages matching an exact subject from Mailpit or Mailtrap.
 */
export async function findEmailsBySubject(
  request: APIRequestContext,
  config: CraftE2eConfig,
  subject: string,
): Promise<DeliveredEmail[]> {
  if (config.mailDriver === "mailtrap") {
    const endpoint =
      `https://mailtrap.io/api/accounts/${config.mailtrapAccountId}` +
      `/inboxes/${config.mailtrapInboxId}/messages`;

    const response = await request.get(endpoint, {
      headers: { "Api-Token": config.mailtrapToken },
    });

    if (!response.ok()) {
      throw new Error(`Mailtrap API request failed with HTTP ${response.status()}.`);
    }

    const messages = (await response.json()) as Array<{
      id?: number | string;
      subject?: string;
      to_email?: string;
      txt_body?: string;
      html_body?: string;
    }>;

    return messages
      .filter((message) => message.subject === subject)
      .map((message) => ({
        id: String(message.id ?? ""),
        subject: message.subject ?? "",
        to: (message.to_email ?? "")
          .split(",")
          .map((item) => item.trim())
          .filter(Boolean),
        snippet: message.txt_body ?? message.html_body ?? "",
      }));
  }

  const response = await request.get(`${config.mailpitUrl}/api/v1/messages`);

  if (!response.ok()) {
    throw new Error(`Mailpit API request failed with HTTP ${response.status()}.`);
  }

  const payload = (await response.json()) as {
    messages?: Array<{
      ID?: string;
      Subject?: string;
      To?: Array<{ Address?: string }>;
      Snippet?: string;
    }>;
  };

  return (payload.messages ?? [])
    .filter((message) => message.Subject === subject)
    .map((message) => ({
      id: message.ID ?? "",
      subject: message.Subject ?? "",
      to: (message.To ?? []).map((item) => item.Address ?? "").filter(Boolean),
      snippet: message.Snippet ?? "",
    }));
}

/**
 * Polls Mailpit or Mailtrap until a message with the given subject arrives.
 */
export async function waitForEmail(
  request: APIRequestContext,
  config: CraftE2eConfig,
  subject: string,
  timeoutMs = 15_000,
): Promise<DeliveredEmail> {
  const deadline = Date.now() + timeoutMs;

  while (Date.now() < deadline) {
    const matches = await findEmailsBySubject(request, config, subject);

    if (matches.length > 0) {
      return matches[0];
    }

    await new Promise((resolve) => setTimeout(resolve, 400));
  }

  throw new Error(`Timed out waiting for email "${subject}" via ${config.mailDriver}.`);
}
