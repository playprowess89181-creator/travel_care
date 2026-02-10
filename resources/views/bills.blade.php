@extends('layouts.mainLayout')

@section('title', 'My Payments - TravelCare')

@section('css')
<link rel="stylesheet" href="{{ asset('css/bills.css') }}">
@endsection

@section('content')
<div class="bills-container">
    <div class="bills-content">
        <!-- Payments History Section -->
        <div class="payments-section">
            <div class="payments-header">
                <h2 class="payments-title">My Payments</h2>
                @if(isset($isDoctor) && $isDoctor)
                <div class="balance-info">
                    <span class="balance-text">Balance: <strong>${{ number_format($balance ?? 0, 2) }}</strong></span>
                    <button class="withdraw-btn">Withdraw</button>
                </div>
                @endif
            </div>
            
            <div class="payments-list">
                @if(isset($groupedTransactions) && $groupedTransactions->count() > 0)
                    @foreach($groupedTransactions as $dateLabel => $items)
                        <div class="payment-date-group">
                            <h3 class="payment-date">{{ $dateLabel }}</h3>
                            @foreach($items as $t)
                                @php
                                    $displayDate = ($t->paid_at ?? $t->created_at)->format('d.m.Y');
                                    $service = $t->service_type ?? 'Unknown Service';
                                    $amount = number_format($t->amount ?? 0, 2, '.', '');
                                    $recipient = ($isDoctor ?? false)
                                        ? ($t->user->name ?? 'Customer')
                                        : ($t->doctor->name ?? $t->doctor_name ?? 'Doctor');
                                    $dateText = ($t->appointment_date ? \Carbon\Carbon::parse($t->appointment_date)->format('j F, Y') : ($t->paid_at ?? $t->created_at)->format('j F, Y'));
                                    $timeText = ($t->appointment_time ? \Carbon\Carbon::parse($t->appointment_time)->format('g:i A') : '');
                                    $locationText = $t->location ?? '';
                                    $doctorName = $t->doctor->name ?? $t->doctor_name ?? '';
                                    $doctorSpecialty = $t->doctor->specialization ?? '';
                                    $doctorImage = isset($t->doctor) && $t->doctor->profile_image ? asset('storage/' . $t->doctor->profile_image) : asset('assets/icons/profile.svg');
                                @endphp
                                <div class="payment-item" data-invoice="{{ $t->transaction_id }}" data-date="{{ $displayDate }}" data-recipient="{{ $recipient }}" data-service="{{ $service }}" data-amount="{{ $amount }}" data-charges="0" data-date-text="{{ $dateText }}" data-time="{{ $timeText }}" data-location="{{ $locationText }}" data-doctor-name="{{ $doctorName }}" data-doctor-specialty="{{ $doctorSpecialty }}" data-doctor-image="{{ $doctorImage }}">
                                    <div class="payment-info">
                                        <h4 class="payment-service">{{ $service }}</h4>
                                        <p class="payment-client">{{ $recipient }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                @else
                    <div class="payment-info" style="padding:16px;color:var(--grey);">No payments found</div>
                @endif
            </div>
            
            <!-- Pagination -->
            <div class="pagination-wrapper">
                <div class="pagination">
                    @if(isset($transactions))
                        @if($transactions->onFirstPage())
                            <span class="pagination-arrow disabled"><i class="fa-solid fa-chevron-left"></i></span>
                        @else
                            <a href="{{ $transactions->previousPageUrl() }}" class="pagination-arrow"><i class="fa-solid fa-chevron-left"></i></a>
                        @endif

                        @php
                            $maxVisible = 5;
                            $last = $transactions->lastPage();
                            $current = $transactions->currentPage();
                            $start = max(1, $current - intdiv($maxVisible - 1, 2));
                            $end = min($last, $start + $maxVisible - 1);
                            $start = max(1, $end - $maxVisible + 1);
                        @endphp
                        @foreach($transactions->getUrlRange($start, $end) as $page => $url)
                            @if($page == $transactions->currentPage())
                                <span class="pagination-number active">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="pagination-number">{{ $page }}</a>
                            @endif
                        @endforeach

                        @if($transactions->hasMorePages())
                            <a href="{{ $transactions->nextPageUrl() }}" class="pagination-arrow"><i class="fa-solid fa-chevron-right"></i></a>
                        @else
                            <span class="pagination-arrow disabled"><i class="fa-solid fa-chevron-right"></i></span>
                        @endif
                    @endif
                </div>
            </div>
        </div>
        
        <div class="invoice-section">
            @if(isset($isDoctor) && $isDoctor)
            <div class="invoice-details">
                <div class="detail-row">
                    <span class="detail-label">Invoice Number</span>
                    <span class="detail-value" id="invoiceNumber">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Date</span>
                    <span class="detail-value" id="invoiceDate">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Recipient Name</span>
                    <span class="detail-value" id="recipientName">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Name Of The Service</span>
                    <span class="detail-value" id="serviceName">-</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Total Amount</span>
                    <span class="detail-value" id="totalAmount">$0.00</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Platform Charges And Taxes</span>
                    <span class="detail-value" id="platformCharges">$0.00</span>
                </div>
            </div>
            @else
            <div class="customer-invoice-card">
                <div class="customer-invoice-header">
                    <img id="customerDoctorImage" src="/assets/icons/profile.svg" alt="Doctor" class="customer-doctor-img">
                    <div class="customer-doctor-meta">
                        <h3 id="customerDoctorName">-</h3>
                        <p id="customerDoctorSpecialty">-</p>
                    </div>
                </div>
                <div class="customer-divider"></div>
                <div class="customer-row">
                    <span class="customer-label">Service</span>
                    <div class="customer-value">
                        <i class="fa-solid fa-square-plus"></i>
                        <span id="customerServiceName">-</span>
                    </div>
                </div>
                <div class="customer-row">
                    <span class="customer-label">Date</span>
                    <div class="customer-value">
                        <i class="fa-regular fa-clock"></i>
                        <span id="customerDateTime">-</span>
                    </div>
                </div>
                <div class="customer-row">
                    <span class="customer-label">Location</span>
                    <div class="customer-value">
                        <i class="fa-solid fa-location-dot"></i>
                        <span id="customerLocation">-</span>
                    </div>
                </div>
                <div class="customer-row">
                    <span class="customer-label">Fee paid</span>
                    <div class="customer-value">
                        <i class="fa-regular fa-credit-card"></i>
                        <span id="customerFeePaid">$0.00</span>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

<!-- Invoice Modal for Tablet/Mobile -->
<div id="invoiceModal" class="invoice-modal">
    <div class="invoice-modal-content">
        <div class="invoice-modal-header">
            <h3 class="invoice-modal-title">Invoice Details</h3>
            <button class="invoice-modal-close" id="closeInvoiceModal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        
        <div class="invoice-modal-body">
            @if(isset($isDoctor) && $isDoctor)
                <div class="invoice-details">
                    <div class="detail-row">
                        <span class="detail-label">Invoice Number</span>
                        <span class="detail-value" id="modalInvoiceNumber">-</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Date</span>
                        <span class="detail-value" id="modalInvoiceDate">-</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Recipient Name</span>
                        <span class="detail-value" id="modalRecipientName">-</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Name Of The Service</span>
                        <span class="detail-value" id="modalServiceName">-</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Total Amount</span>
                        <span class="detail-value" id="modalTotalAmount">$0.00</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Platform Charges And Taxes</span>
                        <span class="detail-value" id="modalPlatformCharges">$0.00</span>
                    </div>
                </div>
            @else
                <div class="modal-customer-invoice-card customer-invoice-card">
                    <div class="customer-invoice-header">
                        <img id="modalDoctorImage" src="{{ asset('assets/icons/profile.svg') }}" alt="Doctor" class="customer-doctor-img">
                        <div class="customer-doctor-meta">
                            <h3 id="modalDoctorName">-</h3>
                            <p id="modalDoctorSpecialty">-</p>
                        </div>
                    </div>
                    <div class="customer-divider"></div>
                    <div class="customer-row">
                        <span class="customer-label">Service</span>
                        <div class="customer-value">
                            <i class="fa-solid fa-square-plus"></i>
                            <span id="modalServiceName">-</span>
                        </div>
                    </div>
                    <div class="customer-row">
                        <span class="customer-label">Date</span>
                        <div class="customer-value">
                            <i class="fa-regular fa-clock"></i>
                            <span id="modalDateTime">-</span>
                        </div>
                    </div>
                    <div class="customer-row">
                        <span class="customer-label">Location</span>
                        <div class="customer-value">
                            <i class="fa-solid fa-location-dot"></i>
                            <span id="modalLocation">-</span>
                        </div>
                    </div>
                    <div class="customer-row">
                        <span class="customer-label">Fee paid</span>
                        <div class="customer-value">
                            <i class="fa-regular fa-credit-card"></i>
                            <span id="modalFeePaid">$0.00</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@section('script')
<script src="{{ asset('js/bills.js') }}"></script>
@endsection