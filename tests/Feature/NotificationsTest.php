<?php

use App\Models\Doctor;
use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('notification service fetches notifications using morph alias or class type', function () {
    $user = User::factory()->create([
        'role' => 'doctor',
    ]);

    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => 'Dr Test',
        'email' => $user->email,
    ]);

    Notification::create([
        'type' => Notification::TYPE_PAYMENT_RECEIVED,
        'title' => 'Payment received',
        'message' => 'You received USD 10.00 from Patient A.',
        'notifiable_type' => 'Doctor',
        'notifiable_id' => $doctor->id,
        'data' => ['transaction_id' => 'tx_alias'],
        'is_read' => false,
    ]);

    Notification::create([
        'type' => Notification::TYPE_APPOINTMENT_CONFIRMED,
        'title' => 'Appointment confirmed',
        'message' => 'Your appointment has been confirmed.',
        'notifiable_type' => Doctor::class,
        'notifiable_id' => $doctor->id,
        'data' => ['transaction_id' => 'tx_class'],
        'is_read' => false,
    ]);

    /** @var NotificationService $service */
    $service = app(NotificationService::class);
    [$notifications, $unreadCount] = $service->fetchForUser($user, 20);

    expect($notifications)->toHaveCount(2);
    expect($unreadCount)->toBe(2);
});

test('mark all notifications as read endpoint marks all unread as read', function () {
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

    $user = User::factory()->create([
        'role' => 'doctor',
    ]);

    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => 'Dr Test',
        'email' => $user->email,
    ]);

    $n1 = Notification::create([
        'type' => Notification::TYPE_PAYMENT_RECEIVED,
        'title' => 'Payment received',
        'message' => 'Test message 1.',
        'notifiable_type' => 'Doctor',
        'notifiable_id' => $doctor->id,
        'data' => null,
        'is_read' => false,
    ]);

    $n2 = Notification::create([
        'type' => Notification::TYPE_APPOINTMENT_REMINDER,
        'title' => 'Appointment reminder',
        'message' => 'Test message 2.',
        'notifiable_type' => Doctor::class,
        'notifiable_id' => $doctor->id,
        'data' => null,
        'is_read' => false,
    ]);

    $this->actingAs($user)
        ->postJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJson([
            'success' => true,
            'updated' => 2,
        ]);

    expect($n1->refresh()->is_read)->toBeTrue();
    expect($n2->refresh()->is_read)->toBeTrue();
});

test('mark notification as read endpoint marks one notification as read', function () {
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

    $user = User::factory()->create([
        'role' => 'doctor',
    ]);

    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => 'Dr Test',
        'email' => $user->email,
    ]);

    $notification = Notification::create([
        'type' => Notification::TYPE_APPOINTMENT_REMINDER,
        'title' => 'Appointment reminder',
        'message' => 'Test message.',
        'notifiable_type' => 'Doctor',
        'notifiable_id' => $doctor->id,
        'data' => null,
        'is_read' => false,
    ]);

    $this->actingAs($user)
        ->postJson(route('notifications.read', $notification))
        ->assertOk()
        ->assertJson([
            'success' => true,
        ]);

    expect($notification->refresh()->is_read)->toBeTrue();
});
