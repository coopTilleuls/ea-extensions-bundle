import { Application } from '@hotwired/stimulus';
import { waitFor } from '@testing-library/dom';
import { clearDOM, mountDOM } from '../stimulus-helpers';
import Controller from '../../../public/controllers/crud_field_eager_controller';

const IDENTIFIER = 'coop-tilleuls--ea-extensions--crud-field-eager';

describe('crud-field-eager controller', () => {
    let application;

    afterEach(() => {
        application?.stop();
        application = undefined;
        clearDOM();
    });

    // The embed's own content-header is what the fetched index renders; the CrudField header
    // ("global actions") lives in the surrounding card, outside the part replaced on refresh.
    function mount(headerHtml) {
        const container = mountDOM(`
            <div class="card-body">
                <div class="ea-crud-field-global-actions"></div>
                <div data-controller="${IDENTIFIER}"
                     data-coop-tilleuls--ea-extensions--crud-field-eager-crud-path-value="/embed"
                     data-coop-tilleuls--ea-extensions--crud-field-eager-open-actions-in-modal-value="false">
                    ${headerHtml}
                    <table><tbody><tr><td>row</td></tr></tbody></table>
                </div>
            </div>
        `);

        application = Application.start();
        application.register(IDENTIFIER, Controller);

        return container;
    }

    function header(inner) {
        return `<section class="content-header"><div class="page-actions">${inner}</div></section>`;
    }

    it('moves the filters button into the CrudField header', async () => {
        const container = mount(header('<div class="datagrid-filters"><a href="#" data-href="/filters">Filtrer</a></div>'));

        await waitFor(() => {
            expect(container.querySelector('.ea-crud-field-global-actions .datagrid-filters')).not.toBeNull();
        });
    });

    it('drops the header the filters button was the only content of', async () => {
        const container = mount(header('<div class="datagrid-filters"><a href="#" data-href="/filters">Filtrer</a></div>'));

        await waitFor(() => {
            expect(container.querySelector('.content-header')).toBeNull();
        });
    });

    it('keeps a header that still holds an action of the target controller', async () => {
        const container = mount(
            header('<div class="datagrid-filters"><a href="#" data-href="/filters">Filtrer</a></div><div class="global-actions"><a href="/new">Créer</a></div>')
        );

        await waitFor(() => {
            expect(container.querySelector('.ea-crud-field-global-actions .datagrid-filters')).not.toBeNull();
        });
        expect(container.querySelector('.content-header')).not.toBeNull();
    });

    it('asks EasyAdmin to build its widgets on the markup injected in a modal', async () => {
        const container = mount(header(''));
        mountDOM(`
            <template id="ea-extensions-crud-field-filters-modal-template">
                <div class="modal"><div class="modal-body-content"></div></div>
            </template>
        `);

        let controller;
        await waitFor(() => {
            controller = application.getControllerForElementAndIdentifier(
                container.querySelector(`[data-controller="${IDENTIFIER}"]`),
                IDENTIFIER
            );
            expect(controller).not.toBeNull();
        });

        // Vendor's app.js listens on document and rescans for autocomplete widgets; markup
        // fetched after page load stays a plain <select> unless this event is dispatched.
        const received = [];
        document.addEventListener('ea.collection.item-added', (event) => received.push(event));

        controller.buildFilterModal('<select data-ea-widget="ea-autocomplete"></select>');

        expect(received).toHaveLength(1);
    });

    describe('action confirmation', () => {
        let shownModals;
        let submittedActions;
        let hiddenModals;

        const deleteAction = (id) => `
            <a class="action-delete" data-action-name="delete" href="/delete/${id}"
               formaction="/embed/${id}/delete" data-bs-toggle="modal" data-bs-target="#modal-action-confirmation"
               data-action-confirmation="true" data-action-variant="danger"
               data-action-confirmation-message="Delete %entity_name% #%entity_id%?"
               data-action-confirmation-content="Cannot be undone."
               data-action-entity-name="Event" data-action-entity-id="${id}">Delete</a>`;

        beforeEach(() => {
            shownModals = [];
            submittedActions = [];
            hiddenModals = [];
            globalThis.bootstrap = {
                Modal: {
                    getOrCreateInstance: (element) => ({
                        show: () => shownModals.push(element),
                        hide: () => hiddenModals.push(element),
                    }),
                },
            };
            vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(function () {
                submittedActions.push(this.getAttribute('action'));
            });

            // Vendor's page-level modal, rendered by the host page outside the embed.
            mountDOM(`
                <form id="action-confirmation-form" method="post"><input type="hidden" name="token" value="host-token"></form>
                <div id="modal-action-confirmation">
                    <h4 id="action-confirmation-title">Are you sure you want to %action_name%?</h4>
                    <p id="action-confirmation-message" class="d-none"></p>
                    <p id="action-confirmation-content" class="d-none"></p>
                    <button id="modal-action-confirmation-button" class="btn btn-danger"><span class="btn-label">Confirm</span></button>
                </div>
            `);
        });

        afterEach(() => {
            vi.restoreAllMocks();
            delete globalThis.bootstrap;
        });

        async function mountedController() {
            const container = mount(header(''));
            const element = container.querySelector(`[data-controller="${IDENTIFIER}"]`);
            await waitFor(() => {
                expect(application.getControllerForElementAndIdentifier(element, IDENTIFIER)).not.toBeNull();
            });

            return element;
        }

        // What fetchAndReplaceTable() does: markup vendor's app.js never saw at page load.
        function replaceContent(element, html) {
            element.innerHTML = `<table><tbody><tr><td>${html}</td></tr></tbody></table>`;
        }

        it('fills and opens the confirmation modal for an action fetched after page load', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2));

            element.querySelector('.action-delete').click();

            const modal = document.getElementById('modal-action-confirmation');
            expect(shownModals).toEqual([modal]);
            // A custom message replaces the title, as vendor's own confirmation does.
            expect(modal.querySelector('#action-confirmation-title').classList.contains('d-none')).toBe(true);
            expect(modal.querySelector('#action-confirmation-message').textContent).toBe('Delete Event #2?');
            expect(modal.querySelector('#action-confirmation-message').classList.contains('d-none')).toBe(false);
            expect(modal.querySelector('#action-confirmation-content').textContent).toBe('Cannot be undone.');
            expect(modal.querySelector('#action-confirmation-content').classList.contains('d-none')).toBe(false);
        });

        it('submits the action once confirmed', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2));

            element.querySelector('.action-delete').click();
            document.getElementById('modal-action-confirmation-button').click();

            expect(submittedActions).toEqual(['/embed/2/delete']);
            expect(hiddenModals).toEqual([document.getElementById('modal-action-confirmation')]);
        });

        it('posts the delete token of the embed, not the one of the host page', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2) + `
                <template data-ea-extensions-confirmation-form>
                    <form id="action-confirmation-form" method="post"><input type="hidden" name="token" value="embed-token"></form>
                </template>`);

            element.querySelector('.action-delete').click();
            document.getElementById('modal-action-confirmation-button').click();

            expect(submittedActions).toEqual(['/embed/2/delete']);
            expect(document.querySelector('#action-confirmation-form input[name="token"]').value).toBe('embed-token');
        });

        it('keeps the host page token when the embed renders no confirmation form', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2));

            element.querySelector('.action-delete').click();
            document.getElementById('modal-action-confirmation-button').click();

            expect(document.querySelector('#action-confirmation-form input[name="token"]').value).toBe('host-token');
        });

        it('keeps a host page action left on the confirm button from being submitted too', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2));
            // What vendor's app.js leaves behind when the confirmation of a host page action is cancelled.
            const hostAction = vi.fn();
            document.getElementById('modal-action-confirmation-button').addEventListener('click', hostAction);

            element.querySelector('.action-delete').click();
            document.getElementById('modal-action-confirmation-button').click();

            expect(submittedActions).toEqual(['/embed/2/delete']);
            expect(hostAction).not.toHaveBeenCalled();
        });

        it('falls back on the modal default title, untouched by a previous confirmation', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2).replace(/data-action-confirmation-message="[^"]*"/, ''));

            element.querySelector('.action-delete').click();
            element.querySelector('.action-delete').click();

            expect(document.getElementById('action-confirmation-title').textContent).toBe('Are you sure you want to Delete?');
            expect(document.getElementById('action-confirmation-title').classList.contains('d-none')).toBe(false);
            expect(document.getElementById('action-confirmation-message').classList.contains('d-none')).toBe(true);
        });

        it('never submits an action whose confirmation was dismissed', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2) + deleteAction(3));
            const modal = document.getElementById('modal-action-confirmation');

            element.querySelectorAll('.action-delete')[0].click();
            modal.dispatchEvent(new Event('hidden.bs.modal'));
            element.querySelectorAll('.action-delete')[1].click();
            document.getElementById('modal-action-confirmation-button').click();

            expect(submittedActions).toEqual(['/embed/3/delete']);
        });

        it('keeps vendor listeners of an action from handling it a second time', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2));
            const vendorListener = vi.fn();
            element.querySelector('.action-delete').addEventListener('click', vendorListener);

            element.querySelector('.action-delete').click();

            expect(vendorListener).not.toHaveBeenCalled();
            expect(shownModals).toHaveLength(1);
        });

        it('labels and colours the confirm button after the action', async () => {
            const element = await mountedController();
            replaceContent(element, deleteAction(2)
                .replace('data-action-variant="danger"', 'data-action-variant="primary" data-action-confirmation-button="Archive"'));
            const button = document.getElementById('modal-action-confirmation-button');

            element.querySelector('.action-delete').click();

            expect(button.querySelector('.btn-label').textContent).toBe('Archive');
            expect(button.classList.contains('btn-primary')).toBe(true);
            expect(button.classList.contains('btn-danger')).toBe(false);
        });

        it('leaves actions without confirmation alone', async () => {
            const element = await mountedController();
            replaceContent(element, '<a class="action-edit" href="/edit/2">Edit</a>');

            element.querySelector('.action-edit').click();

            expect(shownModals).toHaveLength(0);
        });
    });
});
