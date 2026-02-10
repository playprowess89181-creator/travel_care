@extends('layouts.mainLayout')

@section('title', 'My Schedule - TravelCare')

@section('css')
<link rel="stylesheet" href="{{ asset('css/schedule.css') }}">
@endsection

@section('content')
<div class="schedule-container">
    <div class="schedule-content">
        <!-- Calendar Section -->
        <div class="calendar-section">
            <div class="calendar-header">
                <button class="nav-button prev-month" id="prevMonth">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <h2 class="calendar-title" id="calendarTitle">{{ $calendarData['current_month'] ?? \Carbon\Carbon::now()->format('F') }}, {{ $calendarData['current_year'] ?? \Carbon\Carbon::now()->year }}</h2>
                <button class="nav-button next-month" id="nextMonth">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
            
            <div class="calendar-wrapper">
                <div class="calendar-days-header">
                    <div class="day-header">MON</div>
                    <div class="day-header">TUE</div>
                    <div class="day-header">WED</div>
                    <div class="day-header">THU</div>
                    <div class="day-header">FRI</div>
                    <div class="day-header">SAT</div>
                    <div class="day-header">SUN</div>
                </div>
                
                <div class="calendar-days" id="calendarDays">
                    <!-- Calendar days will be populated by JavaScript -->
                </div>
            </div>
        </div>
        
        <!-- Appointment Schedule Section -->
        <div class="appointment-section">
            <h2 class="appointment-title">My Appointment Schedule</h2>
            
            <div class="appointments-list">
                @if($groupedAppointments->isEmpty())
                    <div class="no-appointments">
                        <p>No upcoming appointments scheduled.</p>
                        @if($user->role !== 'doctor')
                            <a href="{{ route('home') }}" class="btn btn-primary">Book an Appointment</a>
                        @endif
                    </div>
                @else
                    @foreach($groupedAppointments as $dayGroup)
                        <div class="appointment-date-group">
                            <h3 class="appointment-date">{{ $dayGroup['formatted_date'] }}</h3>
                            
                            @foreach($dayGroup['appointments'] as $appointment)
                                @php
                                    $displayName = ($user->role === 'doctor') 
                                        ? ($appointment->user->name ?? 'Unknown Patient')
                                        : $appointment->doctor_name;
                                    $patientAge = ($user->role === 'doctor') 
                                        ? (optional($appointment->user->customerProfile)->age ?? ($appointment->user->age ?? 'N/A'))
                                        : 'N/A';
                                    $appointmentTime = $appointment->appointment_time 
                                        ? \Carbon\Carbon::parse($appointment->appointment_time)->format('g:i A') . ', ' . $dayGroup['formatted_date']
                                        : $dayGroup['formatted_date'];
                                    $doctorSpecialty = ($user->role !== 'doctor') 
                                        ? ($appointment->doctor->specialization ?? '')
                                        : '';
                                    $doctorImage = ($user->role !== 'doctor') 
                                        ? (($appointment->doctor && $appointment->doctor->profile_image) 
                                            ? asset('storage/' . $appointment->doctor->profile_image) 
                                            : '/assets/icons/default-avatar.svg')
                                        : '';
                                @endphp
                                <div class="appointment-item" 
                                     data-transaction-id="{{ $appointment->transaction_id }}"
                                     data-patient="{{ $displayName }}" 
                                     data-age="{{ $patientAge }}" 
                                     data-service="{{ $appointment->service_type }}" 
                                     data-time="{{ $appointmentTime }}" 
                                     data-location="{{ $appointment->location ?? 'Remote Consultation' }}" 
                                     data-fee="{{ $appointment->formatted_amount }}"
                                     data-doctor-specialty="{{ $doctorSpecialty }}"
                                     data-doctor-image="{{ $doctorImage }}"
                                     data-doctor-id="{{ $appointment->doctor_id }}">
                                    <div class="appointment-info">
                                        <h4 class="appointment-name">{{ $displayName }}</h4>
                                        <span class="appointment-service">{{ $appointment->service_type }}</span>
                                    </div>
                                    <div class="appointment-arrow"><i class="fa-solid fa-chevron-right"></i></div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Appointment Info Modal -->
<div id="appointmentModal" class="appointment-modal">
    <div class="modal-overlay"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Appointment Info</h3>
            <button class="modal-close" id="closeModal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        
        <div class="modal-body">
            @if($user->role !== 'doctor')
            <div class="modal-profile">
                <img id="modalDoctorAvatar" class="profile-avatar" src="/assets/icons/default-avatar.svg" alt="Doctor Avatar">
                <div class="profile-info">
                    <div id="modalDoctorName" class="profile-name"></div>
                    <div class="profile-subtitle"><i class="fa-solid fa-user-doctor"></i> <span id="modalDoctorSpecialty"></span></div>
                </div>
            </div>
            @endif

            <div class="appointment-details">
                @if($user->role === 'doctor')
                <div class="detail-row">
                    <span class="detail-label">Patient:</span>
                    <span class="detail-value" id="modalPatient"></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Age:</span>
                    <span class="detail-value" id="modalAge"></span>
                </div>
                @endif
                <div class="detail-row">
                    <span class="detail-label">Service:</span>
                    <span class="detail-value" id="modalService"></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Appointment Time:</span>
                    <span class="detail-value" id="modalTime"></span>
                </div>
                
                <div class="detail-row">
                    <span class="detail-label">Location:</span>
                    <span class="detail-value" id="modalLocation"></span>
                </div>
                
                @if($user->role === 'doctor')
                <div class="detail-row">
                    <span class="detail-label">Fee Paid:</span>
                    <span class="detail-value" id="modalFee"></span>
                </div>
                @endif
            </div>
        </div>
        
        <div class="modal-footer">
            @if($user->role === 'doctor')
                <button class="modal-btn primary-btn" id="startVideoCall">
                    Start A Video Call
                </button>
                <button class="modal-btn secondary-btn" id="contactPatient">
                    Contact The Patient
                </button>
            @else
                <button class="modal-btn primary-btn" id="startVideoCall">
                    Contact Doctor
                </button>
                <button class="modal-btn secondary-btn" id="contactDoctor">
                    Write A Review
                </button>
            @endif
        </div>
    </div>
</div>
<!-- Review Modal -->
<div id="reviewModal" class="appointment-modal">
    <div class="modal-overlay"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Rate your experience</h3>
            <button class="modal-close" id="closeReviewModal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="modal-body">
            <div class="review-section">
                <div class="review-label">Describe Your Experience</div>
                <textarea id="reviewText" class="review-textarea" placeholder="Write A Review"></textarea>
                <div class="review-stars" id="reviewStars">
                    <i class="fa-regular fa-star" data-value="1"></i>
                    <i class="fa-regular fa-star" data-value="2"></i>
                    <i class="fa-regular fa-star" data-value="3"></i>
                    <i class="fa-regular fa-star" data-value="4"></i>
                    <i class="fa-regular fa-star" data-value="5"></i>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="modal-btn primary-btn" id="sendReview">Send</button>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
    // Pass data from PHP to JavaScript
    window.calendarData = @json($calendarData);
    window.userRole = @json($user->role);
</script>
<script src="{{ asset('js/schedule.js') }}"></script>
@endsection