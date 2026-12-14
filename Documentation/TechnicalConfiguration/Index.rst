.. include:: /Includes.rst.txt

=======================
Technical Configuration
=======================

All settings are made on the file storage record. There is no extension
configuration.

Creating the storage
====================

In the backend, open the List module, select the root node of the page tree
(page 0) and create a new record of the type **File Storage**.

.. figure:: /Images/storage-record.jpg
   :alt: The file storage record with the Cavok driver selected

Fill in the following fields on the storage record:

* **Name:** a speaking name, for example ``Cavok``
* **Driver** (tab Configuration): ``Cavok DAM``
* **Cavok REST API URL:** the API address of the Cavok instance, ending with
  ``/rest/``
* **API user** and **API password:** the Cavok API credentials
* **Cavok language ID:** ``1``, the language id used for metadata; it can be
  checked with ``GET /languages`` on the instance
* **Root directory ID:** leave empty to mount everything the API user can see,
  or enter a Cavok directory id to restrict the storage to one directory tree
* **Page size:** how many assets the asset browser fetches per page, default
  ``50``
* **Asset browser folder depth:** how many folder levels the element browser
  walks, default ``4``; each level costs one API call per folder

Three further settings on the storage record are required:

* **Processing folder:** enter ``1:/_processed_/``. Without it TYPO3 tries to
  create the processing folder inside Cavok and every thumbnail fails.
* **Is publicly accessible?:** off. Cavok asset URLs embed the API session id
  and expire, TYPO3 serves the files instead.
* **Is writable?:** off. The driver has no write operations.

Keeping the password out of the database
========================================

The credential fields accept the placeholder ``%env(VAR_NAME)%``, for example
``%env(CAVOK_PASSWORD)%``. The value is resolved at runtime from the
environment, so the secret never reaches the database. An unset variable
produces an error instead of sending the literal placeholder as a password.

Checking the connection
=======================

The command ``cavok:test`` prints the configuration of all Cavok storages, logs
in and lists the root folders with their asset counts.

.. code-block:: bash

   vendor/bin/typo3 cavok:test

Caching
=======

Every folder listing is a remote call, so folders and files are cached for one
hour. The cache can be pre-filled from a cron job so that editors never wait.

.. code-block:: bash

   vendor/bin/typo3 cavok:warmup
