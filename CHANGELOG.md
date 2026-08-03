### Update

1.0.1 - Fix: the `apiPassword` FlexForm field no longer hashes the stored value (`hashed = 0`). TYPO3's `password` TCA type hashes on save by default, so the driver sent an Argon2 hash instead of the credential to Cavok — every login failed with error 1001 "Login incorrect". Storages whose password was saved through the backend form before this fix must re-enter the password once.

1.0.0 - Initial release: read-only Cavok FAL driver on top of the Cavok API SDK, with the folder/asset repository, cache warmup and a connection-test command. A stale session now self-heals: the repository retries once after a re-login when the API reports "Session invalid"
