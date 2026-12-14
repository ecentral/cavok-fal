.. include:: /Includes.rst.txt

============
Installation
============

Installation via Composer
=========================

The Fairway Cavok extension is installed via Composer.

.. code-block:: bash

   composer require fairway/cavok-fal

The extension key is ``cavok_fal``. The package ``fairway/cavok-api`` is
installed automatically as a dependency.

Afterwards, the usual TYPO3 steps for activating the extension must be carried
out.

* **Run the extension setup:** ``vendor/bin/typo3 extension:setup``
* **Clear the TYPO3 caches:** Required after installation or activation.
* **Configure the extension:** Create a TYPO3 file storage using the Cavok
  driver, see :doc:`Technical Configuration <../TechnicalConfiguration/Index>`.

No extension configuration is required in the settings module. All settings are
made on the file storage record.
