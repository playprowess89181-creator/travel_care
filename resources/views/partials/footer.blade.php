<footer class="footer">
    <div class="footer-content">
        <div class="social-links">
            @php
                $socialLinks = \App\Models\SocialMediaLink::active()->ordered()->get();
            @endphp
            @forelse($socialLinks as $link)
                <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" title="{{ $link->formatted_platform }}">
                    <i class="{{ $link->icon }}"></i>
                </a>
            @empty
                {{-- Fallback to hardcoded links if no social media links are configured --}}
                <a href="https://www.linkedin.com/company/travelcare" target="_blank" rel="noopener noreferrer"><i class="fab fa-linkedin"></i></a>
                <a href="https://www.facebook.com/travelcare" target="_blank" rel="noopener noreferrer"><i class="fab fa-facebook"></i></a>
                <a href="https://www.instagram.com/travelcare" target="_blank" rel="noopener noreferrer"><i class="fab fa-instagram"></i></a>
                <a href="https://www.youtube.com/channel/travelcare" target="_blank" rel="noopener noreferrer"><i class="fab fa-youtube"></i></a>
            @endforelse
        </div>
        <div class="footer-links">
            @php
                $footerPages = \App\Models\FooterPage::active()
                    ->orderBy('title')
                    ->get(['title', 'slug']);
            @endphp
            @foreach($footerPages as $page)
                <a href="{{ route('footer.dynamic', $page->slug) }}">{{ $page->title }}</a>
            @endforeach
        </div>
        <p class="copyright">Copyright &copy; {{ date('Y') }} TravelCare. All rights reserved</p>
    </div>
</footer>
