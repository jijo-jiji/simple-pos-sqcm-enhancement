<?php

require_once __DIR__.'/../_init.php';
require_once __DIR__.'/SalesFilter.php';

class Sales
{
    public static function getTodaySales()
    {
        global $connection;

        $sql_command = ("
            SELECT 
                SUM(order_items.quantity*order_items.price) as today,
                DATE_FORMAT(orders.created_at, '%Y-%m-%d') as _date
            FROM 
                `order_items` 
            INNER JOIN 
                orders on order_items.order_id = orders.id 
            WHERE Date(created_at)=Curdate()
            GROUP BY 
                _date;
        ");

        $stmt = $connection->prepare($sql_command);
        $stmt->execute();
        $stmt->setFetchMode(PDO::FETCH_ASSOC);

        $result = $stmt->fetchAll();

        if (count($result) >= 1) {
            return $result[0]['today'];
        }

        return 0;
    }

    
    public static function getTotalSales()
    {
        global $connection;

        $sql_command = "SELECT SUM(quantity*price) as total FROM order_items";

        $stmt = $connection->prepare($sql_command);
        $stmt->execute();
        $stmt->setFetchMode(PDO::FETCH_ASSOC);

        $result = $stmt->fetchAll();

        if (count($result) >= 1) {
            return $result[0]['total'];
        }

        return 0;
    }

    /**
     * C2: the sales that match the filter, newest first, and their total.
     *
     * @return array{rows: array, total: string}
     */
    public static function getReport(SalesFilter $filter): array
    {
        global $connection;

        [$where, $values] = $filter->toSql();

        // price is a FLOAT column, so it is converted to DECIMAL to keep totals exact
        $stmt = $connection->prepare("
            SELECT
                orders.created_at,
                products.name AS product_name,
                categories.name AS category_name,
                order_items.quantity,
                CAST(order_items.price AS DECIMAL(12,2)) AS price,
                order_items.quantity * CAST(order_items.price AS DECIMAL(12,2)) AS subtotal,
                SUM(order_items.quantity * CAST(order_items.price AS DECIMAL(12,2))) OVER () AS total
            FROM order_items
            INNER JOIN orders ON order_items.order_id = orders.id
            INNER JOIN products ON order_items.product_id = products.id
            INNER JOIN categories ON products.category_id = categories.id
            $where
            ORDER BY orders.created_at DESC, order_items.id DESC
        ");
        $stmt->execute($values);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return ['rows' => $rows, 'total' => $rows[0]['total'] ?? '0.00'];
    }

}