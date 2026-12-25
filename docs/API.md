# REST API

Base path `/api/v1`. Create a token in **Settings → API tokens** and send `Authorization: Bearer <token>`.
A token works inside one organization with its owner's role. Send `Accept: application/json`.
Errors: 401 bad token, 403 not allowed, 404 not found (also for other organizations' records), 422 invalid input, 429 more than 240 requests a minute.

## Records

`leads`, `contacts`, `companies`, `deals`, `tasks`:

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/{type}` | `q`, `page`, `per_page` (max 200), `sort`, `direction`, `tag`, `from`, `to`, and the type's filters |
| POST | `/{type}` | create |
| GET | `/{type}/{id}` | record with notes, activity and tasks |
| PUT | `/{type}/{id}` | only the fields you send change |
| DELETE | `/{type}/{id}` | manager or admin (tasks: owner) |
| POST | `/{type}/{id}/notes` | `body` (not tasks) |
| PUT | `/{type}/{id}/tags` | `tags: []` (not tasks) |

Required: `name` for leads, contacts, companies; `title` for deals and tasks. Custom fields go in `custom: {key: value}`.
Moving a deal to a lost stage needs `lost_reason`.

```sh
curl -X POST https://crm.example.com/api/v1/leads \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Priya Sharma","email":"priya@example.com","source":"website"}'
```

## Lead actions

`GET /leads/{id}/duplicates`, `POST /leads/{id}/archive` (`archived`), `POST /leads/{id}/merge` (`lead_id`), `POST /leads/{id}/convert` (`create_deal`, `title`, `value`, `stage_id`).

## Pipelines

`GET /pipelines`, `POST /pipelines` (`name`), `PUT /pipelines/{id}` (`name`, `stages[]`), `DELETE /pipelines/{id}`, `GET /pipelines/{id}/board`.

## Import and export (manager or admin)

`POST /imports` (multipart `entity`, `file`), `POST /imports/{id}/run` (`mapping`, `duplicates`: skip, update or create), `GET /imports`, `GET /imports/{id}/errors.csv`, `GET /export/{type}` with the same filters as the list.

## Reports, users, organization

`GET /reports` (`from`, `to`, `owner_id`, `pipeline_id`, `source`, `industry`, `deal_status`), `GET /search?q=`, `GET /users`, `PUT|DELETE /users/{id}`, `GET|POST /invitations`, `DELETE /invitations/{id}`, `GET|PUT /organization`, `GET /roles`,
`GET|POST /custom-fields`, `GET|POST /scoring`, `GET /tags`, `GET|POST /filters`, `GET /notifications`, `GET /audit`.
