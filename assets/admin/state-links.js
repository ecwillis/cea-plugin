(function($) {
  'use strict';

  var counter = Date.now();

  function nextIndex() {
    counter += 1;
    return String(counter);
  }

  function makeRow(templateId) {
    var template = document.getElementById(templateId);

    if (!template) {
      return '';
    }

    return template.innerHTML.replace(/__INDEX__/g, nextIndex());
  }

  $(document).on('click', '[data-cea-add="state-link"]', function() {
    var list = document.getElementById('cea-state-links-rows');
    var html = makeRow('tmpl-cea-state-link-row');

    if (list && html) {
      list.insertAdjacentHTML('beforeend', html);
    }
  });

  $(document).on('click', '[data-cea-remove]', function() {
    var message = window.ceaStateLinksAdmin ? window.ceaStateLinksAdmin.removeConfirm : 'Remove this item?';

    if (window.confirm(message)) {
      $(this).closest('.cea-state-link-row').remove();
    }
  });

  // Event delegation (not a per-row bind) so this works identically for
  // rows already on the page and rows cloned later from the JS template —
  // same reasoning as [data-cea-remove] above.
  $(document).on('click', '[data-cea-select-flag]', function(event) {
    event.preventDefault();

    var field = this.closest('[data-cea-flag-field]');
    var input = field ? field.querySelector('[data-cea-flag-input]') : null;
    var preview = field ? field.querySelector('.cea-state-link-flag__preview') : null;
    var removeButton = field ? field.querySelector('[data-cea-remove-flag]') : null;

    if (!field || !input || !preview || !window.wp || !window.wp.media) {
      return;
    }

    var frame = wp.media({
      title: window.ceaStateLinksAdmin ? window.ceaStateLinksAdmin.flagPickerTitle : 'Select a flag image',
      button: {
        text: window.ceaStateLinksAdmin ? window.ceaStateLinksAdmin.flagPickerButton : 'Use this image'
      },
      library: { type: 'image' },
      multiple: false
    });

    frame.on('select', function() {
      var attachment = frame.state().get('selection').first().toJSON();
      var thumbUrl = (attachment.sizes && attachment.sizes.thumbnail)
        ? attachment.sizes.thumbnail.url
        : attachment.url;

      input.value = attachment.id;
      preview.src = thumbUrl;
      preview.hidden = false;

      if (removeButton) {
        removeButton.hidden = false;
      }
    });

    frame.open();
  });

  $(document).on('click', '[data-cea-remove-flag]', function() {
    var field = this.closest('[data-cea-flag-field]');
    var input = field ? field.querySelector('[data-cea-flag-input]') : null;
    var preview = field ? field.querySelector('.cea-state-link-flag__preview') : null;

    if (input) {
      input.value = '0';
    }

    if (preview) {
      preview.src = '';
      preview.hidden = true;
    }

    this.hidden = true;
  });
})(jQuery);
