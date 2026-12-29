<?php

/**
 * C2: the filter chosen on the sales report (date range, product, category).
 *
 * If any value is invalid, $error is set and no filter is applied.
 */
class SalesFilter
{
    public $from = '';
    public $to = '';
    public $product = null;
    public $category = null;
    public $error = null;

    /**
     * Build the filter from query string values, e.g. $_GET.
     */
    public static function fromQuery(array $query): SalesFilter
    {
        $filter = new SalesFilter();

        try {
            $filter->from = static::readDate($query, 'from');
            $filter->to = static::readDate($query, 'to');
            $filter->product = static::readModel($query, 'product_id', Product::class);
            $filter->category = static::readModel($query, 'category_id', Category::class);

            // Y-m-d strings sort in date order, so they can be compared directly
            if ($filter->from !== '' && $filter->to !== '' && $filter->from > $filter->to) {
                throw new InvalidArgumentException('The From date must not be after the To date.');
            }
        } catch (InvalidArgumentException $e) {
            $filter = new SalesFilter();
            $filter->error = $e->getMessage();
        }

        return $filter;
    }

    /**
     * @return array{0: string, 1: array} SQL conditions and the values to bind.
     */
    public function toSql(): array
    {
        $conditions = [];
        $values = [];

        if ($this->from !== '') {
            $conditions[] = 'orders.created_at >= :from_date';
            $values['from_date'] = $this->from;
        }

        if ($this->to !== '') {
            // "Before the next day" includes sales made at any time on the To date
            $conditions[] = 'orders.created_at < DATE_ADD(:to_date, INTERVAL 1 DAY)';
            $values['to_date'] = $this->to;
        }

        if ($this->product) {
            $conditions[] = 'products.id = :product_id';
            $values['product_id'] = $this->product->id;
        }

        if ($this->category) {
            $conditions[] = 'categories.id = :category_id';
            $values['category_id'] = $this->category->id;
        }

        return [$conditions ? 'WHERE '.implode(' AND ', $conditions) : '', $values];
    }

    /**
     * The filter in plain words, e.g. "From 2026-12-01 | Product: Coke".
     */
    public function describe(): string
    {
        $parts = [];

        if ($this->from !== '') $parts[] = 'From '.$this->from;
        if ($this->to !== '') $parts[] = 'To '.$this->to;
        if ($this->product) $parts[] = 'Product: '.$this->product->name;
        if ($this->category) $parts[] = 'Category: '.$this->category->name;

        return $parts ? implode(' | ', $parts) : 'All sales';
    }

    /**
     * C3: the same filter as query string values, for the Print PDF link.
     */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from,
            'to' => $this->to,
            'product_id' => $this->product->id ?? '',
            'category_id' => $this->category->id ?? '',
        ]);
    }

    private static function readDate(array $query, string $key): string
    {
        $value = static::readText($query, $key);
        if ($value === '') return '';

        // The round trip rejects dates that do not exist, such as 2026-02-31
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Please enter a valid date.');
        }

        return $value;
    }

    private static function readModel(array $query, string $key, string $modelClass)
    {
        $value = static::readText($query, $key);
        if ($value === '') return null;

        $model = ctype_digit($value) ? $modelClass::find($value) : null;
        if (!$model) {
            throw new InvalidArgumentException('The selected product or category does not exist.');
        }

        return $model;
    }

    private static function readText(array $query, string $key): string
    {
        $value = $query[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
