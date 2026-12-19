# Node-canvas workflow editors: what to keep and drop for a simple linear flow

Scope note: sources actually read (via WebFetch/WebSearch): React Flow docs (custom nodes, Button Edge, API reference, Workflow Editor template), vueflow.dev, Vue Flow GitHub README, n8n community canvas-beta thread, LangChain blog, plus search-result summaries (Vercel template, Make vs Zapier, insertion patterns). NOT read or retrieved: ComfyUI, Node-RED, Azure Logic Apps, Retool, tldraw workflow starter, Pinterest/Dribbble/Behance/Mobbin galleries. Findings on those are absent and listed as gaps. Many items below come from search-result summaries, not full-page reads.

## Node visual design: shape, size, icon tiles, colour, handles, status, run overlays

### Takeaway
Modern editors treat a node as a small custom component (React/Vue) with handles. Status and run state are first-class (React Flow ships a Node Status Indicator component and a sequential runner). I found no sourced detail on icon-tile or colour-by-category conventions for n8n, Make, ComfyUI or Logic Apps.

### Cited Findings
- A React Flow custom node is just a component; the library wraps it and supplies id, position, data and handles selection, dragging and connecting; nodes can have any number of source/target handles. — [React Flow custom nodes](https://reactflow.dev/learn/customization/custom-nodes)
- React Flow's UI component library includes Base Node, Node Status Indicator, Labeled Handle, Button Handle, Tooltip, Placeholder, Labeled Group. — [React Flow Button Edge page](https://reactflow.dev/ui/components/button-edge)
- React Flow's Workflow Editor template styles nodes with Tailwind and shadcn/ui, uses ELKjs auto layout, a drag-and-drop sidebar, a runner that executes and monitors nodes one after another, and dark mode. — [Workflow Editor template](https://reactflow.dev/ui/templates/workflow-editor)
- Vercel Labs workflow-builder-template: Next.js, React Flow canvas, shadcn/ui + Tailwind, Jotai state, Workflow DevKit execution engine. — [vercel-labs/workflow-builder-template](https://github.com/vercel-labs/workflow-builder-template) (from search summary)
- n8n's rewritten canvas shows execution animations while a workflow runs (users reported some stuck states). — [n8n community beta thread](https://community.n8n.io/t/help-us-test-the-new-n8n-canvas-beta/60070)
- n8n shows a dangling "+" on the right of finished end nodes; a community proposal wants to remove it to reduce visual noise. — [n8n community proposal](https://community.n8n.io/t/transform-node-into-an-end-node-mock-up-included/297251)
- n8n community has a request for native vertical orientation and label positioning, implying horizontal-only layout is a limitation. — [n8n community thread](https://community.n8n.io/t/dynamic-node-layouts-native-vertical-orientation-label-positioning/296484) (title only, not read)

### Inferences
- For a linear flow, a node can be a plain card: icon tile, title, one-line summary, status badge. Handles are unnecessary since order is implicit.
- A status indicator plus per-step run state is the only "overlay" worth copying (supported by React Flow shipping it as a standard component).

### Gaps
- No fetched source on icon-tile sizes, category colours, or run-overlay visuals for n8n, Make, ComfyUI, Node-RED, Logic Apps, Retool. No gallery (Pinterest/Dribbble/Mobbin) retrieved.

## Edges, "+ on edge" insertion, drag-to-reorder

### Takeaway
Inline "+" on the connector is the dominant insertion pattern in linear/near-linear builders, and React Flow ships an Edge with Button component for it. The main documented pitfall is a tiny hit target.

### Cited Findings
- React Flow "Edge with Button" is a custom edge wrapping a child button, registered in `edgeTypes`; the demo uses a click icon, not "+". Docs also list "Add Node On Edge Drop" and "Edge Toolbar" examples. — [React Flow Button Edge](https://reactflow.dev/ui/components/button-edge)
- HighLevel's builder puts a "+" in the workflow line to add an action; Userflow offers both quick add-after and drag-between insertion and warns to check the chain still connects after delete. — [HighLevel changelog](https://highlevel.canny.io/changelog/standard-builder-drag-and-drop-triggers-and-actions), [Userflow](https://userflow.com/docs/guides/insert-step-in-between) (search summaries)
- Hover-to-reveal "+" on nodes and edges appears in Drupal Modeler and Thryv Automation Builder; InvokeAI uses double-click on an edge to splice a node. — [Drupal Modeler](https://project.pages.drupalcode.org/modeler/interface/canvas/), [Thryv](https://learn.thryv.com/hc/en-us/articles/43483525754509-Video-How-to-Build-Advanced-Automations-in-the-Automation-Builder), [InvokeAI](https://invoke.ai/features/workflows/adding-nodes/) (search summaries)
- Bubble forum users complain the workflow add touch target is too small; a Jenkins request suggests a "+" that expands to a full button on hover. — [Bubble forum](https://forum.bubble.io/t/that-annoying-touch-target-for-workflow-building-that-is-surrounded-by-infinite-white-space/398906), [Jenkins JENKINS-71989](https://issues.jenkins.io/browse/JENKINS-71989)
- Activepieces redesigned its add-step picker, suggesting the picker matters as much as the button. — [Activepieces blog](https://activepieces.com/blog/piece-selector)
- n8n's new canvas adds a middle direction arrow on edges. — [n8n beta thread](https://community.n8n.io/t/help-us-test-the-new-n8n-canvas-beta/60070)

### Inferences
- Linear design: a short vertical connector between cards with a "+" always visible (or revealed on hover with a generous padded hit area), opening a small picker. Also a persistent "Add step" at the end.
- Drag-to-reorder with a drop-indicator line: no source retrieved; native drag lists (e.g. a sortable list) are the natural fit, not canvas drag.

### Gaps
- No sourced details on drop-indicator animation or drag-reorder in any named product.

## Which canvas features are worth it vs clutter

### Takeaway
Free-with-library: pan/zoom, keyboard focus and arrow-move, delete key, multi-select. Minimap, snapping, auto-layout and free dragging mostly exist to manage large 2D graphs, which a <=20 node line does not have.

### Cited Findings
- React Flow defaults: nodesDraggable true, panOnDrag true, zoomOnScroll true, deleteKeyCode Backspace, multi-select via Meta/Ctrl, snapGrid only with snapToGrid. Built-in a11y: Tab cycles node focus, Enter selects, arrow keys move selected nodes (disable via `disableKeyboardA11y`). — [React Flow API reference](https://reactflow.dev/api-reference/react-flow)
- n8n's new canvas added a minimap "for large workflows", arrow-key movement, F2 rename. — [n8n beta thread](https://community.n8n.io/t/help-us-test-the-new-n8n-canvas-beta/60070)
- Vue Flow bundles Background, Minimap, Controls, Panel. — [vueflow.dev](https://vueflow.dev/)
- React Flow template uses ELKjs auto layout. — [Workflow Editor template](https://reactflow.dev/ui/templates/workflow-editor)

### Inferences
- Keep: delete key, undo/redo (not sourced; a standard expectation), Tab/arrow keyboard access, and a fixed vertical order (auto-layout becomes trivial).
- Drop: minimap, snap grid, free node positioning, zoom controls (n8n adds minimap explicitly for large workflows), multi-select/copy-paste unless duplicate-step is wanted (one "Duplicate" button is cheaper).

### Gaps
- No usage data on which canvas features users actually value; undo/redo and copy/paste specifics for named products not retrieved.

## Common criticisms

### Takeaway
Node canvases are criticised as intimidating for non-technical users and messy at scale; linear step lists are easier for beginners. Evidence is mostly anecdotal and partly from competitors.

### Cited Findings
- Reviews cite n8n's steep learning curve, generic errors in complex workflows, and intimidating node UI for ops teams (anecdotal; mixed with G2 praise of the visual builder). — [Substack review](https://enabled.substack.com/p/tired-of-the-n8n-hype-a-reality-check), [G2 n8n reviews](https://www.g2.com/products/n8n/reviews_and_filters) (search summary)
- Zapier's linear editor lets beginners build in minutes; Make's canvas is more flexible but slower to learn. Comparison pages from Make/Zapier are self-interested. — [G2 Make vs Zapier](https://learn.g2.com/make-vs-zapier), [TechTarget](https://www.techtarget.com/searchapparchitecture/opinion/Low-code-tool-n8n-bridges-gap-between-AI-models-and-business)
- Harrison Chase (LangChain): visual builders are "still not easy for the average non-technical user", and past modest complexity "you end up with a mess of nodes and edges that you need to manage in the UI." — [LangChain blog](https://www.langchain.com/blog/not-another-workflow-builder)
- Activepieces (competitor) argues n8n suits non-technical builders poorly — [Activepieces](https://www.activepieces.com/blog/n8n-review-2026-pricing-licence-and-limits) (vendor bias; not read in full)

### Inferences
- A linear pipeline avoids spaghetti by construction; the "Zapier-style" list beats a free canvas for the stated simplicity goal.

### Gaps
- "Spaghetti" per se is not in the cited sources; Node-RED/ComfyUI complaints not retrieved.

## Library (Vue Flow / React Flow) vs hand-rolled CSS for <=20 linear nodes

### Takeaway
Vue Flow supplies pan/zoom/drag/selection/edges, which a straight vertical list does not need; hand-rolled Vue + CSS (cards, connector with "+", sortable list) is likely less code and dependency. No bundle-size figure was retrieved.

### Cited Findings
- Vue Flow: Vue 3 only, MIT, built on React Flow, D3 (zoom/pan) and VueUse; features zoom/pan, dragging, selection, custom nodes/edges, Background/Minimap/Controls. — [Vue Flow GitHub README](https://github.com/bcakmakoglu/vue-flow)
- vueflow.dev shows v2.1.0, "about 1.20M weekly installs", "Vue Flow v2 is here and joins xyflow", install `npm install @xyflow/vue`. — [vueflow.dev](https://vueflow.dev/). CONFLICT: the old GitHub repo README (bcakmakoglu/vue-flow) reads as archived with development moved to xyflow; this is consistent with a repo move, not abandonment, but the package name/migration path should be verified before adopting.
- React Flow warns to define `nodeTypes` outside the component to avoid re-renders (library gotcha). — [React Flow custom nodes](https://reactflow.dev/learn/customization/custom-nodes)

### Inferences
- With a vertical fixed order, there is no use for D3 zoom/pan, handles, or edge routing; a flex column with a pseudo-element line and an absolutely positioned "+" button covers the visuals. Reorder via an existing Vue draggable approach or native HTML5 drag.
- Library only becomes worthwhile if branching/free layout is planned (not currently in scope; consistent with AGENTS.md "no speculative features").
- Existing repo already has a "flow canvas editor" (git log: "Add control panel pages with a flow canvas editor"); I did not inspect its code.

### Gaps
- No bundle-size measurement; no confirmation of @xyflow/vue maturity; no sortable-list library comparison; Pinterest/Dribbble inspiration not retrievable.
