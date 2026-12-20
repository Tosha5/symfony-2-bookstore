document.addEventListener('DOMContentLoaded', () => {
    const collection = document.getElementById('order-items');
    const addButton = document.getElementById('add-item');

    if (!collection || !addButton) {
        return;
    }

    const bindRemove = (item) => {
        const button = item.querySelector('.remove-item');

        if (button) {
            button.addEventListener('click', () => item.remove());
        }
    };

    collection.querySelectorAll('.order-item').forEach(bindRemove);

    addButton.addEventListener('click', () => {
        const index = parseInt(collection.dataset.index || '0', 10);
        const prototype = collection.dataset.prototype.replace(/__name__/g, String(index));

        const wrapper = document.createElement('div');
        wrapper.className = 'order-item';
        wrapper.innerHTML = prototype;

        collection.appendChild(wrapper);
        collection.dataset.index = String(index + 1);
        bindRemove(wrapper);
    });
});
