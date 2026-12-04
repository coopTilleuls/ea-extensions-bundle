import { Controller } from '@hotwired/stimulus'
import '../styles/notifications.css';

const IS_APPLICABLE = {
    batchDelete: ({ treatment }) => 'pending' !== treatment,
    markAsRead: ({ read }) => 'false' === read,
    markAsUnread: ({ read }) => 'true' === read,
    markAsTreated: ({ treatment }) => 'pending' === treatment,
    markAsPending: ({ treatment }) => 'done' === treatment,
};

/**
 * Shows only the batch actions applying to every checked notification. Other batch actions stay visible.
 */
export default class extends Controller {
    update() {
        const rows = [...this.element.querySelectorAll('.form-batch-checkbox:checked')].map((checkbox) => checkbox.closest('tr').dataset);

        // the batch actions sit in the page header, outside this element
        document.querySelectorAll('.batch-actions [data-action-name]').forEach((button) => {
            const isApplicable = IS_APPLICABLE[button.dataset.actionName] ?? (() => true);
            button.classList.toggle('d-none', !rows.every(isApplicable));
        });
    }
}
