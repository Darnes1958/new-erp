<span style="display: inline-flex; align-items: center; justify-content: center; gap: 1rem; height: 100%; max-width: 100%;">
    <img
        src="{{ asset('images/Alwaseet.png') }}"
        alt="شعار الشركة"
        class="system-logo"
        style="display: block; flex-shrink: 0; height: 100%; width: auto; object-fit: contain; background: #fff; border-radius: 0.25rem; padding: 2px;"
    >
    <span class="system-brand-name">{{ filament()->getBrandName() }}</span>
</span>

@once
    <style>
        .fi-logo .system-brand-name {
            margin-inline-start: 0.25rem;
        }
        .fi-simple-header .fi-logo .system-brand-name {
            margin-inline-start: 0;
        }
        .fi-simple-header .fi-logo {
            height: auto !important;
        }
        .fi-simple-header .fi-logo > span {
            flex-direction: column;
        }
        .fi-simple-header .system-logo {
            height: 80px !important;
        }
    </style>
@endonce