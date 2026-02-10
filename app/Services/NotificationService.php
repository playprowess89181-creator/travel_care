<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NotificationService
{
    public function send(string $type, string $notifiableType, int $notifiableId, array $payload = []): Notification
    {
        $definition = $this->buildDefinition($type, $payload);

        $transactionId = Arr::get($payload, 'transaction_id');
        if ($type === Notification::TYPE_PAYMENT_RECEIVED && $transactionId) {
            $existing = Notification::query()
                ->where('type', Notification::TYPE_PAYMENT_RECEIVED)
                ->where('notifiable_type', $notifiableType)
                ->where('notifiable_id', $notifiableId)
                ->where('data->transaction_id', $transactionId)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($type, $notifiableType, $notifiableId, $definition, $payload) {
            return Notification::create([
                'type' => $type,
                'title' => $definition['title'],
                'message' => $definition['message'],
                'notifiable_type' => $notifiableType,
                'notifiable_id' => $notifiableId,
                'data' => $payload,
                'is_read' => false,
            ]);
        });
    }

    public function fetchForUser(User $user, int $limit = 20): array
    {
        [$notifiableType, $notifiableId] = $this->resolveNotifiableTarget($user);
        $notifiableTypes = $this->expandNotifiableTypes($notifiableType);

        $notifications = Notification::query()
            ->whereIn('notifiable_type', $notifiableTypes)
            ->where('notifiable_id', $notifiableId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        $unreadCount = Notification::query()
            ->whereIn('notifiable_type', $notifiableTypes)
            ->where('notifiable_id', $notifiableId)
            ->where('is_read', false)
            ->count();

        return [$notifications, $unreadCount];
    }

    public function unreadCountForUser(User $user): int
    {
        [$notifiableType, $notifiableId] = $this->resolveNotifiableTarget($user);
        $notifiableTypes = $this->expandNotifiableTypes($notifiableType);

        return Notification::query()
            ->whereIn('notifiable_type', $notifiableTypes)
            ->where('notifiable_id', $notifiableId)
            ->where('is_read', false)
            ->count();
    }

    public function markAsReadForUser(User $user, Notification $notification): Notification
    {
        [$notifiableType, $notifiableId] = $this->resolveNotifiableTarget($user);
        $notifiableTypes = $this->expandNotifiableTypes($notifiableType);

        if (! in_array($notification->notifiable_type, $notifiableTypes, true) || (int) $notification->notifiable_id !== (int) $notifiableId) {
            throw new InvalidArgumentException('Notification does not belong to the current user.');
        }

        if (! $notification->is_read) {
            $notification->forceFill(['is_read' => true])->save();
        }

        return $notification;
    }

    public function markAllAsReadForUser(User $user): int
    {
        [$notifiableType, $notifiableId] = $this->resolveNotifiableTarget($user);
        $notifiableTypes = $this->expandNotifiableTypes($notifiableType);

        return Notification::query()
            ->whereIn('notifiable_type', $notifiableTypes)
            ->where('notifiable_id', $notifiableId)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }

    private function buildDefinition(string $type, array $payload): array
    {
        return match ($type) {
            Notification::TYPE_PAYMENT_RECEIVED => $this->paymentReceivedDefinition($payload),

            Notification::TYPE_APPOINTMENT_CONFIRMED => [
                'title' => 'Appointment confirmed',
                'message' => 'Your appointment has been confirmed.',
            ],

            Notification::TYPE_APPOINTMENT_REMINDER => [
                'title' => 'Appointment reminder',
                'message' => 'You have an upcoming appointment.',
            ],

            Notification::TYPE_APPOINTMENT_STARTED => [
                'title' => 'Appointment started',
                'message' => 'Your appointment has started.',
            ],

            default => throw new InvalidArgumentException("Unknown notification type: {$type}"),
        };
    }

    private function paymentReceivedDefinition(array $payload): array
    {
        $amount = Arr::get($payload, 'amount');
        $currency = strtoupper((string) Arr::get($payload, 'currency', 'USD'));
        $patientName = (string) Arr::get($payload, 'patient_name', 'A patient');
        $transactionId = Arr::get($payload, 'transaction_id');

        $amountText = $amount !== null ? $currency.' '.number_format((float) $amount, 2) : 'a payment';
        $txText = $transactionId ? " (Transaction: {$transactionId})" : '';

        return [
            'title' => 'Payment received',
            'message' => "You received {$amountText} from {$patientName}{$txText}.",
        ];
    }

    private function resolveNotifiableTarget(User $user): array
    {
        if ($user->role === 'doctor') {
            $user->loadMissing('doctor');

            if (! $user->doctor) {
                throw new InvalidArgumentException('Doctor profile not found for current user.');
            }

            return ['Doctor', (int) $user->doctor->id];
        }

        if ($user->role === 'customer') {
            $user->loadMissing('customerProfile');

            if (! $user->customerProfile) {
                throw new InvalidArgumentException('Customer profile not found for current user.');
            }

            return ['Patient', (int) $user->customerProfile->id];
        }

        if ($user->role === 'laboratory') {
            $user->loadMissing('laboratory');

            if (! $user->laboratory) {
                throw new InvalidArgumentException('Laboratory profile not found for current user.');
            }

            return ['Laboratory', (int) $user->laboratory->id];
        }

        if ($user->role === 'translator') {
            $user->loadMissing('translator');

            if (! $user->translator) {
                throw new InvalidArgumentException('Translator profile not found for current user.');
            }

            return ['Translator', (int) $user->translator->id];
        }

        return ['Admin', (int) $user->id];
    }

    private function expandNotifiableTypes(string $notifiableType): array
    {
        $mappedModel = Relation::getMorphedModel($notifiableType);

        return array_values(array_unique(array_filter([$notifiableType, $mappedModel])));
    }
}
