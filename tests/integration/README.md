# tests/integration: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, the default `newman-collection-path: tests/integration`)
with `base_url`, `admin_user` and `admin_password` against a clean Nextcloud 34 with
openregister.

## larpinq-api-reach-read and larpinq-api-reach-write

Every route of larpinq's own controllers in `appinfo/routes.php` (55 routes; the
`/api/v1/` aliases answer from the same controllers and the SPA routes render the
page, so neither is counted). `-read` holds the GET routes, `-write` the POST, PUT
and DELETE routes, one folder per controller. Each route gets:

- an anonymous call that must be refused (401/403) and must not return data
  (`/api/openapi.json` is public and asserts its document).
- a non-admin call: 403 where the route is admin-only or limited to game masters,
  otherwise its answer.
- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404 or 400); writes are sent with an
  empty body, so they assert the refusal of missing fields.
- brute-force protected and rate-limited routes (the portal character form, the
  check-in code, the staff invite links) get one anonymous call only, where a 429
  also counts as a refusal.

Admin calls left out on purpose, because with an empty body they change the
shared instance (settings and the register import); their anonymous and
non-admin refusals still run: `settings#load`, `settings#create`,
`settings#update`, `settings#reimport`, `setup#saveConfig`.

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. App passwords keep the requests inside the
request budget (`tests/performance/budget.json` holds the dated exceptions for
the setup calls and the made-up-id lookups). Nothing depends on demo data.

Happy paths with seeded objects (create, then read back) are the next step.

## larpinq.postman_collection.json

The older contract collection: the LARP objects through the OpenRegister object
API and the MCP tools. It seeds its own objects.
