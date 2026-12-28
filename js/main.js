// Prompts Admin for a positive restock quantity and optionally returns to the alerts page
function addStock(id, returnTo = '') {
    let quantity = prompt('How many items do you want to add?');

    if (quantity == null) return;

    quantity = parseInt(quantity, 10);

    // Block zero, negative, or non-numeric input client-side before sending to product_controller.php
    if (isNaN(quantity) || quantity <= 0) {
        alert('Invalid input. Please enter a positive whole number.');
        return;
    }

    let url = `api/product_controller.php?action=add_stock&id=${id}&quantity=${quantity}`;
    // Preserve caller context so restocking from Stock Alerts redirects back to Stock Alerts
    if (returnTo) {
        url += `&return_to=${encodeURIComponent(returnTo)}`;
    }

    window.location.href = url;
}
