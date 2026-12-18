# Architecture

- The plugin is `aodihis/craft-pipeline`: handle `pipeline`, namespace `aodihis\craftpipeline\`, class `Plugin`.
- A **pipeline** has one trigger and an ordered list of steps. A **run** is one execution. A **run step** records one step. See [../design.md](../design.md).
- Layout:
  - `src/` PHP, loaded by PSR-4.
  - `routes/cp.php` control panel routes, loaded by Craft.
  - `resources/js/` frontend source.
  - `public/build/` built frontend, committed.
  - `tools/` copied lint rules. Don't edit.
  - `docs/` documentation.
- PHP serves data and Inertia pages. The control panel UI lives in Vue. No Twig for the control panel. See [decision 0002](../decision/0002-vue-inertia-vite-frontend.md).
- Triggers dispatch a queued job after the database transaction commits. The job reloads the entry, then runs the steps in order.
- Every trigger path goes through the loop guards in [../loop-safety.md](../loop-safety.md). A new trigger or write step is not done until it does.
- Pipelines live in the database. See [decision 0008](../decision/0008-pipelines-stored-in-database.md).
- Keep it simple. Don't add a layer, interface or setting until a second use needs it.
