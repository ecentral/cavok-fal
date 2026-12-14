.. include:: /Includes.rst.txt

===========================
How to Use the Extension
===========================

Browsing assets in the file list
================================

The Cavok storage appears as an own entry in the **File list** module. Folders
and images from the DAM are shown with thumbnails and can be browsed like a
local storage.

.. figure:: /Images/file-list.jpg
   :alt: The Cavok storage in the file list module

Opening a folder for the first time takes a few seconds, because TYPO3 first
logs in to Cavok. All further access is served from a cache and is much faster.

The storage is read-only. All Cavok folders therefore carry a lock icon in the
file list, the normal TYPO3 marker for folders without write permission. They
can still be opened and used. Uploading, renaming, moving and deleting files is
not possible, new assets are managed directly in Cavok.

Using assets in content elements
================================

Cavok images are used like normal images.

#. Open the **Page** module, select the page and open or create a content
   element, for example **Text with image**.
#. In the **Images** tab, use the button **Select from <storage name>**. The
   button carries the name of the Cavok storage.

   .. figure:: /Images/select-from-storage.jpg
      :alt: The select button of the Cavok storage in a content element

#. The asset browser opens. Navigate through the folders or use the search
   field, select the image and confirm.

   .. figure:: /Images/asset-browser.jpg
      :alt: The Cavok asset browser with folder tree and search

#. Save the content element and check the page in the frontend.

The image is not copied, it stays in the DAM. TYPO3 loads it from there and
generates the required image sizes itself. Image cropping works like for local
images, since the extension measures the image dimensions automatically.
