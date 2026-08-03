import ElementBrowser from "@typo3/backend/element-browser.js";
import AjaxRequest from "@typo3/core/ajax/ajax-request.js";
import DocumentService from "@typo3/core/document-service.js";
import RegularEvent from "@typo3/core/event/regular-event.js";
import Notification from "@typo3/backend/notification.js";

class BrowseCavokAssets {
  constructor() {
    this.storageUid = document.body.dataset.storageUid || "0";

    DocumentService.ready().then(() => {
      this.registerFolderClicks();
      this.registerPageClicks();
      this.registerStorageChange();
      this.registerAssetClicks();
    });
  }

  label(key, fallback) {
    return (TYPO3.lang && TYPO3.lang[key]) || fallback;
  }

  registerStorageChange() {
    new RegularEvent("change", (event, target) => {
      const url = new URL(window.location.href);
      url.searchParams.set("cavokStorage", target.value);
      // Folder and page belong to the storage that was left behind.
      url.searchParams.delete("cavokFolder");
      url.searchParams.delete("cavokPage");
      window.location.href = url.toString();
    }).delegateTo(document, "select.cavok-storage");
  }

  registerFolderClicks() {
    new RegularEvent("click", (event, target) => {
      event.preventDefault();
      const url = new URL(window.location.href);
      url.searchParams.set("cavokFolder", target.dataset.folder);
      // Another folder starts at its own first page.
      url.searchParams.delete("cavokPage");
      window.location.href = url.toString();
    }).delegateTo(document, ".cavok-folder");
  }

  registerPageClicks() {
    new RegularEvent("click", (event, target) => {
      event.preventDefault();

      if (target.classList.contains("disabled")) {
        return;
      }

      const url = new URL(window.location.href);
      url.searchParams.set("cavokPage", target.dataset.page);
      window.location.href = url.toString();
    }).delegateTo(document, "a.cavok-page");
  }

  registerAssetClicks() {
    new RegularEvent("click", (event, target) => {
      event.preventDefault();

      if (target.classList.contains("is-loading")) {
        return;
      }

      target.classList.add("is-loading");

      new AjaxRequest(TYPO3.settings.ajaxUrls.cavok_import_file)
        .post({
          identifier: target.dataset.identifier,
          storageUid: this.storageUid,
        })
        .then(async (response) => {
          const data = await response.resolve();

          if (data.error) {
            Notification.error("Cavok", data.error);
            return;
          }

          ElementBrowser.insertElement(
            "sys_file",
            String(data.fileUid),
            data.fileName,
            String(data.fileUid),
            true,
          );
        })
        .catch(() =>
          Notification.error(
            "Cavok",
            this.label("browser.import.failed", "Could not import the asset."),
          ),
        )
        .finally(() => target.classList.remove("is-loading"));
    }).delegateTo(document, ".cavok-asset-item");
  }
}

export default new BrowseCavokAssets();
