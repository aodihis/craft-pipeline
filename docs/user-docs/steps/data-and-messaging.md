# Data & Messaging

## Transform

Renders a sandboxed Twig template and exposes the resulting value (as plain text or parsed JSON) for later steps. Useful for formatting strings, building structured JSON payloads, or combining data from multiple earlier steps.

### Settings

- **Value** *(required)*: sandboxed Twig template (e.g. `{{ entry_saved.data.entry.title|upper }}` or `{"title": "{{ entry_saved.data.entry.title|e('js') }}", "id": {{ entry_saved.data.entry.id }}}`). Use `|e('js')` inside JSON strings so quotes and newlines don't break the JSON.
- **Output format** *(optional)*: `Text` (default) or `JSON`. When set to `JSON`, the rendered output is parsed as JSON so later steps can access nested keys directly (e.g. `{{ transform.data.title }}`) or iterate lists in a Loop step (`transform.data`). Invalid JSON fails the step.

### Output

Transform exposes its rendered result directly on `<handle>.data`:

| Mode | Access |
| :--- | :----- |
| `Text` | `{{ <handle>.data }}` (rendered string) |
| `JSON` (object) | `{{ <handle>.data.<key> }}` (parsed JSON object keys) |
| `JSON` (array) | `{{ <handle>.data[0] }}` or `<handle>.data` in a Loop step |

---

## HTTP request

Sends an HTTP request to an external API and makes the response status and body available to later steps.

### Settings

- **Method:** `GET`, `POST`, `PUT`, `PATCH`, or `DELETE`.
- **URL** *(required)*: Twig string, e.g. `https://api.example.com/items/{{ entry_saved.data.entry.id }}`.
- **Authentication & Headers:** header name/value pairs that can reference environment variables (resolved secret values are never logged).
- **Body:** key/value pairs sent as JSON, or a raw Twig template.

> **Tip:** In a raw JSON body template, pass dynamic values through `json_encode` so quotes or newlines in entry content don't break the JSON.

### Error Handling, Timeout & Security

- Any HTTP response with status `400` or higher fails the step and stops the run.
- Requests respect the **HTTP timeout** configured in [Plugin Settings](../get-started/configuration.md) (default: `15` seconds), disable automatic redirects, and reject responses larger than 2 MiB.
- Loopback, private network, link-local, and cloud metadata addresses are blocked by default unless **Allow private network URLs** (`allowPrivateUrls`) is enabled. See [Security](../safety/security.md#outbound-http--email).

### Output

| Key | Description |
| :-- | :---------- |
| `status` | HTTP status code (e.g. `200`, `201`) |
| `body` | Parsed JSON array/object when the response is valid JSON, otherwise the raw response string |

---

## Send email

Sends an email rendered from Twig templates using Laravel's configured mail driver.

### Settings

- **To** *(required)*: one or more comma-separated recipient email addresses (supports Twig).
- **CC / BCC** *(optional)*: comma-separated email addresses (supports Twig).
- **Subject** *(required)*: Twig string (newlines are automatically stripped).
- **Body** *(required)*: Twig template for the message body.
- **HTML** *(optional)*: send the body as HTML instead of plain text.

### Output

| Key | Description |
| :-- | :---------- |
| `to` | List of recipient addresses |
| `cc` | List of CC addresses |
| `bcc` | List of BCC addresses |
| `subject` | Rendered subject line |
| `sent` | `true` on a live run (`false` during a dry run) |
