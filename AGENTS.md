# AGENTS.md — litecart-digital-goods (digital goods add-on)

## Repository
- Path: `/home/cj/Documents/litecart-digital-goods`
- Remote: `github.com/insanity54/litecart-digital-goods` (push via **ssh**; no GUI).
- Push command: `git pull && git push origin <branch>` (ssh).

## Module type — Order Module (`om_*`)
- This add-on is an **Order Module** (`om_*`), per LiteCart's naming convention
  (see `STANDARD.md`: `om_*` → `modules/order/`).
- Place the module code under `public_html/includes/modules/order/`.
- Filename must use the `om_*` prefix (e.g., `om_digital_goods.inc.php`).
- The module attaches to products as part of the order flow; it integrates
  with the checkout/purchase process rather than the customer profile flow.

## Investigation order (high value first)
1. `README*` and root manifests (`package.json`, `pyproject.toml`, etc.).
2. Workspace config & lockfiles (`package-lock.json`, `yarn.lock`, `go.sum`).
3. Build, test, lint, formatter, typecheck, codegen configs.
4. CI workflow (`nightly.yml`, `.github/workflows/*.yml`) and pre-commit / task-runner setup.
5. Existing instruction files: `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/`, `.cursorrules`, `.github/copilot-instructions.md`.
6. Local OpenCode config such as `opencode.json`.

Inspect representative code files only when architecture is unclear.

## Product types
- **Type 1** – attach a downloadable file to a product. After purchase, customers can access the file via:
  1. The confirmation page.
  2. An email link.
  3. A **Download** button in their order history.
- **Type 2** – payload type: the buyer provides a **personalization text string**; the add-on POSTs it to the admin‑defined webhook (see below).
- **Type 3** – **manually redeemed**: the admin must manually process the purchase. A **Redeem** button appears in the admin UI (and/or order view) which the admin clicks to mark the item as complete once redeemed. The user can then access the digital item via the same methods as Type 1 (confirmation page, email link, Download button in order history) after the admin marks it complete.

## Webhook flow (Type 2)
- Admin configures the webhook **URL** and an **auth token** (shared secret between the add-on and the target webhook server).
- The add-on sends the buyer's personalization text to the webhook.
- **On failure**: retry with **incremental backoff**, maxing out at **1 minute**. Log every failure in **litecart**.
- On success, the webhook must respond with **HTTP 201**.
- Optional: if enabled in the module's admin settings, a **numeric code** from the webhook response is also sent to the user in the same methods as Type 1 (confirmation page, email, order history).

## File attachments
- Attach `.zip` (or chosen archive) to products through the add-on. Verify file integrity before publishing.

## Manual redemption UI
- A **Redeem** button appears in the order details or admin dashboard for Type 3 items.
- When the admin clicks **Redeem**, the system marks the digital item as fulfilled and the user gains access via the Type 1 methods (confirmation page, email, Download button).
- This is a manual gate — no automated webhook or payload is involved for this type.

## Commit / release (husky pre-commit)
- Install **husky** and add a **pre-commit hook** that runs on every commit + push.
- The hook automatically creates a **semver GitHub release (.zip)** of the changed package/artifact.
- No manual version bump is needed — the hook handles semver based on the released files.

## CI (nightly.yml)
- Create (or update) `.github/workflows/nightly.yml` to run nightly CI.
- Typical nightly CI steps: **build → lint → typecheck → test**.
- The workflow runs on a schedule (cron) and gates merges/pushes.

## Testing
- Command order (when running locally): **`lint → typecheck → test`**.
- Run a single test via the normal entry point (e.g., `npm test` or `pytest ...`).
- Integration tests & snapshots need fixtures; check `tests/integration/` and `fixtures/` for prerequisites.
- Some suites are flaky or expensive — avoid running them during CI unless explicitly marked.

## Pushing
- Use **ssh** to push: `ssh <user>@<host>/path/to/repo` → `git pull && git push origin <branch>`.

## Environment / dev
- Generated code / migrations load special env vars (check `opencode.json` or the project's `.env*` files).
- Dev server and infra deploy flow documented in repo root (e.g., `docker-compose.yml`).

## Known gaps (confirm once source files appear)
- Monorepo boundaries, exact package names, codegen targets, snapshot workflows — resolve from `package.json` / `tsconfig.json` when present.
- LiteCart module location: expect under `public_html/includes/modules/order/`, filename prefixed with `om_`.
- Manually redeemed (Type 3) UI implementation details — confirm the admin button location and flow once the LiteCart module code is inspected.
