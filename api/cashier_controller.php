<?php

require_once __DIR__.'/../_init.php';

// Restrict checkout submission to authenticated Cashiers only
$currentUser = User::getAuthenticatedUser();
if (!$currentUser || $currentUser->role !== ROLE_CASHIER) {
    redirect('../login.php');
}

if (post('action') === 'proccess_order') {
    $cartItems = isset($_POST['cart_item']) && is_array($_POST['cart_item'])
        ? $_POST['cart_item']
        : [];

    try {
        // Runs atomic transactional checkout + <<extend>> Send Low Stock Alert
        $result = OrderItem::checkout($currentUser->id, $cartItems);

        flashMessage('transaction', 'Successful transaction.', FLASH_SUCCESS);

        // Inform cashier when a completed sale pushed one or more products to low/zero stock
        if (!empty($result['alerts'])) {
            $names = array_map(
                fn($alert) => htmlspecialchars($alert->product_name, ENT_QUOTES, 'UTF-8') . ' (' . $alert->current_quantity . ' left)',
                $result['alerts']
            );
            flashMessage(
                'stock_alert',
                'Low stock alert sent to Admin for: ' . implode(', ', $names),
                FLASH_WARNING
            );
        }
    } catch (PDOException $e) {
        // Catch PDOException before other exceptions so raw SQL errors are logged, never exposed
        error_log('Checkout database error: ' . $e->getMessage());
        flashMessage(
            'transaction',
            'Unable to complete checkout due to a system error. Please try again.',
            FLASH_ERROR
        );
    } catch (InvalidArgumentException | DomainException $e) {
        // Safe user-facing cart and insufficient-stock validation messages
        flashMessage(
            'transaction',
            htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'),
            FLASH_ERROR
        );
    } catch (Throwable $e) {
        // Fallback for unexpected runtime failures: log detail and show a safe generic notice
        error_log('Checkout unexpected error: ' . $e->getMessage());
        flashMessage(
            'transaction',
            'An unexpected error occurred while processing the order. Please try again.',
            FLASH_ERROR
        );
    }

    redirect('../index.php');
}
