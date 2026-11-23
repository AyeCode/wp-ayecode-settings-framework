import { registerRenderer } from '../index';
import { renderCustomDesc } from '../helpers/desc';
import { escapeAttr, escapeText } from '../helpers/html';

registerRenderer('image', (field) => {
    const customDescHtml = renderCustomDesc(field);
    const iconHtml = '<i class="fa-solid fa-image fa-2x text-muted" x-cloak></i>';
    let emptyHtml = `
            <template x-if="!settings.${field.id} || !imagePreviews['${field.id}']">
              ${iconHtml}
            </template>`;

    // The placeholder is display only and never reaches settings. A saved image whose
    // preview is missing keeps the icon, as the default is not what is in use there.
    if (field.placeholder_image) {
        const defaultLabel = window.ayecodeSettingsFramework?.strings?.image_default || 'Default';
        emptyHtml = `
            <template x-if="!settings.${field.id}">
              <div class="w-100 h-100 d-flex justify-content-center align-items-center" x-cloak>
                <img src="${escapeAttr(field.placeholder_image)}" class="mw-100 mh-100 object-fit-contain opacity-50" alt="">
                <span class="badge text-bg-secondary position-absolute bottom-0 start-50 translate-middle-x mb-1">${escapeText(defaultLabel)}</span>
              </div>
            </template>
            <template x-if="settings.${field.id} && !imagePreviews['${field.id}']">
              ${iconHtml}
            </template>`;
    }

    return `
    <div class="row">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${field.label || field.id}</label>
        ${field.description ? `<p class="form-text text-muted mt-1 mb-0">${field.description}</p>` : ''}
      </div>
      <div class="col-md-8">
        <div class="asf-image-uploader">
          <div class="asf-image-preview position-relative mb-2 border rounded d-flex justify-content-center align-items-center bg-body-tertiary" style="width: 150px; height: 150px;">
            <template x-if="settings.${field.id} && imagePreviews['${field.id}']">
              <img :src="imagePreviews['${field.id}']" style="max-width: 100%; max-height: 100%; object-fit: cover;" alt="Preview" x-cloak>
            </template>
            ${emptyHtml}
          </div>
          <div>
            <button type="button" class="btn btn-sm btn-secondary" @click.prevent="selectImage('${field.id}')">
              <i class="fa-solid fa-pen-to-square me-1"></i> Select Image
            </button>
            <button type="button" class="btn btn-sm btn-danger ms-2" @click.prevent="removeImage('${field.id}')" x-show="settings.${field.id}" x-cloak>
              <i class="fa-solid fa-trash-can me-1"></i> Remove
            </button>
          </div>
        </div>
        ${customDescHtml}
      </div>
    </div>
  `;
});
