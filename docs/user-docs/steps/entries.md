# Entries

Pipeline includes three steps for querying, creating, and updating Craft entries.

> **Drafts by default:** Both **Create entry** and **Update entry** save entries as **drafts** by default. Publishing live is an explicit opt-in setting on the step.

---

## Find entries

Queries Craft entries by section, entry type, site, status, and query criteria, with a required limit.

### Settings

- **Limit** *(required)*: maximum number of entries to return (positive integer, up to `1000`).
- **Sections** *(optional)*: filter to one or more sections.
- **Entry types** *(optional)*: filter to one or more entry types.
- **Site** *(optional)*: restrict query to a specific site.
- **Status** *(optional)*: filter by status (or `any` for all statuses).
- **Additional criteria** *(optional)*: Twig-rendered query parameters such as `relatedTo`, `search`, `orderBy`, `offset`, etc.

### Output

| Key | Description |
| :-- | :---------- |
| `entries` | List of matched entry objects (`id`, `title`, `slug`, `sectionId`, `typeId`, `siteId`) |
| `ids` | List of matched entry IDs |
| `count` | Number of matched entries |

You can pass `find_entries.data.ids` or `find_entries.data.entries` directly into an **Update entry** step or a [Loop start](flow-control.md#loop-start--loop-end) block.

---

## Create entry

Creates a new entry in a chosen section and entry type, mapping values rendered from Twig to native and custom fields.

### Settings

- **Section** *(required)*: target section (Channel or Structure, since Single sections cannot have new entries created).
- **Entry type** *(required)*: target entry type within the section.
- **Site** *(optional)*: defaults to the triggering entry's site, or the primary site.
- **Author** *(optional)*: author user ID. When omitted, the entry is saved with no author.
- **Publish** *(optional, default: off)*: save as a published entry instead of a draft.
- **Fields:** map title, slug, and custom fields using Twig expressions.

### Output

| Key | Description |
| :-- | :---------- |
| `entryId` | ID of the created entry |
| `draftId` | Draft ID when saved as a draft (`null` when published) |

---

## Update entry

Updates one entry or a list of entries (for example, the result of a **Find entries** step) with mapped Twig values.

### Settings

- **Entry / Entries:** target a single entry ID (defaults to the triggering entry) or a list of entries from an earlier step.
- **Site** *(optional)*: target site ID (defaults to the triggering entry's site).
- **Author** *(optional)*: draft creator ID when saving a draft.
- **Publish** *(optional, default: off)*: save changes directly to the live entry instead of creating a draft.
- **Fields:** map title, slug, and custom fields using Twig expressions.

### Output

**Single entry:**

| Key | Description |
| :-- | :---------- |
| `entryId` | ID of the updated entry |
| `draftId` | Draft ID when saved as a draft (`null` when published) |

**Multiple entries:**

| Key | Description |
| :-- | :---------- |
| `entryIds` | List of updated entry IDs |
| `draftIds` | List of created draft IDs |
| `count` | Number of entries updated |
| `results` | Per-entry result payloads |

> **Loop safety:** Saving a pipeline rejects publishing `Create entry` or `Update entry` steps whose section, entry type, and site form a cycle with an entry trigger. See [Loop Safety](../safety/loop-safety.md#3-save-time-conflict-guard).

---

## Delete entry

Soft-deletes (trashes) or permanently deletes an existing Craft entry.

### Settings

- **Entry ID** *(optional)*: target entry ID or Twig expression (defaults to the triggering entry).
- **Deletion mode** *(optional)*: soft delete (trash, default) or permanent delete (`hardDelete: true`).

### Output

| Key | Description |
| :-- | :---------- |
| `entryId` | ID of the deleted entry |
| `hardDelete` | Whether the entry was permanently deleted |
| `deleted` | `true` on live runs, `false` on dry runs |

---

## Update asset

Updates an existing Craft asset's `title`, `alt` text, and optional custom fields. Pairs with the **Asset saved** trigger and multimodal **AI text** attachments for automated alt-text and metadata workflows.

### Settings

- **Asset ID** *(optional)*: target asset ID or Twig expression (defaults to the triggering asset on `Asset saved` triggers).
- **Title** *(optional)*: Twig template for the asset title.
- **Alt text** *(optional)*: Twig template for the asset alt text.
- **Fields** *(optional)*: map of custom field handles to Twig-rendered values.

### Output

| Key | Description |
| :-- | :---------- |
| `assetId` | ID of the updated asset |
| `title` | Updated title |
| `alt` | Updated alt text |
| `filename` | Asset filename |
| `url` | Public URL of the asset, if available |
