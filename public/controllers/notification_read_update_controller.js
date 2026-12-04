import { Controller } from '@hotwired/stimulus'
import '../styles/notifications.css';

/**
 * Keeps the notification-bar unread badge in sync: on load, and when a new notification arrives over
 * Mercure.
 * Targets:
 *   - count: the count badge in the notification bar
 */
export default class extends Controller {
    static targets = ['count'];
    static values = { unreadCountUrl: String };

    countTargetConnected(element) {
        this.updateCountNode(element.dataset.count);
    }

    updateCountNode(count) {
        this.countTargets.forEach((countTarget) => {
            countTarget.innerHTML = count;
            countTarget.classList.toggle('d-none', +count === 0);
        });
    }

    async refresh() {
        const response = await fetch(this.unreadCountUrlValue);
        if (!response.ok) {
            return;
        }

        this.updateCountNode(await response.text());
    }
}
