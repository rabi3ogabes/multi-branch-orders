{{-- Across the top of every admin page while an HQ admin views as someone else. --}}
<div class="sufra-viewing-as" role="status" aria-live="polite">
    <span class="sufra-viewing-as__mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2.04 12.32a1 1 0 0 1 0-.64C3.42 7.51 7.36 4.5 12 4.5c4.64 0 8.57 3 9.96 7.18a1 1 0 0 1 0 .64C20.58 16.49 16.64 19.5 12 19.5c-4.64 0-8.57-3-9.96-7.18Z"/><circle cx="12" cy="12" r="3"/></svg>
    </span>
    <p class="sufra-viewing-as__text">
        <span class="sufra-viewing-as__label">{{ __('admin_impersonation.bar.viewing_as') }}</span>
        <strong class="sufra-viewing-as__name">{{ $viewed['name'] }}</strong>
        @if ($viewed['role'] !== '' || $viewed['scope'] !== '')
            <span class="sufra-viewing-as__meta">({{ collect([$viewed['role'], $viewed['scope']])->filter()->join(app()->getLocale() === 'ar' ? '، ' : ', ') }})</span>
        @endif
    </p>
    <form method="POST" action="{{ route('filament.admin.impersonation.leave') }}" class="sufra-viewing-as__form">
        @csrf
        <button type="submit" class="sufra-viewing-as__back">
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.61l2.66 2.47a.75.75 0 1 1-1.02 1.1l-4-3.75a.75.75 0 0 1 0-1.1l4-3.75a.75.75 0 1 1 1.02 1.1L5.61 9.25h10.64A.75.75 0 0 1 17 10Z" clip-rule="evenodd"/></svg>
            <span>{{ __('admin_impersonation.bar.back') }}</span>
        </button>
    </form>
</div>
