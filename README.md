<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Cisco Meeting Server integration

Create a Cisco Meeting Server space from the Nextcloud Calendar event editor and add its join link to the event. Needs Nextcloud 36.

## Configuration

Create an API user on the MMP (`user add <name> api`) and enter it under *Administration settings → Groupware → Cisco Meeting Server*. The section can be delegated to other groups. *Test connection* checks the values in the form before saving.

The same settings via occ:

```bash
occ config:app:set integration_ciscomeetingserver api_url --value=https://cms.example.com:445
occ config:app:set integration_ciscomeetingserver api_user --value=nextcloud
occ config:app:set integration_ciscomeetingserver api_password --value=…
occ config:app:set integration_ciscomeetingserver web_bridge_url --value=https://join.example.com
occ config:app:set integration_ciscomeetingserver conferences_enabled --value=true
occ config:app:set integration_ciscomeetingserver display_name --value="ACME Video" # optional
# Only for self-signed certificates
occ config:app:set integration_ciscomeetingserver verify_tls --value=false
```

The calendar offers Cisco Meeting Server meetings once `conferences_enabled` is on and `api_url` and `web_bridge_url` are set.

## Commands

```bash
occ integration_ciscomeetingserver:test                  # check the saved connection
occ integration_ciscomeetingserver:create <user> <title> # create a coSpace like the calendar does
occ integration_ciscomeetingserver:delete <coSpace id>
```

## Mock server

`tests/mock-server/router.php` mocks the Call Bridge API calls of this app for manual testing without a Cisco Meeting Server:

```bash
php -S 127.0.0.1:8445 tests/mock-server/router.php
occ config:app:set integration_ciscomeetingserver api_url --value=http://127.0.0.1:8445
occ config:app:set integration_ciscomeetingserver api_user --value=admin
occ config:app:set integration_ciscomeetingserver api_password --value=admin
occ config:app:set integration_ciscomeetingserver web_bridge_url --value=http://127.0.0.1:8445
occ config:app:set integration_ciscomeetingserver conferences_enabled --value=true
```

Join links open a plain page from the mock.
