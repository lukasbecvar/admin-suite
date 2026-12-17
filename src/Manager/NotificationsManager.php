<?php

namespace App\Manager;

use Exception;
use RuntimeException;
use App\Util\AppUtil;
use DateTimeImmutable;
use Minishlink\WebPush\Utils;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;
use App\Entity\NotificationSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Jose\Component\KeyManagement\JWKFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\NotificationSubscriberRepository;

/**
 * Class NotificationsManager
 *
 * Manager for sending push notifications
 *
 * @package App\Manager
 */
class NotificationsManager
{
    private AppUtil $appUtil;
    private LogManager $logManager;
    private AuthManager $authManager;
    private UserManager $userManager;
    private ErrorManager $errorManager;
    private DatabaseManager $databaseManager;
    private EntityManagerInterface $entityManager;
    private NotificationSubscriberRepository $notificationSubscriberRepository;

    public function __construct(
        AppUtil $appUtil,
        LogManager $logManager,
        AuthManager $authManager,
        UserManager $userManager,
        ErrorManager $errorManager,
        DatabaseManager $databaseManager,
        EntityManagerInterface $entityManager,
        NotificationSubscriberRepository $notificationSubscriberRepository
    ) {
        $this->appUtil = $appUtil;
        $this->logManager = $logManager;
        $this->authManager = $authManager;
        $this->userManager = $userManager;
        $this->errorManager = $errorManager;
        $this->entityManager = $entityManager;
        $this->databaseManager = $databaseManager;
        $this->notificationSubscriberRepository = $notificationSubscriberRepository;
    }

    /**
     * Check if push notifications is enabled
     *
     * @return bool
     */
    public function checkIsPushNotificationsEnabled(): bool
    {
        if ($this->appUtil->getEnvValue('PUSH_NOTIFICATIONS_ENABLED') == 'true') {
            return true;
        }
        return false;
    }

    /**
     * Get notification subscribers
     *
     * @param string $status The status of the notifications subscribers
     *
     * @return array<NotificationSubscriber> The notifications subscribers
     */
    public function getNotificationsSubscribers(string $status = 'open'): ?array
    {
        return $this->notificationSubscriberRepository->findBy([
            'status' => $status
        ]);
    }

    /**
     * Get subscriber id by endpoint
     *
     * @param string $endpoint The endpoint of the subscriber
     *
     * @return int|null The subscriber id or null if not found
     */
    public function getSubscriberIdByEndpoint(string $endpoint): ?int
    {
        // get subscriber by endpoint
        $usbscriber = $this->notificationSubscriberRepository->findOneBy([
            'endpoint' => $endpoint
        ]);

        // check if subscriber not found
        if ($usbscriber == null) {
            return null;
        }

        return $usbscriber->getId();
    }

    /**
     * Get notifications subscriber by user id
     *
     * @param int|null $userId The user id (default null: get current logged user id)
     *
     * @return NotificationSubscriber|null The notifications subscriber or null if not found
     */
    public function getNotificationsSubscriberByUserId(?int $userId = null): ?NotificationSubscriber
    {
        if ($userId == null) {
            $userId = $this->authManager->getLoggedUserId();
        }

        // get user reference
        $user = $this->userManager->getUserReference($userId);
        if ($user === null) {
            return null;
        }

        return $this->notificationSubscriberRepository->findOneBy([
            'user' => $user,
            'status' => 'open'
        ]);
    }

    /**
     * Check if push notifications subscription is active
     *
     * @param string $endpoint The endpoint of the push notifications
     *
     * @return bool
     */
    public function checkIfEndpointIsSubscribed(string $endpoint): bool
    {
        return $this->notificationSubscriberRepository->findOneBy([
            'endpoint' => $endpoint,
            'status' => 'open'
        ]) != false;
    }

    /**
     * Regenerate VAPID keys
     *
     * @return array<string> The new VAPID keys
     */
    public function regenerateVapidKeys(): array
    {
        // check if push notifications is enabled
        if (!$this->checkIsPushNotificationsEnabled()) {
            $this->errorManager->handleError(
                message: 'push notifications are disabled',
                code: Response::HTTP_BAD_REQUEST
            );
        }

        try {
            // generate VAPID keys
            $vapidKeys = $this->createVapidKeys();

            // update VAPID keys in .env file
            $this->appUtil->updateEnvValue('PUSH_NOTIFICATIONS_VAPID_PUBLIC_KEY', $vapidKeys['publicKey']);
            $this->appUtil->updateEnvValue('PUSH_NOTIFICATIONS_VAPID_PRIVATE_KEY', $vapidKeys['privateKey']);

            // truncate notofications subscribers table
            $this->databaseManager->tableTruncate($this->appUtil->getEnvValue('DATABASE_NAME'), 'notifications_subscribers');

            // log generate vapid keys event
            $this->logManager->log(
                name: 'notifications-manager',
                message: 'generate vapid keys',
                level: LogManager::LEVEL_CRITICAL
            );

            // return new VAPID keys
            return $vapidKeys;
        } catch (Exception $e) {
            $this->errorManager->handleError(
                message: 'error to generate VAPID keys: ' . $e->getMessage(),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Subscribe push notifications
     *
     * @param string $endpoint The endpoint of the push notifications
     * @param string $publicKey The public key of the push notifications
     * @param string $authToken The auth token of the push notifications
     *
     * @return void
     */
    public function subscribePushNotifications(string $endpoint, string $publicKey, string $authToken): void
    {
        // get subscriber user id
        $userId = $this->authManager->getLoggedUserId();

        // get user reference
        $user = $this->userManager->getUserReference($userId);
        if ($user === null) {
            $this->errorManager->handleError(
                message: 'unable to resolve authenticated user for push subscription',
                code: Response::HTTP_UNAUTHORIZED
            );
        }

        // create subscriber entity
        $notoficationSubscriber = new NotificationSubscriber();
        $notoficationSubscriber->setEndpoint($endpoint)
            ->setPublicKey($publicKey)
            ->setAuthToken($authToken)
            ->setSubscribedTime(new DateTimeImmutable())
            ->setStatus('open')
            ->setUser($user);

        try {
            // save subscriber to database
            $this->entityManager->persist($notoficationSubscriber);
            $this->entityManager->flush();
        } catch (Exception $e) {
            $this->errorManager->handleError(
                message: 'error to subscribe push notifications: ' . $e->getMessage(),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        // log subscribe notification event
        $this->logManager->log(
            name: 'notifications',
            message: 'subscribe push notifications',
            level: LogManager::LEVEL_INFO
        );
    }

    /**
     * Update notifications subscriber status
     *
     * @param int $userId The id of the user whose subscriptions should be updated
     * @param string $status The status of the notifications subscriber
     *
     * @return void
     */
    public function updateNotificationsSubscriberStatus(int $userId, string $status): void
    {
        try {
            // get user reference
            $user = $this->userManager->getUserReference($userId);
            if ($user === null) {
                return;
            }

            // get notification subscriber
            $notificationSubscriber = $this->notificationSubscriberRepository->findBy(['user' => $user]);

            // check if subscriber found
            if ($notificationSubscriber != null) {
                foreach ($notificationSubscriber as $subscriber) {
                    $subscriber->setStatus($status);
                }

                // flush changes to database
                $this->entityManager->flush();
            }
        } catch (Exception $e) {
            $this->errorManager->handleError(
                message: 'error to update notifications subscriber status: ' . $e->getMessage(),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Send notifications
     *
     * @param string $title The notification title text
     * @param string $message The notification message
     * @param array<NotificationSubscriber>|null $recivers The notifications subscribers
     *
     * @return void
     */
    public function sendNotification(string $title, string $message, ?array $recivers = null): void
    {
        // check if push notifications is enabled
        if (!$this->checkIsPushNotificationsEnabled()) {
            return;
        }

        // check if recivers are set
        if ($recivers == null) {
            $recivers = $this->getNotificationsSubscribers('open');
        }

        // create web push instance
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => 'subject',
                'publicKey' => $this->appUtil->getEnvValue('PUSH_NOTIFICATIONS_VAPID_PUBLIC_KEY'),
                'privateKey' => $this->appUtil->getEnvValue('PUSH_NOTIFICATIONS_VAPID_PRIVATE_KEY')
            ]
        ]);

        // check if recivers are set
        if (is_iterable($recivers)) {
            $receiverMap = [];
            foreach ($recivers as $reciver) {
                $endpoint = $reciver->getEndpoint();
                if ($endpoint === null) {
                    continue;
                }

                // create subscription object
                $subscription = Subscription::create([
                    'endpoint' => $endpoint,
                    'publicKey' => $reciver->getPublicKey(),
                    'authToken' => $reciver->getAuthToken(),
                    'contentEncoding' => $this->appUtil->getEnvValue('PUSH_NOTIFICATIONS_CONTENT_ENCODING')
                ]);

                // create notification payload
                $notificationPayload = json_encode([
                    'title' => $title,
                    'body' => $message
                ]);

                // add notification to queue
                if ($notificationPayload) {
                    $webPush->queueNotification($subscription, $notificationPayload, [
                        'TTL' => intval($this->appUtil->getEnvValue('PUSH_NOTIFICATIONS_MAX_TTL'))
                    ]);
                }

                // build receivers map
                $receiverId = $reciver->getUser()?->getId();
                if ($receiverId !== null) {
                    $receiverMap[$endpoint] = (int) $receiverId;
                }
            }

            // send notifications
            foreach ($webPush->flush() as $report) {
                /** @var \Minishlink\WebPush\MessageSentReport $report */
                $endpoint = $report->getRequest()->getUri()->__toString();

                // check if notification sent successfully
                if ($report->isSuccess()) {
                    if (!isset($receiverMap[$endpoint])) {
                        continue;
                    }

                    // log sent event
                    $this->logManager->logSentNotification(
                        title: $title,
                        message: $message,
                        receiverId: $receiverMap[$endpoint]
                    );
                    continue;
                }

                $response = $report->getResponse();
                if ($response !== null && $response->getStatusCode() === 410) {
                    $subscriberId = $this->getSubscriberIdByEndpoint($endpoint);
                    if ($subscriberId !== null) {
                        $this->updateNotificationSubscriberStatusById($subscriberId, 'closed');
                    }
                }
            }
        }
    }

    /**
     * Update a single notifications subscriber status by subscriber id
     *
     * @param int $subscriberId The subscriber ID
     * @param string $status The status of the subscriber
     *
     * @return void
     */
    public function updateNotificationSubscriberStatusById(int $subscriberId, string $status): void
    {
        try {
            $subscriber = $this->notificationSubscriberRepository->find($subscriberId);
            if ($subscriber === null) {
                return;
            }

            $subscriber->setStatus($status);
            $this->entityManager->flush();
        } catch (Exception $e) {
            $this->errorManager->handleError(
                message: 'error to update notification subscriber status: ' . $e->getMessage(),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Create new VAPID key pair (P-256 elliptic curve)
     *
     * @throws RuntimeException When key conversion fails
     *
     * @return array{publicKey: string, privateKey: string} The base64url encoded VAPID keys
     */
    private function createVapidKeys(): array
    {
        // generate elliptic curve key
        $jwk = (new JWKFactory())->ec('P-256');

        // get private key component
        $privateKeyComponent = $jwk->get('d');
        if (!is_string($privateKeyComponent)) {
            throw new RuntimeException('Failed to get VAPID private key component');
        }

        // convert keys to binary format
        $binaryPublicKey = hex2bin(Utils::serializePublicKeyFromJWK($jwk));
        $binaryPrivateKey = str_pad($this->base64UrlDecode($privateKeyComponent), 32, "\0", STR_PAD_LEFT);
        if ($binaryPublicKey === false) {
            throw new RuntimeException('Failed to convert VAPID public key from hexadecimal to binary');
        }

        return [
            'publicKey' => $this->base64UrlEncode($binaryPublicKey),
            'privateKey' => $this->base64UrlEncode($binaryPrivateKey)
        ];
    }

    /**
     * Encode binary data to base64url format (without padding)
     *
     * @param string $data The binary data
     *
     * @return string The base64url encoded string
     */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode base64url encoded string to binary data
     *
     * @param string $data The base64url encoded string
     *
     * @return string The decoded binary data
     */
    private function base64UrlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
