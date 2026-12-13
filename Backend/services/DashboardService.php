<!-- 
  Dashboard service for retrieving statistics and summaries for the admin dashboard.
  services/DashboardService.php
-->
  
<?php

class DashboardService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getDashboardData(int $periodDays = 30): array
    {
        $periodDays = max(1, $periodDays);
        $to = new DateTimeImmutable();
        $from = $to->modify("-{$periodDays} days");
        $since = $from->format('Y-m-d H:i:s');
        $fromDate = $from->format('Y-m-d');
        $toDate = $to->format('Y-m-d');

        return [
            'period' => [
                'days' => $periodDays,
                'from' => $fromDate,
                'to' => $toDate,
            ],
            'statistics' => $this->getStatistics($since),
            'summaries' => $this->getSummaries($since, $fromDate, $toDate),
        ];
    }

    private function getStatistics(string $since): array
    {
        $sql = <<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM users) AS total_users,
                (SELECT COUNT(*) FROM users WHERE created_at >= :user_since) AS new_users,
                (SELECT COUNT(*) FROM orders) AS total_orders,
                (SELECT COUNT(*) FROM orders WHERE created_at >= :order_since) AS period_orders,
                (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE created_at >= :revenue_since) AS period_revenue,
                (SELECT COUNT(*) FROM orders WHERE status = 'pending') AS pending_orders
        SQL;

        $statement = $this->db->prepare($sql);
        $statement->execute([
            'user_since' => $since,
            'order_since' => $since,
            'revenue_since' => $since,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'totalUsers' => (int) ($row['total_users'] ?? 0),
            'newUsers' => (int) ($row['new_users'] ?? 0),
            'totalOrders' => (int) ($row['total_orders'] ?? 0),
            'periodOrders' => (int) ($row['period_orders'] ?? 0),
            'periodRevenue' => (float) ($row['period_revenue'] ?? 0),
            'pendingOrders' => (int) ($row['pending_orders'] ?? 0),
        ];
    }

    private function getSummaries(string $since, string $fromDate, string $toDate): array
    {
        $statement = $this->db->prepare(<<<'SQL'
            SELECT
                DATE(created_at) AS date,
                COUNT(*) AS orders,
                COALESCE(SUM(total_amount), 0) AS revenue
            FROM orders
            WHERE created_at >= :since
            GROUP BY DATE(created_at)
            ORDER BY DATE(created_at) ASC
        SQL);
        $statement->execute(['since' => $since]);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $ordersByDate = [];
        foreach ($rows as $row) {
            $ordersByDate[$row['date']] = [
                'orders' => (int) $row['orders'],
                'revenue' => (float) $row['revenue'],
            ];
        }

        // Include dates with no orders so dashboard charts have a continuous timeline.
        $daily = [];
        $date = new DateTimeImmutable($fromDate);
        $lastDate = new DateTimeImmutable($toDate);
        while ($date <= $lastDate) {
            $dateString = $date->format('Y-m-d');
            $values = $ordersByDate[$dateString] ?? ['orders' => 0, 'revenue' => 0.0];
            $daily[] = [
                'date' => $dateString,
                'orders' => $values['orders'],
                'revenue' => $values['revenue'],
            ];
            $date = $date->modify('+1 day');
        }

        $periodRevenue = array_sum(array_map(
            static fn(array $row): float => $row['revenue'],
            $daily
        ));

        $periodOrders = array_sum(array_map(
            static fn(array $row): int => $row['orders'],
            $daily
        ));

        return [
            'daily' => $daily,
            'periodOrders' => $periodOrders,
            'periodRevenue' => $periodRevenue,
        ];
    }
}
