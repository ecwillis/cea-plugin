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
})(jQuery);
