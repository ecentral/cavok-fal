# fairway/cavok

Mounts a [Cavok](https://www.cavok.pro/) DAM (Peak-14) as a native file storage
in TYPO3 v13. Editors browse the DAM in the file list and use its assets like any
other file — no copies, no import step.

This is the **basic** extension: read-only. Install `fairway/cavok-premium` for
rename / move / delete.

- Composer: `fairway/cavok` · extension key `cavok`
- Requires: TYPO3 ^13.4, PHP ^8.2, `fairway/cavok-api`

## Setting up a storage

Backend → **List** → page ID 0 → **New** → *File Storage*:

| Field | Value |
| --- | --- |
| Driver | `Cavok DAM` |
| Cavok REST API URL | e.g. `https://your-instance.cavok.pro/rest/` |
| API user / password | see below |
| Cavok language ID | `1` (check `GET /languages` on your instance) |
| Root directory ID | empty mounts everything the user can see |

Then three settings on the storage record that are **not optional**:

| Setting | Value | Why |
| --- | --- | --- |
| **Processing folder** | `1:/_processed_/` | Without it FAL tries to create `_processed_` **inside Cavok**, and every thumbnail fails. |
| **Publicly accessible** | ☐ off | Cavok's asset URLs embed the API session id and expire. TYPO3 serves the files instead. |
| **Writable** | ☐ off (basic) / ☑ on (premium) | |

The status plugin (below) flags the first two if they are wrong.

### Keeping the password out of the database

Both credential fields accept `%env(VAR_NAME)%`:

    API user:     ecentral
    API password: %env(CAVOK_PASSWORD)%

The value is resolved at runtime from the environment, so the secret never
reaches `sys_file_storage`. An unset variable fails loudly instead of sending the
literal placeholder as a password.

## Checking the connection

    ddev typo3 cavok:test          # all Cavok storages
    ddev typo3 cavok:test 2        # one storage

Prints the configuration, logs in, and lists the root folders with their asset
counts. Details go to `var/log/typo3_cavok_*.log`.

## Caching

Every listing is a remote call, so folders and files are cached
(`cavok_folder`, `cavok_file`, tagged per storage, 1h). Pre-fill them from cron
so editors never wait:

    ddev typo3 cavok:warmup

Writes flush the cache for that storage — necessary because Cavok applies changes
asynchronously and a read straight after a write would otherwise serve the
pre-change snapshot.

## Frontend status output

Content element **"Cavok: Status / API connection"** renders the configured
storages, a live login test and any misconfiguration warnings. Include the
`fairway/cavok` site set to get its TypoScript.

Connection settings live on the storage record, not in TypoScript — the FAL
driver only ever reads the storage configuration, so a credential set in
TypoScript would silently apply to the plugin while the driver itself stayed
unauthenticated.

## What the API supports

| Operation | Basic | Premium |
| --- | --- | --- |
| Browse folders, list assets, read metadata | ✅ | ✅ |
| Download, process, thumbnails | ✅ | ✅ |
| Create + delete folders | ❌ | ✅ |
| Rename + move assets | ❌ | ✅ |
| Delete assets | ❌ | ✅ |
| **Upload assets** | ❌ | ❌ — no such endpoint in the Cavok API |
| **Copy assets** | ❌ | ❌ — the action exists but is not granted |
| **Rename folders** | ❌ | ❌ — no endpoint |

The last three are Cavok limitations, not ours. See
`fairway-cavok-api/Documentation/API-NOTES.md` for the evidence.

## Architecture

    CavokDriver          FAL contract, identifier translation. No HTTP.
      └ CavokRepository  client lifecycle, caching, payload normalisation. No FAL.
          └ CavokClient  fairway/cavok-api — pure REST client.

Identifiers are opaque `scheme<>id` strings (`folder<>17782`, `asset<>39507`),
not paths: Cavok has ids, and FAL's path assumptions do not apply. The
`canonicalize*()` methods are deliberate no-ops for the same reason.
