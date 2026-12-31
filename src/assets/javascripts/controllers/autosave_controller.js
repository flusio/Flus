import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    initialize () {
        this.namespace = 'autosave:' + this.element.action;
        this.pendingData = {};
    }

    connect () {
        const data = this.loadData(this.namespace);

        Object.entries(data).forEach(([name, value]) => {
            const element = this.element.querySelector(`[name="${name}"]`);
            if (element) {
                element.value = value;
            }
        });
    }

    disconnect () {
        this.savePendingData();
    }

    save (event) {
        clearTimeout(this.debounceTimer);

        this.pendingData[event.target.name] = event.target.value;

        this.debounceTimer = setTimeout(() => this.savePendingData(), 300);
    }

    /**
     * Save immediately the data waiting for the end of the debounce, if any.
     */
    savePendingData () {
        clearTimeout(this.debounceTimer);

        if (Object.keys(this.pendingData).length === 0) {
            return;
        }

        const data = {
            ...this.loadData(this.namespace),
            ...this.pendingData,
        };
        window.localStorage.setItem(this.namespace, JSON.stringify(data));

        this.pendingData = {};
    }

    loadData (namespace) {
        const rawData = window.localStorage.getItem(namespace);

        let data;
        try {
            data = JSON.parse(rawData);
        } catch {
            return {};
        }

        if (
            typeof data !== 'object' ||
            Array.isArray(data) ||
            data === null
        ) {
            return {};
        }

        return data;
    }

    /**
     * Remove the saved data, and cancel the pending ones so they are not saved
     * after the submission of the form.
     */
    clear () {
        clearTimeout(this.debounceTimer);
        this.pendingData = {};

        window.localStorage.removeItem(this.namespace);
    }
};
