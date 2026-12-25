# Architecture

Laravel 12 serves a JSON API and one Blade page; a React single-page app (built by Vite into `public/app`) calls it.
The screens use `/app-api` with a session and CSRF token; other programs use `/api/v1` with a bearer token. Both share `routes/app.php`.

## Organization isolation

`Workspace` middleware resolves the organization and sets `Support\Tenant`. Models using `BelongsToOrganization` add
`organization_id = current` to every query (and nothing matches when none is set), and stamp it on create.
Ids sent by a client are validated against the current organization. Raw query-builder access must filter by it explicitly.

## Main parts

- `Services/Records` – the one path for creating and changing records (screens, API and import)
- `Services/LeadActions` – duplicates, merge, conversion
- `Services/Scoring`, `Services/Import`, `Services/Reports`
- `Console/Commands/SendReminders` – run every minute by the scheduler

## Schema

users, organizations, roles, organization_members, invitations, api_tokens, leads, contacts, companies, pipelines,
pipeline_stages, deals, deal_stage_history, tasks (also follow-ups, `type`), notes, activities, tags, taggables,
custom_fields (values are JSON on each record), scoring_rules, saved_filters, notifications, import_jobs, audit_logs.
