import { Controller } from '@hotwired/stimulus';

/*
 * Page d'arrivée d'une connexion Google ou Microsoft. Le broker place le pass dans le fragment de l'URL : le
 * navigateur ne l'envoie à aucun serveur. Ce contrôleur le lit, efface le fragment de l'historique, puis poste le
 * pass au serveur. Sans pass, il renvoie à la page de connexion.
 */
export default class extends Controller {
    static targets = ['pass'];
    static values = { login: String };

    connect() {
        const pass = new URLSearchParams(window.location.hash.slice(1)).get('pass');
        history.replaceState(null, '', window.location.pathname + window.location.search);

        if (!pass) {
            window.location.replace(this.loginValue);
            return;
        }

        this.passTarget.value = pass;
        this.element.submit();
    }
}
