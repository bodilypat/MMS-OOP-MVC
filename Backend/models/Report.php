<?php

declare(strict_types=1);

/**
 * Reporting and analytics queries for the application.
 *
 * Expects a PDO connection and the common tables: orders, order_items,
 * products, and users. Adjust table/column names to match the application schema.
 */
class Report
{
    public function __construct(private PDO $db)
    {
    }

    /** Return order and revenue totals for an optional date range. */
    public function getOverview(?string $from = null, ?string $to = null): array
    {
        [$where, $params] = $this->dateFilter('created_at', $from, $to);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS order_count,
                    COALESCE(SUM(total_amount), 0) AS revenue,
                    COALESCE(AVG(total_amount), 0) AS average_order_value
             FROM orders$where"
        );
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Revenue and order count grouped by day, month, or year. */
    public function getRevenueTrend(
        string $period = 'day',
        ?string $from = null,
        ?string $to = null
    ): array {
        $formats = [
            'day' => '%Y-%m-%d',
            'month' => '%Y-%m',
            'year' => '%Y',
        ];
        if (!isset($formats[$period])) {
            throw new InvalidArgumentException('Period must be day, month, or year.');
        }

        [$where, $params] = $this->dateFilter('created_at', $from, $to);
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(created_at, :format) AS period,
                    COUNT(*) AS order_count,
                    COALESCE(SUM(total_amount), 0) AS revenue
             FROM orders$where
             GROUP BY period
             ORDER BY period ASC"
        );
        $stmt->execute(['format' => $formats[$period]] + $params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Count orders by their current status. */
    public function getOrdersByStatus(?string $from = null, ?string $to = null): array
    {
        [$where, $params] = $this->dateFilter('created_at', $from, $to);
        $stmt = $this->db->prepare(
            "SELECT status, COUNT(*) AS order_count
             FROM orders$where
             GROUP BY status
             ORDER BY order_count DESC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Return best-selling products, ordered by units sold. */
    public function getTopProducts(
        int $limit = 10,
        ?string $from = null,
        ?string $to = null
    ): array {
        $limit = max(1, min($limit, 100));
        [$where, $params] = $this->dateFilter('o.created_at', $from, $to);
        $stmt = $this->db->prepare(
            "SELECT p.id AS product_id,
                    p.name AS product_name,
                    SUM(oi.quantity) AS units_sold,
                    COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS sales
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             INNER JOIN products p ON p.id = oi.product_id$where
             GROUP BY p.id, p.name
             ORDER BY units_sold DESC
             LIMIT :limit"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Number of newly registered customers in an optional date range. */
    public function getNewCustomerCount(?string $from = null, ?string $to = null): int
    {
        [$where, $params] = $this->dateFilter('created_at', $from, $to);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users$where");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /** Build a parameterized date-range WHERE clause. */
    private function dateFilter(string $column, ?string $from, ?string $to): array
    {
        $conditions = [];
        $params = [];

        if ($from !== null && $from !== '') {
            $conditions[] = "$column >= :from_date";
            $params['from_date'] = $from;
        }
        if ($to !== null && $to !== '') {
            $conditions[] = "$column < DATE_ADD(:to_date, INTERVAL 1 DAY)";
            $params['to_date'] = $to;
        }

        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }
}