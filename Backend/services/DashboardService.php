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

        return [
            'period' => [
                'days' => $periodDays,
                'from' => (new DateTimeImmutable("-{$periodDays} days"))->format('Y-m-d'),
                'to' => (new DateTimeImmutable())->format('Y-m-d'),
            ],
            'statistics' => $this->getStatistics($periodDays),
            'summaries' => $this->getSummaries($periodDays),
        ];
    }

    private function getStatistics(int $periodDays): array
    {
        $since = (new DateTimeImmutable("-{$periodDays} days"))->format('Y-m-d H:i:s');

        $sql = <<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM users) AS total_users,
                (SELECT COUNT(*) FROM users WHERE created_at >= :since) AS new_users,
                (SELECT COUNT(*) FROM orders) AS total_orders,
                (SELECT COUNT(*) FROM orders WHERE created_at >= :since) AS period_orders,
                (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE created_at >= :since) AS period_revenue,
                (SELECT COUNT(*) FROM orders WHERE status = 'pending') AS pending_orders
        SQL;

        $statement = $this->db->prepare($sql);
        $statement->execute(['since' => $since]);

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

    private function getSummaries(int $periodDays): array
    {
        $since = (new DateTimeImmutable("-{$periodDays} days"))->format('Y-m-d H:i:s');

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

        $daily = $statement->fetchAll(PDO::FETCH_ASSOC);

        $periodRevenue = array_sum(array_map(
            static fn(array $row): float => (float) $row['revenue'],
            $daily
        ));

        $periodOrders = array_sum(array_map(
            static fn(array $row): int => (int) $row['orders'],
            $daily
        ));

        return [
            'daily' => array_map(static fn(array $row): array => [
                'date' => $row['date'],
                'orders' => (int) $row['orders'],
                'revenue' => (float) $row['revenue'],
            ], $daily),
            'periodOrders' => $periodOrders,
            'periodRevenue' => $periodRevenue,
        ];
    }
}
