<?php

namespace App\Services;

use App\Helpers\BillLogger;
use App\Models\User;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Throwable;

class FCMService
{
    private const MULTICAST_CHUNK_SIZE = 500;

    protected ?Messaging $messaging = null;

    public function __construct()
    {
        // Intentionally zero constructor dependencies so Laravel's container
        // never auto-injects kreait/laravel-firebase's static Messaging binding
        // instead of resolving dynamic credentials via FirebaseCredentialsService.
    }

    /**
     * Override the underlying Messaging client (used in automated tests).
     */
    public function setMessaging(Messaging $messaging): self
    {
        $this->messaging = $messaging;

        return $this;
    }

    /**
     * Lazily initialize Firebase Messaging using dynamic credentials
     * (Database encrypted settings -> FIREBASE_CREDENTIALS_BASE64 env -> config/firebase.json).
     */
    protected function messaging(): Messaging
    {
        if ($this->messaging !== null) {
            return $this->messaging;
        }

        $credentials = app(FirebaseCredentialsService::class)->resolveServiceAccount();

        if ($credentials === null) {
            throw new \RuntimeException(
                'Firebase credentials are not configured. Upload firebase.json in Admin → Push Notification Settings.'
            );
        }

        $this->messaging = (new Factory())
            ->withServiceAccount($credentials)
            ->createMessaging();

        return $this->messaging;
    }

    /**
     * Send a push notification to a User model (checks device_token, stringifies data,
     * configures Android/iOS priority & channels, and cleans up dead/unregistered tokens).
     */
    public function sendToUser(
        User $user,
        string $title,
        string $body,
        array $data = [],
        array $options = []
    ): array {
        $token = trim((string) ($user->device_token ?? ''));

        if ($token === '') {
            return [
                'success' => false,
                'skipped' => true,
                'message' => 'User has no registered device token.',
            ];
        }

        $result = $this->sendToDevice($token, $title, $body, $data, $options);

        // Clear permanently unregistered/invalid tokens so future sends don't keep failing
        if (!($result['success'] ?? false) && !empty($result['invalid_token'])) {
            try {
                if ($user->device_token === $token) {
                    $user->forceFill(['device_token' => null])->save();
                    BillLogger::log('Cleared invalid/unregistered FCM device token for user #' . $user->id);
                }
            } catch (Throwable $e) {
                BillLogger::error('Failed clearing invalid FCM token for user #' . $user->id . ': ' . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Send notification to a single device token.
     */
    public function sendToDevice(
        string $deviceToken,
        string $title,
        string $body,
        array $data = [],
        array $options = []
    ): array {
        $deviceToken = trim($deviceToken);
        if ($deviceToken === '') {
            return [
                'success' => false,
                'message' => 'Empty device token provided.',
            ];
        }

        try {
            $message = $this->buildCloudMessage($title, $body, $data, $options)
                ->withChangedTarget('token', $deviceToken);

            $this->messaging()->send($message);

            return [
                'success' => true,
                'message' => 'Notification sent successfully',
            ];
        } catch (NotFound $e) {
            BillLogger::error('FCM token unregistered (NotFound): ' . $e->getMessage());

            return [
                'success'       => false,
                'invalid_token' => true,
                'message'       => $e->getMessage(),
            ];
        } catch (InvalidMessage $e) {
            $msg = $e->getMessage();
            $isInvalidToken = str_contains(strtolower($msg), 'registration token')
                || str_contains(strtolower($msg), 'unregistered');

            BillLogger::error('FCM InvalidMessage: ' . $msg);

            return [
                'success'       => false,
                'invalid_token' => $isInvalidToken,
                'message'       => $msg,
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send notification to multiple devices (automatically chunked to FCM's 500-token limit).
     */
    public function sendToMultipleDevices(
        array $deviceTokens,
        string $title,
        string $body,
        array $data = [],
        array $options = []
    ): array {
        $tokens = array_values(array_unique(array_filter(array_map(
            fn ($t) => is_string($t) ? trim($t) : '',
            $deviceTokens
        ))));

        if (empty($tokens)) {
            return [
                'success'       => false,
                'success_count' => 0,
                'failure_count' => 0,
                'invalid_tokens'=> [],
                'message'       => 'No device tokens provided',
            ];
        }

        $successCount  = 0;
        $failureCount  = 0;
        $invalidTokens = [];

        try {
            $message = $this->buildCloudMessage($title, $body, $data, $options);

            foreach (array_chunk($tokens, self::MULTICAST_CHUNK_SIZE) as $chunk) {
                $report        = $this->messaging()->sendMulticast($message, $chunk);
                $successCount += $report->successes()->count();
                $failureCount += $report->failures()->count();
                $invalidTokens = array_merge($invalidTokens, $report->unknownTokens(), $report->invalidTokens());
            }

            return [
                'success'        => $successCount > 0,
                'success_count'  => $successCount,
                'failure_count'  => $failureCount,
                'invalid_tokens' => array_values(array_unique($invalidTokens)),
                'message'        => 'Multicast notification processed',
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success'        => false,
                'success_count'  => $successCount,
                'failure_count'  => $failureCount,
                'invalid_tokens' => array_values(array_unique($invalidTokens)),
                'message'        => $e->getMessage(),
            ];
        }
    }

    /**
     * Send notification to a topic.
     */
    public function sendToTopic(
        string $topic,
        string $title,
        string $body,
        array $data = [],
        array $options = []
    ): array {
        try {
            $message = $this->buildCloudMessage($title, $body, $data, $options)
                ->withChangedTarget('topic', $topic);

            $this->messaging()->send($message);

            return [
                'success' => true,
                'message' => 'Topic notification sent successfully',
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Subscribe a device to a topic.
     * Note: kreait/firebase-php expects ($topic, $tokens).
     */
    public function subscribeToTopic(string $deviceToken, string $topic): array
    {
        try {
            $this->messaging()->subscribeToTopic($topic, [$deviceToken]);

            return [
                'success' => true,
                'message' => "Device subscribed to {$topic}",
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Unsubscribe a device from a topic.
     */
    public function unsubscribeFromTopic(string $deviceToken, string $topic): array
    {
        try {
            $this->messaging()->unsubscribeFromTopic($topic, [$deviceToken]);

            return [
                'success' => true,
                'message' => "Device unsubscribed from {$topic}",
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Subscribe multiple devices to a topic.
     */
    public function subscribeMultipleToTopic(array $deviceTokens, string $topic): array
    {
        try {
            $this->messaging()->subscribeToTopic($topic, $deviceTokens);

            return [
                'success' => true,
                'message' => count($deviceTokens) . " devices subscribed to {$topic}",
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Build a standards-compliant FCM v1 CloudMessage with Android & APNs configs
     * and strictly stringified data values (FCM v1 rejects non-string data values).
     */
    protected function buildCloudMessage(string $title, string $body, array $data = [], array $options = []): CloudMessage
    {
        $category  = (string) ($options['category'] ?? $data['category'] ?? 'general');
        $actionUrl = (string) ($options['action_url'] ?? $data['click_action'] ?? 'FLUTTER_NOTIFICATION_CLICK');
        $channelId = in_array($category, ['transaction', 'payment'], true)
            ? 'transaction_notifications'
            : 'general_notifications';

        $mergedData = array_merge([
            'click_action' => $actionUrl,
            'category'     => $category,
            'title'        => $title,
            'body'         => $body,
            'sound'        => 'default',
        ], $data);

        // FCM v1 strictly requires all data map values to be strings
        $stringData = [];
        foreach ($mergedData as $key => $value) {
            if ($value === null) {
                continue;
            }
            $stringData[(string) $key] = is_scalar($value)
                ? (string) $value
                : (json_encode($value) ?: '');
        }

        $androidNotification = [
            'title'        => $title,
            'body'         => $body,
            'icon'         => 'ic_notification',
            'color'        => '#FF6B35',
            'sound'        => 'default',
            'channel_id'   => $channelId,
            'click_action' => $actionUrl,
        ];

        $androidConfig = AndroidConfig::fromArray([
            'priority'     => 'high',
            'notification' => $androidNotification,
        ]);

        $apnsConfig = ApnsConfig::fromArray([
            'headers' => [
                'apns-priority' => '10',
            ],
            'payload' => [
                'aps' => [
                    'alert' => [
                        'title' => $title,
                        'body'  => $body,
                    ],
                    'sound'    => 'default',
                    'badge'    => 1,
                    'category' => $category,
                ],
                'click_action' => $actionUrl,
            ],
        ]);

        return CloudMessage::new()
            ->withNotification(Notification::create($title, $body))
            ->withData($stringData)
            ->withAndroidConfig($androidConfig)
            ->withApnsConfig($apnsConfig);
    }
}
