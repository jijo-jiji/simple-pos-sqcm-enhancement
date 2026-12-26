<?php
//Guard
require_once '_guards.php';
Guard::adminOnly();

$todaySales = Sales::getTodaySales();
$totalSales = Sales::getTotalSales();

// C2: Filter Sales Report
$filter = SalesFilter::fromQuery($_GET);
$report = Sales::getReport($filter);
$products = Product::all();
$categories = Category::all();

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Point of Sale System :: Sales</title>
    <link rel="stylesheet" type="text/css" href="./css/main.css">
    <link rel="stylesheet" type="text/css" href="./css/admin.css">
    <link rel="stylesheet" type="text/css" href="./css/util.css">
    <link rel="stylesheet" type="text/css" href="./css/sales.css">
    
    <!-- Datatables  Library -->
    <link rel="stylesheet" type="text/css" href="./css/datatable.css">
    <script src="./js/datatable.js"></script>
    <script src="./js/main.js"></script>

</head>
<body>
    <?php require 'templates/admin_header.php' ?>

    <div class="flex">
        <?php require 'templates/admin_navbar.php' ?>
        <main>

            <!-- C2: one row of filters with one Apply and one Clear button -->
            <form method="GET" action="admin_sales.php" class="card sales-filter" id="salesFilter">
                <div class="form-control">
                    <label for="from">From date</label>
                    <input type="date" id="from" name="from" value="<?= htmlspecialchars($filter->from) ?>">
                </div>
                <div class="form-control">
                    <label for="to">To date</label>
                    <input type="date" id="to" name="to" value="<?= htmlspecialchars($filter->to) ?>">
                </div>
                <div class="form-control">
                    <label for="product_id">Product</label>
                    <select id="product_id" name="product_id">
                        <option value="">All products</option>
                        <?php foreach ($products as $product) : ?>
                            <option value="<?= $product->id ?>" <?= $filter->product && $filter->product->id == $product->id ? 'selected' : '' ?>><?= htmlspecialchars($product->name) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="form-control">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $category) : ?>
                            <option value="<?= $category->id ?>" <?= $filter->category && $filter->category->id == $category->id ? 'selected' : '' ?>><?= htmlspecialchars($category->name) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="admin_sales.php" class="btn btn-outlined">Clear</a>
            </form>

            <div class="flex">
                <div style="flex: 2; padding: 16px;">
                    <div class="subtitle">Sales Informations</div>
                    <hr/>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-title">Today's Sales</div>
                        </div>
                        <div class="card-content">
                            <?= number_format((float) $todaySales, 2) ?> PHP
                        </div>
                    </div>

                    <div class="card mt-16">
                        <div class="card-header">
                            <div class="card-title">Total Sales</div>
                        </div>
                        <div class="card-content">
                            <?= number_format((float) $totalSales, 2) ?> PHP
                        </div>
                    </div>

                </div>
                <div style="flex: 5; padding: 16px">
                    <div class="flex align-center sales-heading">
                        <div class="subtitle">Transactions</div>
                        <!-- C3: prints the sales shown below, with the same filter -->
                        <a href="admin_sales_pdf.php?<?= htmlspecialchars(http_build_query($filter->toQuery())) ?>" target="_blank" class="btn btn-primary">Print PDF</a>
                    </div>
                    <hr/>

                    <?php displayFlashMessage('sales_pdf') ?>

                    <?php if ($filter->error) : ?>
                        <div class="alert alert-error"><?= htmlspecialchars($filter->error) ?> Showing all sales.</div>
                    <?php endif ?>

                    <div class="sales-summary">
                        <span>Showing: <?= htmlspecialchars($filter->describe()) ?></span>
                        <span class="font-bold">Total: <span id="reportTotal"><?= number_format((float) $report['total'], 2) ?></span> PHP</span>
                    </div>

                    <?php if (!$report['rows']) : ?>
                        <div class="card sales-empty">No sales found for this filter</div>
                    <?php else : ?>
                        <table id="transactionsTable">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Qty</th>
                                    <th>Price</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report['rows'] as $row) : ?>
                                    <tr>
                                        <td class="sales-date"><?= substr($row['created_at'], 0, 16) ?></td>
                                        <td><?= htmlspecialchars($row['product_name']) ?></td>
                                        <td><?= htmlspecialchars($row['category_name']) ?></td>
                                        <td><?= $row['quantity'] ?></td>
                                        <td><?= number_format((float) $row['price'], 2) ?></td>
                                        <td><?= number_format((float) $row['subtotal'], 2) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    <?php endif ?>

                </div>
            </div>

        </main>
    </div>

<script type="text/javascript">
if (document.getElementById('transactionsTable')) {
    var dataTable = new simpleDatatables.DataTable("#transactionsTable")
}

// Stop a wrong date range before it is sent, so the current report stays on screen
var fromDate = document.getElementById('from')
var toDate = document.getElementById('to')

function checkDateRange() {
    var wrongOrder = fromDate.value && toDate.value && fromDate.value > toDate.value
    toDate.setCustomValidity(wrongOrder ? 'The From date must not be after the To date.' : '')
}

fromDate.addEventListener('input', checkDateRange)
toDate.addEventListener('input', checkDateRange)
checkDateRange()
</script>

</body>
</html>
