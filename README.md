# fairway/cavok-fal

Mounts a [Cavok](https://www.cavok.pro/) DAM (Peak-14) as a native file storage
in TYPO3 v13. Editors browse the DAM in the file list and use its assets like any
other file — no copies, no import step.

This is the **basic** extension: browsing, downloading and rendering only, no
writes and no metadata extraction. Those live in `fairway/cavok-premium`.

- Composer: `fairway/cavok-fal` · extension key `cavok_fal`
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
| **Writable** | ☐ off | The driver has no write operations; leaving it on only produces buttons that fail on click. |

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

## Frontend status output

Content element **"Cavok: Status / API connection"** renders the configured
storages, a live login test and any misconfiguration warnings. Include the
`fairway/cavok` site set to get its TypoScript.

Connection settings live on the storage record, not in TypoScript — the FAL
driver only ever reads the storage configuration, so a credential set in
TypoScript would silently apply to the plugin while the driver itself stayed
unauthenticated.

## What this extension does

- Browse folders and list assets
- Download, process and render assets (thumbnails, `f:image`, cropping)
- Search assets from the element browser
- Measure image width/height for `sys_file_metadata` — the core does that
  only for local storages, and the crop editor stays hidden without them.
  Files indexed before 1.1.2 get their dimensions through the scheduler task
  "Extract metadata in storage"

Thumbnails in the element browser are proxied through the backend route
`cavok_thumbnail`: Cavok's `thumbnailURL` is relative to its SOAP endpoint and
carries the API session id, so it is fetched server-side with the current
session instead of being placed in an `<img>` tag.

Everything else — renaming, moving and deleting assets, creating and deleting
folders, and filling `sys_file_metadata` from the DAM — is part of
`fairway/cavok-premium`. Uploading, replacing and copying assets and renaming
folders are not possible at all: the Cavok REST API has no endpoint for them
(see `fairway-cavok-api/Documentation/API-NOTES.md`).

## Architecture

    CavokDriver          FAL contract, identifier translation. No HTTP.
      └ CavokRepository  client lifecycle, caching, payload normalisation. No FAL.
          └ CavokClient  fairway/cavok-api — pure REST client.

Identifiers are opaque `scheme<>id` strings (`folder<>17782`, `asset<>39507`),
not paths: Cavok has ids, and FAL's path assumptions do not apply. The
`canonicalize*()` methods are deliberate no-ops for the same reason.
