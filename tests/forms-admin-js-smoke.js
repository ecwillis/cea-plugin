'use strict';

const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const handlers = {};
const announcements = [];
let sortableOptions;
let fieldRows = [];
const replyToSelects = [];

function makeButton(direction) {
  return {
    direction,
    disabled: false,
    focused: false,
    getAttribute(name) {
      return name === 'data-cea-move' ? this.direction : null;
    },
    closest() {
      return this.row;
    },
    focus() {
      this.focused = true;
    }
  };
}

function makeRow(name) {
  const row = {
    name,
    matches(selector) {
      return selector === '.cea-form-builder-row';
    },
    querySelector(selector) {
      if (selector === '[data-cea-move="up"]') {
        return this.up;
      }

      if (selector === '[data-cea-move="down"]') {
        return this.down;
      }

      return null;
    }
  };

  row.up = makeButton('up');
  row.down = makeButton('down');
  row.up.row = row;
  row.down.row = row;

  return row;
}

const first = makeRow('first');
const second = makeRow('second');
const list = {
  children: [first, second],
  insertBefore(node, reference) {
    this.children = this.children.filter((child) => child !== node);
    this.children.splice(this.children.indexOf(reference), 0, node);
  }
};

[first, second].forEach((row) => {
  row.parentElement = list;

  Object.defineProperty(row, 'previousElementSibling', {
    get() {
      const index = list.children.indexOf(row);
      return index > 0 ? list.children[index - 1] : null;
    }
  });

  Object.defineProperty(row, 'nextElementSibling', {
    get() {
      const index = list.children.indexOf(row);
      return index < list.children.length - 1 ? list.children[index + 1] : null;
    }
  });
});

const documentMock = {
  getElementById() {
    return null;
  },
  querySelectorAll(selector) {
    if (selector === '[data-cea-row="field"]') {
      return fieldRows;
    }

    if (selector === '[data-cea-reply-to-field]') {
      return replyToSelects;
    }

    return [];
  },
  createElement(tag) {
    assert.strictEqual(tag, 'option');
    return { value: '', textContent: '' };
  }
};

function jquery(argument) {
  if (typeof argument === 'function') {
    argument();
    return {};
  }

  if (argument === documentMock) {
    return {
      on(event, selector, callback) {
        handlers[selector] = callback;
        return this;
      }
    };
  }

  if (argument === '.cea-form-sortable') {
    return {
      sortable(options) {
        sortableOptions = options;
        return this;
      },
      each(callback) {
        callback.call(list);
        return this;
      }
    };
  }

  throw new Error('Unexpected jQuery argument in test.');
}

const context = {
  Array,
  Date,
  Math,
  document: documentMock,
  jQuery: jquery,
  navigator: {},
  window: {
    ceaFormsAdmin: {
      movedDown: 'Item moved down.',
      movedUp: 'Item moved up.',
      removeConfirm: 'Remove this item?',
      untitled: 'Untitled field',
      unavailableField: 'Unavailable field'
    },
    wp: {
      a11y: {
        speak(message) {
          announcements.push(message);
        }
      }
    }
  }
};

const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'admin', 'forms.js'), 'utf8');
vm.runInNewContext(source, context);

assert.strictEqual(sortableOptions.handle, '.cea-form-drag-handle', 'Sortable must use the dedicated drag handle.');
assert.strictEqual(sortableOptions.cancel, 'input, textarea, select, option', 'The button drag handle must not be cancelled.');
assert.strictEqual(sortableOptions.distance, 5, 'Sortable must require intentional pointer movement.');
assert.strictEqual(first.up.disabled, true, 'The first row cannot move up.');
assert.strictEqual(second.down.disabled, true, 'The last row cannot move down.');

handlers['[data-cea-move]'].call(second.up);

assert.deepStrictEqual(list.children.map((row) => row.name), ['second', 'first'], 'Move up must reorder rows.');
assert.strictEqual(second.up.focused, true, 'Focus must remain on the activated move control.');
assert.strictEqual(announcements.pop(), 'Item moved up.', 'Move up must be announced.');

handlers['[data-cea-move]'].call(second.down);

assert.deepStrictEqual(list.children.map((row) => row.name), ['first', 'second'], 'Move down must reorder rows.');
assert.strictEqual(announcements.pop(), 'Item moved down.', 'Move down must be announced.');

function makeField(type, key, label) {
  const controls = {
    '[data-cea-field-type]': { value: type },
    '[data-cea-field-key]': { value: key },
    '[data-cea-label]': { value: label },
    '[data-cea-field-key-display]': { textContent: key },
    '[data-cea-row-title]': { textContent: label },
    '[data-cea-choices]': { hidden: true }
  };
  const row = {
    querySelector(selector) {
      return controls[selector] || null;
    }
  };

  Object.values(controls).forEach((control) => {
    control.closest = () => row;
  });

  return row;
}

const emailField = makeField('email', 'contact_email', 'Email');
const newEmailField = makeField('email', '', 'Alternate email');
const textField = makeField('text', 'name', 'Name');
fieldRows = [emailField, newEmailField, textField];
const replyToSelect = {
  value: 'contact_email',
  options: [{ value: '', textContent: 'None' }],
  remove(index) {
    this.options.splice(index, 1);
  },
  appendChild(option) {
    this.options.push(option);
  }
};
replyToSelects.push(replyToSelect);

handlers['[data-cea-field-type]'].call(emailField.querySelector('[data-cea-field-type]'));

assert.strictEqual(replyToSelect.options.length, 3, 'Reply-To must offer None and only Email fields.');
assert.strictEqual(replyToSelect.value, 'contact_email', 'Refreshing the selector must preserve its selection.');
const newKey = newEmailField.querySelector('[data-cea-field-key]').value;
assert.match(newKey, /^field_\d+$/, 'Unsaved Email fields must receive a stable key for selection.');
assert.strictEqual(newEmailField.querySelector('[data-cea-field-key-display]').textContent, newKey, 'The generated key must be displayed.');
assert.strictEqual(replyToSelect.options[2].value, newKey, 'New Email fields must be immediately available.');

const emailLabel = emailField.querySelector('[data-cea-label]');
emailLabel.value = 'Your email';
handlers['[data-cea-label]'].call(emailLabel);
assert.strictEqual(replyToSelect.options[1].textContent, 'Your email (contact_email)', 'Changing a label must update the selector.');
assert.strictEqual(newEmailField.querySelector('[data-cea-field-key]').value, newKey, 'Refreshing must keep generated keys stable.');

const emailType = emailField.querySelector('[data-cea-field-type]');
emailType.value = 'text';
handlers['[data-cea-field-type]'].call(emailType);
assert.strictEqual(replyToSelect.value, 'contact_email', 'Changing a mapped field type must not silently remove the mapping.');
assert.strictEqual(replyToSelect.options[2].textContent, 'Unavailable field (contact_email)', 'A mapping to a non-Email field must be marked unavailable.');

emailType.value = 'email';
handlers['[data-cea-field-type]'].call(emailType);
assert.strictEqual(replyToSelect.options[1].textContent, 'Your email (contact_email)', 'Restoring an Email field must restore its option.');

fieldRows = [newEmailField, textField];
handlers['[data-cea-label]'].call(newEmailField.querySelector('[data-cea-label]'));
assert.strictEqual(replyToSelect.options[2].textContent, 'Unavailable field (contact_email)', 'Deleted mapped fields must remain visible as unavailable.');

replyToSelect.value = '';
handlers['[data-cea-label]'].call(newEmailField.querySelector('[data-cea-label]'));
assert.strictEqual(replyToSelect.value, '', 'An unconfigured Reply-To must remain unconfigured.');
assert.strictEqual(replyToSelect.options.length, 2, 'Clearing an unavailable mapping must remove its stale option.');

process.stdout.write('CEA form-builder JavaScript smoke tests passed.\n');
