# AI Steps

Pipeline integrates with `laravel/ai` to run structured text prompts and generate images saved directly as Craft assets.

Provider credentials and default models are managed in your application's `laravel/ai` configuration and are never stored by Pipeline. Token usage from both steps is recorded on each run step and enforced against your daily token cap (`tokensPerDay`).

---

## AI text

Sends a Twig-rendered prompt (and optional system instructions) to a configured `laravel/ai` provider and model.

### Settings

- **Prompt** *(required)*: Twig template sent to the model.
- **Instructions** *(optional)*: system instructions rendered with Twig.
- **Attachments — asset IDs** *(optional)*: Craft asset ID, comma-separated IDs, or Twig expression (e.g. `{{ asset_saved.data.asset.id }}`) passed as multimodal image or document attachments (up to 5 files, 10 MiB each).
- **Provider / Model** *(optional)*: override your default `laravel/ai` text provider and model.
- **Output format**: plain text, JSON (`outputFormat: json`), or a **structured schema** defining typed fields, allowed values, and maximum lengths.

### Output

| Mode | Output keys |
| :--- | :---------- |
| **Plain text** | `text` |
| **JSON mode** | `text`, `json` (decoded JSON structure) |
| **Structured schema** | `text`, plus each declared schema field (validated before returning) |

> **Security:** AI output is treated strictly as data and is never re-rendered as Twig. When writing AI output to entries, keep **Publish** turned off (drafts by default) unless the pipeline input comes exclusively from trusted users. See [Security](../safety/security.md#ai-output--prompt-injection).

---

## AI image

Generates an image through `laravel/ai` and saves it directly as a Craft asset in a chosen volume and optional subfolder.

### Settings

- **Prompt** *(required)*: Twig template describing the image to generate.
- **Volume** *(required)*: target Craft asset volume.
- **Folder** *(optional)*: subfolder path within the volume.
- **Filename** *(optional)*: Twig template for the saved filename.
- **Format** *(optional)*: output image format (e.g. `png`, `jpg`, `webp`).
- **Size** *(optional)*: requested image dimensions supported by your provider.
- **Quality** *(optional)*: `low`, `medium`, or `high`.
- **Provider / Model** *(optional)*: override your default `laravel/ai` image provider and model.

### Output

| Key | Description |
| :-- | :---------- |
| `assetId` | ID of the saved Craft asset (usable to relate the asset to an entry field in a later step) |
| `filename` | Final filename stored in the volume |
| `volume` | Volume handle |
| `folder` | Subfolder path within the volume |
| `url` | Public URL of the saved asset, if the volume has URLs |
