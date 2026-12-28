<?php

require_once __DIR__.'/../_init.php';

/**
 * C1 (Module M2): Controller for Manage Stock Notifications.
 * Restricts all state-changing actions to authenticated Admins via POST + CSRF token.
 */
$currentUser = User::getAuthenticatedUser();
if (!$currentUser || $currentUser->role !== ROLE_ADMIN) {
    redirect('../login.php');
}

// Allowlisted redirect target prevents open-redirect tampering while supporting home banner actions
$redirectTarget = post('return_to') === 'home'
    ? '../admin_home.php'
    : '../admin_stock_notifications.php';

// Refuse GET requests so cross-site links or prefetchers cannot mutate alert state
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    flashMessage('stock_notifications', 'Invalid request method.', FLASH_ERROR);
    redirect('../admin_stock_notifications.php');
}

// Verify per-session CSRF token before executing any state change
if (!verifyCsrfToken(post('csrf_token'))) {
    flashMessage('stock_notifications', 'Invalid or expired request token. Please try again.', FLASH_ERROR);
    redirect($redirectTarget);
}

$action = post('action');

// Acknowledge a single alert while keeping it active until the product is restocked
if ($action === 'mark_read') {
    $id = intval(post('id'));
    if ($id > 0) {
        StockNotification::markAsRead($id);
        flashMessage('stock_notifications', 'Notification marked as read.', FLASH_SUCCESS);
    }
    redirect($redirectTarget);
}

// Bulk-acknowledge all UNREAD alerts so Admin can clear the navbar badge at once
if ($action === 'mark_all_read') {
    $count = StockNotification::markAllAsRead();
    flashMessage(
        'stock_notifications',
        $count > 0 ? "Marked {$count} notification(s) as read." : 'No unread notifications to mark.',
        FLASH_SUCCESS
    );
    redirect($redirectTarget);
}

// Permanently dismiss a notification record after client-side confirmation
if ($action === 'delete') {
    $id = intval(post('id'));
    if ($id > 0) {
        StockNotification::delete($id);
        flashMessage('stock_notifications', 'Notification deleted.', FLASH_SUCCESS);
    }
    redirect($redirectTarget);
}

// On-demand inventory scan: directly exercises <<include>> Send Low Stock Alert across all products
if ($action === 'scan') {
    $summary = StockNotification::syncAllLowStockAlerts();
    flashMessage(
        'stock_notifications',
        sprintf(
            'Low stock check complete: %d low-stock alert(s) active, %d alert(s) resolved.',
            $summary['triggered'],
            $summary['resolved']
        ),
        FLASH_SUCCESS
    );
    redirect($redirectTarget);
}

// Update a single product's reorder threshold without touching its live stock quantity
if ($action === 'update_threshold') {
    $productId = intval(post('product_id'));
    $minStockLevel = post('min_stock_level');

    if ($productId <= 0 || $minStockLevel === '' || !is_numeric($minStockLevel) || intval($minStockLevel) < 0) {
        flashMessage('stock_notifications', 'Minimum stock level must be 0 or greater.', FLASH_ERROR);
        redirect($redirectTarget);
    }

    $product = Product::find($productId);
    if (!$product) {
        flashMessage('stock_notifications', 'Product not found.', FLASH_ERROR);
        redirect($redirectTarget);
    }

    // Product::update() omits quantity so concurrent checkout deductions are never overwritten
    $product->min_stock_level = intval($minStockLevel);
    $product->update();

    // Re-fetch live quantity from DB before syncing alerts against the new threshold
    $freshProduct = Product::find($product->id);
    $alert = $freshProduct ? StockNotification::syncForProduct($freshProduct) : null;

    $msg = sprintf(
        'Minimum stock level for "%s" updated to %d.',
        htmlspecialchars($product->name, ENT_QUOTES, 'UTF-8'),
        $product->min_stock_level
    );
    if ($alert !== null) {
        $msg .= ' A low stock alert has been triggered.';
    }

    flashMessage('stock_notifications', $msg, FLASH_SUCCESS);
    redirect($redirectTarget);
}

// Apply one default minimum stock level across all products and re-sync alerts immediately
if ($action === 'bulk_threshold') {
    $minStockLevel = post('min_stock_level');

    if ($minStockLevel === '' || !is_numeric($minStockLevel) || intval($minStockLevel) < 0) {
        flashMessage('stock_notifications', 'Default minimum stock level must be 0 or greater.', FLASH_ERROR);
        redirect($redirectTarget);
    }

    $level = intval($minStockLevel);
    $stmt = $connection->prepare('UPDATE products SET min_stock_level = :level');
    $stmt->bindParam('level', $level, PDO::PARAM_INT);
    $stmt->execute();

    $summary = StockNotification::syncAllLowStockAlerts();

    flashMessage(
        'stock_notifications',
        sprintf(
            'All product thresholds updated to %d (%d low-stock alert(s) active, %d resolved).',
            $level,
            $summary['triggered'],
            $summary['resolved']
        ),
        FLASH_SUCCESS
    );
    redirect($redirectTarget);
}

redirect($redirectTarget);
