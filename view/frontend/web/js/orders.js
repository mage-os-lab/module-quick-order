// Lists the logged-in customer's recent orders in the quick order form; the one picked fills the table on Preview.
(() => {
    const box = document.querySelector('[data-quickorder-orders]');

    if (!box) {
        return;
    }
    fetch(box.dataset.quickorderOrders, {credentials: 'same-origin'})
        .then(response => response.json())
        .then(orders => {
            if (orders.length) {
                box.querySelector('select').append(...orders.map(order => new Option(order.label, order.id)));
                box.hidden = false;
            }
        })
        .catch(() => {
            // optional: the form works without it
        });
})();
