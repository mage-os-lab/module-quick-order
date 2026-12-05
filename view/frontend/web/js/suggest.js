// Suggests products under the quick order SKU fields while a SKU or a name is typed.
// An ARIA 1.2 combobox with a list popup, built by hand: Safari's native <datalist> only matches on the SKU.
// Plain script, no RequireJS nor Alpine, so that Luma and Hyvä load the same file.
(() => {
    const list = document.getElementById('quickorder-suggest');
    let field = null, active = -1, timer, pending;

    if (!list) {
        return;
    }
    // inline styles rather than a stylesheet: Luma and Hyvä share this file; system colors follow the theme
    Object.assign(list.style, {
        position: 'absolute', zIndex: '100', margin: '0', padding: '0', listStyle: 'none', maxHeight: '16rem',
        overflowY: 'auto', background: 'Canvas', color: 'CanvasText', border: '1px solid GrayText'
    });
    // out of the table, whose horizontal scroll would clip it
    document.body.append(list);

    const options = () => list.querySelectorAll('[role="option"]'),
        isField = target => target instanceof HTMLInputElement
            && target.getAttribute('aria-controls') === list.id;

    // back from the preview a pick triggered: carry on in the next empty SKU field
    try {
        if (sessionStorage.getItem(list.id)) {
            sessionStorage.removeItem(list.id);
            [...document.querySelectorAll('input[aria-controls="' + list.id + '"]')].find(input => !input.value)?.focus();
        }
    } catch (error) {
        // storage refused: nothing to restore
    }

    function close() {
        field?.setAttribute('aria-expanded', 'false');
        field?.removeAttribute('aria-activedescendant');
        list.hidden = true;
        active = -1;
    }

    function highlight(index) {
        active = index;
        options().forEach((option, position) => {
            const on = position === index;

            option.setAttribute('aria-selected', String(on));
            option.style.background = on ? 'Highlight' : '';
            option.style.color = on ? 'HighlightText' : '';
            if (on) {
                field.setAttribute('aria-activedescendant', option.id);
                option.scrollIntoView({block: 'nearest'});
            }
        });
    }

    function choose(option) {
        const qty = field.closest('tr')?.querySelector('input[type="number"]');

        field.value = option.dataset.sku;
        close();
        // a preview drops a line whose quantity is not above 0: let the customer set it first
        if (qty && !(Number(qty.value) > 0)) {
            qty.focus();
            return;
        }
        // the server renders the preview: submit it, so that the picked line shows its name, price and stock
        try {
            sessionStorage.setItem(list.id, '1');
        } catch (error) {
            // storage refused: the preview still shows, the focus starts from the top of the page
        }
        field.form?.querySelector('button[formaction]')?.click();
    }

    function open(input, products) {
        close();
        field = input;
        if (!products.length) {
            return;
        }
        list.replaceChildren(...products.map((product, position) => {
            const option = document.createElement('li');

            option.id = list.id + '-' + position;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.dataset.sku = product.sku;
            option.textContent = product.sku + ' — ' + product.name;
            option.style.padding = '.25rem .5rem';
            option.style.cursor = 'pointer';
            return option;
        }));
        const box = input.getBoundingClientRect();

        list.style.left = box.left + window.scrollX + 'px';
        list.style.top = box.bottom + window.scrollY + 'px';
        list.style.minWidth = box.width + 'px';
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    document.addEventListener('input', event => {
        const input = event.target;

        if (!isField(input)) {
            return;
        }
        const query = input.value.trim();

        clearTimeout(timer);
        if (query.length < 2) {
            close();
            return;
        }
        timer = setTimeout(async () => {
            // a newer query cancels the one in flight, so a slow answer never replaces a recent one
            pending?.abort();
            pending = new AbortController();
            try {
                const response = await fetch(
                    list.dataset.quickorderSuggest + '?q=' + encodeURIComponent(query),
                    {signal: pending.signal}
                ), products = await response.json();

                if (document.activeElement === input && input.value.trim() === query) {
                    open(input, products);
                }
            } catch (error) {
                // aborted or failed: suggestions are optional, the field still takes a typed SKU
            }
        }, 200);
    });

    document.addEventListener('keydown', event => {
        const count = options().length;

        if (event.target !== field || list.hidden || !count) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            highlight((active + 1) % count);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            highlight((active <= 0 ? count : active) - 1);
        } else if (event.key === 'Enter' && active >= 0) {
            // picks the suggestion instead of submitting the form
            event.preventDefault();
            choose(options()[active]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    });

    document.addEventListener('focusout', event => {
        if (event.target === field) {
            close();
        }
    });
    // keeps the focus in the field, so that focusout does not close the list before the click
    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');

        if (option) {
            choose(option);
        }
    });
})();
