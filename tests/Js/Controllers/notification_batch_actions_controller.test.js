import { Application } from '@hotwired/stimulus';
import { clearDOM, mountDOM } from '../stimulus-helpers';
import Controller from '../../../public/controllers/notification_batch_actions_controller';

const IDENTIFIER = 'ea-extensions--notification-batch-actions';

describe('notification-batch-actions controller', () => {
    let application;
    let container;

    const row = (read, treatment) => `<tr data-read="${read}" data-treatment="${treatment}"><td><input type="checkbox" class="form-batch-checkbox"></td></tr>`;

    beforeEach(async () => {
        container = mountDOM(`
            <div class="batch-actions">
                ${['batchDelete', 'markAsTreated', 'markAsPending', 'markAsRead', 'markAsUnread', 'export'].map((name) => `<button data-action-name="${name}"></button>`).join('')}
            </div>
            <div data-controller="${IDENTIFIER}" data-action="change->${IDENTIFIER}#update">
                <table><tbody>${row(false, 'pending')}${row(true, 'done')}${row(true, '')}</tbody></table>
            </div>
        `);
        application = new Application();
        application.register(IDENTIFIER, Controller);
        await application.start();
    });

    afterEach(() => {
        application.stop();
        clearDOM();
    });

    const check = (...indexes) => {
        const checkboxes = container.querySelectorAll('.form-batch-checkbox');
        indexes.forEach((index) => {
            checkboxes[index].checked = true;
        });
        checkboxes[indexes[0]].dispatchEvent(new Event('change', { bubbles: true }));
    };

    const visibleActions = () => [...container.querySelectorAll('.batch-actions button:not(.d-none)')].map((button) => button.dataset.actionName);

    it('shows the actions applying to the checked notification', () => {
        check(0);

        expect(visibleActions()).toEqual(['markAsTreated', 'markAsRead', 'export']);
    });

    it('hides the actions not applying to every checked notification', () => {
        check(0, 1);

        expect(visibleActions()).toEqual(['export']);
    });

    it('allows deleting notifications that are treated or have no treatment', () => {
        check(1, 2);

        expect(visibleActions()).toEqual(['batchDelete', 'markAsUnread', 'export']);
    });
});
