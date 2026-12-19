# Linear / vertical workflow and automation builders

Source-reading note: pages I actually fetched and read (via WebFetch, which returns a model-summarised extract): Zapier help "Reorder or duplicate action steps and paths", Zapier help "Zap editor overview" (16722578092429), Zapier blog "new editor experience", Zapier blog "zap editor design update", Shopify Flow editor help, Customer.io workflow-builder docs, Slack "Build a workflow" help. Seen only in search snippets: SaaSFrame Zapier page (fetch got HTTP 429), Pipedream docs (the fetched page was a deprecation notice), Retool docs, HubSpot knowledge base, GitHub Actions docs, G2/Make/Webflow comparisons, Zapier community threads, Sacra. Not retrievable: Pinterest, Mobbin, Dribbble/Behance, Reddit/HN (no results surfaced), Make, Attio, Notion, Linear. No card pixel specs (spacing, colours) were found in any source; those are gaps.

## 1. How do these tools present trigger and steps (card anatomy, spacing, connectors, colour)?

### Takeaway
Zapier (the archetype) renders a single-column outline of cards, with a right-hand sidebar for step configuration. Customer.io, Shopify Flow, Retool and HubSpot use canvases. Customer.io flows top to bottom, and Shopify Flow and Retool are free-form. I found no source with pixel-level card specs, so anatomy has to be inferred.

### Cited Findings
- Zapier Classic editor: the centre canvas shows an outline of all steps. Selecting a step opens a right sidebar with three sections, Setup (app, event, account), Configure, and Test. After publishing it shows App & event and Step details. — [Zapier help](https://help.zapier.com/hc/en-us/articles/16722578092429)
- Zapier editor chrome: a Draft/Published label in the top menu, Undo, zoom/fit controls, and a left sidebar with Notes, Change history, Runs, Versions and a Status panel listing issues with the Zap. — [Zapier help](https://help.zapier.com/hc/en-us/articles/16722578092429)
- Steps can be renamed and given notes. — [Zapier blog](https://zapier.com/blog/updates/835/editor-upgrades-add-notes-zaps-and-rename-any-step) (snippet only)
- Zapier new-editor sidebar has an Outline view listing steps and paths. If a moved step breaks a mapping, the editor highlights the fields that need updating. — [Zapier blog](https://zapier.com/blog/zapier-new-editor-experience)
- Zapier edit model: "Edit Zap" opens a draft while the published version keeps running. Save & exit, Delete draft and Publish are separate actions. A Versions tab keeps history, limited to paid plans. — [Zapier blog](https://zapier.com/blog/zapier-new-editor-experience)
- Customer.io: the canvas flows top to bottom. Each block has an editable shorthand name. Clicking a block opens its settings. Unconfigured blocks show the status text "You still have work to do." Sticky notes can be coloured and linked to a block. — [Customer.io docs](https://docs.customer.io/journeys/workflow-builder/)
- Shopify Flow: one trigger is always first. Actions have a single output. A review banner appears on a node that is missing required configuration or isn't connected. Variables in Slack Workflow Builder are shown in blue. — [Shopify help](https://help.shopify.com/manual/shopify-flow/create/workflow-editor); [Slack search snippet via Trailhead](https://trailhead.salesforce.com/content/learn/modules/business-process-automation-with-slacks-workflow-builder/add-steps-to-a-workflow)
- Slack Workflow Builder is a vertical list. A "Start the workflow" section holds a "Choose an event" control (link, webhook, schedule, list update, message keyword, channel join, emoji reaction), followed by steps. Step types are Slack actions, third-party connectors, and custom steps. The top-left holds the workflow icon/title and the top-right holds "Finish Up" to publish. — [Slack help](https://slack.com/help/articles/17542172840595-Build-a-workflow--Create-a-workflow-in-Slack)
- Pipedream: every workflow begins with a single trigger step (more can be attached via the trigger's menu). Steps execute in order, and the trigger output is exposed to later steps as `steps.trigger.event`. Pipedream states Workflows will be deprecated effective 2026-12-17 (exports as JSON until 2027-04-30). — [Pipedream docs](https://pipedream.com/docs/workflows/building-workflows); [docs snippet](https://pipedream.com/docs/workflows/steps)
- GitHub Actions run visualizer: one box per job, a status icon left of the job name, connecting lines for dependencies, click to open the log. It is a read-only run view, not an editor. — [GitHub docs](https://docs.github.com/en/actions/how-tos/monitor-workflows/use-the-visualization-graph) (snippet)
- Retool Workflows: free-form canvas, with a left panel (Blocks tab) for blocks and functions. Blocks are not auto-connected. Autolayout exists. — [Retool docs](https://docs.retool.com/workflows/guides/blocks) (snippet)
- A user-researcher claim (single source, marketing-adjacent): Make calls Zapier's editor "linear, rigid, table-like". — [Make blog](https://www.make.com/blog/make-vs-zapier) (snippet)

### Inferences
- Common card anatomy across tools: step number or type badge, app/action icon, editable title, one-line summary of configuration, a "needs setup" warning state, and a kebab menu. Zapier, Customer.io and Shopify each evidence at least the name, the incomplete-state marker and the menu.
- A right-hand config panel, rather than inline expansion, is the dominant pattern for non-trivial settings (Zapier, Customer.io, Shopify, Slack). For a CMS control panel, a slide-over or accordion is a fit.
- Colour appears to be used sparingly for state and data tokens (blue variables in Slack, status icons in GitHub), not for decorating step types.

### Gaps
- No spacing, size, colour or typography specs found. Pinterest, Mobbin, SaaSFrame (429) and Dribbble were not retrievable.
- Make, Attio, Notion, Linear and Retool card anatomy: nothing read.

## 2. How is "add a step" done?

### Takeaway
Two dominant patterns: a + on or after a step/connector that opens a picker (Zapier, Shopify, HubSpot), and drag from a palette (Zapier bottom bar, Customer.io, Retool). Slack uses a searchable step library. For a simple linear editor, the + between steps opening a searchable picker is the clearest.

### Cited Findings
- Zapier: click the blue + where the new step should go, then choose an app. A SaaSFrame breakdown says the picker opens as a dialog over the visible canvas from the + between steps. — [Zapier help snippet](https://help.zapier.com/hc/en-us/articles/16722578092429); [SaaSFrame](https://www.saasframe.io/examples/zapier-add-step-app-picker) (snippet only)
- Zapier edit mode also has a bottom bar of pinned apps, products and built-in tools plus quick app search, and items are dragged onto the canvas. The app selector was reorganised to surface frequently used apps and built-ins. — [Zapier help](https://help.zapier.com/hc/en-us/articles/16722578092429); [Zapier blog](https://zapier.com/blog/zap-editor-design-update/)
- Shopify Flow: hover a step and click its + to add a connected condition or action. Clicking empty canvas adds nothing. — [Shopify help](https://help.shopify.com/manual/shopify-flow/create/workflow-editor)
- Customer.io: open the Add menu (or press `A`) and drag a block onto the canvas. A drop indicator shows where it will land. — [Customer.io docs](https://docs.customer.io/journeys/workflow-builder/)
- Slack: choose a step type, search or pick from the "step library", configure, Save. Three categories: Slack, connectors, custom. — [Slack help](https://slack.com/help/articles/17542172840595-Build-a-workflow--Create-a-workflow-in-Slack)
- HubSpot (Agent Hub workflows): the + icon after an action quick-adds an action. Action sets are chosen from a left panel. — [HubSpot KB](https://knowledge.hubspot.com/workflows/create-workflows-in-agent-hub) (snippet)
- Retool: drag from the Blocks tab, or right-click the canvas for an Add block menu. — [Retool docs](https://docs.retool.com/workflows/guides/blocks) (snippet)

### Inferences
- Insert-at-position (+ on the connector) is better than append-only for a linear list because the position is explicit and needs no follow-up reorder. Drag-from-palette is more discoverable for power users but costs more code.
- Picker contents are search first, then categories, which Slack and Zapier both indicate.

### Gaps
- Exact picker layout (grouping, recent/popular sections, keyboard behaviour) is unverified in every case.

## 3. Reordering, duplicating, deleting, empty state / first run

### Takeaway
Reorder is drag-by-handle (Zapier, Slack) with up/down arrows as a second route (Slack) and a "Move" command (Customer.io). Duplicate sits in a per-step menu. Triggers are fixed and not movable or duplicable. Empty state is "trigger only", with config open.

### Cited Findings
- Zapier reorder: hover a step, a drag icon appears on its left, drag to a new spot. Triggers cannot be moved. Duplicate via the three-dot menu, "Duplicate step"; the copy appears below the original named "Copy ...". Triggers cannot be duplicated. If a step is moved below one that uses its data, an alert asks you to update mapped fields. — [Zapier help](https://help.zapier.com/hc/en-us/articles/9528974130957)
- Slack: up/down arrows or drag to reorder, pencil to edit, duplicate icon on the step. Delete is not described in the article. — [Slack help](https://slack.com/help/articles/17542172840595-Build-a-workflow--Create-a-workflow-in-Slack)
- Customer.io: drag a block to an indicator, or click Move and choose a drop point. Alt/option-drag or Cmd+C/V copies, with Copy and Copy to in the block menu (also across workspaces). Delete via the Delete key or menu action. — [Customer.io docs](https://docs.customer.io/journeys/workflow-builder/)
- Shopify Flow: trash icon on hover, no undo. Deleting a step leaves downstream steps disconnected, which is a hazard for a linear editor. Copy/paste for duplicating. A new workflow shows only its trigger, with the trigger options panel kept open until one is chosen. — [Shopify help](https://help.shopify.com/manual/shopify-flow/create/workflow-editor)
- Retool: Delete key removes a block. — [Retool shortcuts](https://docs.retool.com/3.196/workflows/reference/keyboard-shortcuts) (snippet)

### Inferences
- A keyboard-accessible "Move up/down" alternative to dragging (Slack arrows, Customer.io Move) is a sensible accessibility pattern.
- In a linear list, deleting should splice neighbours together, avoiding Shopify's disconnected-step hazard.
- Warn when a reorder breaks a step's dependence on an earlier step's output (Zapier does this). Only relevant if steps pass data.
- Best first-run: show the trigger slot alone, open its picker immediately (Shopify, Slack's "Start the workflow / Choose an event").

### Gaps
- Empty-state copy/illustrations: Customer.io and Slack docs do not describe them. Undo/confirm patterns for deletion in Zapier were not found.

## 4. What do users praise or complain about?

### Takeaway
Linear editors are praised for beginner ease and criticised mostly for limits on complex logic. For a simple trigger-then-steps editor, that limit is not a problem. Redesigns that add perceived clicks draw complaints.

### Cited Findings
- A G2 reviewer calls Zapier's builder a linear, form-based, step-by-step wizard great for beginners, while Make's canvas gave more control for complex flows. — [G2 learn](https://learn.g2.com/make-vs-zapier) (snippet)
- Webflow's review says Zapier was "primarily designed for linear workflows: Action A > Action B > Action C". — [Webflow](https://webflow.com/blog/zapier-vs-make) (snippet)
- A Yoom post, citing G2 reviews, says setup difficulty and confusing UI/UX were 17% of negative Zapier mentions (behind support, pricing, reliability). Secondary source. — [Yoom](https://lp.yoom.fun/en/blog-posts/make-vs-zapier) (snippet)
- Zapier community: users complained a field-mapping redesign took more clicks and was "built for developers"; Zapier's design team has said users felt a redesigned editor was harder even though it did not add steps, and delayed its release. Another thread says a new list view removed folder search. — [Zapier community](https://community.zapier.com/how-do-i-3/feedback-on-the-new-field-mapping-ui-790); [Zapier design blog](https://blog.invisionapp.com/redesigning-interactive-editor/) (snippets only)
- Make/Zapier comparison pages are vendor marketing, so treat sentiment there as biased. — [Make](https://www.make.com/compare/make-vs-zapier)

### Inferences
- Perceived effort matters more than step count: keep configuration to one panel and minimise clicks per step added.
- Constant UI churn is itself a complaint (Zapier community), so a stable, boring layout is a feature.

### Gaps
- No Reddit/HN threads or formal usability studies were found. Attio, Notion, Linear and Make-specific user feedback not found.
