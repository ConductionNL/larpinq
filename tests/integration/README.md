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

## larpinq-api-flows

Seeded success paths over the staff invites. `10` creates a single-use writers
invite (3 days), the non-admin user inspects it (valid) and redeems it (joined),
the team shows the member and the recorded use, a second redeem answers 410
used-up, the admin removes the member (a second removal 404) and the team no longer
lists them. `11` creates a rules invite (default 7 days), a non-admin revoke is
refused, the admin revokes it, inspect says revoked, redeem answers 410 revoked and
the rules role stays empty. Business refusals: unknown role 400, 500 days 400,
unknown token 404. Each folder starts by removing the user from the role and
deletes its invites (OpenRegister objects API), so the collection reruns.

Inspect and redeem carry `#[UserRateLimit]` (20 and 10 per user per 5 minutes).
One pass of this collection makes 5 inspects and 3 redeems as the non-admin user;
running it several times within 5 minutes trips the limit (429).

## larpinq.postman_collection.json

The older contract collection: the LARP objects through the OpenRegister object
API and the MCP tools. It seeds its own objects.
