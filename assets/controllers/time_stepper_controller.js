import { Controller } from '@hotwired/stimulus';

/**
 * Boutons « − » et « + » d'un champ de temps : ils font varier le temps de 15 minutes, sans passer sous 0.
 * Ils émettent un événement « input » pour que le total du formulaire se recalcule.
 */
export default class extends Controller {
    static targets = ['hours', 'minutes'];
    static values = { step: { type: Number, default: 15 } };

    increase() {
        this.shift(this.stepValue);
    }

    decrease() {
        this.shift(-this.stepValue);
    }

    shift(delta) {
        const hours = Number.parseInt(this.hoursTarget.value, 10) || 0;
        const minutes = Number.parseInt(this.minutesTarget.value, 10) || 0;
        const current = Math.max(0, hours) * 60 + Math.max(0, Math.min(59, minutes));
        // Le pas s'aligne sur le quart d'heure : 1 h 10 devient 1 h 15 avec « + », 1 h 00 avec « − »
        const aligned = delta > 0
            ? Math.floor(current / this.stepValue) * this.stepValue + this.stepValue
            : Math.ceil(current / this.stepValue) * this.stepValue - this.stepValue;
        const total = Math.min(Math.max(0, aligned), 999 * 60 + 45);

        this.hoursTarget.value = Math.floor(total / 60);
        this.minutesTarget.value = total % 60;
        this.minutesTarget.dispatchEvent(new Event('input', { bubbles: true }));
    }
}
