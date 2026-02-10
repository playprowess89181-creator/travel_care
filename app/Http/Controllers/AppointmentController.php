<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Transaction;
use Carbon\Carbon;

class AppointmentController extends Controller
{
    public function show(Doctor $doctor)
    {
        // Load doctor with relationships
        $doctor->load(['reviews']);

        $availableDates = $this->generateAvailableDates($doctor);

        $firstAvailableDate = null;
        foreach ($availableDates as $d) {
            if (($d['available'] ?? 0) > 0) {
                $firstAvailableDate = $d['date'];
                break;
            }
        }
        if (! $firstAvailableDate && count($availableDates) > 0) {
            $firstAvailableDate = $availableDates[0]['date'];
        }

        $timeSlotsByDate = [];
        foreach ($availableDates as $d) {
            $dateObj = Carbon::parse($d['date']);
            $timeSlotsByDate[$d['date']] = $this->generateTimeSlots($doctor, $dateObj);
        }

        $initialDateObj = $firstAvailableDate ? Carbon::parse($firstAvailableDate) : Carbon::today();
        $timeSlots = $this->generateTimeSlots($doctor, $initialDateObj);

        return view('appointment', compact('doctor', 'availableDates', 'timeSlots', 'timeSlotsByDate'));
    }

    public function nextAvailable(Doctor $doctor)
    {
        $availableDates = $this->generateAvailableDates($doctor);
        foreach ($availableDates as $d) {
            if (($d['available'] ?? 0) > 0) {
                $dateObj = Carbon::parse($d['date']);
                $slots = $this->generateTimeSlots($doctor, $dateObj);
                foreach ($slots as $slot) {
                    if (! empty($slot['available'])) {
                        return response()->json([
                            'success' => true,
                            'date' => $d['date'],
                            'time' => $slot['time'],
                            'value' => $slot['value'],
                        ]);
                    }
                }
            }
        }

        return response()->json(['success' => false, 'message' => 'No available slots'], 404);
    }

    private function generateAvailableDates(Doctor $doctor)
    {
        $dates = [];
        $startDate = Carbon::today();
        $workingDays = $doctor->working_days ?? ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

        for ($i = 0; $i < 7; $i++) {
            $date = $startDate->copy()->addDays($i);
            $dayName = $i === 0 ? 'Today' : $date->format('D, d.m');

            $isWorkingDay = in_array($date->format('l'), $workingDays);
            $availableCount = 0;
            if ($isWorkingDay) {
                $slots = $this->generateTimeSlots($doctor, $date);
                $availableCount = collect($slots)->where('available', true)->count();
            }

            $dates[] = [
                'day' => $dayName,
                'date' => $date->format('Y-m-d'),
                'available' => $isWorkingDay ? $availableCount : 0,
            ];
        }

        return $dates;
    }

    private function generateTimeSlots(Doctor $doctor, Carbon $date)
    {
        $slots = [];

        // Get working hours (default 8:00 AM - 7:00 PM if not set)
        $startTime = $doctor->working_hours_from ?? '08:00:00';
        $endTime = $doctor->working_hours_to ?? '19:00:00';

        // Convert to Carbon instances anchored to the given date
        try {
            $start = Carbon::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d').' '.$startTime);
        } catch (\Exception $e) {
            $start = Carbon::createFromFormat('Y-m-d H:i', $date->format('Y-m-d').' '.$startTime);
        }

        try {
            $end = Carbon::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d').' '.$endTime);
        } catch (\Exception $e) {
            $end = Carbon::createFromFormat('Y-m-d H:i', $date->format('Y-m-d').' '.$endTime);
        }

        $reservedTimes = Transaction::where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $date->format('Y-m-d'))
            ->whereIn('payment_status', ['completed', 'processing'])
            ->pluck('appointment_time')
            ->filter()
            ->map(function ($t) {
                $s = is_string($t) ? trim($t) : '';
                if ($s === '') {
                    return null;
                }
                if (preg_match('/\s*(?:–|—|-)\s*/', $s)) {
                    $parts = preg_split('/\s*(?:–|—|-)\s*/', $s);
                    $s = $parts[0] ?? $s;
                }
                try {
                    return Carbon::parse($s)->format('H:i');
                } catch (\Exception $e) {
                    return strlen($s) >= 5 ? substr($s, 0, 5) : null;
                }
            })
            ->filter()
            ->toArray();

        while ($start < $end) {
            $timeValue = $start->format('H:i');
            $isPast = $date->isToday() && $start->isPast();
            $isReserved = in_array($timeValue, $reservedTimes);
            $slots[] = [
                'time' => $start->format('g:i A'),
                'value' => $timeValue,
                'available' => ! $isPast && ! $isReserved,
            ];
            $start->addMinutes(60);
        }

        return $slots;
    }
}
