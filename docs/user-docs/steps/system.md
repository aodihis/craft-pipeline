# System

Pipeline includes a system step for invalidating Craft 6 caches and custom cache tags safely inside workflows.

> **Loop-safety protection:** **Clear cache** intentionally excludes Craft's general `data` cache (`Cache::clear()`), because clearing the general data cache would wipe Pipeline's active-run and debounce lock keys (`TargetLock`) and bypass loop-safety guards. See [Security](../safety/security.md#cache-clearing).

---

## Clear cache

Invalidates one or more allowlisted Craft 6 caches and/or custom Twig-rendered cache tags (for example, clearing template and GraphQL caches after updating an entry or syncing external content).

### Settings

At least one allowlisted **Cache target** or at least one non-empty **Cache tag** is required.

- **Cache targets** *(optional)*: select one or more curated Craft 6 cache targets:
  - **Template caches** (`template`): invalidates Craft template caches via `CacheInvalidator`.
  - **GraphQL caches** (`graphql`): invalidates Craft GraphQL caches via `CacheInvalidator`.
  - **Element caches** (`elements`): invalidates Craft element caches via `ElementCaches::invalidateAll()`.
  - **Asset transform indexes** (`transformIndexes`): clears Craft's image transform index table, preloaded transform indexes, and transform index cache tag.
  - **Compiled templates** (`compiledTemplates`): cleans Craft's compiled Twig templates directory.
  - **Compiled views** (`compiledViews`): clears compiled Blade views via `CompiledViews::clear()`.
- **Cache tags** *(optional)*: comma- or newline-separated custom cache tags (or a list of strings via MCP/JSON). Supports sandboxed Twig expressions (for example `entry-{{ entry_saved.data.entry.id }}, homepage`).
  - Tags are trimmed and deduplicated automatically.
  - Capped at **50 tags** per step and **255 characters** per tag.

> **Why `data` is excluded:** Passing `data` as a target is rejected. Clearing the general application data cache would erase Pipeline's cache-backed `TargetLock` active and debounce keys along with unrelated Craft/Laravel cache entries.

### Output

**Live run:**

| Key | Description |
| :-- | :---------- |
| `targets` | List of cleared Craft cache target keys |
| `tags` | List of invalidated custom cache tags |
| `cleared` | `true` on live runs (`false` on dry runs) |

### Dry-run behavior

During a dry run, **Clear cache** validates all selected targets, renders and validates any Twig cache tags (including the 50-tag and 255-character limits), and confirms at least one target or tag is present **without** invalidating caches or modifying compiled directories. It returns `{ dryRun: true, targets, tags, cleared: false }`.
