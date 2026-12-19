/**
 * Adding and removing rows in the specification editor.
 *
 * The only thing on this page that needs JavaScript. Editing the rows already
 * rendered, and saving, work without it — the server re-checks everything and
 * renders its own errors either way.
 *
 * Rows are cloned from the collection's prototype, which carries the same
 * generated rules as the rows that were there at render: the bundle's fixes
 * for repeated fields and for one form rendered several times are what make a
 * cloned row validate rather than sit there inert. Handlers are delegated on
 * the container rather than bound per row, so a row added after load needs no
 * wiring of its own — the bundle's element events bubble for the same reason.
 */

function addRow(collection) {
    const index = Number.parseInt(collection.dataset.index || '0', 10);
    const markup = (collection.dataset.prototype || '').replace(/__name__/g, String(index));

    const item = document.createElement('div');
    item.className = 'collection-item';
    // The same id the server would have given this row. The validator finds a
    // form element by getElementById, so a row without one is a row it drops.
    item.id = `${collection.id}_${index}`;
    // The same marker the rendered rows carry, so the constraint finds a row
    // added after load exactly as it finds one that was always there.
    item.setAttribute(collection.dataset.rowAttribute || 'data-spec-row', '');
    item.innerHTML = markup;

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'remove';
    remove.dataset.collectionRemove = '';
    remove.textContent = collection.dataset.removeLabel || 'Remove';
    item.appendChild(remove);

    collection.appendChild(item);
    collection.dataset.index = String(index + 1);

    // Register the new row with the validator, which clones the collection's
    // prototype *model* the way the markup was cloned from the prototype's
    // HTML. Without this the row renders and submits but is checked only by
    // the server — which is the one thing the dynamic-rows requirement is
    // about.
    if (window.SvarohJsFormValidator) {
        window.SvarohJsFormValidator.customize(collection, 'addPrototype', index);
    }

    const first = item.querySelector('select, input, textarea');
    if (first) {
        first.focus();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-collection-add]').forEach((button) => {
        // Hidden in the markup so a reader without JavaScript is never offered
        // a button that does nothing.
        button.hidden = false;

        const collection = button.parentElement.querySelector('[data-collection]');
        if (collection) {
            collection.dataset.removeLabel = button.dataset.removeLabel || collection.dataset.removeLabel || 'Remove';
            button.addEventListener('click', () => addRow(collection));
        }
    });

    document.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-collection-remove]');
        if (!remove) {
            return;
        }

        const item = remove.closest('.collection-item');
        const collection = item.closest('[data-collection]');
        const index = item.id.slice(collection.id.length + 1);

        // Tell the validator too, or it keeps checking a row nobody can see.
        if (window.SvarohJsFormValidator) {
            window.SvarohJsFormValidator.customize(collection, 'delPrototype', index);
        }

        item.remove();
    });

    // A row's rule depends on which attribute it names, so re-validate the
    // value when that changes rather than waiting for the reader to touch it.
    document.addEventListener('change', (event) => {
        const select = event.target.closest('[data-spec-attribute], [data-spec-unknown]');
        if (!select) {
            return;
        }

        const value = select.closest('[data-spec-row]')?.querySelector('input[type="text"]');
        if (value) {
            value.dispatchEvent(new Event('blur', { bubbles: true }));
        }
    });
});
