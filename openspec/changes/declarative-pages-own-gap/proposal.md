# Pages with a one-off widget gap are manifest config

## Why
The Staff page was a hand-written view (`StaffPage`, a routed `type: "custom"` page), so it did not share the fleet's header, actions, tabs and cards. Its one gap was a source that lists Nextcloud group members per role; nextcloud-vue's `endpoint` index source now reads a grouped answer one row per child (`rowsFlatten`, ConductionNL/nextcloud-vue#3828).

## What changes
- `Staff` on `/staff` becomes an index page over `/api/staff` with `rowsPath: "roles"` and `rowsFlatten: "members"`: one row per member, the role column named through `enumLabels`, and a Remove row action (`api-call`, DELETE).
- `StaffInvites` on `/staff/invites` lists the invites over the same endpoint (`rowsPath: "invites"`), with a Revoke row action while an invite is open. Its Add button opens `StaffInviteDialog` (`createModal`), which makes the invite and shows its link once.
- `StaffPage.vue` and its spec are removed. The rights check stays on the server: `/api/staff` and its actions answer game masters only.

## Story
ConductionNL/larpinq#1663
