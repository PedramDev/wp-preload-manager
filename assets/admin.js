(function () {
    'use strict';

    const tableBody = document.querySelector('#ipr-rules-table tbody');
    const template = document.querySelector('#ipr-row-template');
    const addButton = document.querySelector('#ipr-add-row');

    if (!tableBody || !template || !addButton) {
        return;
    }

    addButton.addEventListener('click', function () {
        const index = Date.now().toString();
        const html = template.innerHTML.split('__INDEX__').join(index);
        const wrapper = document.createElement('tbody');

        wrapper.innerHTML = html.trim();
        if (wrapper.firstElementChild) {
            tableBody.appendChild(wrapper.firstElementChild);
        }
    });

    tableBody.addEventListener('click', function (event) {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const button = target.closest('.ipr-remove-row');
        if (!button) {
            return;
        }

        const row = button.closest('tr');
        if (row) {
            row.remove();
        }
    });
}());
