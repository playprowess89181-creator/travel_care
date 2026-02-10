<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Review;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReviewController extends Controller
{
    public function storeForDoctor(Request $request, Doctor $doctor)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if ($user->role !== 'customer') {
            return response()->json(['error' => 'Only customers can submit reviews'], 403);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $hasAppointment = Transaction::where('user_id', $user->id)
            ->where('doctor_id', $doctor->id)
            ->where('payment_status', 'completed')
            ->exists();

        if (! $hasAppointment) {
            return response()->json(['error' => 'Review allowed only after a completed appointment'], 403);
        }

        $existing = Review::where('user_id', $user->id)
            ->where('reviewable_type', Doctor::class)
            ->where('reviewable_id', $doctor->id)
            ->first();

        if ($existing) {
            return response()->json(['error' => 'You have already reviewed this doctor'], 409);
        }

        $review = $doctor->reviews()->create([
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'review' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
            ],
        ]);
    }
}
