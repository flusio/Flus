import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = {
        url: String,
        replace: Boolean,
    };

    static get targets () {
        return ['button'];
    }

    connect () {
        this.checkCandidates();
        this.interval = setInterval(this.checkCandidates.bind(this), 5 * 60 * 1000);
    }

    disconnect () {
        clearInterval(this.interval);
    }

    async checkCandidates () {
        const response = await fetch(this.urlValue);
        const data = await response.json();
        if (this.replaceValue) {
            this.element.hidden = !data.candidates;
        }
        if (data.candidates) {
            this.buttonTarget.classList.add('button--primary');
        } else {
            this.buttonTarget.classList.remove('button--primary');
        }
    }

    refresh (event) {
        event.preventDefault();

        this.buttonTarget.classList.add('button--animated');
        this.buttonTarget.disabled = true;

        this.element.requestSubmit();
    }
};
