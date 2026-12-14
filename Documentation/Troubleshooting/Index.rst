.. include:: /Includes.rst.txt

===============
Troubleshooting
===============

The storage does not appear in the file list
============================================

The storage record was not created on page 0, or it was not saved.

An error message appears when opening a folder
==============================================

The API URL or the credentials on the storage record are wrong. Frequent causes
are a typo or a missing ``/rest/`` at the end of the API URL. The command
``vendor/bin/typo3 cavok:test`` shows the configuration and performs a live
login.

Images are listed but have no thumbnails, or are missing in the frontend
========================================================================

The processing folder ``1:/_processed_/`` is not set on the storage record.

The first access is very slow
=============================

This is normal behaviour, the login to Cavok takes a few seconds. Afterwards the
cache is used. It can be pre-filled with ``vendor/bin/typo3 cavok:warmup``.

The image editor reports "No image dimensions could be determined"
==================================================================

The image was indexed with an older version of the extension. Run the scheduler
task "Extract metadata in storage" (File Abstraction Layer) once for the Cavok
storage. Newly selected images are not affected.
