@extends('layouts.mainLayout')

@section('title', 'Assistance')

@section('css')
<link rel="stylesheet" href="{{ asset('css/support.css') }}">
@endsection

@section('content')
<div class="main-content">

    <section class="faq-section">
        <div class="page-header">
            <h1 class="page-title">FAQs</h1>
        </div>
        <div class="faq-item open">
            <div class="faq-header">
                <h3 class="faq-question">Which consultation online or offline is better?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">
                Overall, the decision between offline and online consultations is influenced by the individual patient’s needs and preferences, as well as the nature of their medical condition. Some medical conditions may necessitate physical examinations or procedures that are only available in a hospital setting. Some conditions, on the other hand, especially those that do not require physical examinations or testing, can be effectively managed through online consultations.
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">How many online consultations can I have?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">You can schedule as many consultations as needed based on availability and your care plan.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">Will family members be able to use my account?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">For privacy and security, accounts are personal. You may add authorized dependents where supported.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">What are the risks of remote consultations?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">Remote care may have limitations in physical examination; complex cases may require in-person follow up.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">How does an online consultation work?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">You book a slot, join via video at the scheduled time, and receive advice, prescriptions, or referrals.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">How can I improve my remote consultation?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">Prepare notes, ensure a quiet space, stable internet, and share relevant records or symptoms clearly.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">How can I speed up my consultation?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">Complete pre-visit forms, verify payment, and join on time with devices and documents ready.</div>
        </div>

        <div class="faq-item">
            <div class="faq-header">
                <h3 class="faq-question">What makes consultation effective?</h3>
                <button class="faq-toggle" aria-label="Toggle">
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
            <div class="faq-answer">Clear communication, accurate medical history, and adherence to the care plan improve outcomes.</div>
        </div>
    </section>
</div>
@endsection

@section('script')
<script src="{{ asset('js/support.js') }}"></script>
@endsection