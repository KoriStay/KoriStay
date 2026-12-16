---
name: frontend-architecture
description: Plan or implement Nuxt architecture for KoriStay apps and shared layers.
---

# Frontend Architecture

Check docs/frontend-stack.md and the workspace scripts. Keep marketing generated, sites request-rendered and console private. Share stable primitives through layers/shared. Keep business authorization in Laravel. Run type checks and build affected workspaces.

Organize business code in each application's `app/features/<feature>`. Keep routes as composition, reusable presentational atoms and molecules in `app/components/ui`, and shell navigation in `app/components/shell`. Use explicit imports across feature boundaries. Reuse Nuxt UI directly unless a wrapper provides a shared KoriStay behavior.

Define object contracts with interfaces and status unions with types. Keep transport calls in feature API modules. Console Pinia stores own only account and workspace context; collection data and drafts stay feature-local. Capture an immutable workspace for requests, abort disposed requests, and reject stale responses. Keep Laravel tokens and session authority in Nitro. Marketing remains prerendered and sites retain server-side host resolution.
