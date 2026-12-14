.. include:: /Includes.rst.txt

=============
Fairway Cavok
=============

The **Fairway Cavok Extension for TYPO3** connects the
**Cavok Digital Asset Management (DAM) system** with TYPO3.

A Cavok instance is mounted as a native TYPO3 file storage. Editors browse the
DAM in the file list and use its assets like any other file. Assets are not
copied and there is no import step: TYPO3 loads the files from Cavok and
generates the required image sizes itself.

The basic extension is read-only. Uploading, renaming, moving and deleting
assets is deliberately disabled, new assets are managed directly in Cavok.

Further information
===================

* `Cavok <https://www.cavok.pro/>`_
* **Fairway / eCentral:** Project-specific Fairway information

Premium version
===============

The Premium version extends the Cavok FAL integration with write operations
for files and folders as well as extended metadata support.

File actions
------------

* Upload files to Cavok
* Rename and replace files
* Delete files from Cavok

Folder actions
--------------

* Create and rename folders in Cavok
* Delete folders

Metadata
--------

* Read descriptive metadata from Cavok for ``sys_file_metadata``
* Map Cavok fields to TYPO3 metadata fields
* Edit metadata for Cavok files while respecting user permissions

Documentation
=============

* :doc:`Features <Features/Index>`
* :doc:`How to Use the Extension <HowToUse/Index>`
* :doc:`Installation <Installation/Index>`
* :doc:`Technical Configuration <TechnicalConfiguration/Index>`
* :doc:`Requirements <Requirements/Index>`
* :doc:`Troubleshooting <Troubleshooting/Index>`

.. toctree::
   :hidden:
   :maxdepth: 2

   Features/Index
   HowToUse/Index
   Installation/Index
   TechnicalConfiguration/Index
   Requirements/Index
   Troubleshooting/Index
