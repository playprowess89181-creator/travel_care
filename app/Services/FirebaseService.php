<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Database;
use Kreait\Firebase\Exception\DatabaseException;
use Kreait\Firebase\Factory;

class FirebaseService
{
    protected $database;

    protected $auth;

    public function __construct()
    {
        try {
            $firebaseConfig = config('services.firebase');

            $serviceAccount = [
                'type' => 'service_account',
                'project_id' => $firebaseConfig['project_id'] ?? null,
                'private_key_id' => $firebaseConfig['private_key_id'] ?? null,
                'private_key' => isset($firebaseConfig['private_key']) ? str_replace('\\n', "\n", $firebaseConfig['private_key']) : null,
                'client_email' => $firebaseConfig['client_email'] ?? null,
                'client_id' => $firebaseConfig['client_id'] ?? null,
                'auth_uri' => $firebaseConfig['auth_uri'] ?? 'https://accounts.google.com/o/oauth2/auth',
                'token_uri' => $firebaseConfig['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'auth_provider_x509_cert_url' => $firebaseConfig['auth_provider_x509_cert_url'] ?? 'https://www.googleapis.com/oauth2/v1/certs',
                'client_x509_cert_url' => $firebaseConfig['client_x509_cert_url'] ?? null,
                'universe_domain' => $firebaseConfig['universe_domain'] ?? 'googleapis.com',
            ];

            $firebase = (new Factory)
                ->withServiceAccount($serviceAccount)
                ->withDatabaseUri($firebaseConfig['database_url'] ?? 'https://travel-care-5f873-default-rtdb.firebaseio.com');

            $this->database = $firebase->createDatabase();
            $this->auth = $firebase->createAuth();
        } catch (Exception $e) {
            Log::error('Firebase initialization failed: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * Send a message to Firebase Realtime Database
     */
    public function sendMessage(string $chatId, array $messageData): bool
    {
        try {
            $reference = $this->database->getReference('chats/'.$chatId.'/messages');
            $reference->push($messageData);

            // Also update the last message in the chat info
            $chatInfoRef = $this->database->getReference('chats/'.$chatId.'/info');
            $chatInfoRef->update([
                'last_message' => $messageData['message'],
                'last_message_time' => $messageData['timestamp'],
                'last_message_sender' => $messageData['sender_id'],
            ]);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to send message to Firebase: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Get messages for a specific chat
     */
    public function getMessages(string $chatId, int $limit = 50): array
    {
        try {
            $reference = $this->database->getReference('chats/'.$chatId.'/messages');
            $snapshot = $reference->orderByKey()->limitToLast($limit)->getSnapshot();

            $messages = [];
            foreach ($snapshot->getValue() ?: [] as $key => $message) {
                $messages[] = array_merge($message, ['id' => $key]);
            }

            return $messages;
        } catch (DatabaseException $e) {
            Log::error('Failed to get messages from Firebase: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Create or update chat info
     */
    public function createChat(string $chatId, array $participants, array $chatInfo = []): bool
    {
        try {
            $chatData = array_merge([
                'participants' => $participants,
                'created_at' => now()->toISOString(),
                'last_message' => '',
                'last_message_time' => now()->toISOString(),
                'last_message_sender' => null,
            ], $chatInfo);

            $reference = $this->database->getReference('chats/'.$chatId.'/info');
            $reference->set($chatData);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to create chat in Firebase: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Get chat info
     */
    public function getChatInfo(string $chatId): ?array
    {
        try {
            $reference = $this->database->getReference('chats/'.$chatId.'/info');
            $snapshot = $reference->getSnapshot();

            return $snapshot->getValue();
        } catch (DatabaseException $e) {
            Log::error('Failed to get chat info from Firebase: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Generate a unique chat ID based on participants
     */
    public function generateChatId(int $userId1, int $userId2): string
    {
        // Always put the smaller ID first to ensure consistency
        $ids = [$userId1, $userId2];
        sort($ids, SORT_NUMERIC); // Ensure numeric sorting
        $chatId = 'chat_'.implode('_', $ids);

        // Log for debugging
        \Log::info("Generated chat ID: {$chatId} for users {$userId1} and {$userId2}");

        return $chatId;
    }

    /**
     * Mark messages as read
     */
    public function markAsRead(string $chatId, int $userId, string $messageId): bool
    {
        try {
            $reference = $this->database->getReference('chats/'.$chatId.'/read_status/'.$userId);
            $reference->set([
                'last_read_message' => $messageId,
                'last_read_time' => now()->toISOString(),
            ]);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to mark message as read: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Get user's chats
     */
    public function getUserChats(int $userId): array
    {
        try {
            $reference = $this->database->getReference('chats');
            $snapshot = $reference->getSnapshot();

            $userChats = [];
            foreach ($snapshot->getValue() ?: [] as $chatId => $chatData) {
                if (isset($chatData['info']['participants']) &&
                    in_array($userId, $chatData['info']['participants'])) {
                    $userChats[$chatId] = $chatData['info'];
                }
            }

            return $userChats;
        } catch (DatabaseException $e) {
            Log::error('Failed to get user chats: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Delete a message
     */
    public function deleteMessage(string $chatId, string $messageId): bool
    {
        try {
            $reference = $this->database->getReference('chats/'.$chatId.'/messages/'.$messageId);
            $reference->remove();

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to delete message: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Set user online status
     */
    public function setUserOnline(int $userId): bool
    {
        try {
            $reference = $this->database->getReference("presence/{$userId}");
            $reference->set([
                'online' => true,
                'last_seen' => time(),
                'typing' => false,
            ]);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to set user online: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Set user offline status
     */
    public function setUserOffline(int $userId): bool
    {
        try {
            $reference = $this->database->getReference("presence/{$userId}");
            $reference->set([
                'online' => false,
                'last_seen' => time(),
                'typing' => false,
            ]);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to set user offline: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Set typing status
     */
    public function setTypingStatus(int $userId, bool $typing): bool
    {
        try {
            $reference = $this->database->getReference("presence/{$userId}/typing");
            $reference->set($typing);

            return true;
        } catch (DatabaseException $e) {
            Log::error('Failed to set typing status: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Get user online status
     */
    public function getUserStatus(int $userId): array
    {
        try {
            $reference = $this->database->getReference("presence/{$userId}");
            $snapshot = $reference->getSnapshot();

            $data = $snapshot->getValue();

            if (! $data) {
                return [
                    'online' => false,
                    'last_seen' => null,
                    'typing' => false,
                ];
            }

            return [
                'online' => $data['online'] ?? false,
                'last_seen' => $data['last_seen'] ?? null,
                'typing' => $data['typing'] ?? false,
            ];
        } catch (DatabaseException $e) {
            Log::error('Failed to get user status: '.$e->getMessage());

            return [
                'online' => false,
                'last_seen' => null,
                'typing' => false,
            ];
        }
    }

    /**
     * Get multiple user statuses
     */
    public function getMultipleUserStatuses(array $userIds): array
    {
        $statuses = [];

        foreach ($userIds as $userId) {
            $statuses[$userId] = $this->getUserStatus($userId);
        }

        return $statuses;
    }
}
