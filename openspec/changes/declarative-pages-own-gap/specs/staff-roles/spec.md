## MODIFIED Requirements

### Requirement: Game masters see and manage the team (REQ-ASR-005)

The Staff page SHALL be a manifest index page that shows game masters one row per member of each role, the role by its name, and MUST let them remove a member from a role. The open invites SHALL be a second manifest index page that MUST let them revoke an invite while it is open and create one in a dialog that shows the new link once. Neither page is a `type: "custom"` page.

#### Scenario: A treasurer steps down

- GIVEN Lotte is a treasurer
- WHEN a game master removes her from the role on the Staff page
- THEN Lotte can no longer read payment fields

#### Scenario: The Staff page is manifest config

- GIVEN the page `Staff` on `/staff`
- WHEN it loads
- THEN the manifest declares it as an index page over `/api/staff` with one row per member and its role by name, and no routed `StaffPage` exists

#### Scenario: A game master invites a steward

- GIVEN a game master on the Invites page
- WHEN they press Add, keep the steward role and create the link
- THEN the dialog shows the link once and the list shows the new open invite with a Revoke action
