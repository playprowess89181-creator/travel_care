<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Services\NotificationService;
use App\Services\PayPalService;
use App\Services\StripeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    protected $stripeService;

    protected $paypalService;

    protected $notificationService;

    public function __construct(StripeService $stripeService, PayPalService $paypalService, NotificationService $notificationService)
    {
        $this->stripeService = $stripeService;
        $this->paypalService = $paypalService;
        $this->notificationService = $notificationService;
    }

    private function normalizeAppointmentTime(?string $time): ?string
    {
        if (! $time) {
            return null;
        }
        $t = trim($time);
        if ($t === '') {
            return null;
        }
        if (preg_match('/\s*(?:–|—|-)\s*/', $t)) {
            $parts = preg_split('/\s*(?:–|—|-)\s*/', $t);
            $t = $parts[0] ?? $t;
        }
        try {
            $parsed = Carbon::parse($t);

            return $parsed->format('H:i:s');
        } catch (\Exception $e) {
            if (preg_match('/^\d{2}:\d{2}$/', $t)) {
                return $t.':00';
            }

            return null;
        }
    }

    public function show(Request $request)
    {
        $user = Auth::user();

        // Get user's payment methods from database
        $paymentMethods = [];
        if ($user) {
            $paymentMethods = PaymentMethod::where('user_id', $user->id)->get();
        }

        // Get Stripe's publishable key for frontend
        $stripePublishableKey = $this->stripeService->getPublishableKey();

        // Default appointment overview (will be updated by JavaScript from sessionStorage)
        $appointmentOverview = [
            'doctor_name' => 'Dr. Martha Zoldana',
            'service_type' => 'House Visit',
            'date' => 'Mo, 17.08.2023',
            'time' => '8:00 AM — 8:30 AM',
            'location' => 'Jose Maria Morelos No.48, Montelon Centro, Mexico',
            'total_fee' => 300,
        ];

        return view('payment', compact('appointmentOverview', 'paymentMethods', 'stripePublishableKey'));
    }

    /**
     * Create payment intent for the appointment
     */
    public function createPaymentIntent(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            $validated = $request->validate([
                'amount' => 'required|numeric|min:0.50',
                'doctor_id' => 'nullable|exists:doctors,id',
                'service_type' => 'required|string',
                'appointment_date' => 'nullable|date',
                'appointment_time' => 'nullable|string',
                'location' => 'nullable|string',
            ]);

            $amountInCents = $this->stripeService->convertToCents($validated['amount']);

            $metadata = [
                'user_id' => $user->id,
                'service_type' => $validated['service_type'],
                'appointment_date' => $validated['appointment_date'] ?? null,
                'appointment_time' => $validated['appointment_time'] ?? null,
                'location' => $validated['location'] ?? null,
            ];

            if (isset($validated['doctor_id'])) {
                $metadata['doctor_id'] = $validated['doctor_id'];
            }

            $paymentIntent = $this->stripeService->createPaymentIntent($user, $amountInCents, $metadata);

            return response()->json([
                'success' => true,
                'client_secret' => $paymentIntent->client_secret,
                'payment_intent_id' => $paymentIntent->id,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to create payment intent: '.$e->getMessage());

            return response()->json([
                'error' => 'Failed to create payment intent',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create setup intent for adding payment methods
     */
    public function createSetupIntent(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            $setupIntent = $this->stripeService->createSetupIntent($user);

            return response()->json([
                'success' => true,
                'client_secret' => $setupIntent->client_secret,
                'setup_intent_id' => $setupIntent->id,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to create setup intent: '.$e->getMessage());

            return response()->json([
                'error' => 'Failed to create setup intent',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Process payment with existing payment method
     */
    public function processPayment(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            // Debug logging
            Log::info('Payment processing started', [
                'user_id' => $user->id,
                'request_data' => $request->all(),
            ]);

            $validated = $request->validate([
                'payment_method_id' => 'required|string',
                'amount' => 'required|numeric|min:0.50',
                'doctor_id' => 'nullable|exists:doctors,id',
                'service_type' => 'required|string',
                'appointment_date' => 'nullable|date',
                'appointment_time' => 'nullable|string',
                'location' => 'nullable|string',
                'save_payment_method' => 'boolean',
            ]);

            $amountInCents = $this->stripeService->convertToCents($validated['amount']);

            $metadata = [
                'user_id' => $user->id,
                'service_type' => $validated['service_type'],
                'appointment_date' => $validated['appointment_date'] ?? null,
                'appointment_time' => $validated['appointment_time'] ?? null,
                'location' => $validated['location'] ?? null,
            ];

            if (isset($validated['doctor_id'])) {
                $metadata['doctor_id'] = $validated['doctor_id'];
            }

            // Check if it's a saved payment method or a new one
            $paymentMethodId = $validated['payment_method_id'];

            // If it starts with 'pm_', it's a Stripe payment method ID
            if (strpos($paymentMethodId, 'pm_') === 0) {
                // Attach payment method to customer if it's not already attached
                $this->stripeService->attachPaymentMethodToCustomer($paymentMethodId, $user);

                // Save to database if requested
                if ($validated['save_payment_method'] ?? false) {
                    $stripePaymentMethod = \Stripe\PaymentMethod::retrieve($paymentMethodId);
                    $this->stripeService->savePaymentMethodToDatabase($stripePaymentMethod, $user);
                }
            } elseif (strpos($paymentMethodId, 'card_') === 0) {
                // It's a saved payment method from our database with 'card_' prefix
                $databaseId = str_replace('card_', '', $paymentMethodId);

                // Debug logging
                Log::info('Looking for saved payment method', [
                    'original_id' => $paymentMethodId,
                    'database_id' => $databaseId,
                    'user_id' => $user->id,
                ]);

                $savedPaymentMethod = PaymentMethod::where('user_id', $user->id)
                    ->where('id', $databaseId)
                    ->first();

                Log::info('Payment method query result', [
                    'found' => $savedPaymentMethod ? true : false,
                    'stripe_payment_method_id' => $savedPaymentMethod->stripe_payment_method_id ?? null,
                ]);

                if (! $savedPaymentMethod || ! $savedPaymentMethod->stripe_payment_method_id) {
                    Log::error('Payment method not found or missing Stripe ID', [
                        'database_id' => $databaseId,
                        'user_id' => $user->id,
                        'found' => $savedPaymentMethod ? true : false,
                        'has_stripe_id' => $savedPaymentMethod->stripe_payment_method_id ?? 'null',
                    ]);

                    return response()->json(['error' => 'Payment method not found or missing Stripe connection'], 404);
                }

                $paymentMethodId = $savedPaymentMethod->stripe_payment_method_id;
            } else {
                // Handle PayPal or other payment methods
                if ($paymentMethodId === 'paypal') {
                    $user = Auth::user();
                    $doctorName = $validated['doctor_id'] ? (Doctor::find($validated['doctor_id'])->name ?? 'Unknown Doctor') : 'Unknown Doctor';
                    $normalizedDate = $validated['appointment_date'] ? Carbon::parse($validated['appointment_date'])->format('Y-m-d') : null;
                    $normalizedTime = $this->normalizeAppointmentTime($validated['appointment_time'] ?? null);
                    $transaction = Transaction::create([
                        'user_id' => $user->id,
                        'doctor_id' => $validated['doctor_id'] ?? null,
                        'amount' => $validated['amount'],
                        'currency' => 'USD',
                        'payment_status' => 'pending',
                        'transaction_type' => 'appointment',
                        'service_type' => $validated['service_type'],
                        'doctor_name' => $doctorName,
                        'appointment_date' => $normalizedDate,
                        'appointment_time' => $normalizedTime,
                        'location' => $validated['location'] ?? null,
                    ]);
                    $returnUrl = route('paypal.return').'?transaction_id='.$transaction->transaction_id;
                    $cancelUrl = route('payment.cancel');
                    $order = $this->paypalService->createOrder(
                        (float) $validated['amount'],
                        'USD',
                        $returnUrl,
                        $cancelUrl,
                        ['transaction_id' => $transaction->transaction_id]
                    );
                    $metadata = $transaction->metadata ?? [];
                    $metadata['paypal_order_id'] = $order['id'] ?? null;
                    $transaction->metadata = $metadata;
                    $transaction->save();

                    return response()->json([
                        'success' => true,
                        'approve_url' => $order['approve_url'],
                        'order_id' => $order['id'],
                        'transaction_id' => $transaction->transaction_id,
                    ]);
                }

                // It's a direct database ID (legacy format)
                $savedPaymentMethod = PaymentMethod::where('user_id', $user->id)
                    ->where('id', $paymentMethodId)
                    ->first();

                if (! $savedPaymentMethod || ! $savedPaymentMethod->stripe_payment_method_id) {
                    return response()->json(['error' => 'Payment method not found'], 404);
                }

                $paymentMethodId = $savedPaymentMethod->stripe_payment_method_id;
            }

            // Get doctor information for transaction record
            $doctor = null;
            $doctorName = 'Unknown Doctor';
            if (isset($validated['doctor_id'])) {
                $doctor = Doctor::find($validated['doctor_id']);
                $doctorName = $doctor ? $doctor->name : 'Unknown Doctor';
            }

            $normalizedDate = isset($validated['appointment_date'])
                ? Carbon::parse($validated['appointment_date'])->format('Y-m-d')
                : null;
            $normalizedTime = isset($validated['appointment_time'])
                ? $this->normalizeAppointmentTime($validated['appointment_time'])
                : null;
            if ($normalizedDate !== null) {
                $metadata['appointment_date'] = $normalizedDate;
            }
            if ($normalizedTime !== null) {
                $metadata['appointment_time'] = $normalizedTime;
            }

            // Create transaction record
            $transaction = Transaction::create([
                'user_id' => $user->id,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'payment_method_id' => $savedPaymentMethod->id ?? null,
                'amount' => $validated['amount'],
                'currency' => 'USD',
                'payment_status' => 'processing',
                'transaction_type' => 'appointment',
                'service_type' => $validated['service_type'],
                'doctor_name' => $doctorName,
                'appointment_date' => $normalizedDate,
                'appointment_time' => $normalizedTime,
                'location' => $validated['location'] ?? null,
                'metadata' => [
                    'user_name' => $user->name,
                    'user_email' => $user->email,
                    'payment_method_type' => strpos($validated['payment_method_id'], 'pm_') === 0 ? 'new_card' : 'saved_card',
                ],
            ]);

            // Process the payment
            $paymentIntent = $this->stripeService->processPayment($user, $paymentMethodId, $amountInCents, $metadata);

            // Update transaction with Stripe payment intent ID
            $transaction->stripe_payment_intent_id = $paymentIntent->id;
            $transaction->save();

            if ($paymentIntent->status === 'succeeded') {
                DB::transaction(function () use ($transaction, $user) {
                    $transaction->refresh();

                    if ($transaction->payment_status !== 'completed') {
                        $transaction->markAsCompleted();
                    }

                    if ($transaction->doctor_id) {
                        $doctor = Doctor::find($transaction->doctor_id);

                        if ($doctor) {
                            $this->notificationService->send(
                                Notification::TYPE_PAYMENT_RECEIVED,
                                'Doctor',
                                (int) $doctor->id,
                                [
                                    'transaction_id' => $transaction->transaction_id,
                                    'amount' => (float) $transaction->amount,
                                    'currency' => (string) ($transaction->currency ?? 'USD'),
                                    'patient_user_id' => (int) $user->id,
                                    'patient_name' => (string) ($user->name ?? ''),
                                    'service_type' => (string) ($transaction->service_type ?? ''),
                                ]
                            );
                        }
                    }
                });

                return response()->json([
                    'success' => true,
                    'payment_intent' => $paymentIntent,
                    'transaction_id' => $transaction->transaction_id,
                    'transaction' => [
                        'id' => $transaction->transaction_id,
                        'amount' => $transaction->amount,
                        'doctor_name' => $transaction->doctor_name,
                        'service_type' => $transaction->service_type,
                        'appointment_date' => $transaction->appointment_date,
                        'appointment_time' => $transaction->appointment_time,
                        'location' => $transaction->location,
                        'paid_at' => $transaction->paid_at,
                    ],
                    'message' => 'Payment processed successfully',
                ]);
            } else {
                // Update transaction status
                $transaction->payment_status = $paymentIntent->status;
                $transaction->save();

                return response()->json([
                    'success' => false,
                    'status' => $paymentIntent->status,
                    'requires_action' => $paymentIntent->status === 'requires_action',
                    'client_secret' => $paymentIntent->client_secret,
                    'transaction_id' => $transaction->transaction_id,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Failed to process payment: '.$e->getMessage());

            // Mark transaction as failed if it exists
            if (isset($transaction)) {
                $transaction->markAsFailed($e->getMessage());
            }

            return response()->json([
                'error' => 'Payment processing failed',
                'message' => $e->getMessage(),
                'transaction_id' => isset($transaction) ? $transaction->transaction_id : null,
            ], 500);
        }
    }

    public function createPayPalOrder(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }
            $validated = $request->validate([
                'amount' => 'required|numeric|min:0.50',
                'doctor_id' => 'nullable|exists:doctors,id',
                'service_type' => 'required|string',
                'appointment_date' => 'nullable|date',
                'appointment_time' => 'nullable|string',
                'location' => 'nullable|string',
            ]);
            $doctorName = $validated['doctor_id'] ? (Doctor::find($validated['doctor_id'])->name ?? 'Unknown Doctor') : 'Unknown Doctor';
            $normalizedDate = $validated['appointment_date'] ? Carbon::parse($validated['appointment_date'])->format('Y-m-d') : null;
            $normalizedTime = $this->normalizeAppointmentTime($validated['appointment_time'] ?? null);
            $transaction = Transaction::create([
                'user_id' => $user->id,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'amount' => $validated['amount'],
                'currency' => 'USD',
                'payment_status' => 'pending',
                'transaction_type' => 'appointment',
                'service_type' => $validated['service_type'],
                'doctor_name' => $doctorName,
                'appointment_date' => $normalizedDate,
                'appointment_time' => $normalizedTime,
                'location' => $validated['location'] ?? null,
            ]);
            $returnUrl = route('paypal.return').'?transaction_id='.$transaction->transaction_id;
            $cancelUrl = route('payment.cancel');
            $order = $this->paypalService->createOrder((float) $validated['amount'], 'USD', $returnUrl, $cancelUrl, ['transaction_id' => $transaction->transaction_id]);
            $metadata = $transaction->metadata ?? [];
            $metadata['paypal_order_id'] = $order['id'] ?? null;
            $transaction->metadata = $metadata;
            $transaction->save();

            return response()->json([
                'success' => true,
                'approve_url' => $order['approve_url'],
                'order_id' => $order['id'],
                'transaction_id' => $transaction->transaction_id,
            ]);
        } catch (\Throwable $e) {
            Log::error('Create PayPal order failed: '.$e->getMessage());

            return response()->json([
                'error' => 'PayPal initialization failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function paypalReturn(Request $request)
    {
        $orderId = $request->get('token') ?? $request->get('orderId');
        $transactionId = $request->get('transaction_id');
        if (! $orderId) {
            return redirect()->route('payment')->with('error', 'Missing PayPal order ID');
        }
        try {
            $capture = $this->paypalService->captureOrder($orderId);
            if (($capture['status'] ?? '') === 'COMPLETED') {
                $transaction = $transactionId ? Transaction::where('transaction_id', $transactionId)->first() : null;
                if ($transaction) {
                    $payer = $transaction->user;
                    $transaction->loadMissing('doctor');

                    DB::transaction(function () use ($transaction, $payer) {
                        $transaction->refresh();

                        if ($transaction->payment_status !== 'completed') {
                            $transaction->markAsCompleted();
                        }

                        if ($transaction->doctor_id) {
                            $doctor = Doctor::find($transaction->doctor_id);
                            if ($doctor) {
                                $this->notificationService->send(
                                    Notification::TYPE_PAYMENT_RECEIVED,
                                    'Doctor',
                                    (int) $doctor->id,
                                    [
                                        'transaction_id' => $transaction->transaction_id,
                                        'amount' => (float) $transaction->amount,
                                        'currency' => (string) ($transaction->currency ?? 'USD'),
                                        'patient_user_id' => (int) ($payer->id ?? 0),
                                        'patient_name' => (string) ($payer->name ?? ''),
                                        'service_type' => (string) ($transaction->service_type ?? ''),
                                    ]
                                );
                            }
                        }
                    });

                    $doctorId = $transaction->doctor_id;
                    $doctorName = $transaction->doctor_name;
                    $amount = $transaction->amount;
                    $serviceType = $transaction->service_type;
                    $date = $transaction->appointment_date ? $transaction->appointment_date->format('Y-m-d') : '';
                    $time = $transaction->appointment_time ?? '';
                    $location = $transaction->location ?? '';
                    $doctorUserId = optional(\App\Models\Doctor::find($doctorId))->user_id;
                    $url = route('public-profile.show', ['id' => $doctorId]);
                    $qs = http_build_query([
                        'payment_success' => 1,
                        'transaction_id' => $transaction->transaction_id,
                        'amount' => $amount,
                        'doctor_name' => $doctorName,
                        'service_type' => $serviceType,
                        'appointment_date' => $date,
                        'appointment_time' => $time,
                        'location' => $location,
                        'doctor_user_id' => $doctorUserId,
                    ]);

                    return redirect()->to($url.'?'.$qs);
                }

                return redirect()->route('home')->with('success', 'Payment processed successfully!');
            }

            return redirect()->route('payment')->with('error', 'Payment was not completed.');
        } catch (\Throwable $e) {
            Log::error('PayPal return error: '.$e->getMessage());

            return redirect()->route('payment')->with('error', 'Unable to complete PayPal payment.');
        }
    }

    /**
     * Confirm payment intent after 3D Secure or other authentication
     */
    public function confirmPayment(Request $request)
    {
        try {
            $validated = $request->validate([
                'payment_intent_id' => 'required|string',
            ]);

            $paymentIntent = \Stripe\PaymentIntent::retrieve($validated['payment_intent_id']);

            return response()->json([
                'success' => true,
                'payment_intent' => $paymentIntent,
                'status' => $paymentIntent->status,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to confirm payment: '.$e->getMessage());

            return response()->json([
                'error' => 'Failed to confirm payment',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Handle payment success (redirect after successful payment)
     */
    public function success(Request $request)
    {
        $paymentIntentId = $request->get('payment_intent');

        if ($paymentIntentId) {
            try {
                $paymentIntent = \Stripe\PaymentIntent::retrieve($paymentIntentId);

                if ($paymentIntent->status === 'succeeded') {
                    return redirect()->route('home')->with('success', 'Payment processed successfully! Your appointment has been confirmed.');
                } else {
                    return redirect()->route('payment')->with('error', 'Payment was not completed. Please try again.');
                }
            } catch (\Exception $e) {
                Log::error('Failed to retrieve payment intent on success page: '.$e->getMessage());

                return redirect()->route('payment')->with('error', 'Unable to verify payment status.');
            }
        }

        return redirect()->route('home')->with('success', 'Payment completed successfully!');
    }

    /**
     * Handle payment cancellation
     */
    public function cancel(Request $request)
    {
        return redirect()->route('payment')->with('error', 'Payment was cancelled. Please try again when you\'re ready.');
    }

    /**
     * Debug Stripe configuration and payment methods
     */
    public function debugStripe(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            // Get user's local payment methods
            $localPaymentMethods = PaymentMethod::where('user_id', $user->id)->get();

            // Test creating a customer
            $customer = $this->stripeService->createOrGetCustomer($user);

            // Test creating a setup intent
            $setupIntent = $this->stripeService->createSetupIntent($user);

            // Test creating a payment intent
            $paymentIntent = $this->stripeService->createPaymentIntent($user, 10000, ['test' => 'debug']);

            // Get Stripe payment methods
            $stripePaymentMethods = $this->stripeService->getCustomerPaymentMethods($user);

            return response()->json([
                'success' => true,
                'user_id' => $user->id,
                'customer_id' => $customer->id,
                'setup_intent_status' => $setupIntent->status,
                'payment_intent_status' => $paymentIntent->status,
                'payment_intent_client_secret' => $paymentIntent->client_secret,
                'local_payment_methods_count' => $localPaymentMethods->count(),
                'local_payment_methods' => $localPaymentMethods->map(function ($pm) {
                    return [
                        'id' => $pm->id,
                        'card_type' => $pm->card_type,
                        'card_holder' => $pm->card_holder,
                        'last_four' => $pm->last_four,
                        'has_stripe_id' => ! empty($pm->stripe_payment_method_id),
                        'stripe_payment_method_id' => $pm->stripe_payment_method_id,
                    ];
                }),
                'stripe_payment_methods_count' => count($stripePaymentMethods),
                'stripe_payment_methods' => array_map(function ($pm) {
                    return [
                        'id' => $pm->id,
                        'type' => $pm->type,
                        'card' => $pm->card ? [
                            'brand' => $pm->card->brand,
                            'last4' => $pm->card->last4,
                            'exp_month' => $pm->card->exp_month,
                            'exp_year' => $pm->card->exp_year,
                        ] : null,
                    ];
                }, $stripePaymentMethods),
                'message' => 'Debug information retrieved successfully',
            ]);

        } catch (\Exception $e) {
            Log::error('Stripe debug failed: '.$e->getMessage());

            return response()->json([
                'error' => 'Stripe configuration error',
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }

    /**
     * Get customer's Stripe payment methods
     */
    public function getPaymentMethods(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            $stripePaymentMethods = $this->stripeService->getCustomerPaymentMethods($user);

            return response()->json([
                'success' => true,
                'payment_methods' => $stripePaymentMethods,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get payment methods: '.$e->getMessage());

            return response()->json([
                'error' => 'Failed to retrieve payment methods',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Migrate existing payment methods to Stripe
     */
    public function migratePaymentMethods(Request $request)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            // Get payment methods without Stripe IDs
            $paymentMethodsToMigrate = PaymentMethod::where('user_id', $user->id)
                ->whereNull('stripe_payment_method_id')
                ->get();

            $results = [];

            foreach ($paymentMethodsToMigrate as $localMethod) {
                // Delete old payment methods that can't be migrated to Stripe
                // (Since we can't recreate Stripe payment methods from stored card numbers)
                $localMethod->delete();
                $results[] = [
                    'id' => $localMethod->id,
                    'action' => 'deleted',
                    'reason' => 'Cannot migrate to Stripe without original card details',
                ];
            }

            return response()->json([
                'success' => true,
                'message' => 'Payment methods migration completed',
                'results' => $results,
                'recommendation' => 'Please add new payment methods using the Stripe Elements form',
            ]);

        } catch (\Exception $e) {
            Log::error('Payment methods migration failed: '.$e->getMessage());

            return response()->json([
                'error' => 'Migration failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Legacy store method for backward compatibility
     */
    public function store(Request $request)
    {
        // Redirect to the new payment processing endpoint
        return $this->processPayment($request);
    }

    /**
     * List user's transactions
     */
    public function listTransactions(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('signin');
        }

        $transactions = Transaction::where('user_id', $user->id)
            ->with(['doctor', 'paymentMethod'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('transactions.index', compact('transactions'));
    }

    public function showBills(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('signin');
        }

        $isDoctor = $user->role === 'doctor';
        $transactionsQuery = Transaction::query();
        $balance = null;

        if ($isDoctor) {
            $doctor = Doctor::where('user_id', $user->id)->first();
            if ($doctor) {
                $transactionsQuery->where('doctor_id', $doctor->id)->with(['user']);
                $balance = Transaction::where('doctor_id', $doctor->id)
                    ->whereIn('payment_status', ['completed', 'processing', 'pending', 'refunded'])
                    ->sum('amount');
            } else {
                $transactionsQuery->whereRaw('1 = 0');
                $balance = 0;
            }
        } else {
            $transactionsQuery->where('user_id', $user->id)->with(['doctor']);
        }

        $transactions = $transactionsQuery->orderBy('created_at', 'desc')->paginate(10);

        $groupedTransactions = $transactions->getCollection()->groupBy(function ($t) {
            $date = $t->paid_at ?? $t->created_at;

            return $date && $date->isToday() ? 'Today' : ($date ? $date->format('j F, Y') : 'Unknown Date');
        });

        return view('bills', compact('transactions', 'groupedTransactions', 'isDoctor', 'balance'));
    }

    /**
     * Show specific transaction details
     */
    public function showTransaction(Request $request, string $transactionId)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('signin');
        }

        $transaction = Transaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->with(['doctor', 'paymentMethod'])
            ->first();

        if (! $transaction) {
            return redirect()->route('transactions.index')
                ->with('error', 'Transaction not found.');
        }

        return view('transactions.show', compact('transaction'));
    }

    /**
     * Show transaction receipt
     */
    public function showReceipt(Request $request, string $transactionId)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('signin');
        }

        $transaction = Transaction::where('transaction_id', $transactionId)
            ->where('user_id', $user->id)
            ->with(['doctor', 'paymentMethod'])
            ->first();

        if (! $transaction) {
            return abort(404, 'Transaction not found.');
        }

        return view('transactions.receipt', compact('transaction'));
    }
}
