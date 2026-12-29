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

Sends an HTTP request to an external API and makes the response status, headers, and body available to later steps.

### Settings

- **Method:** `GET`, `POST`, `PUT`, `PATCH`, or `DELETE`.
- **URL** *(required)*: Twig string, e.g. `https://api.example.com/items/{{ entry_saved.data.entry.id }}`.
- **Authentication & Headers:** header name/value pairs that can reference environment variables (resolved secret values are never logged).
- **Body:** key/value pairs sent as JSON (or multipart form fields when uploading a file), or a raw Twig template.
- **Upload file asset ID (`fileAssetId`) & File form field name (`fileField`)** *(optional)*: Craft asset ID or Twig template (for example `{{ asset_saved.data.asset.id }}`) to upload as a `multipart/form-data` file (up to 10 MiB). `fileField` defaults to `file`.
- **Follow redirects (`followRedirects`)** *(optional)*: disabled by default. When enabled, follows up to 5 HTTP redirects, re-validating every redirect target against the private-network SSRF guard and stripping credentials (`Authorization`, `Cookie`, and configured auth headers) across origins.
- **Fail step on 4xx/5xx error (`failOnError`)** *(optional)*: enabled by default. Turn off to return `4xx`/`5xx` `status`, `headers`, and `body` to later steps (for example to branch on status with `runIf` or `Continue if`) instead of failing the run.

> **Tip:** In a raw JSON body template, pass dynamic values through `json_encode` so quotes or newlines in entry content don't break the JSON.

### Error Handling, Timeout & Security

- By default, any HTTP response with status `400` or higher fails the step and stops the run. Set **Fail step on 4xx/5xx error** (`failOnError`) to `false` to handle error responses in later steps instead.
- Requests respect the **HTTP timeout** configured in [Plugin Settings](../get-started/configuration.md) (default: `15` seconds), disable redirects unless `followRedirects` is enabled, cap file uploads at 10 MiB, and reject responses larger than 2 MiB.
- Loopback, private network, link-local, and cloud metadata addresses are blocked by default (including on redirect hops) unless **Allow private network URLs** (`allowPrivateUrls`) is enabled. See [Security](../safety/security.md#outbound-http--email).

### Output

| Key | Description |
| :-- | :---------- |
| `status` | HTTP status code (e.g. `200`, `201`, `404`) |
| `headers` | Object mapping lowercase response header names to string values (e.g. `{{ send.data.headers['etag'] }}`) |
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
