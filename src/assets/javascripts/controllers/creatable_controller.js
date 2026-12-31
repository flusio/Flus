import { Controller } from '@hotwired/stimulus';

import normalize from '../normalize.js';

// Add new options to a list of checkboxes, from its search field.
//
// The new options are copied from the `template` target, whose checkbox gives
// the prefix of their ids. Each option declares in its `data-search` attribute
// the JSON list of its names.
//
// The list can also be filtered with the `filter` controller, and its checked
// options counted with the `selection` controller, by refreshing it on the
// `creatable:created` event.
export default class extends Controller {
    static targets = ['search', 'list', 'option', 'createButton', 'createName', 'template'];

    connect () {
        this.refresh();
    }

    // Suggest to create the option, unless one already has this name.
    refresh () {
        const name = this.searchTarget.value.trim();
        const exists = this.optionTargets.some((option) => {
            return JSON.parse(option.dataset.search).some((term) => {
                return normalize(term) === normalize(name);
            });
        });

        this.createNameTarget.textContent = name;
        this.createButtonTarget.hidden = name === '' || exists;
    }

    // Add a checked option at the top of the list. It's up to the server
    // to create what it represents when the form is submitted.
    create () {
        if (this.createButtonTarget.hidden) {
            return;
        }

        const name = this.searchTarget.value.trim();
        const option = this.templateTarget.content.firstElementChild.cloneNode(true);
        const checkbox = option.querySelector('input');

        // The options are never removed from the list, so the id is unique.
        checkbox.id = `${checkbox.id}-${this.optionTargets.length + 1}`;
        checkbox.value = name;
        option.querySelector('label').htmlFor = checkbox.id;
        option.querySelector('[data-target="name"]').textContent = name;
        option.dataset.search = JSON.stringify([name]);

        this.listTarget.prepend(option);
        this.dispatch('created');

        this.searchTarget.value = '';
        this.searchTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.searchTarget.focus();
        option.scrollIntoView({ block: 'nearest' });
    }
};
