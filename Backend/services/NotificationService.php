<?php
/**
 * OOP MVC Medical Management System
 * Business logic for notification management.
 */

require_once __DIR__ . '/../models/Notification.php';

class NotificationService
{
    /** @var object */
    private $notificationModel;

    /**
     * @param object|null $notificationModel
     */
    public function __construct($notificationModel = null)
    {
        if ($notificationModel === null) {
            $notificationClass = 'Notification';
            $notificationModel = new $notificationClass();
        }

        $this->notificationModel = $notificationModel;
    }

    /**
     * @param array<string, mixed> $data
     * @return mixed
     */
    public function createNotification(array $data)
    {
        $this->assertDataProvided($data, 'create');

        return $this->notificationModel->create($data);
    }

    /**
     * @return mixed
     */
    public function getNotificationById(int $id)
    {
        $this->assertValidId($id);

        return $this->notificationModel->findById($id);
    }

    /**
     * @return mixed
     */
    public function getAllNotifications()
    {
        return $this->notificationModel->findAll();
    }

    /**
     * @param array<string, mixed> $data
     * @return mixed
     */
    public function updateNotification(int $id, array $data)
    {
        $this->assertValidId($id);
        $this->assertDataProvided($data, 'update');

        return $this->notificationModel->update($id, $data);
    }

    /**
     * @return mixed
     */
    public function deleteNotification(int $id)
    {
        $this->assertValidId($id);

        return $this->notificationModel->delete($id);
    }

    private function assertValidId(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Notification ID must be a positive integer.');
        }
    }

    private function assertDataProvided(array $data, string $operation): void
    {
        if (empty($data)) {
            throw new InvalidArgumentException("Notification data is required for {$operation}.");
        }
    }
}
